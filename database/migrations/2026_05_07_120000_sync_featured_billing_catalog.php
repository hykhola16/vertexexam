<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $this->upsertPlan(
            slug: 'premium-30-day-pack',
            payload: [
                'name' => 'Monthly Plan',
                'plan_type' => 'premium',
                'billing_cycle' => 'monthly',
                'price' => 99,
                'discount_price' => null,
                'duration_days' => 30,
                'is_combo' => false,
                'covered_exam_ids' => null,
                'features' => json_encode([
                    'Premium access included',
                    'AI Mentor + Mock Analysis',
                ]),
                'is_active' => true,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        $this->upsertPlan(
            slug: 'premium-90-day-pack',
            payload: [
                'name' => '3 Month Plan',
                'plan_type' => 'premium',
                'billing_cycle' => 'custom',
                'price' => 269,
                'discount_price' => null,
                'duration_days' => 90,
                'is_combo' => false,
                'covered_exam_ids' => null,
                'features' => json_encode([
                    'Premium access included',
                    'AI Mentor + Mock Analysis',
                ]),
                'is_active' => true,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        $this->upsertPlan(
            slug: 'premium-1-year-pack',
            payload: [
                'name' => 'Yearly Plan',
                'plan_type' => 'premium',
                'billing_cycle' => 'yearly',
                'price' => 999,
                'discount_price' => null,
                'duration_days' => 365,
                'is_combo' => false,
                'covered_exam_ids' => null,
                'features' => json_encode([
                    'Premium access included',
                    'AI Mentor + Mock Analysis',
                ]),
                'is_active' => true,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }

    public function down(): void
    {
        $now = now();

        DB::table('pricing_plans')
            ->where('slug', 'premium-90-day-pack')
            ->delete();

        DB::table('pricing_plans')
            ->where('slug', 'premium-30-day-pack')
            ->update([
                'name' => 'Premium 30 Day Pack',
                'billing_cycle' => 'monthly',
                'price' => 299,
                'discount_price' => 99,
                'duration_days' => 30,
                'updated_at' => $now,
            ]);

        DB::table('pricing_plans')
            ->where('slug', 'premium-1-year-pack')
            ->update([
                'name' => 'Premium 1 Year Pack',
                'billing_cycle' => 'yearly',
                'price' => 2999,
                'discount_price' => 999,
                'duration_days' => 365,
                'updated_at' => $now,
            ]);
    }

    protected function upsertPlan(string $slug, array $payload): void
    {
        $existingExamId = DB::table('pricing_plans')
            ->where('slug', $slug)
            ->value('exam_id');

        DB::table('pricing_plans')->updateOrInsert(
            ['slug' => $slug],
            array_merge(['exam_id' => $existingExamId], $payload)
        );
    }
};
