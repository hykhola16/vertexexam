<?php

namespace Tests\Feature;

use App\Models\PricingPlan;
use App\Models\User;
use App\Services\PartnerPricingCatalogSyncService;
use App\Services\PlatformSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentPricingCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_billing_page_lists_active_admin_pricing_plans(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        PricingPlan::query()->create([
            'name' => 'Premium Monthly Pack',
            'slug' => 'premium-monthly-pack',
            'plan_type' => 'premium',
            'billing_cycle' => 'monthly',
            'price' => 999,
            'discount_price' => 799,
            'duration_days' => 30,
            'features' => ['Monthly access'],
            'is_active' => true,
        ]);

        PricingPlan::query()->create([
            'name' => 'Premium Booster Pack',
            'slug' => 'premium-booster-pack',
            'plan_type' => 'premium',
            'billing_cycle' => 'custom',
            'price' => 1499,
            'discount_price' => 1199,
            'duration_days' => 120,
            'features' => ['Booster access'],
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('billing.plans'))
            ->assertOk()
            ->assertSee('Premium Monthly Pack')
            ->assertSee('Premium Booster Pack')
            ->assertSee('799')
            ->assertSee('1,199');
    }

    public function test_student_bootstrap_exposes_active_pricing_catalog_and_mobile_mapping(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-30-day-pack'],
            [
                'name' => 'Flash Monthly Access',
                'plan_type' => 'premium',
                'billing_cycle' => 'monthly',
                'price' => 149,
                'discount_price' => 99,
                'duration_days' => 30,
                'features' => ['Monthly premium'],
                'is_active' => true,
            ]
        );

        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-half-yearly-pack'],
            [
                'name' => 'Flash 6 Month Access',
                'plan_type' => 'premium',
                'billing_cycle' => 'custom',
                'price' => 899,
                'discount_price' => 399,
                'duration_days' => 180,
                'features' => ['Half yearly premium'],
                'is_active' => true,
            ]
        );

        PricingPlan::query()->create([
            'name' => 'Website Only Booster',
            'slug' => 'premium-booster-pack',
            'plan_type' => 'premium',
            'billing_cycle' => 'custom',
            'price' => 1799,
            'discount_price' => 1499,
            'duration_days' => 90,
            'features' => ['Website billing only'],
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/student/bootstrap');

        $response->assertOk();
        $response->assertJsonFragment([
            'slug' => 'premium-30-day-pack',
            'display_title' => 'Flash Monthly Access',
            'google_play_product_id' => 'premium_monthly_129',
            'cashfree_subscription_type' => 'PREPAID',
            'google_play_subscription_type' => 'AUTO_RENEWING',
            'mobile_purchase_supported' => true,
            'mrp_price' => 149,
            'standard_price' => 99,
            'current_price' => 99,
        ]);
        $response->assertJsonFragment([
            'slug' => 'premium-half-yearly-pack',
            'display_title' => 'Flash 6 Month Access',
            'google_play_product_id' => 'premium_half_yearly',
            'cashfree_subscription_type' => 'PREPAID',
            'google_play_subscription_type' => 'AUTO_RENEWING',
            'mobile_purchase_supported' => true,
            'mrp_price' => 899,
            'standard_price' => 399,
            'current_price' => 399,
        ]);
        $response->assertJsonFragment([
            'slug' => 'premium-booster-pack',
            'display_title' => 'Website Only Booster',
            'mobile_purchase_supported' => false,
        ]);
    }

    public function test_student_referral_override_does_not_change_standard_catalog_prices_for_normal_students(): void
    {
        $standardUser = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);
        $referralUser = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'referred_by_code' => 'VERTEX33',
        ]);

        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-half-yearly-pack'],
            [
                'name' => 'Half Yearly Pro',
                'plan_type' => 'premium',
                'billing_cycle' => 'custom',
                'price' => 899,
                'discount_price' => 399,
                'duration_days' => 180,
                'features' => ['Half yearly premium'],
                'is_active' => true,
            ]
        );

        app(PlatformSettingsService::class)->save('partner', array_merge(
            app(PlatformSettingsService::class)->section('partner'),
            [
                'half_yearly_referral_price' => 299,
                'yearly_referral_price' => 499,
            ]
        ));

        Sanctum::actingAs($standardUser);
        $standardResponse = $this->getJson('/api/student/bootstrap');
        $standardResponse->assertOk();
        $standardResponse->assertJsonFragment([
            'slug' => 'premium-half-yearly-pack',
            'standard_price' => 399,
            'current_price' => 399,
        ]);

        Sanctum::actingAs($referralUser);
        $referralResponse = $this->getJson('/api/student/bootstrap');
        $referralResponse->assertOk();
        $referralResponse->assertJsonFragment([
            'slug' => 'premium-half-yearly-pack',
            'standard_price' => 399,
            'referral_price' => 299,
            'current_price' => 299,
            'pricing_source' => 'student_referral',
        ]);
    }

    public function test_referral_pricing_never_exceeds_active_catalog_sale_price(): void
    {
        $referralUser = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'referred_by_code' => 'VERTEX33',
        ]);

        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-half-yearly-pack'],
            [
                'name' => 'Half Yearly Pro',
                'plan_type' => 'premium',
                'billing_cycle' => 'custom',
                'price' => 899,
                'discount_price' => 399,
                'duration_days' => 180,
                'features' => ['Half yearly premium'],
                'is_active' => true,
            ]
        );

        app(PlatformSettingsService::class)->save('partner', array_merge(
            app(PlatformSettingsService::class)->section('partner'),
            [
                'half_yearly_referral_price' => 599,
                'yearly_referral_price' => 999,
            ]
        ));

        Sanctum::actingAs($referralUser);

        $response = $this->getJson('/api/student/bootstrap');

        $response->assertOk();
        $response->assertJsonFragment([
            'slug' => 'premium-half-yearly-pack',
            'standard_price' => 399,
            'referral_price' => 399,
            'current_price' => 399,
            'pricing_source' => 'student_referral',
        ]);
    }

    public function test_google_play_catalog_uses_live_active_plan_pricing_instead_of_static_config_values(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-30-day-pack'],
            [
                'name' => 'Monthly Dynamic',
                'plan_type' => 'premium',
                'billing_cycle' => 'monthly',
                'price' => 149,
                'discount_price' => 89,
                'duration_days' => 30,
                'features' => ['Monthly premium'],
                'is_active' => true,
            ]
        );

        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-half-yearly-pack'],
            [
                'name' => 'Half Yearly Dynamic',
                'plan_type' => 'premium',
                'billing_cycle' => 'custom',
                'price' => 899,
                'discount_price' => 349,
                'duration_days' => 180,
                'features' => ['Half yearly premium'],
                'is_active' => true,
            ]
        );

        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-1-year-pack'],
            [
                'name' => 'Yearly Dynamic',
                'plan_type' => 'premium',
                'billing_cycle' => 'yearly',
                'price' => 1499,
                'discount_price' => 549,
                'duration_days' => 365,
                'features' => ['Yearly premium'],
                'is_active' => true,
            ]
        );

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/mobile/google-play/catalog');

        $response->assertOk();
        $response->assertJsonPath('products.premium_monthly_129.price', 89);
        $response->assertJsonPath('products.premium_half_yearly.price', 349);
        $response->assertJsonPath('products.premium_yearly.price', 549);
    }

    public function test_partner_shadow_pricing_settings_sync_to_active_admin_catalog(): void
    {
        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-half-yearly-pack'],
            [
                'name' => 'Half Yearly Dynamic',
                'plan_type' => 'premium',
                'billing_cycle' => 'custom',
                'price' => 899,
                'discount_price' => 399,
                'duration_days' => 180,
                'features' => ['Half yearly premium'],
                'is_active' => true,
            ]
        );

        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-1-year-pack'],
            [
                'name' => 'Yearly Dynamic',
                'plan_type' => 'premium',
                'billing_cycle' => 'yearly',
                'price' => 1499,
                'discount_price' => 599,
                'duration_days' => 365,
                'features' => ['Yearly premium'],
                'is_active' => true,
            ]
        );

        app(PlatformSettingsService::class)->save('partner', array_merge(
            app(PlatformSettingsService::class)->section('partner'),
            [
                'half_yearly_mrp' => 899,
                'yearly_mrp' => 1499,
                'half_yearly_standard_price' => 699,
                'yearly_standard_price' => 1249,
                'half_yearly_referral_price' => 599,
                'yearly_referral_price' => 999,
            ]
        ));

        $synced = app(PartnerPricingCatalogSyncService::class)->syncActiveCatalog();

        $this->assertSame(899, (int) $synced['half_yearly_mrp']);
        $this->assertSame(1499, (int) $synced['yearly_mrp']);
        $this->assertSame(399, (int) $synced['half_yearly_standard_price']);
        $this->assertSame(599, (int) $synced['yearly_standard_price']);
        $this->assertSame(399, (int) $synced['half_yearly_referral_price']);
        $this->assertSame(599, (int) $synced['yearly_referral_price']);
    }
}
