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
        config()->set('services.msg91.otp_component','body_1');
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
            return $req->hasHeader('authkey','fixture-key-do-not-use') &&
                $req['payload']['template']['name']==='vertex_register_otp' &&
                $req['payload']['template']['to_and_components'][0]['components']['body_1']['value']==='123456';
        });
        $this->assertDatabaseHas('otp_delivery_attempts',['challenge_id'=>$id,'status'=>'accepted','provider_request_id'=>'req-fixture']);
    }
}
