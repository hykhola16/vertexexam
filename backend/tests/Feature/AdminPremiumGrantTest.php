<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Billing\Entitlements;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminPremiumGrantTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = $this->account('Premium Administrator', '+919811110001');
        $this->admin->roles()->attach(Role::where('slug', 'super_admin')->firstOrFail());
        $this->student = $this->account('Free Student', '+919811110002');
        Sanctum::actingAs($this->admin, ['admin']);
    }

    private function account(string $name, string $phone): User
    {
        return User::create(['name' => $name, 'phone_e164' => $phone, 'status' => 'active',
            'phone_verified_at' => now()]);
    }

    public function test_super_admin_can_grant_and_revoke_time_bound_premium(): void
    {
        $this->assertFalse(app(Entitlements::class)->active((int) $this->student->id));
        $this->postJson('/api/v1/admin/students/'.$this->student->id.'/premium-grant', [
            'duration_days' => 90,
            'reason' => 'Complimentary access approved for local QA',
        ])->assertCreated()->assertJsonPath('data.entitlement.premium', true)
            ->assertJsonPath('data.entitlement.sources.0.provider', 'admin_grant');

        $this->assertDatabaseHas('admin_premium_grants', [
            'user_id' => $this->student->id, 'status' => 'active', 'granted_by' => $this->admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'student.premium_granted',
            'entity_id' => (string) $this->student->id]);
        $this->getJson('/api/v1/admin/students/'.$this->student->id.'/360')
            ->assertOk()->assertJsonPath('data.access.tier', 'premium')
            ->assertJsonPath('data.access.admin_grant_active', true);
        $this->postJson('/api/v1/admin/students/'.$this->student->id.'/premium-grant', [
            'duration_days' => 30, 'reason' => 'Duplicate grant must not be accepted',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/admin/students/'.$this->student->id.'/premium-revoke', [
            'reason' => 'Complimentary QA access period has ended',
        ])->assertOk()->assertJsonPath('data.entitlement.premium', false);
        $this->assertDatabaseHas('admin_premium_grants', [
            'user_id' => $this->student->id, 'status' => 'revoked', 'revoked_by' => $this->admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'student.premium_revoked',
            'entity_id' => (string) $this->student->id]);
    }

    public function test_revoking_admin_grant_does_not_remove_verified_paid_premium(): void
    {
        $this->postJson('/api/v1/admin/students/'.$this->student->id.'/premium-grant', [
            'duration_days' => 30, 'reason' => 'Temporary premium before payment verification',
        ])->assertCreated();
        $plan = DB::table('billing_plans')->insertGetId([
            'slug' => 'qa-paid', 'name' => 'QA Paid Plan', 'duration_days' => 30,
            'web_price_paise' => 9900, 'currency' => 'INR', 'play_product_id' => 'qa.paid.plan',
            'play_base_plan_id' => 'monthly', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('billing_purchases')->insert([
            'user_id' => $this->student->id, 'billing_plan_id' => $plan, 'provider' => 'cashfree',
            'provider_ref_hash' => hash('sha256', 'verified-payment-reference'), 'status' => 'active',
            'starts_at' => now(), 'expires_at' => now()->addDays(30), 'last_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/admin/students/'.$this->student->id.'/premium-revoke', [
            'reason' => 'Manual grant no longer needed after verified payment',
        ])->assertOk()->assertJsonPath('data.entitlement.premium', true);
        $this->assertTrue(collect(app(Entitlements::class)->forUser((int) $this->student->id)['sources'])
            ->contains('provider', 'cashfree'));
    }

    public function test_non_privileged_staff_and_staff_targets_are_rejected(): void
    {
        $finance = $this->account('Finance Reader', '+919811110003');
        $finance->roles()->attach(Role::where('slug', 'finance')->firstOrFail());
        Sanctum::actingAs($finance, ['admin']);
        $this->postJson('/api/v1/admin/students/'.$this->student->id.'/premium-grant', [
            'duration_days' => 30, 'reason' => 'Finance read role must not grant premium',
        ])->assertForbidden();

        Sanctum::actingAs($this->admin, ['admin']);
        $this->postJson('/api/v1/admin/students/'.$finance->id.'/premium-grant', [
            'duration_days' => 30, 'reason' => 'Staff account must not receive student access',
        ])->assertUnprocessable();
    }
}
