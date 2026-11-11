<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettings;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class SettingsSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $admin=User::query()->create(['name'=>'Admin','phone_e164'=>'+919800000004','status'=>'active']);
        $admin->roles()->attach(Role::query()->where('slug','super_admin')->firstOrFail());
        Sanctum::actingAs($admin, ['admin']);
    }

    public function test_secret_is_encrypted_never_returned_and_audited(): void
    {
        $res=$this->putJson('/api/v1/admin/settings/auth/msg91_auth_key',[
            'value'=>'not-a-live-key-test-value','expected_version'=>0,
        ]);
        $res->assertOk()->assertJsonPath('data.configured',true)->assertJsonPath('data.value',null)
            ->assertJsonPath('data.version',1);
        $raw=SystemSetting::query()->where('key','msg91_auth_key')->firstOrFail();
        $this->assertStringNotContainsString('not-a-live-key-test-value', json_encode($raw->value));
        $this->assertSame('not-a-live-key-test-value', app(SystemSettings::class)->readForServer('auth','msg91_auth_key'));
        $this->getJson('/api/v1/admin/settings')->assertOk()->assertDontSee('not-a-live-key-test-value');
        $this->assertSame('settings.updated', AuditLog::query()->firstOrFail()->action);
        $this->assertStringNotContainsString('not-a-live-key-test-value',json_encode(AuditLog::first()->metadata));
    }

    public function test_stale_version_and_unknown_key_are_rejected(): void
    {
        $this->putJson('/api/v1/admin/settings/app/support_email',['value'=>'help@example.com','expected_version'=>0])->assertOk();
        $this->putJson('/api/v1/admin/settings/app/support_email',['value'=>'new@example.com','expected_version'=>0])->assertStatus(422);
        $this->putJson('/api/v1/admin/settings/app/arbitrary_name',['value'=>'danger','expected_version'=>0])->assertStatus(422);
    }

    public function test_audit_log_access_and_permissions(): void
    {
        $this->getJson('/api/v1/admin/audit-logs')->assertOk();
        $this->getJson('/api/v1/admin/settings')->assertOk();
    }
}
