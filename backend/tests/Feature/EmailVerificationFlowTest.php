<?php
namespace Tests\Feature;
use App\Domain\Auth\OTPHasher;
use App\Models\EmailVerificationChallenge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
final class EmailVerificationFlowTest extends TestCase {
    use RefreshDatabase;
    protected function setUp():void{parent::setUp();Queue::fake();}
    public function test_verified_mobile_user_can_verify_optional_email_and_use_it_for_login():void {
        $user=User::create(['name'=>'Student','phone_e164'=>'+919876543212','phone_verified_at'=>now(),
            'password'=>'securepassword123','status'=>'active']);
        $login=$this->postJson('/api/v1/auth/login/password',['identifier'=>'9876543212','password'=>'securepassword123'])
            ->assertOk()->json('data');
        $response=$this->withToken($login['access_token'])->postJson('/api/v1/auth/email-verification/start',
            ['email'=>'Student@example.com'])->assertStatus(202)->json('data');
        $c=EmailVerificationChallenge::findOrFail($response['challenge_id']);
        $c->code_digest=app(OTPHasher::class)->digest($c->id,1,'987123');$c->state='accepted';$c->save();
        $this->withToken($login['access_token'])->postJson('/api/v1/auth/email-verification/verify',
            ['challenge_id'=>$c->id,'otp'=>'987123'])->assertOk()->assertJsonPath('data.email','student@example.com');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->postJson('/api/v1/auth/login/password',['identifier'=>'student@example.com','password'=>'securepassword123'])->assertOk();
        $this->withToken($login['access_token'])->postJson('/api/v1/auth/email-verification/verify',
            ['challenge_id'=>$c->id,'otp'=>'987123'])->assertStatus(422);
    }
    public function test_fifth_wrong_email_verification_is_throttled_and_persisted():void {
        $user=User::create(['name'=>'Student','phone_e164'=>'+919876543214','phone_verified_at'=>now(),
            'password'=>'securepassword123','status'=>'active']);
        $login=$this->postJson('/api/v1/auth/login/password',['identifier'=>'9876543214','password'=>'securepassword123'])
            ->assertOk()->json('data');
        $res=$this->withToken($login['access_token'])->postJson('/api/v1/auth/email-verification/start',
            ['email'=>'test@example.com'])->assertStatus(202)->json('data');
        $challenge=EmailVerificationChallenge::findOrFail($res['challenge_id']);
        $challenge->code_digest=app(OTPHasher::class)->digest($challenge->id,1,'987123');
        $challenge->state='accepted';$challenge->save();
        for($i=0;$i<4;$i++) $this->withToken($login['access_token'])->postJson('/api/v1/auth/email-verification/verify',
            ['challenge_id'=>$challenge->id,'otp'=>'111111'])->assertStatus(422);
        $this->withToken($login['access_token'])->postJson('/api/v1/auth/email-verification/verify',
            ['challenge_id'=>$challenge->id,'otp'=>'111111'])->assertStatus(429);
        $this->assertSame(5,(int)$challenge->fresh()->wrong_attempts);
        $this->assertSame('locked',$challenge->fresh()->state);
    }
    public function test_unaccepted_delivery_cannot_prove_email_ownership():void {
        $user=User::create(['name'=>'Student','phone_e164'=>'+919876543213','phone_verified_at'=>now(),
            'password'=>'securepassword123','status'=>'active']);
        $login=$this->postJson('/api/v1/auth/login/password',['identifier'=>'9876543213','password'=>'securepassword123'])
            ->assertOk()->json('data');
        $res=$this->withToken($login['access_token'])->postJson('/api/v1/auth/email-verification/start',
            ['email'=>'new@example.com'])->assertStatus(202)->json('data');
        $this->withToken($login['access_token'])->postJson('/api/v1/auth/email-verification/verify',
            ['challenge_id'=>$res['challenge_id'],'otp'=>'123456'])->assertStatus(422);
        $this->assertNull($user->fresh()->email);
    }
}
