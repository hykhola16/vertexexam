<?php

namespace App\Services\Billing;

use App\Services\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BillingPlanManager
{
    private const MUTABLE_FIELDS = [
        'slug', 'name', 'duration_days', 'web_price_paise', 'play_product_id',
        'play_base_plan_id', 'active',
    ];

    private const IDENTITY_FIELDS = [
        'slug', 'duration_days', 'play_product_id', 'play_base_plan_id',
    ];

    public function __construct(private readonly AuditWriter $audit) {}

    public function all(): array
    {
        return DB::table('billing_plans as plan')
            ->select('plan.*')
            ->selectSub(fn ($query) => $query->from('billing_orders as orders')
                ->selectRaw('count(*)')->whereColumn('orders.billing_plan_id', 'plan.id'), 'order_count')
            ->selectSub(fn ($query) => $query->from('billing_purchases as purchases')
                ->selectRaw('count(*)')->whereColumn('purchases.billing_plan_id', 'plan.id'), 'purchase_count')
            ->orderByRaw('archived_at is not null')
            ->orderBy('duration_days')
            ->orderBy('id')
            ->get()->map(fn ($row) => $this->present($row))->all();
    }

    public function find(string $slug): object
    {
        $row = DB::table('billing_plans')->where('slug', $slug)->first();
        abort_unless($row, 404);
        return $row;
    }

    public function create(int $actorId, array $data, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $data, $reason): array {
            $values = array_intersect_key($data, array_flip(self::MUTABLE_FIELDS));
            $values += ['currency' => 'INR', 'revision' => 1, 'created_at' => now(), 'updated_at' => now()];
            $id = DB::table('billing_plans')->insertGetId($values);
            $row = DB::table('billing_plans')->where('id', $id)->first();
            $this->audit->record($actorId, 'billing.plan.created', 'billing_plan', (string) $id, [
                'reason' => $reason, 'plan' => $this->snapshot($row),
            ]);
            return $this->present($row, 0, 0);
        }, 3);
    }

    public function update(int $actorId, string $currentSlug, int $expectedRevision, array $changes, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $currentSlug, $expectedRevision, $changes, $reason): array {
            $row = DB::table('billing_plans')->where('slug', $currentSlug)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->assertCurrent($row, $expectedRevision);
            $this->assertEditable($row);
            [$orders, $purchases] = $this->usage((int) $row->id);
            $protected = $this->isCompiledPlan($row);
            foreach (self::IDENTITY_FIELDS as $field) {
                if (array_key_exists($field, $changes) && (string) $changes[$field] !== (string) $row->{$field}
                    && ($orders + $purchases > 0 || $protected)) {
                    throw ValidationException::withMessages([$field => 'Used or Android-approved plans require a new plan version for this change.']);
                }
            }
            $values = array_intersect_key($changes, array_flip(self::MUTABLE_FIELDS));
            if ($values === []) throw ValidationException::withMessages(['plan' => 'No plan changes were supplied.']);
            $before = $this->snapshot($row);
            $values['revision'] = (int) $row->revision + 1;
            $values['updated_at'] = now();
            DB::table('billing_plans')->where('id', $row->id)->update($values);
            $updated = DB::table('billing_plans')->where('id', $row->id)->first();
            $this->audit->record($actorId, 'billing.plan.updated', 'billing_plan', (string) $row->id, [
                'reason' => $reason, 'before' => $before, 'after' => $this->snapshot($updated),
            ]);
            return $this->present($updated, $orders, $purchases);
        }, 3);
    }

    public function archive(int $actorId, string $slug, int $expectedRevision, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $slug, $expectedRevision, $reason): array {
            $row = DB::table('billing_plans')->where('slug', $slug)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->assertCurrent($row, $expectedRevision);
            $this->assertEditable($row);
            [$orders, $purchases] = $this->usage((int) $row->id);
            DB::table('billing_plans')->where('id', $row->id)->update([
                'active' => false, 'archived_at' => now(), 'archived_by' => $actorId,
                'revision' => (int) $row->revision + 1, 'updated_at' => now(),
            ]);
            $updated = DB::table('billing_plans')->where('id', $row->id)->first();
            $this->audit->record($actorId, 'billing.plan.archived', 'billing_plan', (string) $row->id, [
                'reason' => $reason, 'orders' => $orders, 'purchases' => $purchases,
            ]);
            return $this->present($updated, $orders, $purchases);
        }, 3);
    }

    public function deleteUnused(int $actorId, string $slug, int $expectedRevision, string $reason): void
    {
        DB::transaction(function () use ($actorId, $slug, $expectedRevision, $reason): void {
            $row = DB::table('billing_plans')->where('slug', $slug)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->assertCurrent($row, $expectedRevision);
            [$orders, $purchases] = $this->usage((int) $row->id);
            if ($orders + $purchases > 0) {
                throw ValidationException::withMessages(['plan' => 'Plans with orders, purchases, renewals or entitlements must be archived, not deleted.']);
            }
            if ($this->isCompiledPlan($row)) {
                throw ValidationException::withMessages(['plan' => 'Android-approved Monthly, Half-yearly and Yearly plans can only be deactivated or archived.']);
            }
            $snapshot = $this->snapshot($row);
            DB::table('billing_plans')->where('id', $row->id)->delete();
            $this->audit->record($actorId, 'billing.plan.deleted', 'billing_plan', (string) $row->id, [
                'reason' => $reason, 'plan' => $snapshot,
            ]);
        }, 3);
    }

    public function isClientSupported(string $productId): bool
    {
        return array_key_exists($productId, (array) config('billing.play.products', []));
    }

    private function present(object $row, ?int $orders = null, ?int $purchases = null): array
    {
        $orders ??= property_exists($row, 'order_count') ? (int) $row->order_count : null;
        $purchases ??= property_exists($row, 'purchase_count') ? (int) $row->purchase_count : null;
        if ($orders === null || $purchases === null) [$orders, $purchases] = $this->usage((int) $row->id);
        $archived = $row->archived_at !== null;
        return (array) $row + [
            'status' => $archived ? 'archived' : ((bool) $row->active ? 'active' : 'inactive'),
            'order_count' => $orders,
            'purchase_count' => $purchases,
            'usage_count' => $orders + $purchases,
            'identity_locked' => $orders + $purchases > 0 || $this->isCompiledPlan($row),
            'android_client_supported' => $this->isClientSupported((string) $row->play_product_id),
            'hard_delete_allowed' => $orders + $purchases === 0 && !$this->isCompiledPlan($row),
        ];
    }

    private function usage(int $id): array
    {
        return [
            DB::table('billing_orders')->where('billing_plan_id', $id)->count(),
            DB::table('billing_purchases')->where('billing_plan_id', $id)->count(),
        ];
    }

    private function isCompiledPlan(object $row): bool
    {
        $products = (array) config('billing.play.products', []);
        return array_key_exists((string) $row->play_product_id, $products)
            || in_array((string) $row->slug, array_values($products), true);
    }

    private function assertCurrent(object $row, int $expectedRevision): void
    {
        if ((int) $row->revision !== $expectedRevision) {
            throw ValidationException::withMessages(['expected_revision' => 'Plan changed in another session. Refresh and try again.']);
        }
    }

    private function assertEditable(object $row): void
    {
        if ($row->archived_at !== null) {
            throw ValidationException::withMessages(['plan' => 'Archived plans are retained as read-only billing history.']);
        }
    }

    private function snapshot(object $row): array
    {
        return array_intersect_key((array) $row, array_flip([
            'slug', 'name', 'duration_days', 'web_price_paise', 'currency',
            'play_product_id', 'play_base_plan_id', 'active', 'revision', 'archived_at',
        ]));
    }
}
