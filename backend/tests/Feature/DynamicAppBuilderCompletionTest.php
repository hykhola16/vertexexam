<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\DynamicApp\BuilderCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Run on real Laravel + migrations with php artisan test --filter=DynamicAppBuilderCompletionTest. */
final class DynamicAppBuilderCompletionTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp():void {parent::setUp();$this->seed(RolePermissionSeeder::class);}

    private function actor(string $role='super_admin'):void
    {
        static $n=5100;$n++;
        $user=User::query()->create(['name'=>'VDAE Completion '.$n,
            'phone_e164'=>'+9197'.str_pad((string)$n,8,'0',STR_PAD_LEFT),'status'=>'active']);
        $user->roles()->attach(Role::query()->where('slug',$role)->firstOrFail());
        Sanctum::actingAs($user,['admin']);
    }

    public function test_all_27_future_screens_have_v2_per_component_settings_and_are_staged_only():void
    {
        $this->actor();
        foreach(BuilderCatalog::screens() as $entry){
            if($entry['screenId']==='HOME')continue;
            $doc=BuilderCatalog::defaultDocument($entry['screenId']);
            $this->assertSame(2,$doc['schemaVersion']);
            $this->assertArrayHasKey('visibilityRule',$doc['widgets'][0]);
            $this->getJson('/api/v1/admin/dynamic-app/builder/screens/'.$entry['screenId'])
                ->assertOk()->assertJsonPath('data.publishable',false);
        }
        $this->assertSame(0,DB::table('app_releases')->count());
    }

    public function test_save_v2_design_and_reject_unsafe_fields_and_protected_player_visibility():void
    {
        $this->actor();
        $doc=BuilderCatalog::defaultDocument('WEAKNESS');
        $doc['widgets'][0]['content']['titleHi']='मेरे कमजोर टॉपिक्स';
        $doc['widgets'][0]['style']['variant']='outlined';
        $doc['widgets'][0]['visibilityRule']['audience']='premium';
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/WEAKNESS/draft',[
            'expected_revision'=>0,'document'=>$doc])->assertOk()->assertJsonPath('data.revision',1);
        $this->getJson('/api/v1/admin/dynamic-app/builder/screens/WEAKNESS')
            ->assertJsonPath('data.document.widgets.0.style.variant','outlined');
        $bad=$doc;$bad['widgets'][0]['style']['onClick']='alert(1)';
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/WEAKNESS/draft',[
            'expected_revision'=>1,'document'=>$bad])->assertUnprocessable();
        $player=BuilderCatalog::defaultDocument('PLAYER');
        $player['widgets'][0]['visibilityRule']['audience']='premium';
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/PLAYER/draft',[
            'expected_revision'=>0,'document'=>$player])->assertUnprocessable();
    }

    public function test_reusable_style_templates_are_permissioned_and_allowlisted():void
    {
        $this->getJson('/api/v1/admin/dynamic-app/builder/templates')->assertUnauthorized();
        $this->actor();
        $style=BuilderCatalog::defaultDocument('WEAKNESS')['widgets'][0]['style'];
        $this->postJson('/api/v1/admin/dynamic-app/builder/templates',[
            'name'=>'Learning blue','style'=>$style])->assertOk()->assertJsonPath('data.id',1);
        $this->getJson('/api/v1/admin/dynamic-app/builder/templates')->assertOk()
            ->assertJsonPath('data.templates.0.name','Learning blue');
        $unsafe=$style;$unsafe['eval']='javascript';
        $this->postJson('/api/v1/admin/dynamic-app/builder/templates',[
            'name'=>'Unsafe','style'=>$unsafe])->assertUnprocessable();
        $this->deleteJson('/api/v1/admin/dynamic-app/builder/templates/1')->assertOk();
        $this->assertNotNull(DB::table('app_builder_style_templates')->first()->archived_at);
    }

    public function test_media_assets_are_private_and_not_added_to_public_release():void
    {
        Storage::fake('local');
        $this->actor();
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO3/qWkAAAAASUVORK5CYII=');
        $file=UploadedFile::fake()->createWithContent('test.png',$png);
        $this->post('/api/v1/admin/dynamic-app/builder/media',[
            'name'=>'Safe PNG','image'=>$file],['Accept'=>'application/json'])
            ->assertOk()->assertJsonPath('data.status','private_design_asset_only');
        $this->getJson('/api/v1/admin/dynamic-app/builder/media')->assertOk()
            ->assertJsonCount(1,'data.media');
        $this->get('/api/v1/admin/dynamic-app/builder/media/1/image')->assertOk();
        $this->assertSame(0,DB::table('app_releases')->count());
        $this->deleteJson('/api/v1/admin/dynamic-app/builder/media/1')->assertOk();
        $this->get('/api/v1/admin/dynamic-app/builder/media/1/image')->assertNotFound();
    }

    public function test_unprivileged_admin_cannot_create_style_or_media():void
    {
        $this->actor('system_operator');
        $style=BuilderCatalog::defaultDocument('WEAKNESS')['widgets'][0]['style'];
        $this->postJson('/api/v1/admin/dynamic-app/builder/templates',[
            'name'=>'Unsafe permission','style'=>$style])->assertForbidden();
        $this->postJson('/api/v1/admin/dynamic-app/builder/media',[])->assertForbidden();
    }
}
