<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $features = json_encode([
            'Premium access included',
            'AI Mentor + Mock Analysis',
            '50 AI coins every month',
        ], JSON_THROW_ON_ERROR);

        $this->upsertPlan('premium-30-day-pack', [
            'name' => 'Monthly',
            'plan_type' => 'premium',
            'billing_cycle' => 'monthly',
            'price' => 99,
            'discount_price' => 99,
            'duration_days' => 30,
            'is_combo' => false,
            'covered_exam_ids' => null,
            'features' => $features,
            'is_active' => true,
            'updated_at' => $now,
            'created_at' => $now,
        ]);

        $this->upsertPlan('premium-half-yearly-pack', [
            'name' => 'Half Yearly Plan',
            'plan_type' => 'premium',
            'billing_cycle' => 'custom',
            'price' => 399,
            'discount_price' => 399,
            'duration_days' => 180,
            'is_combo' => false,
            'covered_exam_ids' => null,
            'features' => $features,
            'is_active' => true,
            'updated_at' => $now,
            'created_at' => $now,
        ]);

        $this->upsertPlan('premium-1-year-pack', [
            'name' => 'Yearly Plan',
            'plan_type' => 'premium',
            'billing_cycle' => 'yearly',
            'price' => 599,
            'discount_price' => 599,
            'duration_days' => 365,
            'is_combo' => false,
            'covered_exam_ids' => null,
            'features' => $features,
            'is_active' => true,
            'updated_at' => $now,
            'created_at' => $now,
        ]);

        DB::table('pricing_plans')
            ->where('slug', 'premium-90-day-pack')
            ->update([
                'is_active' => false,
                'updated_at' => $now,
            ]);

        $this->upsertPartnerSettings([
            'half_yearly_mrp' => 399,
            'yearly_mrp' => 599,
            'half_yearly_standard_price' => 399,
            'yearly_standard_price' => 599,
            'half_yearly_referral_price' => 399,
            'yearly_referral_price' => 599,
            'half_yearly_commission_amount' => 65,
            'yearly_commission_amount' => 150,
            'default_commission_percentage' => 0,
            'default_tds_percentage' => 5,
            'minimum_withdrawal' => 500,
            'current_agreement_version' => 1,
            'agreement_template_html' => '',
        ], $now);
    }

    public function down(): void
    {
        $now = now();
        $features = json_encode([
            'Premium access included',
            'AI Mentor + Mock Analysis',
            '50 AI coins every month',
        ], JSON_THROW_ON_ERROR);

        $this->upsertPlan('premium-half-yearly-pack', [
            'name' => 'Half Yearly Plan',
            'plan_type' => 'premium',
            'billing_cycle' => 'custom',
            'price' => 899,
            'discount_price' => 699,
            'duration_days' => 180,
            'is_combo' => false,
            'covered_exam_ids' => null,
            'features' => $features,
            'is_active' => true,
            'updated_at' => $now,
            'created_at' => $now,
        ]);

        $this->upsertPlan('premium-1-year-pack', [
            'name' => 'Yearly Plan',
            'plan_type' => 'premium',
            'billing_cycle' => 'yearly',
            'price' => 1499,
            'discount_price' => 1249,
            'duration_days' => 365,
            'is_combo' => false,
            'covered_exam_ids' => null,
            'features' => $features,
            'is_active' => true,
            'updated_at' => $now,
            'created_at' => $now,
        ]);

        DB::table('pricing_plans')
            ->where('slug', 'premium-30-day-pack')
            ->update([
                'price' => 149,
                'discount_price' => 99,
                'is_active' => false,
                'updated_at' => $now,
            ]);

        DB::table('pricing_plans')
            ->where('slug', 'premium-90-day-pack')
            ->update([
                'is_active' => true,
                'updated_at' => $now,
            ]);

        $this->upsertPartnerSettings([
            'half_yearly_mrp' => 899,
            'yearly_mrp' => 1499,
            'half_yearly_standard_price' => 699,
            'yearly_standard_price' => 1249,
            'half_yearly_referral_price' => 599,
            'yearly_referral_price' => 999,
            'half_yearly_commission_amount' => 65,
            'yearly_commission_amount' => 150,
            'default_commission_percentage' => 0,
            'default_tds_percentage' => 5,
            'minimum_withdrawal' => 500,
            'current_agreement_version' => 1,
            'agreement_template_html' => '',
        ], $now);
    }

    protected function upsertPlan(string $slug, array $payload): void
    {
        $existingExamId = DB::table('pricing_plans')
            ->where('slug', $slug)
            ->value('exam_id');
        $existingCreatedAt = DB::table('pricing_plans')
            ->where('slug', $slug)
            ->value('created_at');

        DB::table('pricing_plans')->updateOrInsert(
            ['slug' => $slug],
            array_merge([
                'exam_id' => $existingExamId,
                'created_at' => $existingCreatedAt ?? ($payload['created_at'] ?? now()),
            ], $payload)
        );
    }

    protected function upsertPartnerSettings(array $settings, $timestamp): void
    {
        $existing = DB::table('system_settings')
            ->where('key', 'platform_settings.partner')
            ->value('value');

        $existingSettings = [];

        if (is_string($existing) && trim($existing) !== '') {
            $decoded = json_decode($existing, true);
            $existingSettings = is_array($decoded) ? $decoded : [];
        } elseif (is_array($existing)) {
            $existingSettings = $existing;
        }

        $existingCreatedAt = DB::table('system_settings')
            ->where('key', 'platform_settings.partner')
            ->value('created_at');

        DB::table('system_settings')->updateOrInsert(
            ['key' => 'platform_settings.partner'],
            [
                'group' => 'platform_settings',
                'value' => json_encode(array_merge($existingSettings, $settings), JSON_THROW_ON_ERROR),
                'updated_at' => $timestamp,
                'created_at' => $existingCreatedAt ?? $timestamp,
            ]
        );
    }
};
