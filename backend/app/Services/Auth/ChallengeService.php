<?php
namespace App\Services\Auth;
use App\Domain\Auth\OtpPurpose;
use App\Domain\Auth\OTPHasher;
use App\Jobs\DeliverAuthOtp;
use App\Models\OtpChallenge;
use App\Models\AuthSecurityEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Closure;
final class ChallengeService {
    public function __construct(private readonly OTPHasher $hasher, private readonly \App\Services\SystemSettings $settings) {}
    /** Caller must normalize phone and validate input. No plaintext registration password is persisted. */
    public function start(string $phone, OtpPurpose $purpose, ?int $userId=null, ?array $payload=null): array {
        $lock=Cache::lock('otp:'.hash('sha256',$phone.'|'.$purpose->value),10);
        if(!$lock->get()) throw ValidationException::withMessages(['phone'=>'Please retry shortly.']);
        try {
            return DB::transaction(function()use($phone,$purpose,$userId,$payload){
                $last=OtpChallenge::where('phone_e164',$phone)->where('purpose',$purpose->value)->latest('created_at')->first();
                $min=(int)($this->settings->readForServer('auth','otp_cooldown_seconds') ?? config('auth_flows.phone_cooldown_seconds',120));
                if($last && $last->last_requested_at->greaterThan(now()->subSeconds($min))) throw ValidationException::withMessages(['phone'=>'Please wait before requesting another code.']);
                $daily=(int)OtpChallenge::where('phone_e164',$phone)->where('created_at','>=',now()->subDay())->sum('send_count');
                if($daily >= (int)config('auth_flows.otp_daily_send_limit',12)) throw ValidationException::withMessages(['phone'=>'Daily verification limit reached.']);
                // Only the latest active challenge for this phone/purpose may authenticate.
                OtpChallenge::where('phone_e164',$phone)->where('purpose',$purpose->value)
                    ->whereNull('consumed_at')->where('expires_at','>',now())
                    ->update(['state'=>'superseded','expires_at'=>now()]);
                $id=(string)Str::uuid();$code=$this->hasher->newCode();
                $challenge=OtpChallenge::create([
                    'id'=>$id,'phone_e164'=>$phone,'user_id'=>$userId,'purpose'=>$purpose->value,
                    'code_digest'=>$this->hasher->digest($id,1,$code),
                    'payload_ciphertext'=>$payload===null?null:Crypt::encryptString(json_encode($payload,JSON_THROW_ON_ERROR)),
                    'state'=>'queued','generation'=>1,'wrong_attempts'=>0,'send_count'=>1,
                    'last_requested_at'=>now(),'expires_at'=>now()->addSeconds((int)($this->settings->readForServer('auth','otp_expiry_seconds') ?? config('auth_flows.otp_expiry_seconds',600))),
                ]);
                DB::afterCommit(fn()=>DeliverAuthOtp::dispatch($id,1,Crypt::encryptString($code)));
                return $this->publicState($challenge);
            });
        } finally { $lock->release(); }
    }
    /** Create an already-delivered fixed challenge for local browser testing only. */
    public function startLocalDemo(string $phone, OtpPurpose $purpose, string $code): array {
        abort_unless(app()->environment('local'),404);
        if(!preg_match('/^\d{6}$/',$code)) throw new \LogicException('Local demo OTP must contain exactly 6 digits.');
        return DB::transaction(function()use($phone,$purpose,$code){
            OtpChallenge::where('phone_e164',$phone)->where('purpose',$purpose->value)
                ->whereNull('consumed_at')->update(['state'=>'superseded','expires_at'=>now()]);
            $id=(string)Str::uuid();
            $challenge=OtpChallenge::create([
                'id'=>$id,'phone_e164'=>$phone,'purpose'=>$purpose->value,
                'code_digest'=>$this->hasher->digest($id,1,$code),'state'=>'accepted',
                'generation'=>1,'wrong_attempts'=>0,'send_count'=>1,'last_requested_at'=>now(),
                'expires_at'=>now()->addSeconds((int)($this->settings->readForServer('auth','otp_expiry_seconds') ?? config('auth_flows.otp_expiry_seconds',600))),
            ]);
            return $this->publicState($challenge)+['demo'=>true];
        });
    }
    /** Refresh the same local demo challenge without contacting a provider. */
    public function resendLocalDemo(string $id, string $code): array {
        abort_unless(app()->environment('local'),404);
        if(!preg_match('/^\d{6}$/',$code)) throw new \LogicException('Local demo OTP must contain exactly 6 digits.');
        return DB::transaction(function()use($id,$code){
            $challenge=OtpChallenge::whereKey($id)->lockForUpdate()->first();
            if(!$challenge||$challenge->consumed_at||$challenge->expires_at->isPast())throw ValidationException::withMessages(['challenge_id'=>'Verification request is no longer valid.']);
            $generation=(int)$challenge->generation+1;
            $challenge->fill(['generation'=>$generation,'code_digest'=>$this->hasher->digest($challenge->id,$generation,$code),'state'=>'accepted','wrong_attempts'=>0,'send_count'=>(int)$challenge->send_count+1,'last_requested_at'=>now(),'expires_at'=>now()->addSeconds((int)($this->settings->readForServer('auth','otp_expiry_seconds') ?? config('auth_flows.otp_expiry_seconds',600)))]);
            $challenge->save();
            return $this->publicState($challenge)+['demo'=>true];
        });
    }
    public function resend(string $id): array {
        return DB::transaction(function()use($id){
            $c=OtpChallenge::whereKey($id)->lockForUpdate()->first();
            if(!$c || $c->consumed_at || $c->expires_at->isPast() || $c->wrong_attempts >= (int)config('auth_flows.otp_wrong_attempts',5)) throw ValidationException::withMessages(['challenge_id'=>'Verification request is no longer valid.']);
            if($c->last_requested_at->greaterThan(now()->subSeconds((int)config('auth_flows.otp_cooldown_seconds',30)))) throw ValidationException::withMessages(['challenge_id'=>'Resend available after cooldown.']);
            if($c->send_count >= 3) throw ValidationException::withMessages(['challenge_id'=>'Resend limit reached.']);
            if(!in_array($c->state,['queued','accepted','failed'],true)) throw ValidationException::withMessages(['challenge_id'=>'Verification request is not active.']);
            $daily=(int)OtpChallenge::where('phone_e164',$c->phone_e164)->where('created_at','>=',now()->subDay())->sum('send_count');
            if($daily >= (int)config('auth_flows.otp_daily_send_limit',12)) throw ValidationException::withMessages(['challenge_id'=>'Daily verification limit reached.']);
            $code=$this->hasher->newCode();$gen=(int)$c->generation+1;
            $c->fill(['generation'=>$gen,'code_digest'=>$this->hasher->digest($c->id,$gen,$code),
                'send_count'=>(int)$c->send_count+1,'state'=>'queued','last_requested_at'=>now()]);
            $c->save();
            DB::afterCommit(fn()=>DeliverAuthOtp::dispatch($id,$gen,Crypt::encryptString($code)));
            return $this->publicState($c);
        });
    }
    public function consume(string $id, string $otp, OtpPurpose $purpose, Closure $onSuccess): mixed {
        return DB::transaction(function()use($id,$otp,$purpose,$onSuccess){
            $c=OtpChallenge::whereKey($id)->lockForUpdate()->first();
            if(!$c || $c->purpose!==$purpose->value || $c->consumed_at || $c->expires_at->isPast()) throw ValidationException::withMessages(['otp'=>'Invalid or expired code.']);
            if($c->wrong_attempts >= (int)config('auth_flows.otp_wrong_attempts',5)) abort(429,'Verification locked.');
            // A queued or failed delivery must never yield an authenticated session.
            if($c->state !== 'accepted') throw ValidationException::withMessages(['otp'=>'Verification code is not ready. Please retry delivery.']);
            if(!$this->hasher->matches($c->id,(int)$c->generation,$otp,$c->code_digest)) {
                $c->wrong_attempts=(int)$c->wrong_attempts+1;
                if($c->wrong_attempts >= (int)config('auth_flows.otp_wrong_attempts',5)) $c->state='locked';
                $c->save();
                // Return an error sentinel and throw AFTER transaction commit, preserving the wrong-attempt count.
                return $c->state==='locked' ? ['otp_locked'=>true] : ['otp_error'=>'Invalid code.'];
            }
            $result=$onSuccess($c);
            $c->state='consumed';$c->consumed_at=now();$c->payload_ciphertext=null;$c->save();
            return $result;
        });
    }
    public function publicState(OtpChallenge $c): array {
        return ['challenge_id'=>$c->id,'expires_at'=>$c->expires_at->toIso8601String(),
            'resend_after_seconds'=>(int)config('auth_flows.otp_cooldown_seconds',30),'delivery_status'=>'queued'];
    }
    public function status(string $id): array {
        $c=OtpChallenge::find($id);
        if(!$c || $c->consumed_at || $c->expires_at->isPast()) return ['status'=>'pending'];
        return ['status'=>in_array($c->state,['accepted','failed','queued','locked'],true)?$c->state:'pending',
            'delivery_status'=>in_array($c->state,['accepted','failed','queued'],true)?$c->state:'pending'];
    }
}
