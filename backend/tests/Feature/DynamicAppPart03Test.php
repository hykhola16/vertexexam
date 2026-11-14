<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class DynamicAppPart03Test extends TestCase
{
    use RefreshDatabase;

    private function document(): array
    {
        return json_decode(file_get_contents(resource_path('vdae/home_default.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    private function login(string $role = 'super_admin'): User
    {
        static $index = 0;
        $index++;
        $user = User::query()->create([
            'name' => $role.' '.$index,
            'phone_e164' => '+9198'.str_pad((string)$index, 8, '0', STR_PAD_LEFT),
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('slug', $role)->firstOrFail());
        Sanctum::actingAs($user, ['admin']);
        return $user;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function save(array $doc, int $expected = 0): void
    {
        $this->putJson('/api/v1/admin/dynamic-app/screens/HOME/draft', [
            'expected_revision' => $expected, 'document' => $doc,
        ])->assertOk()->assertJsonPath('data.draftRevision', $expected + 1);
    }

    private function publish(int $draft, int $live): void
    {
        $this->postJson('/api/v1/admin/dynamic-app/publish', [
            'expected_revision' => $draft,
            'expected_active_version' => $live,
            'reason' => 'QA reviewed Android HOME layout',
        ])->assertOk()->assertJsonPath('data.activeReleaseVersion', $live + 1);
    }

    private function clientQuery(array $caps = null, int $version = 36): array
    {
        return ['app_version_code' => $version,
            'capabilities' => implode(',', $caps ?? $this->document()['requiredCapabilities'])];
    }

    public function test_drafts_are_private_and_public_has_no_release_before_publish(): void
    {
        $this->getJson('/api/v1/admin/dynamic-app/screens')->assertUnauthorized();
        $this->login();
        $this->getJson('/api/v1/admin/dynamic-app/screens/HOME')->assertOk()
            ->assertJsonPath('data.draftRevision', 0)->assertJsonPath('data.isDraftSaved', false);
        $this->save($this->document());
        $this->getJson('/api/v2/app/manifest?'.http_build_query($this->clientQuery()))
            ->assertOk()->assertJsonPath('data.available', false);
        $this->assertSame(0, DB::table('app_releases')->count());
    }

    public function test_cannot_publish_without_special_permission(): void
    {
        $this->login('content_manager');
        $this->save($this->document());
        $this->postJson('/api/v1/admin/dynamic-app/publish', [
            'expected_revision' => 1, 'expected_active_version' => 0,
            'reason' => 'Unauthorized publishing attempt',
        ])->assertForbidden();
        $this->assertSame(0, DB::table('app_releases')->count());
    }

    public function test_publish_is_immutable_and_public_api_requires_compatible_renderer(): void
    {
        $this->login();
        $doc = $this->document();
        $this->save($doc);
        $this->publish(1, 0);
        $params = $this->clientQuery();
        $manifest = $this->getJson('/api/v2/app/manifest?'.http_build_query($params))
            ->assertOk()->assertJsonPath('data.available', true)
            ->assertJsonPath('data.releaseVersion', 1);
        $released = $this->getJson('/api/v2/app/screens/HOME?'.http_build_query($params + ['release' => 1]))
            ->assertOk()->assertJsonPath('revision', 1)->assertJsonPath('screenId', 'HOME');
        $this->assertSame(hash('sha256', $released->getContent()), trim((string)$released->headers->get('ETag'), '"'));
        $this->getJson('/api/v2/app/screens/HOME?'.http_build_query($params + ['release' => 1]),
            ['If-None-Match' => $released->headers->get('ETag')])->assertStatus(304);
        $this->getJson('/api/v2/app/manifest?'.http_build_query($this->clientQuery(['hero.v1'])))
            ->assertJsonPath('data.available', false);
        $this->getJson('/api/v2/app/manifest?'.http_build_query($this->clientQuery(null, 35)))
            ->assertJsonPath('data.available', false);
        $this->putJson('/api/v1/admin/dynamic-app/screens/HOME/draft', [
            'expected_revision' => 0, 'document' => $doc,
        ])->assertStatus(422);
        $this->postJson('/api/v1/admin/dynamic-app/publish', [
            'expected_revision' => 1, 'expected_active_version' => 0, 'reason' => 'Stale publish attempt',
        ])->assertStatus(422);
        $this->assertSame(1, DB::table('app_releases')->count());
        $this->assertTrue(AuditLog::query()->where('action', 'dynamic_app.published')->exists());
        $this->assertStringNotContainsString('published_by', $released->getContent());
    }

    public function test_malicious_components_actions_and_native_workflow_removal_are_rejected(): void
    {
        $this->login();
        $doc = $this->document();
        $doc['layout']['children'][0]['unexpectedHtml'] = '<script>alert(1)</script>';
        $this->postJson('/api/v1/admin/dynamic-app/validate', ['document' => $doc])->assertStatus(422);
        $doc = $this->document();
        $doc['layout']['children'][3]['children'][0]['action']['route'] = 'PAYMENT';
        $this->putJson('/api/v1/admin/dynamic-app/screens/HOME/draft', [
            'expected_revision' => 0, 'document' => $doc,
        ])->assertStatus(422);
        $doc = $this->document();
        unset($doc['layout']['children'][1]);
        $doc['layout']['children'] = array_values($doc['layout']['children']);
        $this->postJson('/api/v1/admin/dynamic-app/validate', ['document' => $doc])->assertStatus(422);
        $doc = $this->document();
        $doc['requiredCapabilities'][] = 'execute_kotlin.v1';
        $this->postJson('/api/v1/admin/dynamic-app/validate', ['document' => $doc])->assertStatus(422);
        $this->assertSame(0, DB::table('app_screens')->count());
    }

    public function test_rollback_creates_new_release_and_stale_manifest_cannot_read_old_document(): void
    {
        $this->login();
        $doc = $this->document();
        $this->save($doc);
        $this->publish(1, 0);
        $doc['layout']['children'][0]['titleEn'] = 'Changed for QA';
        $this->save($doc, 1);
        $this->publish(2, 1);
        $this->postJson('/api/v1/admin/dynamic-app/rollback', [
            'source_version' => 1, 'expected_active_version' => 2,
            'reason' => 'Revert layout after QA issue',
        ])->assertOk()->assertJsonPath('data.activeReleaseVersion', 3);
        $this->assertSame(3, DB::table('app_releases')->count());
        $params = $this->clientQuery();
        $this->getJson('/api/v2/app/screens/HOME?'.http_build_query($params + ['release' => 2]))
            ->assertStatus(409)->assertJsonPath('error', 'release_changed');
        $this->getJson('/api/v2/app/screens/HOME?'.http_build_query($params + ['release' => 3]))
            ->assertOk()->assertJsonPath('revision', 3)
            ->assertJsonPath('layout.children.0.titleEn', $this->document()['layout']['children'][0]['titleEn']);
        $this->assertTrue(AuditLog::query()->where('action', 'dynamic_app.rolled_back')->exists());
    }
}
