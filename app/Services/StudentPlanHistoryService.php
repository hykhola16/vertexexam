<?php

namespace App\Services;

use App\Models\PaymentOrder;
use App\Models\PaymentTransaction;
use App\Models\PurchaseTransaction;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class StudentPlanHistoryService
{
    public function forUser(
        User $user,
        int $months = 12,
        int $page = 1,
        int $perPage = 50,
    ): array {
        $periodMonths = max(1, min($months, 24));
        $currentPage = max(1, $page);
        $pageSize = max(1, min($perPage, 100));
        $from = now()->subMonths($periodMonths)->startOfDay();
        $to = now()->endOfDay();
        $candidateLimit = max(200, $pageSize * 4);

        $subscriptions = Subscription::query()
            ->with('pricingPlan')
            ->where('user_id', $user->id)
            ->orderByDesc('ends_at')
            ->orderByDesc('id')
            ->limit($candidateLimit)
            ->get();

        $subscriptionsByPaymentOrder = $subscriptions
            ->filter(fn (Subscription $subscription) => filled(data_get($subscription->meta, 'payment_order_id')))
            ->groupBy(fn (Subscription $subscription) => (string) data_get($subscription->meta, 'payment_order_id'));

        $subscriptionsByPurchaseTransaction = $subscriptions
            ->filter(fn (Subscription $subscription) => filled(data_get($subscription->meta, 'google_play_purchase_transaction_id')))
            ->groupBy(fn (Subscription $subscription) => (string) data_get($subscription->meta, 'google_play_purchase_transaction_id'));

        $websiteItems = PaymentTransaction::query()
            ->with(['pricingPlan', 'paymentOrder'])
            ->where('user_id', $user->id)
            ->where(function ($query): void {
                $query->where('type', 'subscription')
                    ->orWhereNotNull('pricing_plan_id');
            })
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->limit($candidateLimit)
            ->get()
            ->map(function (PaymentTransaction $transaction) use ($subscriptionsByPaymentOrder, $from, $to) {
                $subscription = $this->pickLatestSubscription(
                    $subscriptionsByPaymentOrder->get((string) $transaction->payment_order_id, collect())
                );

                if (! $this->shouldDisplayWebsiteTransaction($transaction, $subscription)) {
                    return null;
                }

                $item = $this->mapWebsiteTransaction($transaction, $subscription);

                return $this->shouldIncludeItem($item, $from, $to) ? $item : null;
            })
            ->filter();

        $androidItems = PurchaseTransaction::query()
            ->with('pricingPlan')
            ->where('user_id', $user->id)
            ->where('purchase_type', 'subscription')
            ->orderByDesc('purchased_at')
            ->orderByDesc('id')
            ->limit($candidateLimit)
            ->get()
            ->map(function (PurchaseTransaction $transaction) use ($subscriptionsByPurchaseTransaction, $from, $to) {
                $subscription = $this->pickLatestSubscription(
                    $subscriptionsByPurchaseTransaction->get((string) $transaction->id, collect())
                );

                $item = $this->mapAndroidTransaction($transaction, $subscription);

                return $this->shouldIncludeItem($item, $from, $to) ? $item : null;
            })
            ->filter();

        $items = $websiteItems
            ->concat($androidItems)
            ->sortByDesc(fn (array $item) => (int) ($item['_sort_ts'] ?? 0))
            ->unique(fn (array $item) => (string) ($item['_dedupe_key'] ?? $item['id']))
            ->values();

        $total = $items->count();
        $pagedItems = $items
            ->forPage($currentPage, $pageSize)
            ->values()
            ->map(fn (array $item) => $this->stripInternalFields($item))
            ->all();

        return [
            'data' => $pagedItems,
            'meta' => [
                'period_months' => $periodMonths,
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
                'current_page' => $currentPage,
                'per_page' => $pageSize,
                'returned' => count($pagedItems),
                'total' => $total,
            ],
        ];
    }

    protected function mapWebsiteTransaction(PaymentTransaction $transaction, ?Subscription $subscription): array
    {
        $paymentOrder = $transaction->paymentOrder;
        $purchasedAt = $transaction->paid_at ?: $paymentOrder?->paid_at ?: $transaction->created_at;
        $periodStart = $subscription?->starts_at;
        $periodEnd = $subscription?->ends_at;
        $amount = $this->normalizeAmount(
            $paymentOrder?->paid_amount
                ?: $transaction->amount
                ?: $paymentOrder?->amount
                ?: $subscription?->amount_paid
                ?: $transaction->pricingPlan?->discount_price
                ?: $transaction->pricingPlan?->price
                ?: 0
        );
        $currency = $this->normalizeCurrency($transaction->currency ?: ($paymentOrder?->currency ?: 'INR'));
        $status = $this->resolveWebsiteStatus($transaction, $subscription, $periodStart, $periodEnd);
        $channel = $this->resolveWebsiteChannel($transaction, $paymentOrder);
        $provider = $this->normalizeProvider($transaction->gateway ?: ($paymentOrder?->gateway ?: 'cashfree'));
        $rawOrderReference = (string) (
            $paymentOrder?->payment_reference
            ?: $paymentOrder?->cf_order_id
            ?: $paymentOrder?->order_id
            ?: $transaction->payment_id
            ?: ''
        );

        return [
            'id' => 'web-'.$transaction->id,
            'plan_key' => $transaction->pricingPlan?->slug ?: $subscription?->pricingPlan?->slug,
            'plan_label' => $transaction->pricingPlan?->name
                ?: $subscription?->pricingPlan?->name
                ?: 'Premium Plan',
            'amount' => $amount,
            'amount_minor' => $this->toMinorUnits($amount),
            'formatted_amount' => $this->formatAmount($amount, $currency),
            'currency' => $currency,
            'channel' => $channel,
            'provider' => $provider,
            'status' => $status,
            'status_label' => $this->formatStatusLabel($status),
            'purchased_at' => optional($purchasedAt)->toIso8601String(),
            'period_start' => optional($periodStart)->toIso8601String(),
            'period_end' => optional($periodEnd)->toIso8601String(),
            'order_reference' => $this->maskOrderReference($rawOrderReference),
            '_sort_ts' => $this->sortableTimestamp($purchasedAt),
            '_dedupe_key' => $this->dedupeKey([
                $channel,
                $provider,
                'web',
                $paymentOrder?->id ?: $transaction->payment_order_id ?: $transaction->id,
                $rawOrderReference,
                $this->sortableTimestamp($purchasedAt),
            ]),
        ];
    }

    protected function mapAndroidTransaction(PurchaseTransaction $transaction, ?Subscription $subscription): array
    {
        $purchasedAt = $transaction->purchased_at ?: $transaction->created_at;
        $periodStart = $subscription?->starts_at ?: $transaction->purchased_at;
        $periodEnd = $subscription?->ends_at ?: $transaction->expiry_at;
        $amount = $this->normalizeAmount(
            $subscription?->amount_paid
                ?: $transaction->pricingPlan?->discount_price
                ?: $transaction->pricingPlan?->price
                ?: 0
        );
        $currency = $this->normalizeCurrency(
            data_get($transaction->meta, 'currency')
                ?: data_get($transaction->raw_response, 'currencyCode')
                ?: 'INR'
        );
        $status = $this->resolveAndroidStatus($transaction, $subscription, $periodStart, $periodEnd);
        $provider = $this->normalizeProvider($transaction->source ?: 'google_play');
        $rawOrderReference = (string) ($transaction->order_id ?: '');
        $internalTokenRef = (string) ($transaction->purchase_token_hash ?: $transaction->purchase_token ?: '');

        return [
            'id' => 'android-'.$transaction->id,
            'plan_key' => $transaction->pricingPlan?->slug,
            'plan_label' => $transaction->pricingPlan?->name ?: 'Premium Plan',
            'amount' => $amount,
            'amount_minor' => $this->toMinorUnits($amount),
            'formatted_amount' => $this->formatAmount($amount, $currency),
            'currency' => $currency,
            'channel' => 'android',
            'provider' => $provider,
            'status' => $status,
            'status_label' => $this->formatStatusLabel($status),
            'purchased_at' => optional($purchasedAt)->toIso8601String(),
            'period_start' => optional($periodStart)->toIso8601String(),
            'period_end' => optional($periodEnd)->toIso8601String(),
            'order_reference' => $this->maskOrderReference($rawOrderReference),
            '_sort_ts' => $this->sortableTimestamp($purchasedAt),
            '_dedupe_key' => $this->dedupeKey([
                'android',
                $provider,
                $internalTokenRef !== '' ? $internalTokenRef : $transaction->id,
                $rawOrderReference,
                $this->sortableTimestamp($purchasedAt),
            ]),
        ];
    }

    protected function shouldIncludeItem(array $item, Carbon $from, Carbon $to): bool
    {
        $purchasedAt = $this->parseTimestamp($item['purchased_at'] ?? null);

        if (! $purchasedAt) {
            return false;
        }

        return $purchasedAt->betweenIncluded($from, $to);
    }

    protected function shouldDisplayWebsiteTransaction(
        PaymentTransaction $transaction,
        ?Subscription $subscription,
    ): bool {
        $rawStatus = strtolower(trim((string) $transaction->status));

        if ($subscription) {
            return true;
        }

        if ($transaction->paid_at) {
            return true;
        }

        return ! in_array($rawStatus, ['created', 'failed', 'cancelled', 'canceled'], true);
    }

    protected function pickLatestSubscription(Collection $subscriptions): ?Subscription
    {
        return $subscriptions
            ->sortByDesc(fn (Subscription $subscription) => $subscription->ends_at?->timestamp ?? $subscription->created_at?->timestamp ?? 0)
            ->sortByDesc('id')
            ->first();
    }

    protected function resolveWebsiteStatus(
        PaymentTransaction $transaction,
        ?Subscription $subscription,
        ?Carbon $periodStart,
        ?Carbon $periodEnd,
    ): string {
        $rawStatus = strtolower(trim((string) ($subscription?->status ?: $transaction->status ?: '')));

        return $this->resolveTimelineStatus($rawStatus, $periodStart, $periodEnd);
    }

    protected function resolveAndroidStatus(
        PurchaseTransaction $transaction,
        ?Subscription $subscription,
        ?Carbon $periodStart,
        ?Carbon $periodEnd,
    ): string {
        $rawStatus = strtolower(trim((string) ($subscription?->status ?: $transaction->status ?: '')));

        return $this->resolveTimelineStatus($rawStatus, $periodStart, $periodEnd);
    }

    protected function resolveTimelineStatus(
        string $rawStatus,
        ?Carbon $periodStart,
        ?Carbon $periodEnd,
    ): string {
        if (in_array($rawStatus, ['refunded', 'revoked'], true)) {
            return 'refunded';
        }

        if ($rawStatus === 'partially_refunded') {
            return 'refunded';
        }

        if (in_array($rawStatus, ['reversed', 'chargeback'], true)) {
            return 'reversed';
        }

        if (in_array($rawStatus, ['failed', 'payment_failed'], true)) {
            return 'failed';
        }

        if (in_array($rawStatus, ['cancelled', 'canceled'], true)) {
            return 'cancelled';
        }

        if (in_array($rawStatus, ['pending', 'created', 'processing', 'pending_purchase_canceled', 'user_dropped'], true)) {
            return 'pending';
        }

        if ($periodStart && $periodStart->isFuture()) {
            return 'scheduled';
        }

        if ($periodEnd && $periodEnd->isPast()) {
            return 'expired';
        }

        if (($periodStart && $periodStart->isPast()) || ($periodEnd && $periodEnd->isFuture())) {
            return 'active';
        }

        if (in_array($rawStatus, ['active', 'paid', 'success', 'completed', 'captured', 'verified', 'acknowledged', 'in_grace_period', 'paused', 'on_hold', 'cancelled_pending_expiry'], true)) {
            return 'active';
        }

        if ($rawStatus === 'expired') {
            return 'expired';
        }

        return $rawStatus !== '' ? $rawStatus : 'unknown';
    }

    protected function formatStatusLabel(string $status): string
    {
        return match ($status) {
            'active' => 'Active',
            'expired' => 'Expired',
            'pending' => 'Pending',
            'scheduled' => 'Scheduled',
            'failed' => 'Failed',
            'cancelled' => 'Cancelled',
            'refunded' => 'Refunded',
            'reversed' => 'Reversed',
            default => ucwords(str_replace(['_', '-'], ' ', $status)),
        };
    }

    protected function resolveWebsiteChannel(
        PaymentTransaction $transaction,
        ?PaymentOrder $paymentOrder,
    ): string {
        $candidates = [
            $paymentOrder?->checkout_context,
            data_get($paymentOrder?->meta, 'checkout_entry'),
            data_get($paymentOrder?->meta, 'platform'),
            data_get($transaction->meta, 'checkout_entry'),
            data_get($transaction->meta, 'platform'),
        ];

        foreach ($candidates as $candidate) {
            $normalized = strtolower(trim((string) $candidate));

            if (in_array($normalized, ['android', 'app'], true)) {
                return 'android';
            }
        }

        return 'website';
    }

    protected function normalizeProvider(?string $value): string
    {
        $normalized = strtolower(trim((string) $value));

        return match ($normalized) {
            'googleplay', 'google-play' => 'google_play',
            '', null => 'unknown',
            default => str_replace('-', '_', $normalized),
        };
    }

    protected function normalizeCurrency(?string $value): string
    {
        $normalized = strtoupper(trim((string) $value));

        return $normalized !== '' ? $normalized : 'INR';
    }

    protected function normalizeAmount(mixed $value): float
    {
        $amount = round((float) $value, 2);

        return $amount > 0 ? $amount : 0.0;
    }

    protected function toMinorUnits(float $amount): int
    {
        return (int) round($amount * 100);
    }

    protected function formatAmount(float $amount, string $currency): string
    {
        if ($amount <= 0) {
            return '--';
        }

        $prefix = strtoupper($currency) === 'INR' ? '₹' : ($currency.' ');
        $formatted = number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2, '.', ',');

        return $prefix.$formatted;
    }

    protected function sortableTimestamp(null|Carbon|string $value): int
    {
        if ($value instanceof Carbon) {
            return $value->timestamp;
        }

        return $this->parseTimestamp($value)?->timestamp ?? 0;
    }

    protected function parseTimestamp(null|Carbon|string $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value;
        }

        if (! filled($value)) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function dedupeKey(array $parts): string
    {
        return implode(':', array_map(
            static fn ($value) => trim((string) $value),
            $parts
        ));
    }

    protected function stripInternalFields(array $item): array
    {
        unset($item['_sort_ts'], $item['_dedupe_key']);

        return $item;
    }

    protected function maskOrderReference(string $reference): string
    {
        $normalized = trim($reference);

        if ($normalized === '') {
            return '--';
        }

        $suffix = substr($normalized, -4);

        return match (true) {
            str_starts_with($normalized, 'GPA.') => 'GPA.****'.$suffix,
            str_starts_with($normalized, 'CF_') => 'CF_****'.$suffix,
            strlen($normalized) <= 8 => $normalized,
            default => substr($normalized, 0, 4).'****'.$suffix,
        };
    }
}
