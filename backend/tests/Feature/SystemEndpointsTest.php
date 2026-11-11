<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class SystemEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_health_and_version_are_safe(): void
    {
        $this->getJson('/api/v1/system/health')->assertOk()->assertJsonPath('data.status','ok')
            ->assertDontSee('database_password');
        $this->getJson('/api/v1/system/version')->assertOk()
            ->assertJsonPath('data.android_version_name','2.0.15')
            ->assertJsonPath('data.android_version_code',36);
    }

    public function test_admin_endpoints_reject_guest_and_unprivileged_student(): void
    {
        $this->getJson('/api/v1/admin/settings')->assertUnauthorized();
        $this->getJson('/api/v1/admin/system/readiness')->assertUnauthorized();
        $user = User::query()->create(['name'=>'Student','phone_e164'=>'+919800000001','status'=>'active']);
        Sanctum::actingAs($user, ['admin']);
        $this->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->postJson('/api/v1/admin/media',[])->assertForbidden();
    }

    public function test_authenticated_super_admin_may_read_readiness(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::query()->create(['name'=>'Admin','phone_e164'=>'+919800000002','status'=>'active']);
        $user->roles()->attach(Role::query()->where('slug','super_admin')->firstOrFail());
        Sanctum::actingAs($user, ['admin']);
        Cache::put('foundation:queue-heartbeat',now()->toIso8601String(),60);
        Cache::put('foundation:scheduler-heartbeat',now()->toIso8601String(),60);
        $this->getJson('/api/v1/admin/system/readiness')->assertOk()
            ->assertJsonPath('data.checks.database','ok');
    }

    public function test_inactive_admin_is_blocked(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::query()->create(['name'=>'Admin','phone_e164'=>'+919800000003','status'=>'suspended']);
        $user->roles()->attach(Role::query()->where('slug','super_admin')->firstOrFail());
        Sanctum::actingAs($user, ['admin']);
        $this->getJson('/api/v1/admin/settings')->assertForbidden();
    }
}
