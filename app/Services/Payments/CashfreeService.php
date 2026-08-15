<?php

namespace App\Services\Payments;

use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class CashfreeService
{
    protected const API_VERSION = '2023-08-01';

    protected const WEBHOOK_TOLERANCE_SECONDS = 300;

    public function enabled(): bool
    {
        return (bool) config('services.cashfree.enabled');
    }

    public function configured(): bool
    {
        return $this->enabled()
            && filled(config('services.cashfree.app_id'))
            && filled(config('services.cashfree.secret_key'));
    }

    public function checkoutMode(): string
    {
        return $this->isLive() ? 'production' : 'sandbox';
    }

    public function createOrder(
        PaymentOrder $paymentOrder,
        User $user,
        ?string $returnUrl = null,
        ?string $notifyUrl = null,
        array $options = [],
    ): array {
        if (! $this->configured()) {
            throw new RuntimeException('Cashfree is not fully configured yet.');
        }

        $phone = $this->normalizePhone($user->phone, $user->phone_country_code);
        if (! $phone) {
            throw new RuntimeException('Student phone number missing hai. Payment start karne se pehle profile me valid phone number save karein.');
        }

        $payload = [
            'order_id' => $paymentOrder->order_id,
            'order_amount' => (float) $paymentOrder->amount,
            'order_currency' => $paymentOrder->currency ?: 'INR',
            'customer_details' => [
                'customer_id' => (string) $user->id,
                'customer_name' => $user->name ?: 'VertexExam Student',
                'customer_email' => $user->email ?: 'payments@vertexexam.in',
                'customer_phone' => $phone,
            ],
            'order_note' => Str::limit($paymentOrder->purchaseSubjectName().' purchase', 180, ''),
            'order_tags' => array_filter(array_merge([
                'user_id' => (string) $user->id,
                'purchase_type' => (string) $paymentOrder->purchase_type,
                'pricing_plan_id' => (string) $paymentOrder->pricing_plan_id,
                'ai_coin_pack_id' => (string) $paymentOrder->ai_coin_pack_id,
            ], (array) ($options['tags'] ?? [])), fn ($value) => $value !== null && $value !== ''),
            'order_expiry_time' => now()->addMinutes(30)->toIso8601String(),
        ];

        $orderMeta = array_filter([
            'return_url' => $returnUrl,
            'notify_url' => $notifyUrl,
        ], fn ($value) => filled($value));

        if ($orderMeta !== []) {
            $payload['order_meta'] = $orderMeta;
        }

        $response = Http::withHeaders($this->headers(
            $paymentOrder->order_id,
            $options['idempotency_key'] ?? null,
        ))
            ->post($this->baseUrl().'/orders', $payload);

        if ($response->failed()) {
            throw new RuntimeException($this->failureMessage('create order', $response));
        }

        return $response->json();
    }

    public function fetchOrder(string $orderId): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Cashfree is not fully configured yet.');
        }

        $response = Http::withHeaders($this->headers($orderId))
            ->get($this->baseUrl().'/orders/'.$orderId);

        if ($response->failed()) {
            throw new RuntimeException($this->failureMessage('fetch order', $response));
        }

        return $response->json();
    }

    public function fetchPaymentsForOrder(string $orderId): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Cashfree is not fully configured yet.');
        }

        $response = Http::withHeaders($this->headers($orderId.'-payments'))
            ->get($this->baseUrl().'/orders/'.$orderId.'/payments');

        if ($response->failed()) {
            throw new RuntimeException($this->failureMessage('fetch payments', $response));
        }

        $payload = $response->json();

        return is_array($payload) ? $payload : [];
    }

    public function resolveSuccessfulPayment(string $orderId, string $cfPaymentId): ?array
    {
        $payments = collect($this->fetchPaymentsForOrder($orderId))
            ->filter(fn ($payment) => is_array($payment))
            ->keyBy(fn ($payment) => (string) ($payment['cf_payment_id'] ?? ''));

        $payment = $payments->get($cfPaymentId);
        if (! is_array($payment)) {
            return null;
        }

        $status = strtoupper(trim((string) ($payment['payment_status'] ?? '')));
        if ($status !== 'SUCCESS') {
            return null;
        }

        $isCaptured = $payment['is_captured'] ?? null;
        if ($isCaptured !== null && ! (bool) $isCaptured) {
            return null;
        }

        return $payment;
    }

    public function verifyWebhookSignature(string $rawBody, ?string $timestamp, ?string $signature): bool
    {
        $secret = (string) (config('services.cashfree.webhook_secret') ?: config('services.cashfree.secret_key'));
        if ($secret === '' || $timestamp === null || $signature === null) {
            return false;
        }

        $resolvedTimestamp = (int) $timestamp;
        if ($resolvedTimestamp <= 0 || abs(now()->timestamp - $resolvedTimestamp) > self::WEBHOOK_TOLERANCE_SECONDS) {
            return false;
        }

        $computed = base64_encode(hash_hmac('sha256', (string) $resolvedTimestamp.$rawBody, $secret, true));

        return hash_equals($computed, $signature);
    }

    protected function headers(string $requestId, ?string $idempotencyKey = null): array
    {
        $headers = [
            'x-api-version' => self::API_VERSION,
            'x-client-id' => (string) config('services.cashfree.app_id'),
            'x-client-secret' => (string) config('services.cashfree.secret_key'),
            'x-request-id' => $requestId,
        ];

        $resolvedApiVersion = trim((string) config('services.cashfree.api_version', self::API_VERSION));
        if ($resolvedApiVersion !== '') {
            $headers['x-api-version'] = $resolvedApiVersion;
        }

        if (filled($idempotencyKey)) {
            $headers['x-idempotency-key'] = (string) $idempotencyKey;
        }

        return $headers;
    }

    protected function baseUrl(): string
    {
        return $this->isLive()
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';
    }

    protected function isLive(): bool
    {
        return config('services.cashfree.environment') === 'live';
    }

    protected function failureMessage(string $operation, Response $response): string
    {
        $payload = $response->json();
        $gatewayCode = is_array($payload)
            ? (string) ($payload['code'] ?? $payload['type'] ?? '')
            : '';
        $requestId = (string) ($response->header('x-request-id') ?: $response->header('x-cf-request-id'));

        $context = array_filter([
            'HTTP '.$response->status(),
            $gatewayCode !== '' ? 'code '.Str::limit($gatewayCode, 80, '') : null,
            $requestId !== '' ? 'request '.Str::limit($requestId, 100, '') : null,
        ]);

        return sprintf('Cashfree %s failed (%s).', $operation, implode(', ', $context));
    }

    protected function normalizePhone(?string $phone, ?string $countryCode = null): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $countryDigits = preg_replace('/\D+/', '', (string) $countryCode);

        if (! $digits) {
            return null;
        }

        if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
            $digits = substr($digits, -10);
        }

        if ($countryDigits === '91' && strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        return strlen($digits) >= 10 ? $digits : null;
    }
}
