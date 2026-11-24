<?php
namespace App\Jobs;
use App\Domain\Auth\Contracts\OtpDeliveryProvider;
use App\Domain\Auth\OtpPurpose;
use App\Models\OtpChallenge;
use App\Models\OtpDeliveryAttempt;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Throwable;
final class DeliverAuthOtp implements ShouldQueue {
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries=3;
    public int $timeout=25;
    public function backoff(): array { return [5,20,60]; }
    public function __construct(public string $challengeId, public int $generation, private string $encryptedOtp) { $this->onQueue('otp'); }
    public function handle(OtpDeliveryProvider $provider, \App\Services\Integrations\RuntimeIntegrationConfig $runtime, \App\Services\Integrations\IntegrationActivity $activity): void {
        $challenge=OtpChallenge::find($this->challengeId);
        if(!$challenge || $challenge->generation!==$this->generation || $challenge->consumed_at || $challenge->expires_at->isPast()) return;
        // A verified-email fallback is an accepted delivery too; never retry WhatsApp afterward.
        $alreadyAccepted=OtpDeliveryAttempt::where('challenge_id',$this->challengeId)->where('generation',$this->generation)
            ->where('status','accepted')->exists();
        if($alreadyAccepted) return;
        try {
            $code=Crypt::decryptString($this->encryptedOtp);
            $result=$provider->send($challenge->phone_e164,OtpPurpose::from($challenge->purpose),$code);
            OtpDeliveryAttempt::updateOrCreate(['challenge_id'=>$this->challengeId,'generation'=>$this->generation,'channel'=>'whatsapp'],[
                'provider'=>'msg91','status'=>'accepted','provider_request_id'=>$result['request_id']??null,'failure_code'=>null,
            ]);
            $this->updateCurrentGeneration('accepted');
            $activity->record('msg91','otp_authentication','accepted',$challenge->phone_e164,$result['request_id']??null);
        } catch(Throwable $e) {
            OtpDeliveryAttempt::updateOrCreate(['challenge_id'=>$this->challengeId,'generation'=>$this->generation,'channel'=>'whatsapp'],[
                'provider'=>'msg91','status'=>'failed','failure_code'=>'SEND_FAILED',
            ]);
            $this->updateCurrentGeneration('failed');
            $activity->record('msg91','otp_authentication','failed',$challenge->phone_e164,null,'PROVIDER_SEND_FAILED');
            // Only a previously verified email of an EXISTING user may act as fallback.
            $current=OtpChallenge::whereKey($this->challengeId)->where('generation',$this->generation)
                ->whereNull('consumed_at')->where('expires_at','>',now())->exists();
            if(!$current) return; // Resend/consumption superseded this failed attempt.
            $user=$challenge->user_id ? User::find($challenge->user_id) : null;
            if(config('auth_flows.verified_email_fallback') && $user && $user->email && $user->email_verified_at) {
                try {
                    $code=Crypt::decryptString($this->encryptedOtp);
                    $runtime->configureForDelivery();
                    $deadline=$challenge->expires_at->copy()->setTimezone(config('app.timezone','Asia/Kolkata'))->format('H:i').' IST';
                    Mail::raw("Vertex Exam verification code: {$code}. Valid until {$deadline}.",fn($m)=>$m->to($user->email)->subject('Your Vertex Exam verification code'));
                    OtpDeliveryAttempt::updateOrCreate(['challenge_id'=>$this->challengeId,'generation'=>$this->generation,'channel'=>'email'],[
                        'provider'=>'laravel_mail','status'=>'accepted','failure_code'=>null,
                    ]);
                    $this->updateCurrentGeneration('accepted');
                    $activity->record('smtp','otp_email_fallback','accepted',$user->email);
                    return;
                } catch(Throwable) { /* retry WhatsApp; never send to unverified email */ }
            }
            throw $e;
        }
    }
    private function updateCurrentGeneration(string $state): void {
        OtpChallenge::whereKey($this->challengeId)->where('generation',$this->generation)
            ->whereNull('consumed_at')->where('expires_at','>',now())->update(['state'=>$state]);
    }
    public function failed(?Throwable $exception): void { // Do not log message, OTP or secrets.
        $this->updateCurrentGeneration('failed');
    }
}
