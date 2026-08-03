<?php

namespace Tests\Feature;

use App\Models\PricingPlan;
use App\Models\User;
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
            ->assertSee('Premium Booster Pack');
    }

    public function test_student_bootstrap_exposes_active_pricing_catalog_and_mobile_mapping(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-half-yearly-pack'],
            [
                'name' => 'Flash 6 Month Access',
                'plan_type' => 'premium',
                'billing_cycle' => 'custom',
                'price' => 899,
                'discount_price' => 699,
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
            'slug' => 'premium-half-yearly-pack',
            'display_title' => 'Flash 6 Month Access',
            'google_play_product_id' => 'premium_half_yearly',
            'mobile_purchase_supported' => true,
        ]);
        $response->assertJsonFragment([
            'slug' => 'premium-booster-pack',
            'display_title' => 'Website Only Booster',
            'mobile_purchase_supported' => false,
        ]);
    }
}
