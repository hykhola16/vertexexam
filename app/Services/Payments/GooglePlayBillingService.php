<?php

namespace App\Services\Payments;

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
use App\Support\PlanType;
use Carbon\Carbon;
use Google\Service\AndroidPublisher\ProductPurchase;
use Google\Service\AndroidPublisher\SubscriptionPurchase;
use Google\Service\AndroidPublisher\SubscriptionPurchaseLineItem;
use Google\Service\AndroidPublisher\SubscriptionPurchaseV2;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GooglePlayBillingService
{
    public function __construct(
        protected GooglePlayPublisherService $publisherService,
        protected CoinWalletService $coinWalletService,
        protected ReferralRewardService $referralRewardService,
        protected PlanService $planService,
        protected PartnerClawbackService $partnerClawbackService,
        protected PartnerCommissionService $partnerCommissionService,
    ) {
    }

    public function catalog(): array
    {
        return [
            'package_name' => $this->publisherService->packageName(),
            'products' => config('google_play.products', []),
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
            'product_id' => $productId,
            'purchase_type' => $productConfig['type'],
            'package_name' => $packageName,
            'purchase_token' => $this->maskPurchaseToken($purchaseToken),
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
            'purchase_token' => $this->maskPurchaseToken($purchaseToken),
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

    protected function verifySubscriptionPurchase(
        User $user,
        string $productId,
        string $purchaseToken,
        string $providedOrderId,
        string $packageName,
        array $productConfig,
    ): array {
        $plan = PricingPlan::query()
            ->where('slug', $productConfig['pricing_plan_slug'] ?? null)
            ->first();

        if (! $plan) {
            throw ValidationException::withMessages([
                'product_id' => 'Mapped pricing plan for this Google Play subscription was not found.',
            ]);
        }

        ['legacy' => $legacyPurchase, 'v2' => $v2Purchase] = $this->publisherService->verifySubscription($packageName, $productId, $purchaseToken);

        $resolvedOrderId = $this->resolveSubscriptionOrderId($legacyPurchase, $v2Purchase);
        $clientOrderIdMismatch = $providedOrderId !== ''
            && $resolvedOrderId !== ''
            && ! $this->orderIdsMatch($providedOrderId, $resolvedOrderId);

        $expiryAt = $this->resolveSubscriptionExpiry($legacyPurchase, $v2Purchase);
        $acknowledged = $this->subscriptionAcknowledged($legacyPurchase, $v2Purchase);
        $status = $this->deriveSubscriptionStatus($legacyPurchase, $v2Purchase, $expiryAt);
        $shouldGrant = $expiryAt && $expiryAt->isFuture() && ! in_array($status, ['pending', 'expired', 'suspended'], true);
        $purchasedAt = $this->resolveSubscriptionPurchasedAt($legacyPurchase, $v2Purchase);
        $legacyCancelReason = $legacyPurchase->getCancelReason();
        $refundSignal = $this->isGooglePlayRefundSignal($legacyPurchase, $status);

        $transaction = DB::transaction(function () use (
            $user,
            $plan,
            $productId,
            $purchaseToken,
            $resolvedOrderId,
            $packageName,
            $status,
            $expiryAt,
            $acknowledged,
            $shouldGrant,
            $purchasedAt,
            $providedOrderId,
            $clientOrderIdMismatch,
            $productConfig,
            $legacyPurchase,
            $v2Purchase
        ) {
            $existingTransaction = PurchaseTransaction::query()
                ->where('purchase_token', $purchaseToken)
                ->lockForUpdate()
                ->first();

            $alreadyProcessed = $existingTransaction
                && $existingTransaction->user_id === $user->id
                && in_array($existingTransaction->status, ['active', 'in_grace_period', 'cancelled_pending_expiry'], true);

            $transaction = $existingTransaction;

            if ($transaction && $transaction->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'purchase_token' => 'This Google Play subscription token is already linked to another account.',
                ]);
            }

            $transaction ??= new PurchaseTransaction([
                'purchase_token' => $purchaseToken,
            ]);

            $transaction->fill([
                'user_id' => $user->id,
                'pricing_plan_id' => $plan->id,
                'purchase_type' => 'subscription',
                'source' => 'google_play',
                'package_name' => $packageName,
                'product_id' => $productId,
                'order_id' => $resolvedOrderId ?: null,
                'status' => $status,
                'purchase_state' => $status,
                'payment_state' => (string) ($legacyPurchase->getPaymentState() ?? ''),
                'acknowledgement_state' => $acknowledged,
                'consumed_state' => false,
                'auto_renewing' => (bool) ($legacyPurchase->getAutoRenewing() ?? false),
                'purchased_at' => $purchasedAt,
                'expiry_at' => $expiryAt,
                'last_verified_at' => now(),
                'raw_response' => [
                    'subscription_get' => json_decode(json_encode($legacyPurchase), true),
                    'subscription_v2' => json_decode(json_encode($v2Purchase), true),
                ],
                'meta' => array_filter([
                    'latest_order_id' => $resolvedOrderId ?: null,
                    'subscription_state' => $v2Purchase->getSubscriptionState() ?: null,
                    'legacy_cancel_reason' => $legacyCancelReason,
                    'refund_signal' => $refundSignal,
                    'client_order_id' => $providedOrderId !== '' ? $providedOrderId : null,
                    'client_order_id_mismatch' => $clientOrderIdMismatch ?: null,
                ], fn ($value) => $value !== null && $value !== ''),
            ]);
            $transaction->save();

            $this->syncSubscriptionEntitlement($user, $plan, $transaction, $status, $expiryAt, $shouldGrant);
            $this->grantSubscriptionBonusCoins($user, $transaction, $productConfig, $status, $resolvedOrderId, $expiryAt);
            $this->syncPlayPurchaseLedger(
                $user,
                $transaction,
                amount: (int) ($productConfig['price'] ?? $plan->discount_price ?? $plan->price ?? 0),
                coinsAdded: null,
                googleResponse: [
                    'subscription_get' => json_decode(json_encode($legacyPurchase), true),
                    'subscription_v2' => json_decode(json_encode($v2Purchase), true),
                ],
                acknowledgedAt: $acknowledged ? now() : null,
                consumedAt: null,
            );

            if (! $shouldGrant && $refundSignal) {
                $this->partnerClawbackService->reverseGooglePlaySubscription(
                    $transaction,
                    'google_play_refund_signal',
                    [
                        'subscription_state' => $v2Purchase->getSubscriptionState(),
                        'legacy_cancel_reason' => $legacyCancelReason,
                        'status' => $status,
                    ]
                );
            }

            return [
                'transaction' => $transaction->fresh(),
                'already_processed' => (bool) $alreadyProcessed,
            ];
        });

        Log::info('google_play.verify.subscription', [
            'user_id' => $user->id,
            'product_id' => $productId,
            'purchase_token' => $this->maskPurchaseToken($purchaseToken),
            'status' => $transaction['transaction']->status,
            'premium_active' => $shouldGrant,
            'acknowledged' => $acknowledged,
            'already_processed' => $transaction['already_processed'],
        ]);

        return [
            'success' => true,
            'status' => $transaction['transaction']->status,
            'type' => 'subscription',
            'purchase_type' => 'subscription',
            'product_id' => $transaction['transaction']->product_id,
            'order_id' => $transaction['transaction']->order_id,
            'purchase_token' => $transaction['transaction']->purchase_token,
            'premium_active' => $shouldGrant,
            'premium_ends_at' => optional($expiryAt)->toIso8601String(),
            'should_consume' => false,
            'acknowledged' => $acknowledged,
            'already_processed' => (bool) $transaction['already_processed'],
        ];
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
            'purchase_token' => $this->maskPurchaseToken($purchaseToken),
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

        if (! in_array($status, ['active', 'in_grace_period', 'cancelled_pending_expiry'], true)) {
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

    protected function productConfig(string $productId): ?array
    {
        $products = (array) config('google_play.products', []);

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
        ]);

        $ledger->fill([
            'user_id' => $user->id,
            'product_id' => $transaction->product_id,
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

    protected function maskPurchaseToken(string $purchaseToken): string
    {
        $normalized = trim($purchaseToken);
        if ($normalized === '') {
            return '';
        }

        if (strlen($normalized) <= 10) {
            return $normalized;
        }

        return substr($normalized, 0, 4).'...'.substr($normalized, -4);
    }

    protected function subscriptionAcknowledged(SubscriptionPurchase $legacyPurchase, SubscriptionPurchaseV2 $v2Purchase): bool
    {
        $legacy = (int) ($legacyPurchase->getAcknowledgementState() ?? 0) === 1;
        $v2 = strtoupper((string) ($v2Purchase->getAcknowledgementState() ?? ''));

        return $legacy || str_contains($v2, 'ACKNOWLEDGED');
    }

    protected function deriveSubscriptionStatus(
        SubscriptionPurchase $legacyPurchase,
        SubscriptionPurchaseV2 $v2Purchase,
        ?Carbon $expiryAt,
    ): string {
        $v2State = strtoupper((string) ($v2Purchase->getSubscriptionState() ?? ''));

        if ($v2State !== '') {
            return match (true) {
                str_contains($v2State, 'GRACE') => 'in_grace_period',
                str_contains($v2State, 'ON_HOLD'), str_contains($v2State, 'PAUSED') => 'suspended',
                str_contains($v2State, 'CANCELED') => $expiryAt && $expiryAt->isFuture() ? 'cancelled_pending_expiry' : 'cancelled',
                str_contains($v2State, 'EXPIRED') => 'expired',
                str_contains($v2State, 'PENDING') => 'pending',
                default => 'active',
            };
        }

        $paymentState = $legacyPurchase->getPaymentState();
        if ($expiryAt && $expiryAt->isPast()) {
            return 'expired';
        }

        return match ((int) ($paymentState ?? 1)) {
            0 => 'pending',
            default => 'active',
        };
    }

    protected function resolveSubscriptionExpiry(
        SubscriptionPurchase $legacyPurchase,
        SubscriptionPurchaseV2 $v2Purchase,
    ): ?Carbon {
        $lineItems = $v2Purchase->getLineItems();
        if (is_array($lineItems) && $lineItems !== []) {
            /** @var SubscriptionPurchaseLineItem $lineItem */
            $lineItem = $lineItems[0];
            $expiryTime = $lineItem->getExpiryTime();
            if ($expiryTime) {
                return Carbon::parse($expiryTime);
            }
        }

        return $this->carbonFromMillis($legacyPurchase->getExpiryTimeMillis());
    }

    protected function resolveSubscriptionOrderId(
        SubscriptionPurchase $legacyPurchase,
        SubscriptionPurchaseV2 $v2Purchase,
    ): string {
        $legacyOrderId = trim((string) ($legacyPurchase->getOrderId() ?: ''));
        if ($legacyOrderId !== '') {
            return $legacyOrderId;
        }

        $v2OrderId = trim((string) ($v2Purchase->getLatestOrderId() ?: ''));
        if ($v2OrderId !== '') {
            return $v2OrderId;
        }

        $lineItems = $v2Purchase->getLineItems();
        if (! is_array($lineItems) || $lineItems === []) {
            return '';
        }

        /** @var SubscriptionPurchaseLineItem $lineItem */
        $lineItem = $lineItems[0];

        return trim((string) ($lineItem->getLatestSuccessfulOrderId() ?: ''));
    }

    protected function resolveSubscriptionPurchasedAt(
        SubscriptionPurchase $legacyPurchase,
        SubscriptionPurchaseV2 $v2Purchase,
    ): ?Carbon
    {
        $legacyStart = $this->carbonFromMillis($legacyPurchase->getStartTimeMillis());
        if ($legacyStart) {
            return $legacyStart;
        }

        $v2Start = trim((string) ($v2Purchase->getStartTime() ?: ''));

        return $v2Start !== '' ? Carbon::parse($v2Start) : null;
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
            in_array($transaction->status, ['pending', 'in_grace_period', 'suspended', 'cancelled_pending_expiry'], true) => now()->subMinutes(5),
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

    protected function isGooglePlayRefundSignal(SubscriptionPurchase $legacyPurchase, string $status): bool
    {
        $cancelReason = $legacyPurchase->getCancelReason();

        if (! in_array($status, ['cancelled', 'expired', 'suspended'], true)) {
            return false;
        }

        return in_array((int) $cancelReason, [1, 3], true);
    }
}
