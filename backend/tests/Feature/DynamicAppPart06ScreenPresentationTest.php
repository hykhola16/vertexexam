<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\DynamicApp\BuilderCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Requires Composer, SQLite/MySQL migrations and actual Laravel test execution. */
final class DynamicAppPart06ScreenPresentationTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp():void {parent::setUp();$this->seed(RolePermissionSeeder::class);}
    private function login(string $role='super_admin'):void
    {
        static $number=6300;$number++;
        $user=User::query()->create(['name'=>'VDAE Screen '.$number,
            'phone_e164'=>'+9198'.str_pad((string)$number,8,'0',STR_PAD_LEFT),'status'=>'active']);
        $user->roles()->attach(Role::query()->where('slug',$role)->firstOrFail());
        Sanctum::actingAs($user,['admin']);
    }
    private function draft(string $screen='WEAKNESS'):void
    {
        $doc=BuilderCatalog::defaultDocument($screen);
        $doc['settings']['titleHi']='परीक्षा तैयारी';
        $doc['widgets'][0]['content']['subtitleHi']='सुरक्षित विवरण';
        $doc['widgets'][0]['dataSource']=$doc['widgets'][0]['dataSource'];
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/'.$screen.'/draft',[
            'expected_revision'=>0,'document'=>$doc])->assertOk()->assertJsonPath('data.revision',1);
    }
    private function publish(string $screen,int $expected):void
    {
        $this->postJson('/api/v1/admin/dynamic-app/builder/presentations/'.$screen.'/publish',[
            'expected_revision'=>1,'expected_active_version'=>$expected,
            'reason'=>'Reviewed native presentation only'])->assertOk()
            ->assertJsonPath('data.activeReleaseVersion',$expected+1);
    }
    public function test_no_public_bundle_until_published_and_old_clients_incompatible():void
    {
        $this->getJson('/api/v2/app/presentations/manifest?app_version_code=39&capabilities=screen_widgets.v3')
            ->assertOk()->assertJsonPath('data.available',false);
        $this->login();$this->draft();$this->publish('WEAKNESS',0);
        $this->getJson('/api/v2/app/presentations/manifest?app_version_code=37&capabilities=screen_shell.v1')
            ->assertJsonPath('data.available',false);
        $this->getJson('/api/v2/app/presentations/manifest?app_version_code=39&capabilities=screen_widgets.v3')
            ->assertJsonPath('data.available',true)->assertJsonPath('data.releaseVersion',1);
        $response=$this->get('/api/v2/app/presentations/bundle?release=1&app_version_code=39&capabilities=screen_widgets.v3');
        $response->assertOk();
        $this->assertSame(hash('sha256',$response->getContent()),$response->headers->get('X-VDAE-SHA256'));
        $this->assertStringContainsString('परीक्षा तैयारी',$response->getContent());
        $this->assertStringContainsString('dataSource',$response->getContent());
        $this->assertStringNotContainsString('mediaId',$response->getContent());
        $this->assertStringContainsString('visibilityRule',$response->getContent());
    }
    public function test_publish_permission_stale_version_protection_and_protected_player():void
    {
        $this->login();$this->draft();
        // Protected PLAYER cannot publish until it has a saved draft; its widget content never goes public.
        $this->postJson('/api/v1/admin/dynamic-app/builder/presentations/PLAYER/publish',[
            'expected_revision'=>1,'expected_active_version'=>0,'reason'=>'Save a draft first'])->assertUnprocessable();
        $this->publish('WEAKNESS',0);
        $this->postJson('/api/v1/admin/dynamic-app/builder/presentations/WEAKNESS/publish',[
            'expected_revision'=>1,'expected_active_version'=>0,'reason'=>'Stale version blocked'])
            ->assertUnprocessable();
    }
    public function test_rollback_creates_new_version_without_ever_exposing_saved_draft():void
    {
        $this->login();$this->draft('WEAKNESS');$this->publish('WEAKNESS',0);
        $this->draft('ANALYTICS');$this->publish('ANALYTICS',1);
        $this->postJson('/api/v1/admin/dynamic-app/builder/presentations/rollback',[
            'source_version'=>1,'expected_active_version'=>2,'reason'=>'Restore reviewed previous presentation'])
            ->assertOk()->assertJsonPath('data.activeReleaseVersion',3);
        $this->getJson('/api/v2/app/presentations/bundle?release=2&app_version_code=39&capabilities=screen_widgets.v3')
            ->assertStatus(409);
        $response=$this->getJson('/api/v2/app/presentations/bundle?release=3&app_version_code=39&capabilities=screen_widgets.v3');
        $response->assertOk();
        $this->assertArrayNotHasKey('ANALYTICS',$response->json('screens'));
    }
}
