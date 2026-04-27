<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPricingPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_monthly_pricing_plan(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.pricing.index'))
            ->post(route('admin.pricing.store'), [
                'exam_id' => '',
                'name' => 'Premium Monthly Pack',
                'slug' => 'premium-monthly-pack',
                'plan_type' => 'premium',
                'billing_cycle' => 'monthly',
                'price' => 999,
                'discount_price' => 799,
                'duration_days' => '',
                'features' => "Full mock access\nAI mentor",
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.pricing.index'));

        $this->assertDatabaseHas('pricing_plans', [
            'name' => 'Premium Monthly Pack',
            'slug' => 'premium-monthly-pack',
            'billing_cycle' => 'monthly',
            'duration_days' => 30,
        ]);
    }

    public function test_custom_pricing_plan_requires_duration_days(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.pricing.index'))
            ->post(route('admin.pricing.store'), [
                'exam_id' => '',
                'name' => 'Premium Booster Pack',
                'slug' => 'premium-booster-pack',
                'plan_type' => 'premium',
                'billing_cycle' => 'custom',
                'price' => 1499,
                'discount_price' => '',
                'duration_days' => '',
                'features' => '',
            ]);

        $response
            ->assertSessionHasErrors('duration_days')
            ->assertRedirect(route('admin.pricing.index'));
    }
}
