<?php
namespace App\Http\Controllers\Api\V1;
use App\Domain\Auth\OtpPurpose;
use App\Domain\Auth\PhoneNormalizer;
use App\Models\AuthDeviceSession;
use App\Models\PasswordResetGrant;
use App\Models\User;
use App\Models\UserExamPreference;
use App\Models\Exam;
use App\Models\AuthSecurityEvent;
use App\Services\Auth\ChallengeService;
use App\Services\Auth\SessionIssuer;
use App\Services\Auth\EmailVerificationService;
use App\Services\Auth\BrowserSessionCookies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
final class AuthController extends Controller {
    public function __construct(private readonly ChallengeService $challenges,private readonly SessionIssuer $sessions,
        private readonly BrowserSessionCookies $browserCookies) {}
    private function phone(string $raw): string {
        try {return PhoneNormalizer::indianMobile($raw);}catch(\InvalidArgumentException){throw ValidationException::withMessages(['phone'=>'Invalid Indian mobile number.']);}
    }
    private function challengeResponse(array $r): JsonResponse {return response()->json(['ok'=>true,'data'=>$r],202);}
    private function verified(mixed $out, Request $request): JsonResponse {
        if(is_array($out) && !empty($out['otp_locked'])) abort(429,'Too many verification attempts.');
        if(is_array($out) && isset($out['otp_error'])) throw ValidationException::withMessages(['otp'=>$out['otp_error']]);
        $response=response()->json(['ok'=>true,'data'=>$out]);
        return is_array($out) && isset($out['access_token'])
            ? $this->browserCookies->attach($response,(string)$out['access_token'],$request)
            : $response;
    }
    public function registerStart(Request $request): JsonResponse {
        $d=$request->validate([
            'name'=>'required|string|min:2|max:160','phone'=>'required|string|max:25',
            'email'=>'nullable|email:rfc|max:191','password'=>'required|string|min:8|max:128|confirmed',
            'exam_slug'=>['nullable','alpha_dash','max:80',Rule::exists('exams','slug')->where('status','published')],'locale'=>'sometimes|in:hi,en',
            'accepted_terms'=>'required|accepted',
        ]);
        $phone=$this->phone($d['phone']);
        if(User::where('phone_e164',$phone)->exists()) throw ValidationException::withMessages(['phone'=>'Account exists. Please sign in.']);
        // Optional email is only a CLAIM, not a verified account identifier yet.
        // Never let an unverified registration reserve someone else's unique email.
        $payload=['name'=>trim($d['name']),'email'=>isset($d['email'])?strtolower($d['email']):null,
            'password_hash'=>Hash::make($d['password']),'exam_slug'=>$d['exam_slug']??null,'locale'=>$d['locale']??'hi',
            'terms_accepted_at'=>now()->format('Y-m-d H:i:s')];
        return $this->challengeResponse($this->challenges->start($phone,OtpPurpose::Registration,null,$payload));
    }
    public function registerVerify(Request $request): JsonResponse {
        $d=$request->validate(['challenge_id'=>'required|uuid','otp'=>'required|digits:6','device_name'=>'sometimes|string|max:100']);
        $result=$this->challenges->consume($d['challenge_id'],$d['otp'],OtpPurpose::Registration,function($challenge)use($request,$d){
            $data=json_decode(Crypt::decryptString($challenge->payload_ciphertext),true,512,JSON_THROW_ON_ERROR);
            if(User::where('phone_e164',$challenge->phone_e164)->exists()) throw ValidationException::withMessages(['phone'=>'Already registered.']);
            $user=User::create(['name'=>$data['name'],'phone_e164'=>$challenge->phone_e164,'phone_verified_at'=>now(),
                'email'=>null,'pending_email'=>$data['email'],'password'=>$data['password_hash'],'locale'=>$data['locale'],'status'=>'active']);
            if(!empty($data['exam_slug'])) {
                $exam=Exam::where('slug',$data['exam_slug'])->where('status','published')->first();
                if(!$exam)throw ValidationException::withMessages(['exam_slug'=>'Selected exam is no longer available.']);
                UserExamPreference::create(['user_id'=>$user->id,'exam_id'=>$exam->id,
                    'exam_slug'=>$exam->slug,'is_primary'=>true]);
            }
            DB::table('user_consents')->insert(['user_id'=>$user->id,'consent_type'=>'terms_and_privacy',
                'document_version'=>(string)config('auth_flows.terms_version','2026-11'),
                'accepted_at'=>$data['terms_accepted_at'],'created_at'=>now(),'updated_at'=>now()]);
            return $this->sessions->create($user,$request,$d['device_name']??'android');
        });
        return $this->verified($result,$request);
    }
    public function passwordLogin(Request $request): JsonResponse {
        $d=$request->validate(['identifier'=>'required|string|max:191','password'=>'required|string','device_name'=>'sometimes|string|max:100']);
        $identifier=trim($d['identifier']);
        $normalized=null;
        try {$normalized=PhoneNormalizer::indianMobile($identifier);}catch(\InvalidArgumentException){}
        $user=$normalized ? User::where('phone_e164',$normalized)->first() : User::where('email',strtolower($identifier))->first();
        if(!$user || (!$normalized && !$user->email_verified_at) || !$user->password || !Hash::check($d['password'],$user->password) || $user->status!=='active' || !$user->phone_verified_at) {
            AuthSecurityEvent::create(['user_id'=>$user?->id,'event_type'=>'password_login_failed',
                'phone_fingerprint'=>hash_hmac('sha256',$identifier,(string)config('app.key')),
                'ip_address'=>$request->ip()]);
            throw ValidationException::withMessages(['identifier'=>'Invalid credentials.']);
        }
        $session=$this->sessions->create($user,$request,$d['device_name']??'android');
        return $this->browserCookies->attach(response()->json(['ok'=>true,'data'=>$session]),$session['access_token'],$request);
    }
    private function userChallengeStart(Request $request,OtpPurpose $purpose): JsonResponse {
        $d=$request->validate(['phone'=>'required|string|max:25']);
        $phone=$this->phone($d['phone']);
        $user=User::where('phone_e164',$phone)->where('status','active')->whereNotNull('phone_verified_at')->first();
        // Never reveal whether a phone exists to OTP-login/password-reset initiators.
        if(!$user) return $this->challengeResponse(['challenge_id'=>(string)Str::uuid(),'expires_at'=>now()->addMinutes(10)->toIso8601String(),
            'resend_after_seconds'=>30,'delivery_status'=>'queued']);
        return $this->challengeResponse($this->challenges->start($phone,$purpose,$user->id));
    }
    public function loginOtpStart(Request $request): JsonResponse{return $this->userChallengeStart($request,OtpPurpose::Login);}
    public function forgotPassword(Request $request): JsonResponse{return $this->userChallengeStart($request,OtpPurpose::PasswordReset);}
    public function resend(Request $request): JsonResponse {
        $d=$request->validate(['challenge_id'=>'required|uuid']);
        return $this->challengeResponse($this->challenges->resend($d['challenge_id']));
    }
    public function status(Request $request): JsonResponse {
        $d=$request->validate(['challenge_id'=>'required|uuid']);
        return response()->json(['ok'=>true,'data'=>$this->challenges->status($d['challenge_id'])]);
    }
    public function loginOtpVerify(Request $request): JsonResponse {
        $d=$request->validate(['challenge_id'=>'required|uuid','otp'=>'required|digits:6','device_name'=>'sometimes|string|max:100']);
        $result=$this->challenges->consume($d['challenge_id'],$d['otp'],OtpPurpose::Login,function($c)use($request,$d){
            $user=User::whereKey($c->user_id)->where('status','active')->whereNotNull('phone_verified_at')->first();
            if(!$user) throw ValidationException::withMessages(['otp'=>'Invalid verification state.']);
            return $this->sessions->create($user,$request,$d['device_name']??'android');
        });
        return $this->verified($result,$request);
    }
    public function passwordVerify(Request $request): JsonResponse {
        $d=$request->validate(['challenge_id'=>'required|uuid','otp'=>'required|digits:6']);
        $result=$this->challenges->consume($d['challenge_id'],$d['otp'],OtpPurpose::PasswordReset,function($c){
            $user=User::whereKey($c->user_id)->where('status','active')->first();
            if(!$user) throw ValidationException::withMessages(['otp'=>'Invalid verification state.']);
            $token=bin2hex(random_bytes(32));
            PasswordResetGrant::where('user_id',$user->id)->whereNull('consumed_at')->update(['consumed_at'=>now()]);
            PasswordResetGrant::create(['id'=>(string)Str::uuid(),'user_id'=>$user->id,'token_digest'=>hash('sha256',$token),
                'expires_at'=>now()->addSeconds((int)config('auth_flows.reset_grant_expiry_seconds',300))]);
            return ['reset_token'=>$token,'expires_in_seconds'=>(int)config('auth_flows.reset_grant_expiry_seconds',300)];
        });
        return $this->verified($result,$request);
    }
    public function passwordComplete(Request $request): JsonResponse {
        $d=$request->validate(['reset_token'=>'required|string|size:64', 'password'=>'required|string|min:8|max:128|confirmed']);
        DB::transaction(function()use($d){
            $grant=PasswordResetGrant::where('token_digest',hash('sha256',$d['reset_token']))->lockForUpdate()->first();
            if(!$grant || $grant->consumed_at || $grant->expires_at->isPast()) throw ValidationException::withMessages(['reset_token'=>'Invalid or expired reset token.']);
            $user=User::whereKey($grant->user_id)->lockForUpdate()->firstOrFail();
            $user->password=Hash::make($d['password']);$user->save();
            $user->tokens()->delete();AuthDeviceSession::where('user_id',$user->id)->delete();
            $grant->consumed_at=now();$grant->save();
            // A password reset invalidates all other grants and pending login/reset OTPs.
            PasswordResetGrant::where('user_id',$user->id)->whereNull('consumed_at')->update(['consumed_at'=>now()]);
            \App\Models\OtpChallenge::where('user_id',$user->id)->whereIn('purpose',['login','password_reset'])
                ->whereNull('consumed_at')->update(['state'=>'superseded','expires_at'=>now()]);
        });
        $response=response()->json(['ok'=>true,'message'=>'Password updated. Sign in again.']);
        $this->browserCookies->clear($response,$request);
        return $response;
    }
    public function emailVerifyStart(Request $request,EmailVerificationService $emails):JsonResponse {
        $d=$request->validate(['email'=>'required|email:rfc|max:191']);
        return response()->json(['ok'=>true,'data'=>$emails->start($request->user(),$d['email'])],202);
    }
    public function emailVerifyComplete(Request $request,EmailVerificationService $emails):JsonResponse {
        $d=$request->validate(['challenge_id'=>'required|uuid','otp'=>'required|digits:6']);
        $result=$emails->verify($request->user(),$d['challenge_id'],$d['otp']);
        return $this->verified($result,$request);
    }
    public function restoreBrowserSession(Request $request): JsonResponse {
        abort_unless($request->attributes->get('browser_cookie_auth')===true,401,'Browser session unavailable.');
        $d=$request->validate(['device_name'=>'sometimes|string|max:100']);
        $oldTokenId=$this->currentTokenId($request);
        $session=$this->sessions->create($request->user(),$request,$d['device_name']??'vertex-web-restored');
        if($oldTokenId){
            AuthDeviceSession::where('personal_access_token_id',$oldTokenId)->where('user_id',$request->user()->id)->delete();
            $request->user()->tokens()->whereKey($oldTokenId)->delete();
        }
        return $this->browserCookies->attach(response()->json(['ok'=>true,'data'=>$session]),$session['access_token'],$request);
    }
    public function me(Request $request): JsonResponse {
        $user=$request->user();
        return response()->json(['ok'=>true,'data'=>[
            'id'=>$user->id,'name'=>$user->name,'phone_e164'=>$user->phone_e164,'email'=>$user->email,
            'locale'=>$user->locale,'status'=>$user->status,'phone_verified_at'=>$user->phone_verified_at,
            'email_verified_at'=>$user->email_verified_at,'pending_email'=>$user->pending_email,
            'avatar_url'=>$user->avatar_path ? '/api/v1/auth/me/avatar?v='.((int) optional($user->avatar_updated_at)->timestamp) : null,
            'avatar_size'=>$user->avatar_size,
            'address_completed'=>DB::table('gsm_student_addresses')->where('user_id',$user->id)->exists(),
            'exam_preferences'=>UserExamPreference::where('user_id',$user->id)->pluck('exam_slug'),
        ]]);
    }
    public function uploadAvatar(Request $request): JsonResponse {
        $request->validate(['avatar'=>'required|file|image|mimes:jpg,jpeg,png,webp|max:10240']);
        if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            return response()->json(['ok'=>false,'error'=>'AVATAR_PROCESSING_UNAVAILABLE'],503);
        }
        $bytes=file_get_contents($request->file('avatar')->getRealPath());
        $info=@getimagesizefromstring($bytes ?: '');
        if (!$info || $info[0]<1 || $info[1]<1 || $info[0]*$info[1]>50000000) {
            return response()->json(['ok'=>false,'error'=>'INVALID_AVATAR_IMAGE'],422);
        }
        $source=@imagecreatefromstring($bytes);
        if (!$source) return response()->json(['ok'=>false,'error'=>'INVALID_AVATAR_IMAGE'],422);
        $side=min(imagesx($source),imagesy($source));
        $x=(int)((imagesx($source)-$side)/2);$y=(int)((imagesy($source)-$side)/2);
        $canvas=imagecreatetruecolor(512,512);
        imagealphablending($canvas,false);imagesavealpha($canvas,true);
        imagecopyresampled($canvas,$source,0,0,$x,$y,512,512,$side,$side);
        imagedestroy($source);
        $encoded=false;
        foreach ([84,78,72,66,60] as $quality) {
            ob_start();imagewebp($canvas,null,$quality);$candidate=ob_get_clean();
            if (is_string($candidate) && strlen($candidate)<=204800) {$encoded=$candidate;break;}
        }
        imagedestroy($canvas);
        if (!is_string($encoded)) return response()->json(['ok'=>false,'error'=>'AVATAR_TOO_LARGE_AFTER_COMPRESSION'],422);
        $user=$request->user();$path='profile-avatars/'.$user->id.'/'.\Illuminate\Support\Str::uuid().'.webp';
        \Illuminate\Support\Facades\Storage::disk('local')->put($path,$encoded);
        $old=$user->avatar_path;
        $user->avatar_path=$path;$user->avatar_size=strlen($encoded);$user->avatar_updated_at=now();$user->save();
        if ($old && $old!==$path) \Illuminate\Support\Facades\Storage::disk('local')->delete($old);
        return response()->json(['ok'=>true,'data'=>['avatar_url'=>'/api/v1/auth/me/avatar?v='.$user->avatar_updated_at->timestamp,'avatar_size'=>$user->avatar_size]]);
    }
    public function avatar(Request $request) {
        $user=$request->user();
        abort_unless($user->avatar_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($user->avatar_path),404);
        return response()->file(\Illuminate\Support\Facades\Storage::disk('local')->path($user->avatar_path),[
            'Content-Type'=>'image/webp','Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff']);
    }
    public function deleteAvatar(Request $request): JsonResponse {
        $user=$request->user();$old=$user->avatar_path;
        $user->avatar_path=null;$user->avatar_size=null;$user->avatar_updated_at=null;$user->save();
        if($old) \Illuminate\Support\Facades\Storage::disk('local')->delete($old);
        return response()->json(['ok'=>true,'data'=>['deleted'=>true]]);
    }
    public function updateMe(Request $request): JsonResponse {
        $d=$request->validate(['name'=>'sometimes|required|string|min:2|max:160','locale'=>'sometimes|in:hi,en']);
        $request->user()->fill($d)->save();
        return $this->me($request);
    }
    public function preferences(Request $request): JsonResponse {
        $d=$request->validate(['exam_slug'=>['required','alpha_dash','max:80',Rule::exists('exams','slug')->where('status','published')]]);
        $exam=Exam::where('slug',$d['exam_slug'])->where('status','published')->firstOrFail();
        DB::transaction(function()use($request,$exam){
            UserExamPreference::where('user_id',$request->user()->id)->delete();
            UserExamPreference::create(['user_id'=>$request->user()->id,'exam_id'=>$exam->id,
                'exam_slug'=>$exam->slug,'is_primary'=>true]);
        });
        return $this->me($request);
    }
    public function requestDeletion(Request $request): JsonResponse {
        $d=$request->validate(['password'=>'required|string','confirm_deletion'=>'required|accepted']);
        $user=$request->user();
        if(!$user->password || !Hash::check($d['password'],$user->password)) throw ValidationException::withMessages(['password'=>'Reauthentication failed.']);
        DB::transaction(function()use($user){
            $locked=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if($locked->status!=='active') throw ValidationException::withMessages(['account'=>'Account unavailable.']);
            DB::table('account_deletion_requests')->insert(['user_id'=>$locked->id,'status'=>'pending','requested_at'=>now(),
                'created_at'=>now(),'updated_at'=>now()]);
            $locked->status='deletion_requested';$locked->save();
            $locked->tokens()->delete();AuthDeviceSession::where('user_id',$locked->id)->delete();
        });
        // Request accepted; final deletion of financial/legal records follows reviewed retention rules.
        $response=response()->json(['ok'=>true,'status'=>'deletion_requested']);
        $this->browserCookies->clear($response,$request);
        return $response;
    }
    private function currentTokenId(Request $request): ?int {
        $token=$request->user()?->currentAccessToken();
        return $token && method_exists($token,'getKey') ? (int)$token->getKey() : null;
    }
    public function logout(Request $request): JsonResponse {
        $id=$this->currentTokenId($request);
        if($id){AuthDeviceSession::where('personal_access_token_id',$id)->where('user_id',$request->user()->id)->delete();$request->user()->currentAccessToken()->delete();}
        $response=response()->json(['ok'=>true,'message'=>'Signed out']);
        $this->browserCookies->clear($response,$request);
        return $response;
    }
    public function sessions(Request $request): JsonResponse {
        $items=AuthDeviceSession::where('user_id',$request->user()->id)->orderByDesc('created_at')->get(['id','personal_access_token_id','device_name','last_seen_at','created_at']);
        return response()->json(['ok'=>true,'data'=>$items->map(fn($s)=>['id'=>$s->id,'device_name'=>$s->device_name,'last_seen_at'=>$s->last_seen_at,'current'=>$s->personal_access_token_id===$this->currentTokenId($request)])->values()]);
    }
    public function revokeSession(Request $request,int $session): JsonResponse {
        $s=AuthDeviceSession::where('user_id',$request->user()->id)->whereKey($session)->firstOrFail();
        $request->user()->tokens()->whereKey($s->personal_access_token_id)->delete();$s->delete();
        return response()->json(['ok'=>true,'message'=>'Session revoked']);
    }
}
