<?php
namespace Tests\Feature;
use App\Domain\Auth\OTPHasher;
use App\Jobs\DeliverAuthOtp;
use App\Models\OtpChallenge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
final class OtpDeliveryTest extends TestCase {
    use RefreshDatabase;
    public function test_msg91_payload_uses_approved_template_and_does_not_expose_auth_key(): void {
        config()->set('services.msg91.enabled',true);
        config()->set('services.msg91.auth_key','fixture-key-do-not-use');
        config()->set('services.msg91.integrated_number','919000000000');
        config()->set('services.msg91.registration_template','vertex_register_otp');
        config()->set('services.msg91.template_namespace','fixture_namespace');
        config()->set('services.msg91.otp_component','body_1');
        config()->set('services.msg91.otp_button_enabled',true);
        config()->set('services.msg91.otp_button_component','button_1');
        Http::fake(['control.msg91.com/*'=>Http::response(['status'=>'success','hasError'=>false,'request_id'=>'req-fixture'])]);
        $id='11111111-1111-4111-8111-111111111111';
        OtpChallenge::create(['id'=>$id,'phone_e164'=>'+919876543210','purpose'=>'registration',
            'code_digest'=>app(OTPHasher::class)->digest($id,1,'123456'),
            'state'=>'queued','generation'=>1,'wrong_attempts'=>0,'send_count'=>1,
            'last_requested_at'=>now(),'expires_at'=>now()->addMinutes(10)]);
        $job=new DeliverAuthOtp($id,1,Crypt::encryptString('123456'));
        $job->handle(app(\App\Domain\Auth\Contracts\OtpDeliveryProvider::class),
            app(\App\Services\Integrations\RuntimeIntegrationConfig::class),
            app(\App\Services\Integrations\IntegrationActivity::class));
        $this->assertSame('accepted',OtpChallenge::find($id)->state);
        Http::assertSent(function($req){
            return $req->url()==='https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/' &&
                $req->hasHeader('authkey','fixture-key-do-not-use') &&
                $req['payload']['template']['name']==='vertex_register_otp' &&
                $req['payload']['messaging_product']==='whatsapp' &&
                $req['payload']['template']['namespace']==='fixture_namespace' &&
                $req['payload']['template']['to_and_components'][0]['components']['body_1']['value']==='123456' &&
                $req['payload']['template']['to_and_components'][0]['components']['button_1']===
                    ['subtype'=>'url','type'=>'text','value'=>'123456'];
        });
        $this->assertDatabaseHas('otp_delivery_attempts',['challenge_id'=>$id,'status'=>'accepted','provider_request_id'=>'req-fixture']);
    }
    public function test_each_auth_purpose_uses_its_own_approved_template():void {
        config()->set('services.msg91.enabled',true);
        config()->set('services.msg91.auth_key','fixture-key-do-not-use');
        config()->set('services.msg91.integrated_number','919000000000');
        config()->set('services.msg91.template_namespace','fixture_namespace');
        config()->set('services.msg91.otp_component','body_1');
        config()->set('services.msg91.otp_button_enabled',false);
        $templates=['registration'=>'vertex_registration','login'=>'vertex_login',
            'password_reset'=>'vertex_password_reset','gsm_supporter'=>'vertex_gsm'];
        foreach($templates as $purpose=>$template)config()->set('services.msg91.'.match($purpose){
            'registration'=>'registration_template','login'=>'login_template',
            'password_reset'=>'password_reset_template','gsm_supporter'=>'gsm_template'},$template);
        Http::fake(['control.msg91.com/*'=>Http::response(['status'=>'success','hasError'=>false,'request_id'=>'req-fixture'])]);
        $position=0;
        foreach($templates as $purpose=>$template){
            $position++;$id=sprintf('11111111-1111-4111-8111-%012d',$position);$otp=(string)(123450+$position);
            OtpChallenge::create(['id'=>$id,'phone_e164'=>'+919876543210','purpose'=>$purpose,
                'code_digest'=>app(OTPHasher::class)->digest($id,1,$otp),'state'=>'queued','generation'=>1,
                'wrong_attempts'=>0,'send_count'=>1,'last_requested_at'=>now(),'expires_at'=>now()->addMinutes(10)]);
            (new DeliverAuthOtp($id,1,Crypt::encryptString($otp)))->handle(
                app(\App\Domain\Auth\Contracts\OtpDeliveryProvider::class),
                app(\App\Services\Integrations\RuntimeIntegrationConfig::class),
                app(\App\Services\Integrations\IntegrationActivity::class));
        }
        $requests=Http::recorded()->map(fn($pair)=>$pair[0]);
        $this->assertCount(4,$requests);
        $this->assertSame(array_values($templates),$requests->map(fn($request)=>
            $request['payload']['template']['name'])->all());
        foreach($requests as $request){
            $components=$request['payload']['template']['to_and_components'][0]['components'];
            $this->assertArrayHasKey('body_1',$components);
            $this->assertArrayNotHasKey('button_1',$components);
        }
    }
}
