<?php

namespace App\Services\Payments;

use App\Exceptions\GooglePlayBillingException;
use App\Models\AiCoinPack;
use App\Models\AiCoinTransaction;
use App\Models\PlayPurchase;
use App\Models\PricingPlan;
use App\Models\PurchaseTransaction;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\PlanService;
use App\Services\PartnerClawbackService;
use App\Services\PartnerCommissionService;
use App\Services\ReferralRewardService;
use App\Services\PlatformSettingsService;
use App\Support\PlanType;
use Carbon\Carbon;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\AndroidPublisher\ProductPurchase;
use Google\Service\AndroidPublisher\SubscriptionPurchaseLineItem;
use Google\Service\AndroidPublisher\SubscriptionPurchaseV2;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GooglePlayBillingService
{
    private const ENTITLEMENT_ACTIVE_STATUSES = [
        'active',
        'in_grace_period',
        'cancelled_pending_expiry',
        'paused',
        'on_hold',
    ];

    public function __construct(
        protected GooglePlayPublisherService $publisherService,
        protected CoinWalletService $coinWalletService,
        protected ReferralRewardService $referralRewardService,
        protected PlanService $planService,
        protected PartnerClawbackService $partnerClawbackService,
        protected PartnerCommissionService $partnerCommissionService,
        protected PlatformSettingsService $platformSettingsService,
    ) {
    }

    public function catalog(): array
    {
        return [
            'package_name' => $this->publisherService->packageName(),
            'products' => $this->resolvedConfiguredProducts(),
        ];
    }

    public function verifyPurchase(User $user, array $payload): array
    {
        $productId = trim((string) ($payload['product_id'] ?? ''));
        $purchaseToken = trim((string) ($payload['purchase_token'] ?? ''));
        $packageName = trim((string) ($payload['package_name'] ?? '')) ?: $this->publisherService->packageName();
        $expectedPackageName = $this->publisherService->packageName();
        $orderId = trim((string) ($payload['transaction_id'] ?? $payload['order_id'] ?? ''));
        $productConfig = $this->productConfig($productId);
        $requestedPurchaseType = $this->normalizeRequestedPurchaseType((string) ($payload['purchase_type'] ?? ''));

        if (! $productConfig) {
            throw ValidationException::withMessages([
                'product_id' => 'This Google Play product is not configured on the server.',
            ]);
        }

        if ($purchaseToken === '') {
            throw ValidationException::withMessages([
                'purchase_token' => 'Purchase token is required.',
            ]);
        }

        if ($packageName !== $expectedPackageName) {
            throw ValidationException::withMessages([
                'package_name' => sprintf('Google Play package name mismatch. Expected %s.', $expectedPackageName),
            ]);
        }

        if ($requestedPurchaseType !== null && $requestedPurchaseType !== $productConfig['type']) {
            throw ValidationException::withMessages([
                'purchase_type' => 'Purchase type does not match the configured Google Play product.',
            ]);
        }

        Log::info('google_play.verify.start', [
            'user_id' => $user->id,
            'expected_product_id' => $productConfig['canonical_product_id'] ?? $productId,
            'purchase_type' => $productConfig['type'],
            'package_name' => $packageName,
            'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
        ]);

        return $productConfig['type'] === 'subscription'
            ? $this->verifySubscriptionPurchase($user, $productId, $purchaseToken, $orderId, $packageName, $productConfig)
            : $this->verifyConsumablePurchase($user, $productId, $purchaseToken, $orderId, $packageName, $productConfig);
    }

    public function markClientFinalize(User $user, array $payload): array
    {
        $productId = trim((string) ($payload['product_id'] ?? ''));
        $purchaseToken = trim((string) ($payload['purchase_token'] ?? ''));
        $packageName = trim((string) ($payload['package_name'] ?? '')) ?: $this->publisherService->packageName();
        $expectedPackageName = $this->publisherService->packageName();
        $productConfig = $this->productConfig($productId);

        if (! $productConfig) {
            throw ValidationException::withMessages([
                'product_id' => 'This Google Play product is not configured on the server.',
            ]);
        }

        if ($purchaseToken === '') {
            throw ValidationException::withMessages([
                'purchase_token' => 'Purchase token is required.',
            ]);
        }

        if ($packageName !== $expectedPackageName) {
            throw ValidationException::withMessages([
                'package_name' => sprintf('Google Play package name mismatch. Expected %s.', $expectedPackageName),
            ]);
        }

        $acknowledged = (bool) ($payload['acknowledged'] ?? false);
        $consumed = (bool) ($payload['consumed'] ?? false);

        $transaction = DB::transaction(function () use ($user, $productId, $purchaseToken, $acknowledged, $consumed) {
            $transaction = PurchaseTransaction::query()
                ->where('purchase_token', $purchaseToken)
                ->lockForUpdate()
                ->first();

            if (! $transaction || $transaction->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'purchase_token' => 'No matching Google Play purchase was found for this account.',
                ]);
            }

            if ($transaction->product_id !== $productId) {
                throw ValidationException::withMessages([
                    'product_id' => 'Purchase product does not match the stored Google Play transaction.',
                ]);
            }

            $transaction->forceFill([
                'acknowledgement_state' => $transaction->acknowledgement_state || $acknowledged,
                'consumed_state' => $transaction->consumed_state || ($transaction->purchase_type === 'consumable' && $consumed),
                'last_verified_at' => now(),
            ])->save();

            if ($transaction->purchase_type === 'consumable') {
                $coinTransaction = $transaction->aiCoinTransaction()->first();
                if ($coinTransaction) {
                    $coinTransaction->forceFill([
                        'acknowledged_at' => $acknowledged ? ($coinTransaction->acknowledged_at ?: now()) : $coinTransaction->acknowledged_at,
                        'consumed_at' => $consumed ? ($coinTransaction->consumed_at ?: now()) : $coinTransaction->consumed_at,
                    ])->save();
                }
            }

            $this->syncPlayPurchaseLedger(
                $user,
                $transaction,
                amount: (int) ($this->productConfig($transaction->product_id)['price'] ?? 0),
                coinsAdded: (int) optional($transaction->aiCoinTransaction()->first())->coins ?: null,
                googleResponse: null,
                acknowledgedAt: $transaction->acknowledgement_state ? now() : null,
                consumedAt: $transaction->consumed_state ? now() : null,
            );

            return $transaction->fresh(['aiCoinTransaction']);
        });

        Log::info('google_play.finalize.client', [
            'user_id' => $user->id,
            'product_id' => $productId,
            'purchase_type' => $transaction->purchase_type,
            'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
            'acknowledged' => (bool) $transaction->acknowledgement_state,
            'consumed' => (bool) $transaction->consumed_state,
        ]);

        return [
            'success' => true,
            'type' => $transaction->purchase_type === 'subscription' ? 'subscription' : 'consumable',
            'product_id' => $transaction->product_id,
            'purchase_token' => $transaction->purchase_token,
            'acknowledged' => (bool) $transaction->acknowledgement_state,
            'consumed' => (bool) $transaction->consumed_state,
        ];
    }

    public function syncPurchases(User $user, array $purchases): array
    {
        $results = [];

        foreach ($purchases as $index => $purchase) {
            try {
                $results[] = [
                    'index' => $index,
                    'ok' => true,
                    'result' => $this->verifyPurchase($user, is_array($purchase) ? $purchase : []),
                ];
            } catch (\Throwable $error) {
                $results[] = [
                    'index' => $index,
                    'ok' => false,
                    'message' => $error->getMessage(),
                    'product_id' => Arr::get($purchase, 'product_id'),
                    'purchase_token' => Arr::get($purchase, 'purchase_token'),
                ];
            }
        }

        return $results;
    }

    public function refreshLinkedPurchases(User $user, bool $force = false): array
    {
        $transactions = PurchaseTransaction::query()
            ->where('user_id', $user->id)
            ->where('source', 'google_play')
            ->where('purchase_type', 'subscription')
            ->orderByDesc('expiry_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (PurchaseTransaction $transaction) => filled($transaction->purchase_token) && filled($transaction->product_id))
            ->unique('purchase_token')
            ->values();

        $results = [];

        foreach ($transactions as $transaction) {
            if (! $force && ! $this->shouldRefreshTransaction($transaction)) {
                continue;
            }

            try {
                $results[] = $this->verifyPurchase($user, [
                    'product_id' => $transaction->product_id,
                    'purchase_token' => $transaction->purchase_token,
                    'order_id' => $transaction->order_id,
                    'package_name' => $transaction->package_name ?: $this->publisherService->packageName(),
                ]);
            } catch (\Throwable $error) {
                report($error);

                $results[] = [
                    'purchase_type' => 'subscription',
                    'product_id' => $transaction->product_id,
                    'purchase_token' => $transaction->purchase_token,
                    'status' => $transaction->status,
                    'refresh_error' => true,
                    'message' => $error->getMessage(),
                ];
            }
        }

        return $results;
    }

    public function refreshSubscriptionPurchaseByToken(string $productId, string $purchaseToken, ?string $packageName = null): array
    {
        $normalizedProductId = trim($productId);
        $normalizedPurchaseToken = trim($purchaseToken);
        $tokenHash = $this->tokenHash($normalizedPurchaseToken);

        if ($normalizedProductId === '' || $normalizedPurchaseToken === '') {
            return [
                'skipped' => true,
                'reason' => 'missing_product_or_purchase_token',
            ];
        }

        $transaction = PurchaseTransaction::query()
            ->where('source', 'google_play')
            ->where('purchase_type', 'subscription')
            ->where(function ($query) use ($normalizedPurchaseToken, $tokenHash): void {
                $query->where('purchase_token_hash', $tokenHash)
                    ->orWhere('purchase_token', $normalizedPurchaseToken);
            })
            ->with('user')
            ->first();

        if (! $transaction || ! $transaction->user) {
            return [
                'skipped' => true,
                'reason' => 'purchase_not_linked',
            ];
        }

        return [
            'skipped' => false,
            'user_id' => $transaction->user_id,
            'transaction_id' => $transaction->id,
            'result' => $this->verifyPurchase($transaction->user, [
                'product_id' => $normalizedProductId,
                'purchase_token' => $normalizedPurchaseToken,
                'purchase_type' => 'subscription',
                'package_name' => trim((string) ($packageName ?: $transaction->package_name ?: $this->publisherService->packageName())),
                'order_id' => $transaction->order_id,
            ]),
        ];
    }

    protected function verifySubscriptionPurchase(
        User $user,
        string $productId,
        string $purchaseToken,
        string $providedOrderId,
        string $packageName,
        array $productConfig,
    ): array {
        $canonicalProductId = $productConfig['canonical_product_id'] ?? $productId;
        $productConfig['canonical_product_id'] = $canonicalProductId;

        $plan = PricingPlan::query()
            ->where('slug', $productConfig['pricing_plan_slug'] ?? null)
            ->first();

        if (! $plan) {
            throw ValidationException::withMessages([
                'product_id' => 'Mapped pricing plan for this Google Play subscription was not found.',
            ]);
        }

        Log::info('google_play_verification_started', [
            'user_id' => $user->id,
            'package_name' => $packageName,
            'expected_product_id' => $canonicalProductId,
            'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
        ]);

        try {
            $v2Purchase = $this->publisherService->verifySubscription($packageName, $canonicalProductId, $purchaseToken);
        } catch (GoogleServiceException $exception) {
            $this->throwSubscriptionVerificationException(
                $exception,
                $packageName,
                $canonicalProductId,
                $purchaseToken
            );
        } catch (\Throwable $exception) {
            Log::error('google_play_verification_failed', [
                'user_id' => $user->id,
                'package_name' => $packageName,
                'expected_product_id' => $canonicalProductId,
                'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
                'endpoint_version' => 'subscriptionsv2',
                'error' => $exception->getMessage(),
            ]);

            throw new GooglePlayBillingException(
                'google_api_unavailable',
                'We could not verify this Google Play purchase yet. Please try Restore Purchases again shortly.',
                503
            );
        }

        $verified = $this->normalizeVerifiedSubscriptionPurchase(
            $v2Purchase,
            $productConfig,
            $canonicalProductId,
            $packageName,
            $purchaseToken
        );

        $resolvedOrderId = $verified['order_id'];
        $clientOrderIdMismatch = $providedOrderId !== ''
            && $resolvedOrderId !== ''
            && ! $this->orderIdsMatch($providedOrderId, $resolvedOrderId);
        $status = $this->deriveSubscriptionStatusFromV2($verified['subscription_state'], $verified['expiry_at']);
        $shouldGrant = $this->shouldGrantSubscriptionEntitlement($status, $verified['expiry_at']);

        $transaction = $this->persistVerifiedSubscriptionPurchase(
            $user,
            $plan,
            $productConfig,
            $purchaseToken,
            $packageName,
            $providedOrderId,
            $clientOrderIdMismatch,
            $status,
            $shouldGrant,
            $verified
        );

        $acknowledgementResult = [
            'acknowledged' => (bool) $verified['acknowledged'],
            'acknowledgement_failed' => false,
        ];

        if (! $verified['acknowledged'] && $status !== 'pending' && $status !== 'pending_purchase_canceled') {
            $acknowledgementResult = $this->acknowledgeSubscriptionIfNeeded(
                $user,
                $transaction['transaction'],
                $packageName,
                $verified['verified_product_id'],
                $purchaseToken,
                $verified
            );
        }

        $finalAcknowledged = (bool) ($acknowledgementResult['acknowledged'] ?? false);

        Log::info('google_play_verification_succeeded', [
            'user_id' => $user->id,
            'package_name' => $packageName,
            'expected_product_id' => $canonicalProductId,
            'verified_product_id' => $verified['verified_product_id'],
            'internal_plan' => $verified['plan_type'],
            'subscription_state' => $verified['subscription_state'],
            'acknowledgement_state' => $finalAcknowledged ? 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED' : $verified['acknowledgement_state'],
            'expiry_time' => optional($verified['expiry_at'])->toIso8601String(),
            'order_id' => $resolvedOrderId ?: null,
            'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
            'is_prepaid' => $verified['is_prepaid'],
            'is_auto_renewing' => $verified['is_auto_renewing'],
            'is_test_purchase' => $verified['is_test_purchase'],
            'already_processed' => $transaction['already_processed'],
        ]);

        return [
            'success' => true,
            'status' => $transaction['transaction']->status,
            'type' => 'subscription',
            'purchase_type' => 'subscription',
            'product_id' => $transaction['transaction']->product_id,
            'plan_type' => $verified['plan_type'],
            'order_id' => $transaction['transaction']->order_id,
            'purchase_token' => $transaction['transaction']->purchase_token,
            'premium_active' => $shouldGrant,
            'premium_ends_at' => optional($verified['expiry_at'])->toIso8601String(),
            'should_consume' => false,
            'acknowledged' => $finalAcknowledged,
            'already_processed' => (bool) $transaction['already_processed'],
            'restored' => (bool) $transaction['already_processed'],
        ];
    }

    protected function persistVerifiedSubscriptionPurchase(
        User $user,
        PricingPlan $plan,
        array $productConfig,
        string $purchaseToken,
        string $packageName,
        string $providedOrderId,
        bool $clientOrderIdMismatch,
        string $status,
        bool $shouldGrant,
        array $verified,
    ): array {
        try {
            return DB::transaction(fn () => $this->persistVerifiedSubscriptionPurchaseRecord(
                $user,
                $plan,
                $productConfig,
                $purchaseToken,
                $packageName,
                $providedOrderId,
                $clientOrderIdMismatch,
                $status,
                $shouldGrant,
                $verified
            ));
        } catch (QueryException $exception) {
            if (! $this->isGooglePlayUniqueConstraintViolation($exception)) {
                throw $exception;
            }
        }

        return DB::transaction(fn () => $this->persistVerifiedSubscriptionPurchaseRecord(
            $user,
            $plan,
            $productConfig,
            $purchaseToken,
            $packageName,
            $providedOrderId,
            $clientOrderIdMismatch,
            $status,
            $shouldGrant,
            $verified
        ));
    }

    protected function persistVerifiedSubscriptionPurchaseRecord(
        User $user,
        PricingPlan $plan,
        array $productConfig,
        string $purchaseToken,
        string $packageName,
        string $providedOrderId,
        bool $clientOrderIdMismatch,
        string $status,
        bool $shouldGrant,
        array $verified,
    ): array {
        $tokenHash = $this->tokenHash($purchaseToken);

        $existingTransaction = PurchaseTransaction::query()
            ->where(function ($query) use ($purchaseToken, $tokenHash): void {
                $query->where('purchase_token_hash', $tokenHash)
                    ->orWhere('purchase_token', $purchaseToken);
            })
            ->lockForUpdate()
            ->first();

        if ($existingTransaction && $existingTransaction->user_id !== $user->id) {
            throw ValidationException::withMessages([
                'purchase_token' => 'This Google Play subscription token is already linked to another account.',
            ]);
        }

        $alreadyProcessed = $existingTransaction
            && $existingTransaction->user_id === $user->id
            && $existingTransaction->status === $status
            && (
                ($existingTransaction->expiry_at === null && ($verified['expiry_at'] ?? null) === null)
                || ($existingTransaction->expiry_at !== null
                    && ($verified['expiry_at'] ?? null) !== null
                    && $existingTransaction->expiry_at->equalTo($verified['expiry_at']))
            );

        $transaction = $existingTransaction ?? new PurchaseTransaction([
            'purchase_token' => $purchaseToken,
            'purchase_token_hash' => $tokenHash,
        ]);

        $meta = array_filter([
            'display_name' => $verified['display_name'],
            'verified_product_id' => $verified['verified_product_id'],
            'subscription_state' => $verified['subscription_state'],
            'acknowledgement_state' => $verified['acknowledgement_state'],
            'line_item_count' => count($verified['line_items']),
            'line_items' => $verified['line_items'],
            'is_prepaid' => $verified['is_prepaid'],
            'is_auto_renewing' => $verified['is_auto_renewing'],
            'region_code' => $verified['region_code'],
            'linked_purchase_token_hash' => $verified['linked_purchase_token_hash'],
            'linked_purchase_token_present' => $verified['linked_purchase_token_hash'] !== null,
            'client_order_id' => $providedOrderId !== '' ? $providedOrderId : null,
            'client_order_id_mismatch' => $clientOrderIdMismatch ?: null,
            'canceled_state_context' => $verified['canceled_state_context'],
            'paused_state_context' => $verified['paused_state_context'],
            'subscribe_with_google_info' => $verified['subscribe_with_google_info'],
        ], fn ($value) => $value !== null && $value !== '');

        $transaction->fill([
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'purchase_type' => 'subscription',
            'source' => 'google_play',
            'package_name' => $packageName,
            'product_id' => $verified['canonical_product_id'],
            'plan_type' => $verified['plan_type'],
            'purchase_token' => $purchaseToken,
            'purchase_token_hash' => $tokenHash,
            'linked_purchase_token_hash' => $verified['linked_purchase_token_hash'],
            'order_id' => $verified['order_id'] ?: null,
            'status' => $status,
            'purchase_state' => $status,
            'subscription_state' => $verified['subscription_state'],
            'payment_state' => null,
            'acknowledgement_state' => (bool) $verified['acknowledged'],
            'acknowledgement_status' => $verified['acknowledgement_state'],
            'consumed_state' => false,
            'auto_renewing' => $verified['is_auto_renewing'],
            'is_test_purchase' => $verified['is_test_purchase'],
            'purchased_at' => $verified['purchased_at'],
            'expiry_at' => $verified['expiry_at'],
            'last_verified_at' => now(),
            'raw_response' => [
                'subscription_v2' => $verified['raw_response'],
            ],
            'meta' => $meta,
        ]);
        $transaction->save();

        $this->syncSubscriptionEntitlement($user, $plan, $transaction, $status, $verified['expiry_at'], $shouldGrant);
        $this->grantInitialActivationCoins($user, $transaction, $status);
        $this->grantSubscriptionBonusCoins($user, $transaction, $productConfig, $status, $verified['order_id'], $verified['expiry_at']);
        $this->syncPlayPurchaseLedger(
            $user,
            $transaction,
            amount: (int) ($productConfig['price'] ?? $plan->discount_price ?? $plan->price ?? 0),
            coinsAdded: null,
            googleResponse: [
                'subscription_v2' => $verified['raw_response'],
            ],
            acknowledgedAt: $verified['acknowledged'] ? now() : null,
            consumedAt: null,
        );

        if (! $shouldGrant && $this->shouldReverseGooglePlaySubscription($status, $verified)) {
            $this->partnerClawbackService->reverseGooglePlaySubscription(
                $transaction,
                'google_play_subscription_inactive',
                [
                    'subscription_state' => $verified['subscription_state'],
                    'status' => $status,
                    'verified_product_id' => $verified['verified_product_id'],
                ]
            );
        }

        return [
            'transaction' => $transaction->fresh(),
            'already_processed' => (bool) $alreadyProcessed,
        ];
    }

    protected function acknowledgeSubscriptionIfNeeded(
        User $user,
        PurchaseTransaction $transaction,
        string $packageName,
        string $productId,
        string $purchaseToken,
        array $verified,
    ): array {
        Log::info('google_play_acknowledgement_started', [
            'user_id' => $user->id,
            'package_name' => $packageName,
            'expected_product_id' => $transaction->product_id,
            'verified_product_id' => $productId,
            'internal_plan' => $verified['plan_type'],
            'subscription_state' => $verified['subscription_state'],
            'acknowledgement_state' => $verified['acknowledgement_state'],
            'expiry_time' => optional($verified['expiry_at'])->toIso8601String(),
            'order_id' => $verified['order_id'] ?: null,
            'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
            'is_prepaid' => $verified['is_prepaid'],
            'is_auto_renewing' => $verified['is_auto_renewing'],
            'is_test_purchase' => $verified['is_test_purchase'],
        ]);

        try {
            $this->publisherService->acknowledgeSubscription($packageName, $productId, $purchaseToken);
        } catch (\Throwable $exception) {
            $this->recordSubscriptionAcknowledgementFailure($transaction, $exception);

            Log::warning('google_play_acknowledgement_failed', [
                'user_id' => $user->id,
                'package_name' => $packageName,
                'expected_product_id' => $transaction->product_id,
                'verified_product_id' => $productId,
                'internal_plan' => $verified['plan_type'],
                'subscription_state' => $verified['subscription_state'],
                'acknowledgement_state' => $verified['acknowledgement_state'],
                'expiry_time' => optional($verified['expiry_at'])->toIso8601String(),
                'order_id' => $verified['order_id'] ?: null,
                'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
                'is_prepaid' => $verified['is_prepaid'],
                'is_auto_renewing' => $verified['is_auto_renewing'],
                'is_test_purchase' => $verified['is_test_purchase'],
                'error' => $exception->getMessage(),
            ]);

            return [
                'acknowledged' => false,
                'acknowledgement_failed' => true,
            ];
        }

        DB::transaction(function () use ($transaction): void {
            /** @var PurchaseTransaction $freshTransaction */
            $freshTransaction = PurchaseTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $meta = (array) ($freshTransaction->meta ?? []);
            unset($meta['last_acknowledgement_error']);
            unset($meta['last_acknowledgement_error_at']);

            $freshTransaction->forceFill([
                'acknowledgement_state' => true,
                'acknowledgement_status' => 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED',
                'meta' => $meta,
            ])->save();

            $this->syncPlayPurchaseLedger(
                $freshTransaction->user()->firstOrFail(),
                $freshTransaction,
                amount: (int) ($this->productConfig($freshTransaction->product_id)['price'] ?? 0),
                coinsAdded: null,
                googleResponse: null,
                acknowledgedAt: now(),
                consumedAt: null,
            );
        });

        Log::info('google_play_acknowledgement_succeeded', [
            'user_id' => $user->id,
            'package_name' => $packageName,
            'expected_product_id' => $transaction->product_id,
            'verified_product_id' => $productId,
            'internal_plan' => $verified['plan_type'],
            'subscription_state' => $verified['subscription_state'],
            'acknowledgement_state' => 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED',
            'expiry_time' => optional($verified['expiry_at'])->toIso8601String(),
            'order_id' => $verified['order_id'] ?: null,
            'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
            'is_prepaid' => $verified['is_prepaid'],
            'is_auto_renewing' => $verified['is_auto_renewing'],
            'is_test_purchase' => $verified['is_test_purchase'],
        ]);

        return [
            'acknowledged' => true,
            'acknowledgement_failed' => false,
        ];
    }

    protected function recordSubscriptionAcknowledgementFailure(PurchaseTransaction $transaction, \Throwable $exception): void
    {
        DB::transaction(function () use ($transaction, $exception): void {
            /** @var PurchaseTransaction $freshTransaction */
            $freshTransaction = PurchaseTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $meta = (array) ($freshTransaction->meta ?? []);
            $meta['last_acknowledgement_error'] = Str::limit($exception->getMessage(), 250, '');
            $meta['last_acknowledgement_error_at'] = now()->toIso8601String();

            $freshTransaction->forceFill([
                'meta' => $meta,
            ])->save();
        });
    }

    protected function normalizeVerifiedSubscriptionPurchase(
        SubscriptionPurchaseV2 $purchase,
        array $productConfig,
        string $canonicalProductId,
        string $packageName,
        string $purchaseToken,
    ): array {
        $lineItems = $this->normalizeSubscriptionLineItems($purchase->getLineItems());
        $matchingLineItem = collect($lineItems)->first(
            fn (array $lineItem) => $this->productMatchesConfiguredProduct($lineItem['product_id'], $productConfig, $canonicalProductId)
        );

        if (! $matchingLineItem) {
            Log::warning('google_play_product_mismatch', [
                'package_name' => $packageName,
                'expected_product_id' => $canonicalProductId,
                'verified_product_id' => collect($lineItems)->pluck('product_id')->filter()->values()->all(),
                'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
                'endpoint_version' => 'subscriptionsv2',
            ]);

            throw new GooglePlayBillingException(
                'product_mismatch',
                'This Google Play purchase does not match the selected plan.',
                422,
                ['product_id' => ['This Google Play purchase does not match the selected plan.']]
            );
        }

        $acknowledgementState = strtoupper(trim((string) ($purchase->getAcknowledgementState() ?: '')));
        if ($acknowledgementState === '') {
            $acknowledgementState = 'ACKNOWLEDGEMENT_STATE_PENDING';
        }

        $linkedPurchaseToken = trim((string) ($purchase->getLinkedPurchaseToken() ?: ''));
        $rawResponse = $this->normalizeGoogleValue($purchase);

        return [
            'canonical_product_id' => $canonicalProductId,
            'verified_product_id' => $matchingLineItem['product_id'],
            'display_name' => (string) ($productConfig['display_name'] ?? Str::headline(str_replace('_', ' ', $canonicalProductId))),
            'plan_type' => (string) ($productConfig['internal_plan'] ?? $canonicalProductId),
            'subscription_state' => strtoupper(trim((string) ($purchase->getSubscriptionState() ?: ''))),
            'acknowledgement_state' => $acknowledgementState,
            'acknowledged' => str_contains($acknowledgementState, 'ACKNOWLEDGED'),
            'order_id' => trim((string) ($matchingLineItem['latest_successful_order_id'] ?: $purchase->getLatestOrderId() ?: '')),
            'expiry_at' => $matchingLineItem['expiry_at'],
            'purchased_at' => $this->parseGoogleTime($purchase->getStartTime()),
            'line_items' => $lineItems,
            'linked_purchase_token_hash' => $linkedPurchaseToken !== '' ? hash('sha256', $linkedPurchaseToken) : null,
            'region_code' => trim((string) ($purchase->getRegionCode() ?: '')) ?: null,
            'is_test_purchase' => $purchase->getTestPurchase() !== null,
            'is_prepaid' => (bool) $matchingLineItem['is_prepaid'],
            'is_auto_renewing' => (bool) $matchingLineItem['is_auto_renewing'],
            'canceled_state_context' => $this->normalizeGoogleValue($purchase->getCanceledStateContext()),
            'paused_state_context' => $this->normalizeGoogleValue($purchase->getPausedStateContext()),
            'subscribe_with_google_info' => $this->normalizeGoogleValue($purchase->getSubscribeWithGoogleInfo()),
            'raw_response' => is_array($rawResponse) ? $rawResponse : [],
        ];
    }

    protected function normalizeSubscriptionLineItems(mixed $lineItems): array
    {
        if (! is_array($lineItems)) {
            return [];
        }

        return collect($lineItems)
            ->map(fn ($lineItem) => $this->normalizeSubscriptionLineItem($lineItem))
            ->filter()
            ->values()
            ->all();
    }

    protected function normalizeSubscriptionLineItem(mixed $lineItem): ?array
    {
        if ($lineItem instanceof SubscriptionPurchaseLineItem) {
            $productId = trim((string) ($lineItem->getProductId() ?: ''));
            if ($productId === '') {
                return null;
            }

            return [
                'product_id' => $productId,
                'expiry_at' => $this->parseGoogleTime($lineItem->getExpiryTime()),
                'latest_successful_order_id' => trim((string) ($lineItem->getLatestSuccessfulOrderId() ?: '')),
                'is_auto_renewing' => $lineItem->getAutoRenewingPlan() !== null,
                'is_prepaid' => $lineItem->getPrepaidPlan() !== null,
                'auto_renewing_plan' => $this->normalizeGoogleValue($lineItem->getAutoRenewingPlan()),
                'prepaid_plan' => $this->normalizeGoogleValue($lineItem->getPrepaidPlan()),
            ];
        }

        $normalized = $this->normalizeGoogleValue($lineItem);
        if (! is_array($normalized)) {
            return null;
        }

        $productId = trim((string) ($normalized['productId'] ?? $normalized['product_id'] ?? ''));
        if ($productId === '') {
            return null;
        }

        return [
            'product_id' => $productId,
            'expiry_at' => $this->parseGoogleTime($normalized['expiryTime'] ?? $normalized['expiry_time'] ?? null),
            'latest_successful_order_id' => trim((string) ($normalized['latestSuccessfulOrderId'] ?? $normalized['latest_successful_order_id'] ?? '')),
            'is_auto_renewing' => ! empty($normalized['autoRenewingPlan'] ?? $normalized['auto_renewing_plan'] ?? null),
            'is_prepaid' => ! empty($normalized['prepaidPlan'] ?? $normalized['prepaid_plan'] ?? null),
            'auto_renewing_plan' => $normalized['autoRenewingPlan'] ?? $normalized['auto_renewing_plan'] ?? null,
            'prepaid_plan' => $normalized['prepaidPlan'] ?? $normalized['prepaid_plan'] ?? null,
        ];
    }

    protected function deriveSubscriptionStatusFromV2(string $subscriptionState, ?Carbon $expiryAt): string
    {
        $normalized = strtoupper(trim($subscriptionState));

        if ($normalized !== '') {
            return match (true) {
                str_contains($normalized, 'IN_GRACE_PERIOD') => 'in_grace_period',
                str_contains($normalized, 'ON_HOLD') => 'on_hold',
                str_contains($normalized, 'PAUSED') => 'paused',
                str_contains($normalized, 'CANCELED') => $expiryAt && $expiryAt->isFuture() ? 'cancelled_pending_expiry' : 'cancelled',
                str_contains($normalized, 'EXPIRED') => 'expired',
                str_contains($normalized, 'PENDING_PURCHASE_CANCELED') => 'pending_purchase_canceled',
                str_contains($normalized, 'PENDING') => 'pending',
                default => 'active',
            };
        }

        return $expiryAt && $expiryAt->isPast() ? 'expired' : 'active';
    }

    protected function shouldGrantSubscriptionEntitlement(string $status, ?Carbon $expiryAt): bool
    {
        if (! $expiryAt || ! $expiryAt->isFuture()) {
            return false;
        }

        // For paused/on-hold subscriptions we only preserve access while Google still
        // reports a future entitlement end time. We do not stack or infer extra time.
        return in_array($status, self::ENTITLEMENT_ACTIVE_STATUSES, true);
    }

    protected function shouldReverseGooglePlaySubscription(string $status, array $verified): bool
    {
        if (! in_array($status, ['cancelled', 'expired', 'on_hold'], true)) {
            return false;
        }

        $context = (array) ($verified['canceled_state_context'] ?? []);

        return isset($context['systemInitiatedCancellation']) || isset($context['developerInitiatedCancellation']);
    }

    protected function productMatchesConfiguredProduct(string $verifiedProductId, array $productConfig, string $canonicalProductId): bool
    {
        $allowed = collect([$canonicalProductId])
            ->merge((array) ($productConfig['aliases'] ?? []))
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return in_array(trim($verifiedProductId), $allowed, true);
    }

    protected function parseGoogleTime(mixed $value): ?Carbon
    {
        $normalized = trim((string) ($value ?? ''));

        return $normalized === '' ? null : Carbon::parse($normalized);
    }

    protected function normalizeGoogleValue(mixed $value): mixed
    {
        if ($value === null || is_scalar($value) || is_array($value)) {
            return $value;
        }

        return json_decode(json_encode($value), true);
    }

    protected function throwSubscriptionVerificationException(
        GoogleServiceException $exception,
        string $packageName,
        string $expectedProductId,
        string $purchaseToken,
    ): never {
        $reason = $this->googleServiceReason($exception);
        $category = match (true) {
            $exception->getCode() === 403 || str_contains($reason, 'permission') => 'google_permission_denied',
            $exception->getCode() === 400 && str_contains($reason, 'subscriptioninvalidargument') => 'subscription_invalid',
            $exception->getCode() === 404 => 'invalid_purchase_token',
            default => 'google_api_unavailable',
        };

        $message = match ($category) {
            'google_permission_denied', 'google_api_unavailable', 'subscription_invalid', 'invalid_purchase_token'
                => 'We could not verify this Google Play purchase yet. Please try Restore Purchases again shortly.',
            default => 'We could not verify this Google Play purchase yet. Please try Restore Purchases again shortly.',
        };

        Log::warning('google_play_verification_failed', [
            'package_name' => $packageName,
            'expected_product_id' => $expectedProductId,
            'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
            'endpoint_version' => 'subscriptionsv2',
            'google_reason' => $reason,
            'google_code' => $exception->getCode(),
        ]);

        throw new GooglePlayBillingException($category, $message, $category === 'google_api_unavailable' ? 503 : 422);
    }

    protected function googleServiceReason(GoogleServiceException $exception): string
    {
        $errors = $exception->getErrors();
        $reason = is_array($errors) ? Arr::get($errors, '0.reason') : null;

        return strtolower(trim((string) ($reason ?: $exception->getMessage())));
    }

    protected function isGooglePlayUniqueConstraintViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'unique constraint failed')
            || str_contains($message, 'purchase_transactions_purchase_token_hash_unique')
            || str_contains($message, 'play_purchases_purchase_token_hash_unique')
            || str_contains($message, 'purchase_transactions.purchase_token')
            || str_contains($message, 'play_purchases.purchase_token');
    }

    protected function verifyConsumablePurchase(
        User $user,
        string $productId,
        string $purchaseToken,
        string $providedOrderId,
        string $packageName,
        array $productConfig,
    ): array {
        $pack = AiCoinPack::query()
            ->where('slug', $productConfig['coin_pack_slug'] ?? null)
            ->first();

        if (! $pack) {
            throw ValidationException::withMessages([
                'product_id' => 'Mapped AI coin pack for this Google Play product was not found.',
            ]);
        }

        $productPurchase = $this->publisherService->verifyProduct($packageName, $productId, $purchaseToken);

        $resolvedOrderId = trim((string) ($productPurchase->getOrderId() ?: ''));
        $clientOrderIdMismatch = $providedOrderId !== ''
            && $resolvedOrderId !== ''
            && $providedOrderId !== $resolvedOrderId;

        $purchaseState = (int) ($productPurchase->getPurchaseState() ?? 2);
        $purchaseStatus = match ($purchaseState) {
            0 => 'verified',
            2 => 'pending',
            default => 'invalid',
        };

        if ($purchaseStatus === 'invalid') {
            throw ValidationException::withMessages([
                'purchase_token' => 'Google Play marked this AI coin purchase as invalid or cancelled.',
            ]);
        }

        $acknowledged = (int) ($productPurchase->getAcknowledgementState() ?? 0) === 1;
        $consumed = (int) ($productPurchase->getConsumptionState() ?? 0) === 1;

        $result = DB::transaction(function () use (
            $user,
            $pack,
            $productId,
            $purchaseToken,
            $resolvedOrderId,
            $packageName,
            $purchaseStatus,
            $acknowledged,
            $consumed,
            $providedOrderId,
            $clientOrderIdMismatch,
            $productPurchase,
            $productConfig
        ) {
            $existingTransaction = PurchaseTransaction::query()
                ->where('purchase_token', $purchaseToken)
                ->lockForUpdate()
                ->first();

            $alreadyProcessed = false;
            $transaction = $existingTransaction;

            if ($transaction && $transaction->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'purchase_token' => 'This Google Play AI coin token is already linked to another account.',
                ]);
            }

            $transaction ??= new PurchaseTransaction([
                'purchase_token' => $purchaseToken,
            ]);

            $transaction->fill([
                'user_id' => $user->id,
                'pricing_plan_id' => null,
                'purchase_type' => 'consumable',
                'source' => 'google_play',
                'package_name' => $packageName,
                'product_id' => $productId,
                'order_id' => $resolvedOrderId ?: null,
                'status' => $purchaseStatus === 'verified' ? 'granted' : 'pending',
                'purchase_state' => (string) $purchaseStatus,
                'payment_state' => null,
                'acknowledgement_state' => $acknowledged,
                'consumed_state' => $consumed,
                'auto_renewing' => false,
                'purchased_at' => $this->carbonFromMillis($productPurchase->getPurchaseTimeMillis()),
                'expiry_at' => null,
                'last_verified_at' => now(),
                'raw_response' => [
                    'product_get' => json_decode(json_encode($productPurchase), true),
                ],
                'meta' => array_filter([
                    'client_order_id' => $providedOrderId !== '' ? $providedOrderId : null,
                    'client_order_id_mismatch' => $clientOrderIdMismatch ?: null,
                ], fn ($value) => $value !== null && $value !== ''),
            ]);
            $transaction->save();

            $coinTransaction = AiCoinTransaction::query()
                ->where('purchase_transaction_id', $transaction->id)
                ->lockForUpdate()
                ->first();

            $alreadyProcessed = (bool) $coinTransaction;
            $coinsAdded = 0;

            if (! $coinTransaction && $purchaseStatus === 'verified') {
                $walletTransaction = $this->coinWalletService->creditGooglePlayPurchase($user, $pack, $transaction);
                $coinsAdded = (int) $pack->totalCoins();

                $coinTransaction = AiCoinTransaction::query()->create([
                    'user_id' => $user->id,
                    'ai_coin_pack_id' => $pack->id,
                    'purchase_transaction_id' => $transaction->id,
                    'wallet_transaction_id' => $walletTransaction->id,
                    'order_id' => $resolvedOrderId ?: null,
                    'purchase_token' => $purchaseToken,
                    'product_id' => $productId,
                    'coins' => $pack->totalCoins(),
                    'status' => 'granted',
                    'acknowledged_at' => $acknowledged ? now() : null,
                    'granted_at' => now(),
                    'meta' => [
                        'source' => 'google_play',
                    ],
                ]);
            } elseif ($coinTransaction) {
                $coinTransaction->forceFill([
                    'status' => $purchaseStatus === 'verified' ? 'granted' : $coinTransaction->status,
                    'acknowledged_at' => $acknowledged ? ($coinTransaction->acknowledged_at ?: now()) : $coinTransaction->acknowledged_at,
                ])->save();
            }

            $this->syncPlayPurchaseLedger(
                $user,
                $transaction,
                amount: (int) ($productConfig['price'] ?? $pack->price ?? 0),
                coinsAdded: $coinsAdded > 0 ? $coinsAdded : (int) ($coinTransaction?->coins ?? 0),
                googleResponse: [
                    'product_get' => json_decode(json_encode($productPurchase), true),
                ],
                acknowledgedAt: $acknowledged ? now() : null,
                consumedAt: $consumed ? now() : null,
            );

            return [
                'transaction' => $transaction->fresh(),
                'coin_transaction' => $coinTransaction?->fresh(),
                'already_processed' => $alreadyProcessed,
                'coins_added' => $coinsAdded,
            ];
        });

        Log::info('google_play.verify.consumable', [
            'user_id' => $user->id,
            'product_id' => $productId,
            'token_hash_prefix' => $this->tokenHashPrefix($purchaseToken),
            'status' => $result['transaction']->status,
            'acknowledged' => (bool) $result['transaction']->acknowledgement_state,
            'consumed' => (bool) $result['transaction']->consumed_state,
            'should_consume' => $purchaseStatus === 'verified' && ! $consumed,
            'already_processed' => $result['already_processed'],
            'coins_added' => $result['coins_added'],
        ]);

        return [
            'success' => true,
            'status' => $result['transaction']->status,
            'type' => 'consumable',
            'purchase_type' => 'consumable',
            'product_id' => $result['transaction']->product_id,
            'order_id' => $result['transaction']->order_id,
            'purchase_token' => $result['transaction']->purchase_token,
            'coins_added' => (int) $result['coins_added'],
            'should_consume' => $purchaseStatus === 'verified' && ! $consumed,
            'acknowledged' => (bool) $result['transaction']->acknowledgement_state,
            'consumed' => (bool) $result['transaction']->consumed_state,
            'already_processed' => (bool) $result['already_processed'],
        ];
    }

    protected function syncSubscriptionEntitlement(
        User $user,
        PricingPlan $plan,
        PurchaseTransaction $transaction,
        string $status,
        ?Carbon $expiryAt,
        bool $shouldGrant,
    ): void {
        $subscription = Subscription::query()
            ->where('user_id', $user->id)
            ->where('meta->google_play_purchase_transaction_id', $transaction->id)
            ->latest('id')
            ->first();

        if ($shouldGrant) {
            $startsAt = $subscription?->starts_at
                ?: ($user->premium_ends_at && $user->premium_ends_at->isFuture()
                    ? now()
                    : now());

            if (! $subscription) {
                $subscription = new Subscription([
                    'user_id' => $user->id,
                    'pricing_plan_id' => $plan->id,
                ]);
            }

            $subscription->fill([
                'status' => $status,
                'plan_type' => PlanType::PREMIUM,
                'billing_cycle' => $plan->billing_cycle,
                'exam_ids' => $this->resolveExamIds($user, $plan),
                'starts_at' => $subscription->starts_at ?: $startsAt,
                'ends_at' => $expiryAt,
                'amount_paid' => (int) round((float) ($plan->discount_price ?? $plan->price ?? 0)),
                'meta' => array_merge((array) ($subscription->meta ?? []), [
                    'source' => 'google_play',
                    'google_play_product_id' => $transaction->product_id,
                    'google_play_order_id' => $transaction->order_id,
                    'google_play_purchase_token' => $transaction->purchase_token,
                    'google_play_purchase_transaction_id' => $transaction->id,
                ]),
            ]);
            $subscription->save();

            $resolvedPremiumEndsAt = $user->premium_ends_at && $user->premium_ends_at->isFuture()
                ? $user->premium_ends_at->copy()
                : null;

            if ($expiryAt && (! $resolvedPremiumEndsAt || $expiryAt->greaterThan($resolvedPremiumEndsAt))) {
                $resolvedPremiumEndsAt = $expiryAt->copy();
            }

            $user->forceFill([
                'plan_type' => PlanType::PREMIUM,
                'premium_ends_at' => $resolvedPremiumEndsAt,
                'selected_exam_id' => $user->selected_exam_id ?: app(\App\Services\ExamCatalogBridgeService::class)->prepareStoredSelectedExamId($subscription->exam_ids[0] ?? null, 'users'),
            ])->save();

            $this->referralRewardService->markPremiumConversion($user->id, null, $plan->id);
            $this->partnerCommissionService->handleGooglePlayPremiumPurchase(
                $user,
                $transaction,
                (float) ($plan->discount_price ?? $plan->price ?? 0),
                $subscription->starts_at
            );

            return;
        }

        if ($subscription) {
            $subscription->forceFill([
                'status' => $status === 'expired' ? 'expired' : $status,
                'ends_at' => $expiryAt,
                'meta' => array_merge((array) ($subscription->meta ?? []), [
                    'source' => 'google_play',
                    'google_play_subscription_status' => $status,
                    'google_play_purchase_transaction_id' => $transaction->id,
                ]),
            ])->save();
        }

        $this->planService->syncUserPlan($user->fresh());
    }

    protected function grantSubscriptionBonusCoins(
        User $user,
        PurchaseTransaction $transaction,
        array $productConfig,
        string $status,
        string $resolvedOrderId,
        ?Carbon $expiryAt,
    ): void {
        $bonusCoins = max(0, (int) ($productConfig['bonus_coins'] ?? 0));
        if ($bonusCoins <= 0) {
            return;
        }

        if (! in_array($status, self::ENTITLEMENT_ACTIVE_STATUSES, true)) {
            return;
        }

        $cycleKey = $this->subscriptionBonusCycleKey($transaction, $resolvedOrderId, $expiryAt);
        if ($cycleKey === '') {
            return;
        }

        $meta = (array) ($transaction->meta ?? []);
        $creditedCycleKeys = collect($meta['bonus_coin_cycle_keys'] ?? [])
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->values()
            ->all();

        if (in_array($cycleKey, $creditedCycleKeys, true)) {
            return;
        }

        WalletTransaction::query()->create([
            'user_id' => $user->id,
            'type' => 'subscription_bonus',
            'coins' => $bonusCoins,
            'direction' => 'credit',
            'reference_type' => PurchaseTransaction::class,
            'reference_id' => $transaction->id,
            'description' => sprintf(
                'Google Play subscription benefit credited with %d AI coins for %s.',
                $bonusCoins,
                $transaction->product_id
            ),
        ]);

        $creditedCycleKeys[] = $cycleKey;
        $meta['bonus_coin_cycle_keys'] = array_values(array_unique($creditedCycleKeys));
        $meta['bonus_coins'] = $bonusCoins;
        $transaction->forceFill(['meta' => $meta])->save();

        $this->coinWalletService->syncBalanceSnapshot($user);
    }

    protected function grantInitialActivationCoins(User $user, PurchaseTransaction $transaction, string $status): void
    {
        if (! in_array($status, self::ENTITLEMENT_ACTIVE_STATUSES, true)) {
            return;
        }

        if ($this->coinWalletService->hasSubscriptionBonus($user)) {
            return;
        }

        $coins = (int) $this->platformSettingsService->get(
            'vini.premium_monthly_credits',
            config('vini.credits.premium_monthly', 50)
        );

        if ($coins <= 0) {
            return;
        }

        $this->coinWalletService->creditSubscriptionBonusForReference(
            $user,
            $coins,
            sprintf(
                'Initial monthly AI coins credited for Google Play premium activation (%s).',
                $transaction->product_id
            ),
            PurchaseTransaction::class,
            $transaction->id
        );
    }

    protected function productConfig(string $productId): ?array
    {
        $products = $this->resolvedConfiguredProducts();

        if (isset($products[$productId])) {
            return $products[$productId];
        }

        foreach ($products as $configuredProductId => $config) {
            $aliases = collect((array) ($config['aliases'] ?? []))
                ->map(fn ($value) => trim((string) $value))
                ->filter();

            if ($aliases->contains($productId)) {
                $config['canonical_product_id'] = $configuredProductId;

                return $config;
            }
        }

        return null;
    }

    protected function resolvedConfiguredProducts(): array
    {
        return collect((array) config('google_play.products', []))
            ->map(fn (array $config, string $productId) => $this->hydrateResolvedProductConfig($productId, $config))
            ->all();
    }

    protected function hydrateResolvedProductConfig(string $productId, array $config): array
    {
        $resolvedConfig = $config;
        $resolvedConfig['canonical_product_id'] = $productId;

        $resolvedPrice = $this->resolveConfiguredProductPrice($resolvedConfig);
        if ($resolvedPrice !== null) {
            $resolvedConfig['price'] = $resolvedPrice;
        }

        return $resolvedConfig;
    }

    protected function resolveConfiguredProductPrice(array $config): ?int
    {
        $type = strtolower(trim((string) ($config['type'] ?? '')));

        if ($type === 'subscription') {
            $planSlug = trim((string) ($config['pricing_plan_slug'] ?? ''));

            if ($planSlug === '') {
                return null;
            }

            $plan = PricingPlan::query()
                ->where('slug', $planSlug)
                ->where('is_active', true)
                ->first(['discount_price', 'price']);

            if (! $plan) {
                return null;
            }

            return (int) round((float) ($plan->discount_price ?? $plan->price ?? 0));
        }

        if ($type === 'consumable') {
            $coinPackSlug = trim((string) ($config['coin_pack_slug'] ?? ''));

            if ($coinPackSlug === '') {
                return null;
            }

            $coinPack = AiCoinPack::query()
                ->where('slug', $coinPackSlug)
                ->where('is_active', true)
                ->first(['price']);

            if (! $coinPack) {
                return null;
            }

            return (int) round((float) ($coinPack->price ?? 0));
        }

        return null;
    }

    protected function normalizeRequestedPurchaseType(string $purchaseType): ?string
    {
        $normalized = strtolower(trim($purchaseType));

        return match ($normalized) {
            '', null => null,
            'subscription', 'subs' => 'subscription',
            'consumable', 'inapp', 'in-app' => 'consumable',
            default => $normalized,
        };
    }

    protected function syncPlayPurchaseLedger(
        User $user,
        PurchaseTransaction $transaction,
        int $amount,
        ?int $coinsAdded,
        ?array $googleResponse,
        ?Carbon $acknowledgedAt,
        ?Carbon $consumedAt,
    ): void {
        $ledger = PlayPurchase::query()
            ->where('purchase_token', $transaction->purchase_token)
            ->lockForUpdate()
            ->first();

        $ledger ??= new PlayPurchase([
            'purchase_token' => $transaction->purchase_token,
            'purchase_token_hash' => $this->tokenHash($transaction->purchase_token),
        ]);

        $ledger->fill([
            'user_id' => $user->id,
            'product_id' => $transaction->product_id,
            'purchase_token_hash' => $this->tokenHash($transaction->purchase_token),
            'purchase_type' => $transaction->purchase_type,
            'amount' => $amount > 0 ? $amount : null,
            'coins_added' => $coinsAdded > 0 ? $coinsAdded : $ledger->coins_added,
            'status' => $transaction->status,
            'google_response' => $googleResponse ?: $ledger->google_response,
            'acknowledged_at' => $acknowledgedAt ?: $ledger->acknowledged_at,
            'consumed_at' => $consumedAt ?: $ledger->consumed_at,
        ]);
        $ledger->save();
    }

    protected function tokenHash(string $purchaseToken): string
    {
        $normalized = trim($purchaseToken);

        return $normalized === '' ? '' : hash('sha256', $normalized);
    }

    protected function tokenHashPrefix(string $purchaseToken): string
    {
        $hash = $this->tokenHash($purchaseToken);

        return $hash === '' ? '' : substr($hash, 0, 12);
    }

    protected function carbonFromMillis(null|int|string $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::createFromTimestampMs((int) $value);
    }

    protected function shouldRefreshTransaction(PurchaseTransaction $transaction): bool
    {
        if (! $transaction->last_verified_at) {
            return true;
        }

        $refreshAfter = match (true) {
            in_array($transaction->status, ['pending', 'pending_purchase_canceled', 'in_grace_period', 'paused', 'on_hold', 'cancelled_pending_expiry'], true) => now()->subMinutes(5),
            $transaction->expiry_at?->isPast() => now()->subHours(12),
            default => now()->subMinutes(15),
        };

        return $transaction->last_verified_at->lt($refreshAfter);
    }

    protected function orderIdsMatch(string $providedOrderId, string $resolvedOrderId): bool
    {
        if ($providedOrderId === $resolvedOrderId) {
            return true;
        }

        $normalizedProvided = $this->normalizeSubscriptionOrderId($providedOrderId);
        $normalizedResolved = $this->normalizeSubscriptionOrderId($resolvedOrderId);

        return $normalizedProvided !== ''
            && $normalizedProvided === $normalizedResolved;
    }

    protected function normalizeSubscriptionOrderId(string $orderId): string
    {
        $normalized = trim($orderId);
        if ($normalized === '') {
            return '';
        }

        return Str::before($normalized, '..') ?: $normalized;
    }

    protected function resolveExamIds(User $user, PricingPlan $plan): array
    {
        if ($plan->is_combo && is_array($plan->covered_exam_ids) && ! empty($plan->covered_exam_ids)) {
            return array_values(array_map('intval', $plan->covered_exam_ids));
        }

        if ($plan->exam_id) {
            return [(int) $plan->exam_id];
        }

        return $user->selected_exam_id ? [(int) $user->selected_exam_id] : [];
    }

    protected function subscriptionBonusCycleKey(
        PurchaseTransaction $transaction,
        string $resolvedOrderId,
        ?Carbon $expiryAt,
    ): string {
        if ($resolvedOrderId !== '') {
            return 'order:'.$resolvedOrderId;
        }

        $fallback = [
            $transaction->product_id ?: 'subscription',
            $transaction->purchase_token ?: 'token',
            $expiryAt?->getTimestamp() ?: 'no-expiry',
        ];

        return implode('|', $fallback);
    }
}
