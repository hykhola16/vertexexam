<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\DynamicApp\BuilderCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Integration tests run with composer-installed Laravel + SQLite/MySQL test database. */
final class DynamicAppBuilderPart04Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp():void {parent::setUp();$this->seed(RolePermissionSeeder::class);}

    private function login(string $role='super_admin'):void
    {
        static $number=4000;
        $number++;
        $user=User::query()->create(['name'=>'Builder '.$number,'phone_e164'=>'+9198'.str_pad((string)$number,8,'0',STR_PAD_LEFT),'status'=>'active']);
        $user->roles()->attach(Role::query()->where('slug',$role)->firstOrFail());
        Sanctum::actingAs($user,['admin']);
    }

    public function test_registry_is_permissioned_and_has_exactly_28_routes():void
    {
        $this->getJson('/api/v1/admin/dynamic-app/builder/catalog')->assertUnauthorized();
        $this->login('content_manager');
        $response=$this->getJson('/api/v1/admin/dynamic-app/builder/catalog')->assertOk();
        $entries=$response->json('data.screens');
        $this->assertCount(28,$entries);
        $this->assertSame(1,count(array_filter($entries,fn($s)=>$s['nativePublishing'])));
    }

    public function test_staged_drafts_are_private_versioned_and_unpublishable():void
    {
        $this->login('content_manager');
        $doc=BuilderCatalog::defaultDocument('WEAKNESS');
        $this->getJson('/api/v1/admin/dynamic-app/builder/screens/WEAKNESS')->assertOk()
            ->assertJsonPath('data.revision',0)->assertJsonPath('data.publishable',false);
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/WEAKNESS/draft',[
            'expected_revision'=>0,'document'=>$doc,'note'=>'Initial design review',
        ])->assertOk()->assertJsonPath('data.revision',1);
        $this->getJson('/api/v1/admin/dynamic-app/builder/screens/WEAKNESS/revisions/1')->assertOk()
            ->assertJsonPath('data.document.screenId','WEAKNESS');
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/WEAKNESS/draft',[
            'expected_revision'=>0,'document'=>$doc,
        ])->assertUnprocessable();
        $this->postJson('/api/v1/admin/dynamic-app/publish',[
            'screenId'=>'WEAKNESS','expected_revision'=>1,'expected_active_version'=>0,
            'reason'=>'Try to publish unsupported screen',
        ])->assertForbidden();
        $this->assertSame(0,DB::table('app_releases')->count());
        $this->assertSame(1,DB::table('app_builder_draft_revisions')->count());
    }

    public function test_non_home_design_cannot_execute_actions_or_remove_required_player_slot():void
    {
        $this->login();$base=BuilderCatalog::defaultDocument('PLAYER');
        $bad=$base;$bad['widgets'][0]['visible']=false;
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/PLAYER/draft',[
            'expected_revision'=>0,'document'=>$bad,
        ])->assertUnprocessable();
        $bad=$base;$bad['settings']['apiUrl']='https://example.invalid';
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/PLAYER/draft',[
            'expected_revision'=>0,'document'=>$bad,
        ])->assertUnprocessable();
        $bad=$base;$bad['widgets'][]=['id'=>'execute_kotlin','visible'=>true];
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/PLAYER/draft',[
            'expected_revision'=>0,'document'=>$bad,
        ])->assertUnprocessable();
        $this->assertSame(0,DB::table('app_builder_drafts')->count());
    }

    public function test_read_only_operator_cannot_save_builder_drafts():void
    {
        $this->login('system_operator');
        $this->getJson('/api/v1/admin/dynamic-app/builder/catalog')->assertOk();
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/CENTER/draft',[
            'expected_revision'=>0,'document'=>BuilderCatalog::defaultDocument('CENTER'),
        ])->assertForbidden();
    }

    public function test_global_theme_and_navigation_are_staged_only_and_validated():void
    {
        $this->login();
        $theme=\App\Services\DynamicApp\BuilderGlobalSpecs::defaults('theme');
        $this->getJson('/api/v1/admin/dynamic-app/builder/globals/theme')->assertOk()->assertJsonPath('data.revision',0);
        $this->putJson('/api/v1/admin/dynamic-app/builder/globals/theme/draft',[
            'expected_revision'=>0,'document'=>$theme,
        ])->assertOk()->assertJsonPath('data.revision',1);
        $theme['tokens']['radiusDp']=64;
        $this->putJson('/api/v1/admin/dynamic-app/builder/globals/theme/draft',[
            'expected_revision'=>1,'document'=>$theme,
        ])->assertUnprocessable();
        $nav=\App\Services\DynamicApp\BuilderGlobalSpecs::defaults('navigation');
        $nav['items'][0]['visible']=false;
        $this->putJson('/api/v1/admin/dynamic-app/builder/globals/navigation/draft',[
            'expected_revision'=>0,'document'=>$nav,
        ])->assertUnprocessable();
        $this->assertSame(0,DB::table('app_releases')->count());
    }

    public function test_home_history_read_and_non_home_staging_do_not_change_public_manifest():void
    {
        $this->login();
        $home=json_decode(file_get_contents(resource_path('vdae/home_default.json')),true,512,JSON_THROW_ON_ERROR);
        $this->putJson('/api/v1/admin/dynamic-app/screens/HOME/draft',[
            'expected_revision'=>0,'document'=>$home,
        ])->assertOk();
        $this->getJson('/api/v1/admin/dynamic-app/screens/HOME/revisions/1')->assertOk()
            ->assertJsonPath('data.document.screenId','HOME');
        $this->getJson('/api/v1/admin/dynamic-app/screens/HOME/revisions/2')->assertNotFound();
        $this->putJson('/api/v1/admin/dynamic-app/builder/screens/RESULT/draft',[
            'expected_revision'=>0,'document'=>BuilderCatalog::defaultDocument('RESULT'),
        ])->assertOk();
        $this->assertSame(0,DB::table('app_releases')->count());
    }
}
