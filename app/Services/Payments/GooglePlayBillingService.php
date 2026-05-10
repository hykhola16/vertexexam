<?php

namespace App\Services\Payments;

use App\Models\AiCoinPack;
use App\Models\AiCoinTransaction;
use App\Models\PricingPlan;
use App\Models\PurchaseTransaction;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\PlanService;
use App\Services\ReferralRewardService;
use App\Support\PlanType;
use Carbon\Carbon;
use Google\Service\AndroidPublisher\ProductPurchase;
use Google\Service\AndroidPublisher\SubscriptionPurchase;
use Google\Service\AndroidPublisher\SubscriptionPurchaseLineItem;
use Google\Service\AndroidPublisher\SubscriptionPurchaseV2;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GooglePlayBillingService
{
    public function __construct(
        protected GooglePlayPublisherService $publisherService,
        protected CoinWalletService $coinWalletService,
        protected ReferralRewardService $referralRewardService,
        protected PlanService $planService,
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
        $packageName = trim((string) ($payload['package_name'] ?? $this->publisherService->packageName()));
        $orderId = trim((string) ($payload['order_id'] ?? ''));
        $productConfig = $this->productConfig($productId);

        if (! $productConfig) {
            throw ValidationException::withMessages([
                'product_id' => 'This Google Play product is not configured on the server.',
            ]);
        }

        if ($packageName !== $this->publisherService->packageName()) {
            throw ValidationException::withMessages([
                'package_name' => 'Package name mismatch for Google Play verification.',
            ]);
        }

        if ($purchaseToken === '') {
            throw ValidationException::withMessages([
                'purchase_token' => 'Purchase token is required.',
            ]);
        }

        return $productConfig['type'] === 'subscription'
            ? $this->verifySubscriptionPurchase($user, $productId, $purchaseToken, $orderId, $packageName, $productConfig)
            : $this->verifyConsumablePurchase($user, $productId, $purchaseToken, $orderId, $packageName, $productConfig);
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
        if ($providedOrderId !== '' && $resolvedOrderId !== '' && ! $this->orderIdsMatch($providedOrderId, $resolvedOrderId)) {
            throw ValidationException::withMessages([
                'order_id' => 'Order id mismatch for the supplied Google Play subscription purchase.',
            ]);
        }

        $expiryAt = $this->resolveSubscriptionExpiry($legacyPurchase, $v2Purchase);
        $acknowledged = $this->subscriptionAcknowledged($legacyPurchase, $v2Purchase);
        $status = $this->deriveSubscriptionStatus($legacyPurchase, $v2Purchase, $expiryAt);
        $shouldGrant = $expiryAt && $expiryAt->isFuture() && ! in_array($status, ['pending', 'expired', 'suspended'], true);
        $purchasedAt = $this->resolveSubscriptionPurchasedAt($legacyPurchase, $v2Purchase);

        if ($shouldGrant && ! $acknowledged) {
            $this->publisherService->acknowledgeSubscription($packageName, $productId, $purchaseToken);
            $acknowledged = true;
        }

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
            $productConfig,
            $legacyPurchase,
            $v2Purchase
        ) {
            $transaction = PurchaseTransaction::query()
                ->where('purchase_token', $purchaseToken)
                ->lockForUpdate()
                ->first();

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
                    'client_order_id' => $providedOrderId !== '' ? $providedOrderId : null,
                ], fn ($value) => $value !== null && $value !== ''),
            ]);
            $transaction->save();

            $this->syncSubscriptionEntitlement($user, $plan, $transaction, $status, $expiryAt, $shouldGrant);
            $this->grantSubscriptionBonusCoins($user, $transaction, $productConfig, $status, $resolvedOrderId, $expiryAt);

            return $transaction->fresh();
        });

        return [
            'status' => $transaction->status,
            'purchase_type' => 'subscription',
            'product_id' => $transaction->product_id,
            'order_id' => $transaction->order_id,
            'purchase_token' => $transaction->purchase_token,
            'premium_active' => $shouldGrant,
            'premium_ends_at' => optional($expiryAt)->toIso8601String(),
            'acknowledged' => $acknowledged,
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
        if ($providedOrderId !== '' && $resolvedOrderId !== '' && $providedOrderId !== $resolvedOrderId) {
            throw ValidationException::withMessages([
                'order_id' => 'Order id mismatch for the supplied Google Play coin purchase.',
            ]);
        }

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

        if ($purchaseStatus === 'verified' && ! $acknowledged) {
            $this->publisherService->acknowledgeProduct($packageName, $productId, $purchaseToken);
            $acknowledged = true;
        }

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
            $productPurchase
        ) {
            $transaction = PurchaseTransaction::query()
                ->where('purchase_token', $purchaseToken)
                ->lockForUpdate()
                ->first();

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
            ]);
            $transaction->save();

            $coinTransaction = AiCoinTransaction::query()
                ->where('purchase_transaction_id', $transaction->id)
                ->lockForUpdate()
                ->first();

            if (! $coinTransaction && $purchaseStatus === 'verified') {
                $walletTransaction = $this->coinWalletService->creditGooglePlayPurchase($user, $pack, $transaction);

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

            return [
                'transaction' => $transaction->fresh(),
                'coin_transaction' => $coinTransaction?->fresh(),
            ];
        });

        if ($purchaseStatus === 'verified' && ! $result['transaction']->consumed_state) {
            try {
                $this->publisherService->consumeProduct($packageName, $productId, $purchaseToken);
                $result['transaction']->forceFill(['consumed_state' => true])->save();

                if ($result['coin_transaction']) {
                    $result['coin_transaction']->forceFill([
                        'consumed_at' => $result['coin_transaction']->consumed_at ?: now(),
                    ])->save();
                }
            } catch (\Throwable) {
            }
        }

        return [
            'status' => $result['transaction']->status,
            'purchase_type' => 'consumable',
            'product_id' => $result['transaction']->product_id,
            'order_id' => $result['transaction']->order_id,
            'purchase_token' => $result['transaction']->purchase_token,
            'coins_added' => (int) ($result['coin_transaction']->coins ?? 0),
            'acknowledged' => (bool) $result['transaction']->acknowledgement_state,
            'consumed' => (bool) $result['transaction']->consumed_state,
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

            $this->referralRewardService->markPremiumConversion($user->id);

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

        return $products[$productId] ?? null;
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
}
