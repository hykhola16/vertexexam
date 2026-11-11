<?php
namespace App\Services\Auth;
use App\Domain\Auth\OTPHasher;
use App\Jobs\DeliverEmailVerification;
use App\Models\EmailVerificationChallenge;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class EmailVerificationService {
    public function __construct(private readonly OTPHasher $hasher) {}
    public function start(User $user,string $email):array {
        $email=strtolower(trim($email));
        if(!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>191)throw ValidationException::withMessages(['email'=>'Invalid email.']);
        return DB::transaction(function()use($user,$email){
            $locked=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if($locked->status!=='active')throw ValidationException::withMessages(['email'=>'Account unavailable.']);
            if(User::where('email',$email)->where('id','!=',$locked->id)->exists())throw ValidationException::withMessages(['email'=>'Email unavailable.']);
            if($locked->email===$email && $locked->email_verified_at)return ['verified'=>true];
            $last=EmailVerificationChallenge::where('user_id',$locked->id)->latest('created_at')->first();
            if($last && $last->created_at->greaterThan(now()->subSeconds(120)))throw ValidationException::withMessages(['email'=>'Please wait before requesting another code.']);
            $daily=EmailVerificationChallenge::where('user_id',$locked->id)->where('created_at','>=',now()->subDay())->count();
            if($daily>=5)throw ValidationException::withMessages(['email'=>'Daily email verification limit reached.']);
            EmailVerificationChallenge::where('user_id',$locked->id)->whereNull('consumed_at')
                ->where('expires_at','>',now())->update(['state'=>'superseded','expires_at'=>now()]);
            $id=(string)Str::uuid();$code=$this->hasher->newCode();
            $c=EmailVerificationChallenge::create(['id'=>$id,'user_id'=>$locked->id,'email'=>$email,
                'code_digest'=>$this->hasher->digest($id,1,$code),'wrong_attempts'=>0,'state'=>'queued',
                'expires_at'=>now()->addMinutes(10)]);
            DB::afterCommit(fn()=>DeliverEmailVerification::dispatch($id,Crypt::encryptString($code)));
            return ['challenge_id'=>$c->id,'expires_at'=>$c->expires_at->toIso8601String(),'delivery_status'=>'queued'];
        },3);
    }
    public function verify(User $user,string $id,string $code):array {
        return DB::transaction(function()use($user,$id,$code){
            $c=EmailVerificationChallenge::whereKey($id)->where('user_id',$user->id)->lockForUpdate()->first();
            if(!$c || $c->consumed_at || $c->expires_at->isPast())
                throw ValidationException::withMessages(['otp'=>'Invalid or undelivered code.']);
            if($c->wrong_attempts>=5)abort(429,'Verification locked.');
            if($c->state!=='accepted')throw ValidationException::withMessages(['otp'=>'Invalid or undelivered code.']);
            if(!$this->hasher->matches($c->id,1,$code,$c->code_digest)){
                $c->wrong_attempts++;if($c->wrong_attempts>=5)$c->state='locked';$c->save();
                return $c->state==='locked' ? ['otp_locked'=>true] : ['otp_error'=>'Invalid code.']; // persist wrong attempts
            }
            $locked=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if(User::where('email',$c->email)->where('id','!=',$locked->id)->exists())
                throw ValidationException::withMessages(['email'=>'Email unavailable.']);
            $locked->email=$c->email;$locked->pending_email=null;$locked->email_verified_at=now();$locked->save();
            $c->state='consumed';$c->consumed_at=now();$c->save();
            return ['email'=>$locked->email,'email_verified_at'=>$locked->email_verified_at->toIso8601String()];
        },3);
    }
}
