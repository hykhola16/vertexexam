<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $this->upsertPlan(
            slug: 'premium-half-yearly-pack',
            payload: [
                'name' => 'Half Yearly Plan',
                'plan_type' => 'premium',
                'billing_cycle' => 'custom',
                'price' => 899,
                'discount_price' => 699,
                'duration_days' => 180,
                'is_combo' => false,
                'covered_exam_ids' => null,
                'features' => json_encode([
                    'Premium access included',
                    'AI Mentor + Mock Analysis',
                    '50 AI coins every month',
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
                'price' => 1499,
                'discount_price' => 1249,
                'duration_days' => 365,
                'is_combo' => false,
                'covered_exam_ids' => null,
                'features' => json_encode([
                    'Premium access included',
                    'AI Mentor + Mock Analysis',
                    '50 AI coins every month',
                ]),
                'is_active' => true,
                'updated_at' => $now,
            ]
        );

        DB::table('pricing_plans')
            ->whereIn('slug', ['premium-30-day-pack', 'premium-90-day-pack'])
            ->update([
                'is_active' => false,
                'updated_at' => $now,
            ]);

        DB::table('ai_coin_packs')
            ->whereIn('slug', ['play-ai-30', 'play-ai-100'])
            ->update([
                'is_active' => false,
                'is_featured' => false,
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        $now = now();

        DB::table('pricing_plans')
            ->where('slug', 'premium-half-yearly-pack')
            ->update([
                'is_active' => false,
                'updated_at' => $now,
            ]);

        DB::table('pricing_plans')
            ->whereIn('slug', ['premium-30-day-pack', 'premium-90-day-pack'])
            ->update([
                'is_active' => true,
                'updated_at' => $now,
            ]);

        DB::table('pricing_plans')
            ->where('slug', 'premium-1-year-pack')
            ->update([
                'price' => 999,
                'discount_price' => null,
                'updated_at' => $now,
            ]);

        DB::table('ai_coin_packs')
            ->whereIn('slug', ['play-ai-30', 'play-ai-100'])
            ->update([
                'is_active' => true,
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
