<?php
namespace Tests\Feature;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Jobs\Billing\ProcessBillingEvent;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
final class IntegrationSettingsPhase08Test extends TestCase {
    use RefreshDatabase;
    protected function setUp():void {
        parent::setUp();$this->seed(RolePermissionSeeder::class);
        $u=User::create(['name'=>'Admin','phone_e164'=>'+919800000011','email'=>'admin@example.test','status'=>'active']);
        $u->roles()->attach(Role::where('slug','super_admin')->firstOrFail());Sanctum::actingAs($u,['admin']);
    }
    public function test_sensitive_credentials_mask_and_live_confirmation():void {
        $uri='/api/v1/admin/integrations/settings/cashfree/';
        $this->putJson($uri.'environment',['value'=>'production','expected_version'=>0,'confirm_live'=>true])->assertStatus(422);
        $this->putJson($uri.'production_app_id',['value'=>'test_only_client_id','expected_version'=>0])->assertOk()->assertJsonPath('data.value',null);
        $this->putJson($uri.'production_secret',['value'=>'test_only_secret','expected_version'=>0])->assertOk()->assertJsonPath('data.value',null);
        $this->putJson($uri.'production_webhook_secret',['value'=>'test_only_webhook_secret','expected_version'=>0])->assertOk()->assertJsonPath('data.value',null);
        $this->putJson($uri.'environment',['value'=>'production','expected_version'=>0])->assertStatus(422);
        $this->putJson($uri.'environment',['value'=>'production','expected_version'=>0,'confirm_live'=>true])->assertOk();
        $this->getJson('/api/v1/admin/integrations')->assertOk()->assertDontSee('test_only_secret');
        $this->assertStringNotContainsString('test_only_secret',json_encode(SystemSetting::where('namespace','cashfree')->where('key','production_secret')->firstOrFail()->value));
        $this->putJson('/api/v1/admin/settings/cashfree/environment',['value'=>'sandbox','expected_version'=>1])->assertStatus(403);
    }
    public function test_read_only_operator_cannot_rotate_secrets_or_send_tests():void {
        $u=User::create(['name'=>'Operator','phone_e164'=>'+919800000022','status'=>'active']);
        $u->roles()->attach(Role::where('slug','system_operator')->firstOrFail());Sanctum::actingAs($u,['admin']);
        $this->getJson('/api/v1/admin/integrations')->assertOk();
        $this->putJson('/api/v1/admin/integrations/settings/mail/smtp_password',['value'=>'not_real','expected_version'=>0])->assertForbidden();
        $this->postJson('/api/v1/admin/integrations/whatsapp/test',['message_variable'=>'test','confirm_opt_in'=>true])->assertForbidden();
    }
    public function test_smtp_test_requires_verified_admin_email():void {
        $this->postJson('/api/v1/admin/integrations/smtp/test',[])->assertStatus(422);
    }
    public function test_msg91_cannot_be_enabled_before_all_four_templates_and_namespace_are_configured():void {
        $this->putJson('/api/v1/admin/integrations/settings/auth/msg91_enabled',[
            'value'=>'true','expected_version'=>0,
        ])->assertStatus(422)->assertJsonValidationErrors('value');
    }
    public function test_whatsapp_test_requires_verified_admin_phone():void {
        $this->postJson('/api/v1/admin/integrations/whatsapp/test',['message_variable'=>'My opted-in test','confirm_opt_in'=>true])->assertStatus(422);
    }
    public function test_admin_can_test_each_configured_otp_template_without_creating_an_auth_challenge():void {
        $admin=auth()->user();$admin->phone_verified_at=now();$admin->save();
        config()->set('services.msg91.enabled',true);
        config()->set('services.msg91.auth_key','fixture-key-do-not-use');
        config()->set('services.msg91.integrated_number','919000000000');
        config()->set('services.msg91.template_namespace','fixture_namespace');
        config()->set('services.msg91.login_template','vertex_login');
        config()->set('services.msg91.otp_component','body_1');
        config()->set('services.msg91.otp_button_enabled',true);
        config()->set('services.msg91.otp_button_component','button_1');
        Http::fake(['control.msg91.com/*'=>Http::response(['status'=>'success','hasError'=>false,'request_id'=>'otp-test-request'])]);
        $this->postJson('/api/v1/admin/integrations/whatsapp/otp-test',[
            'purpose'=>'login','confirm_opt_in'=>true,
        ])->assertOk()->assertJsonPath('data.purpose','login')
            ->assertJsonPath('data.request_id','otp-test-request')->assertJsonMissingPath('data.otp');
        Http::assertSent(fn($request)=>$request['payload']['template']['name']==='vertex_login' &&
            $request['payload']['template']['namespace']==='fixture_namespace' &&
            isset($request['payload']['template']['to_and_components'][0]['components']['button_1']));
        $this->assertDatabaseCount('otp_challenges',0);
        $this->assertDatabaseHas('integration_activity_logs',['provider'=>'msg91','action'=>'otp_template_test','status'=>'accepted']);
    }
    public function test_retry_requires_failed_provider_event_and_never_directly_grants_access():void {
        Queue::fake();
        $id=DB::table('billing_provider_events')->insertGetId(['provider'=>'cashfree','event_key_hash'=>hash('sha256','fixture'),
            'event_type'=>'PAYMENT_SUCCESS_WEBHOOK','reference'=>'vx_'.str_repeat('a',32),'status'=>'dead_letter','created_at'=>now(),'updated_at'=>now()]);
        $url='/api/v1/admin/integrations/webhook-events/'.$id.'/retry';
        $this->postJson($url,['reason'=>'Investigated failed provider event'])->assertOk()->assertJsonPath('data.status','queued');
        Queue::assertPushed(ProcessBillingEvent::class,1);
        $this->postJson($url,['reason'=>'Attempt double queue'])->assertStatus(422);
    }
}
