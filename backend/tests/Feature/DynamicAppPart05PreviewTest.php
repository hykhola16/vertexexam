<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class DynamicAppPart05PreviewTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(RolePermissionSeeder::class); }

    private function actor(string $role = 'super_admin'): void
    {
        static $n = 7100; $n++;
        $user = User::query()->create(['name' => 'Preview '.$n,
            'phone_e164' => '+9196'.str_pad((string)$n, 8, '0', STR_PAD_LEFT), 'status' => 'active']);
        $user->roles()->attach(Role::query()->where('slug', $role)->firstOrFail());
        Sanctum::actingAs($user, ['admin']);
    }

    private function draft(): void
    {
        $doc = json_decode(file_get_contents(resource_path('vdae/home_default.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->putJson('/api/v1/admin/dynamic-app/screens/HOME/draft', [
            'expected_revision' => 0, 'document' => $doc,
        ])->assertOk();
    }

    private function query(string $code): array
    {
        $doc = json_decode(file_get_contents(resource_path('vdae/home_default.json')), true, 512, JSON_THROW_ON_ERROR);
        return ['code' => $code, 'app_version_code' => 36,
            'capabilities' => implode(',', $doc['requiredCapabilities'])];
    }

    public function test_no_public_draft_without_admin_issued_code(): void
    {
        $this->postJson('/api/v1/admin/dynamic-app/preview/issue', ['screenId' => 'HOME'])->assertUnauthorized();
        $this->postJson('/api/v2/app/preview/redeem', $this->query('VDAE-'.str_repeat('a', 32)))
            ->assertNotFound();
        $this->assertSame(0, DB::table('app_preview_tickets')->count());
    }

    public function test_read_only_admin_cannot_issue_preview_code(): void
    {
        $this->actor('system_operator');
        $this->postJson('/api/v1/admin/dynamic-app/preview/issue', ['screenId' => 'HOME'])
            ->assertForbidden();
    }

    public function test_preview_code_is_one_time_and_does_not_publish_draft(): void
    {
        $this->actor();
        $this->draft();
        $response = $this->postJson('/api/v1/admin/dynamic-app/preview/issue', ['screenId'=>'HOME'])
            ->assertOk()->assertJsonPath('data.draftRevision', 1);
        $code = $response->json('data.code');
        $this->assertMatchesRegularExpression('/^VDAE-[a-f0-9]{32}$/', $code);
        $this->postJson('/api/v2/app/preview/redeem', $this->query($code))
            ->assertOk()->assertJsonPath('data.document.screenId','HOME');
        $this->postJson('/api/v2/app/preview/redeem', $this->query($code))->assertNotFound();
        $this->assertSame(0,DB::table('app_releases')->count());
        $this->assertSame(1,DB::table('app_preview_tickets')->whereNotNull('consumed_at')->count());
    }

    public function test_preview_expiry_and_incompatible_renderer_are_blocked(): void
    {
        $this->actor();
        $this->draft();
        $code = $this->postJson('/api/v1/admin/dynamic-app/preview/issue', ['screenId'=>'HOME'])
            ->assertOk()->json('data.code');
        $wrong = $this->query($code);
        $wrong['app_version_code'] = 35;
        $this->postJson('/api/v2/app/preview/redeem', $wrong)->assertStatus(409);
        $this->postJson('/api/v2/app/preview/redeem', $this->query($code))->assertNotFound();
        $code2 = $this->postJson('/api/v1/admin/dynamic-app/preview/issue', ['screenId'=>'HOME'])
            ->assertOk()->json('data.code');
        DB::table('app_preview_tickets')->where('code_hash', hash('sha256',$code2))
            ->update(['expires_at'=>now()->subMinute()]);
        $this->postJson('/api/v2/app/preview/redeem', $this->query($code2))->assertNotFound();
    }
}
