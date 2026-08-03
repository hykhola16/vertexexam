<?php

namespace App\Services\Payments;

use App\Models\AlternativeBillingIntent;
use App\Models\CashfreePaymentAttempt;
use App\Models\ExternalTransactionReport;
use App\Models\PaymentOrder;
use App\Support\IndiaAdministrativeArea;
use Carbon\Carbon;
use Google\Service\AndroidPublisher\ExternalSubscription;
use Google\Service\AndroidPublisher\ExternalTransaction;
use Google\Service\AndroidPublisher\ExternalTransactionAddress;
use Google\Service\AndroidPublisher\FullRefund;
use Google\Service\AndroidPublisher\PartialRefund;
use Google\Service\AndroidPublisher\Price;
use Google\Service\AndroidPublisher\RecurringExternalTransaction;
use Google\Service\AndroidPublisher\RefundExternalTransactionRequest;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GooglePlayExternalTransactionsService
{
    public function __construct(
        protected GooglePlayPublisherService $publisherService,
        protected AlternativeBillingTaxService $taxService,
    ) {
    }

    public function processReport(ExternalTransactionReport $report): ExternalTransactionReport
    {
        $report->loadMissing([
            'alternativeBillingIntent.user',
            'paymentOrder.user',
            'paymentOrder.pricingPlan',
            'cashfreePaymentAttempt',
        ]);

        return match ($report->type) {
            'create' => $this->processCreateReport($report),
            'full_refund', 'partial_refund' => $this->processRefundReport($report),
            default => throw new RuntimeException(sprintf('Unsupported external transaction report type [%s].', $report->type)),
        };
    }

    protected function processCreateReport(ExternalTransactionReport $report): ExternalTransactionReport
    {
        $intent = $report->alternativeBillingIntent;
        $paymentOrder = $report->paymentOrder;
        $attempt = $report->cashfreePaymentAttempt;

        if (! $intent || ! $paymentOrder || ! $attempt) {
            throw new RuntimeException('Alternative billing report is missing its payment context.');
        }

        $requestBody = $this->makeCreateExternalTransactionRequest($intent, $paymentOrder, $attempt);
        $redactedPayload = $this->redactedCreatePayload($intent, $paymentOrder, $attempt);

        return $this->attemptReport($report, $redactedPayload, function () use ($intent, $requestBody) {
            try {
                return $this->publisherService->createExternalTransaction(
                    $intent->package_name,
                    $intent->external_transaction_id,
                    $requestBody
                );
            } catch (GoogleServiceException $exception) {
                if ((int) $exception->getCode() === 409) {
                    return $this->publisherService->getExternalTransaction(
                        $intent->package_name,
                        $intent->external_transaction_id
                    );
                }

                throw $exception;
            }
        }, function (ExternalTransactionReport $lockedReport, array $responsePayload) {
            $lockedReport->alternativeBillingIntent?->forceFill([
                'status' => 'reported',
                'reported_at' => now(),
                'last_report_attempt_at' => now(),
                'next_retry_at' => null,
                'last_error_code' => null,
                'last_error_message' => null,
            ])->save();
        });
    }

    protected function processRefundReport(ExternalTransactionReport $report): ExternalTransactionReport
    {
        $intent = $report->alternativeBillingIntent;

        if (! $intent) {
            throw new RuntimeException('Refund report is missing its alternative billing intent.');
        }

        $requestBody = $this->makeRefundRequest($report, $intent);
        $redactedPayload = $this->redactedRefundPayload($report);

        return $this->attemptReport($report, $redactedPayload, function () use ($intent, $requestBody) {
            return $this->publisherService->refundExternalTransaction(
                $intent->package_name,
                $intent->external_transaction_id,
                $requestBody
            );
        }, function (ExternalTransactionReport $lockedReport, array $responsePayload) {
            $lockedReport->alternativeBillingIntent?->forceFill([
                'status' => 'refund_reported',
                'refund_reported_at' => now(),
                'last_report_attempt_at' => now(),
                'next_retry_at' => null,
                'last_error_code' => null,
                'last_error_message' => null,
            ])->save();
        });
    }

    protected function attemptReport(
        ExternalTransactionReport $report,
        array $requestPayload,
        callable $callback,
        callable $onSuccess,
    ): ExternalTransactionReport {
        try {
            $response = $callback();
            $responsePayload = json_decode(json_encode($response), true) ?: [];

            return DB::transaction(function () use ($report, $requestPayload, $responsePayload, $onSuccess) {
                $lockedReport = ExternalTransactionReport::query()
                    ->with('alternativeBillingIntent')
                    ->lockForUpdate()
                    ->findOrFail($report->id);

                $lockedReport->forceFill([
                    'status' => 'reported',
                    'request_payload' => $requestPayload,
                    'response_payload' => $responsePayload,
                    'http_status' => 200,
                    'error_code' => null,
                    'error_message' => null,
                    'attempt_count' => (int) $lockedReport->attempt_count + 1,
                    'last_attempt_at' => now(),
                    'next_retry_at' => null,
                    'reported_at' => now(),
                    'failed_at' => null,
                ])->save();

                $onSuccess($lockedReport, $responsePayload);

                return $lockedReport->fresh([
                    'alternativeBillingIntent',
                    'paymentOrder',
                    'cashfreePaymentAttempt',
                ]);
            });
        } catch (GoogleServiceException $exception) {
            return $this->recordFailure(
                $report,
                $requestPayload,
                (int) $exception->getCode(),
                $this->extractGoogleErrorCode($exception),
                $exception->getMessage(),
                $this->extractGoogleResponsePayload($exception),
                $this->shouldRetry($exception)
            );
        } catch (\Throwable $exception) {
            return $this->recordFailure(
                $report,
                $requestPayload,
                0,
                class_basename($exception),
                $exception->getMessage(),
                [],
                true
            );
        }
    }

    protected function recordFailure(
        ExternalTransactionReport $report,
        array $requestPayload,
        int $httpStatus,
        string $errorCode,
        string $message,
        array $responsePayload,
        bool $retryable,
    ): ExternalTransactionReport {
        $retryAt = $retryable ? now()->addMinutes($this->nextBackoffMinutes($report)) : null;
        $reportStatus = $retryable ? 'pending' : 'failed';
        $intentStatus = match (true) {
            str_starts_with($report->type, 'full_refund'), str_starts_with($report->type, 'partial_refund') => $retryable ? 'refund_report_pending' : 'report_failed',
            default => $retryable ? 'report_queued' : 'report_failed',
        };

        Log::warning('alternative_billing.google_report_failed', [
            'report_id' => $report->id,
            'intent_id' => $report->alternative_billing_intent_id,
            'type' => $report->type,
            'http_status' => $httpStatus,
            'error_code' => $errorCode,
            'retryable' => $retryable,
            'message' => $message,
        ]);

        return DB::transaction(function () use (
            $report,
            $requestPayload,
            $httpStatus,
            $errorCode,
            $message,
            $responsePayload,
            $retryAt,
            $reportStatus,
            $intentStatus,
        ) {
            $lockedReport = ExternalTransactionReport::query()
                ->with('alternativeBillingIntent')
                ->lockForUpdate()
                ->findOrFail($report->id);

            $lockedReport->forceFill([
                'status' => $reportStatus,
                'request_payload' => $requestPayload,
                'response_payload' => $responsePayload ?: null,
                'http_status' => $httpStatus > 0 ? $httpStatus : null,
                'error_code' => $errorCode,
                'error_message' => $message,
                'attempt_count' => (int) $lockedReport->attempt_count + 1,
                'last_attempt_at' => now(),
                'next_retry_at' => $retryAt,
                'reported_at' => null,
                'failed_at' => $reportStatus === 'failed' ? now() : null,
            ])->save();

            $lockedReport->alternativeBillingIntent?->forceFill([
                'status' => $intentStatus,
                'last_report_attempt_at' => now(),
                'next_retry_at' => $retryAt,
                'last_error_code' => $errorCode,
                'last_error_message' => $message,
            ])->save();

            return $lockedReport->fresh([
                'alternativeBillingIntent',
                'paymentOrder',
                'cashfreePaymentAttempt',
            ]);
        });
    }

    protected function makeCreateExternalTransactionRequest(
        AlternativeBillingIntent $intent,
        PaymentOrder $paymentOrder,
        CashfreePaymentAttempt $attempt,
    ): ExternalTransaction {
        $transaction = new ExternalTransaction();
        $transaction->setTransactionTime(($attempt->payment_time ?: $paymentOrder->paid_at ?: now())->toIso8601String());
        $transaction->setOriginalPreTaxAmount($this->makePrice($intent->expected_pre_tax_amount, $intent->currency));
        $transaction->setOriginalTaxAmount($this->makePrice($intent->expected_tax_amount, $intent->currency));
        $transaction->setUserTaxAddress($this->makeUserTaxAddress($paymentOrder));

        $recurring = new RecurringExternalTransaction();
        $recurring->setExternalTransactionToken((string) $intent->external_transaction_token);

        $subscription = new ExternalSubscription();
        $subscription->setSubscriptionType($this->subscriptionTypeForIntent($intent));
        $recurring->setExternalSubscription($subscription);

        $transaction->setRecurringTransaction($recurring);

        return $transaction;
    }

    protected function makeRefundRequest(
        ExternalTransactionReport $report,
        AlternativeBillingIntent $intent,
    ): RefundExternalTransactionRequest {
        $request = new RefundExternalTransactionRequest();
        $request->setRefundTime(($report->refund_time ?: now())->toIso8601String());

        if ($report->type === 'partial_refund') {
            $partial = new PartialRefund();
            $partial->setRefundId((string) ($report->cashfree_refund_reference ?: $report->cashfree_refund_id ?: $report->idempotency_key));
            $breakdown = $this->taxService->breakdown(
                (float) $report->refund_amount,
                $intent->tax_rate,
                $report->refund_currency ?: $intent->currency
            );
            $partial->setRefundPreTaxAmount(
                $this->makePrice((float) $breakdown['pre_tax_amount'], (string) $breakdown['currency'])
            );
            $request->setPartialRefund($partial);
        } else {
            $request->setFullRefund(new FullRefund());
        }

        return $request;
    }

    protected function makeUserTaxAddress(PaymentOrder $paymentOrder): ExternalTransactionAddress
    {
        $administrativeArea = IndiaAdministrativeArea::normalize($paymentOrder->user?->state);

        if ($administrativeArea === null) {
            throw new RuntimeException('Student state is required in canonical Indian format for alternative billing tax reporting.');
        }

        $address = new ExternalTransactionAddress();
        $address->setRegionCode('IN');
        $address->setAdministrativeArea($administrativeArea);

        return $address;
    }

    protected function makePrice(float $amount, string $currency): Price
    {
        $price = new Price();
        $price->setCurrency(strtoupper(trim($currency)) ?: 'INR');
        $price->setPriceMicros($this->taxService->toPriceMicros($amount));

        return $price;
    }

    protected function redactedCreatePayload(
        AlternativeBillingIntent $intent,
        PaymentOrder $paymentOrder,
        CashfreePaymentAttempt $attempt,
    ): array {
        return [
            'transaction_time' => ($attempt->payment_time ?: $paymentOrder->paid_at ?: now())->toIso8601String(),
            'original_pre_tax_amount' => [
                'currency' => $intent->currency,
                'price_micros' => $this->taxService->toPriceMicros((float) $intent->expected_pre_tax_amount),
            ],
            'original_tax_amount' => [
                'currency' => $intent->currency,
                'price_micros' => $this->taxService->toPriceMicros((float) $intent->expected_tax_amount),
            ],
            'recurring_transaction' => [
                'external_transaction_token' => '[REDACTED]',
                'external_subscription' => [
                    'subscription_type' => $this->subscriptionTypeForIntent($intent),
                ],
            ],
            'user_tax_address' => [
                'region_code' => 'IN',
                'administrative_area' => IndiaAdministrativeArea::normalize($paymentOrder->user?->state),
            ],
        ];
    }

    protected function redactedRefundPayload(ExternalTransactionReport $report): array
    {
        $payload = [
            'refund_time' => ($report->refund_time ?: now())->toIso8601String(),
        ];

        if ($report->type === 'partial_refund') {
            $payload['partial_refund'] = [
                'refund_id' => (string) ($report->cashfree_refund_reference ?: $report->cashfree_refund_id ?: $report->id),
                'refund_amount' => [
                    'currency' => $report->refund_currency ?: 'INR',
                    'amount' => (float) $report->refund_amount,
                ],
            ];
        } else {
            $payload['full_refund'] = true;
        }

        return $payload;
    }

    protected function subscriptionTypeForIntent(AlternativeBillingIntent $intent): string
    {
        $configured = strtoupper(trim((string) $intent->subscription_type));

        return $configured !== '' ? $configured : ExternalSubscription::SUBSCRIPTION_TYPE_PREPAID;
    }

    protected function extractGoogleErrorCode(GoogleServiceException $exception): string
    {
        $errors = $exception->getErrors();
        $reason = Arr::first($errors, fn ($error) => filled($error['reason'] ?? null));

        return (string) ($reason['reason'] ?? 'google_api_error');
    }

    protected function extractGoogleResponsePayload(GoogleServiceException $exception): array
    {
        $errors = $exception->getErrors();

        return is_array($errors) && $errors !== [] ? ['errors' => $errors] : [];
    }

    protected function shouldRetry(GoogleServiceException $exception): bool
    {
        $status = (int) $exception->getCode();

        if (in_array($status, [408, 409, 429, 500, 502, 503, 504], true)) {
            return true;
        }

        return false;
    }

    protected function nextBackoffMinutes(ExternalTransactionReport $report): int
    {
        $backoff = (array) config('alternative_billing.retry_backoff_minutes', [5, 15, 60, 180, 360]);
        $index = max(0, min((int) $report->attempt_count, max(count($backoff) - 1, 0)));

        return max(1, (int) ($backoff[$index] ?? 60));
    }
}
