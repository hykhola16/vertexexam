<?php
namespace Tests\Feature;
use App\Domain\Auth\OTPHasher;
use App\Models\AuthDeviceSession;
use App\Models\OtpChallenge;
use App\Models\PasswordResetGrant;
use App\Models\User;
use App\Services\Auth\BrowserSessionCookies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
final class AuthenticationFlowTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void {parent::setUp();Queue::fake();}
    private function setCode(string $id,string $code='123456'): void {
        $c=OtpChallenge::findOrFail($id);
        $c->code_digest=app(OTPHasher::class)->digest($c->id,(int)$c->generation,$code);
        $c->state='accepted'; $c->save();
    }
    private function registration(string $phone='9876543210'): array {
        $r=$this->postJson('/api/v1/auth/register/start',[
            'name'=>'Test Student','phone'=>$phone,'email'=>null,'password'=>'secure-password-ABC-23',
            'password_confirmation'=>'secure-password-ABC-23','accepted_terms'=>true,
            'locale'=>'hi',
        ])->assertStatus(202)->json('data');
        $this->setCode($r['challenge_id']);
        return $r;
    }
    public function test_registration_verifies_mobile_otp_and_issues_token(): void {
        $r=$this->registration();
        $this->assertSame(0,User::count());
        $v=$this->postJson('/api/v1/auth/register/verify',['challenge_id'=>$r['challenge_id'],'otp'=>'123456','device_name'=>'pixel'])
            ->assertOk()->json('data');
        $this->assertNotEmpty($v['access_token']);
        $user=User::firstOrFail();
        $this->assertSame('+919876543210',$user->phone_e164);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertSame(1,AuthDeviceSession::count());
        $this->assertTrue(Hash::check('secure-password-ABC-23',$user->password));
        $this->postJson('/api/v1/auth/register/verify',['challenge_id'=>$r['challenge_id'],'otp'=>'123456'])->assertStatus(422);
    }
    public function test_pending_email_does_not_reserve_unverified_email_identifier():void {
        $r=$this->postJson('/api/v1/auth/register/start',[
            'name'=>'Phone Verified Student','phone'=>'9876543244',
            'email'=>'Someone@Example.com','password'=>'secure-password-ABC-23',
            'password_confirmation'=>'secure-password-ABC-23','accepted_terms'=>true,
        ])->assertStatus(202)->json('data');
        $this->setCode($r['challenge_id']);
        $this->postJson('/api/v1/auth/register/verify',['challenge_id'=>$r['challenge_id'],'otp'=>'123456'])->assertOk();
        $user=User::firstOrFail();
        $this->assertNull($user->email);
        $this->assertSame('someone@example.com',$user->pending_email);
        $this->assertNull($user->email_verified_at);
    }
    public function test_wrong_otp_increments_counter_even_when_response_is_validation_error(): void {
        $r=$this->registration('9123456781');
        for($i=0;$i<4;$i++) $this->postJson('/api/v1/auth/register/verify',['challenge_id'=>$r['challenge_id'],'otp'=>'999999'])->assertStatus(422);
        $this->postJson('/api/v1/auth/register/verify',['challenge_id'=>$r['challenge_id'],'otp'=>'999999'])->assertStatus(429);
        $c=OtpChallenge::findOrFail($r['challenge_id']);
        $this->assertSame(5,(int)$c->wrong_attempts);
        $this->postJson('/api/v1/auth/register/verify',['challenge_id'=>$r['challenge_id'],'otp'=>'123456'])->assertStatus(429);
    }
    public function test_password_login_and_logout(): void {
        $user=User::create(['name'=>'Existing','phone_e164'=>'+919123456789','phone_verified_at'=>now(),
            'email'=>'existing@example.com','password'=>'passwordABC123','status'=>'active']);
        $login=$this->postJson('/api/v1/auth/login/password',['identifier'=>'9123456789','password'=>'passwordABC123'])->assertOk()->json('data');
        $this->withToken($login['access_token'])->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id',$user->id);
        $this->withToken($login['access_token'])->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens',['id'=>(int)strtok($login['access_token'],'|')]);
        app('auth')->forgetGuards();
        $this->withToken($login['access_token'])->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
    public function test_bearer_api_does_not_require_csrf_for_a_stateful_browser_origin():void {
        $user=User::create(['name'=>'Browser Admin','phone_e164'=>'+919123456788','phone_verified_at'=>now(),
            'email'=>'browser-admin@example.com','password'=>'passwordABC123','status'=>'active']);
        $origin=['Origin'=>'http://localhost','Referer'=>'http://localhost/admin-panel'];
        $login=$this->withHeaders($origin)->postJson('/api/v1/auth/login/password',[
            'identifier'=>'9123456788','password'=>'passwordABC123','device_name'=>'admin-browser',
        ])->assertOk()->json('data');
        $this->withHeaders($origin)->withToken($login['access_token'])->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.id',$user->id);
        $this->withHeaders($origin)->withToken($login['access_token'])->postJson('/api/v1/auth/logout')
            ->assertOk();
    }
    public function test_browser_session_survives_refresh_with_csrf_protected_token_rotation():void {
        $user=User::create(['name'=>'Persistent Browser Student','phone_e164'=>'+919123456787','phone_verified_at'=>now(),
            'email'=>'persistent@example.com','email_verified_at'=>now(),'password'=>'passwordABC123','status'=>'active']);
        $login=$this->withHeader('X-Vertex-Session-Scope','student')->postJson('/api/v1/auth/login/password',[
            'identifier'=>'9123456787','password'=>'passwordABC123','device_name'=>'student-browser',
        ])->assertOk();
        $oldToken=$login->json('data.access_token');
        $cookies=collect($login->baseResponse->headers->getCookies());
        $session=$cookies->first(fn($cookie)=>$cookie->getName()===BrowserSessionCookies::STUDENT_SESSION_COOKIE);
        $csrf=$cookies->first(fn($cookie)=>$cookie->getName()===BrowserSessionCookies::STUDENT_CSRF_COOKIE);
        $this->assertNotNull($session);$this->assertNotNull($csrf);
        $this->assertTrue($session->isHttpOnly());$this->assertFalse($csrf->isHttpOnly());
        $this->assertSame('strict',$session->getSameSite());

        $this->withCredentials()->withUnencryptedCookies([
            BrowserSessionCookies::STUDENT_SESSION_COOKIE=>$session->getValue(),
            BrowserSessionCookies::STUDENT_CSRF_COOKIE=>$csrf->getValue(),
        ])->postJson('/api/v1/auth/browser/restore',['device_name'=>'student-browser'])
            ->assertStatus(419);

        $restored=$this->withHeader('X-XSRF-TOKEN',$csrf->getValue())
            ->postJson('/api/v1/auth/browser/restore',['device_name'=>'student-browser'])
            ->assertOk()->json('data');
        $this->assertNotEmpty($restored['access_token']);
        $this->assertNotSame($oldToken,$restored['access_token']);
        app('auth')->forgetGuards();
        $this->withToken($oldToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
        app('auth')->forgetGuards();
        $this->withToken($restored['access_token'])->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.id',$user->id);
        $this->assertSame(1,AuthDeviceSession::where('user_id',$user->id)->count());
    }
    public function test_passwordless_login_and_password_reset_grant(): void {
        $user=User::create(['name'=>'Existing','phone_e164'=>'+919876543211','phone_verified_at'=>now(),
            'password'=>'old-password-123','status'=>'active']);
        $r=$this->postJson('/api/v1/auth/login/otp/start',['phone'=>'9876543211'])->assertStatus(202)->json('data');
        $this->setCode($r['challenge_id']);
        $login=$this->postJson('/api/v1/auth/login/otp/verify',['challenge_id'=>$r['challenge_id'],'otp'=>'123456'])->assertOk()->json('data');
        $this->assertNotEmpty($login['access_token']);
        // A new OTP purpose is a separate challenge with a distinct code and grant.
        $reset=$this->postJson('/api/v1/auth/password/forgot',['phone'=>'9876543211'])->assertStatus(202)->json('data');
        $this->setCode($reset['challenge_id']);
        $grant=$this->postJson('/api/v1/auth/password/verify',['challenge_id'=>$reset['challenge_id'],'otp'=>'123456'])->assertOk()->json('data');
        $this->assertSame(1,PasswordResetGrant::count());
        $this->postJson('/api/v1/auth/password/reset',['reset_token'=>$grant['reset_token'],
            'password'=>'new-password-456','password_confirmation'=>'new-password-456'])->assertOk();
        $this->assertTrue(Hash::check('new-password-456',$user->fresh()->password));
        $this->withToken($login['access_token'])->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/password/reset',['reset_token'=>$grant['reset_token'],
            'password'=>'new-password-789','password_confirmation'=>'new-password-789'])->assertStatus(422);
    }
    public function test_unknown_phone_does_not_reveal_registration_status_on_otp_login(): void {
        $r=$this->postJson('/api/v1/auth/login/otp/start',['phone'=>'9876543219'])->assertStatus(202)->json('data');
        $this->assertSame(0,OtpChallenge::count());
        $this->assertNotEmpty($r['challenge_id']);
        $this->postJson('/api/v1/auth/login/otp/verify',['challenge_id'=>$r['challenge_id'],'otp'=>'123456'])->assertStatus(422);
    }
    public function test_registered_phone_cannot_be_registered_twice(): void {
        $this->registration();
        $this->postJson('/api/v1/auth/register/start',['name'=>'Second','phone'=>'9876543210',
            'password'=>'password-123','password_confirmation'=>'password-123','accepted_terms'=>true])->assertStatus(422);
    }
}
