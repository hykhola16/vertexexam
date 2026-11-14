<?php
namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\DynamicApp\BuilderCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Requires real Laravel database and dependencies; must run in staging before release. */
final class DynamicAppPart06AdvancedV4Test extends TestCase
{
    use RefreshDatabase;
    protected function setUp():void{parent::setUp();$this->seed(RolePermissionSeeder::class);}
    private function login():void {
        $user=User::query()->create(['name'=>'VDAE V4 Test','phone_e164'=>'+919700000046','status'=>'active']);
        $user->roles()->attach(Role::query()->where('slug','super_admin')->firstOrFail());
        Sanctum::actingAs($user,['admin']);
    }
    private function draft(string $screen):void {
        $doc=BuilderCatalog::defaultDocument($screen);
        $doc['settings']['accent']='teal';
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/'.$screen.'/draft',
            ['expected_revision'=>0,'document'=>$doc])->assertOk();
    }
    public function test_approved_widget_visibility_data_order_and_protected_theme():void {
        $this->login();$this->draft('WEAKNESS');
        $this->postJson('/api/v1/admin/dynamic-app/builder/presentations/WEAKNESS/publish',
            ['expected_revision'=>1,'expected_active_version'=>0,'reason'=>'Reviewed widget presentation'])->assertOk();
        $this->draft('PLAYER');
        $this->postJson('/api/v1/admin/dynamic-app/builder/presentations/PLAYER/publish',
            ['expected_revision'=>1,'expected_active_version'=>1,'reason'=>'Reviewed protected theme only'])->assertOk();
        $manifest=$this->getJson('/api/v2/app/presentations/manifest?app_version_code=39&capabilities=screen_widgets.v3');
        $manifest->assertOk()->assertJsonPath('data.releaseVersion',2);
        $this->getJson('/api/v2/app/presentations/manifest?app_version_code=37&capabilities=screen_shell.v1')
            ->assertJsonPath('data.available',false);
        $release=$this->getJson('/api/v2/app/presentations/bundle?release=2&app_version_code=39&capabilities=screen_widgets.v3');
        $release->assertOk()->assertJsonPath('schemaVersion',4)
            ->assertJsonPath('screens.PLAYER.mode','protected')
            ->assertJsonPath('screens.PLAYER.widgets',[])
            ->assertJsonPath('screens.WEAKNESS.mode','widgets');
        $this->assertArrayHasKey('visibilityRule',$release->json('screens.WEAKNESS.widgets.0'));
        $this->assertArrayHasKey('dataSource',$release->json('screens.WEAKNESS.widgets.0'));
    }
    public function test_historic_v3_bundle_is_rejected_consistently_by_manifest_and_download():void {
        $this->login();
        $this->draft('WEAKNESS');
        $this->postJson('/api/v1/admin/dynamic-app/builder/presentations/WEAKNESS/publish',
            ['expected_revision'=>1,'expected_active_version'=>0,'reason'=>'Publish test presentation release'])->assertOk();
        // Simulate an immutable historical V3 record after an upgrade to the V4 renderer.
        // Manifest and bundle MUST both refuse it rather than letting download bypass the gate.
        $historic=json_encode(['schemaVersion'=>3,'minAppVersionCode'=>38,'screens'=>[]],JSON_THROW_ON_ERROR);
        \Illuminate\Support\Facades\DB::table('app_presentation_bundle_releases')
            ->where('version',1)->update(['document_json'=>$historic,
                'bytes'=>strlen($historic),'sha256'=>hash('sha256',$historic)]);
        $query='?app_version_code=39&capabilities=screen_widgets.v3';
        $this->getJson('/api/v2/app/presentations/manifest'.$query)
            ->assertOk()->assertJsonPath('data.available',false);
        $this->getJson('/api/v2/app/presentations/bundle?release=1&app_version_code=39&capabilities=screen_widgets.v3')
            ->assertStatus(409)->assertJsonPath('error','release_incompatible');
    }
    public function test_unpublished_asset_cannot_be_fetched():void {
        $this->get('/api/v2/app/presentations/assets/42/'.str_repeat('a',64))->assertNotFound();
    }
    public function test_protected_draft_preview_single_use():void {
        $this->login();$this->draft('OTP');
        $ticket=$this->postJson('/api/v1/admin/dynamic-app/preview/issue',['screenId'=>'OTP'])
            ->assertOk()->json('data.code');
        $body=['code'=>$ticket,'app_version_code'=>39,'capabilities'=>'screen_widgets.v3'];
        $this->postJson('/api/v2/app/preview/redeem',$body)->assertOk()
            ->assertJsonPath('data.screenId','OTP')
            ->assertJsonPath('data.previewBundle.screens.OTP.mode','protected');
        $this->postJson('/api/v2/app/preview/redeem',$body)->assertNotFound();
    }
}
