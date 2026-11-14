<?php
namespace App\Jobs;
use App\Models\EmailVerificationChallenge;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Throwable;
final class DeliverEmailVerification implements ShouldQueue {
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels;
    public int $tries=3;public int $timeout=25;
    public function backoff():array{return [5,20,60];}
    public function __construct(public string $challengeId,private string $ciphertext){$this->onQueue('otp');}
    public function handle(\App\Services\Integrations\RuntimeIntegrationConfig $runtime, \App\Services\Integrations\IntegrationActivity $activity):void {
        $c=EmailVerificationChallenge::find($this->challengeId);
        if(!$c || $c->consumed_at || $c->expires_at->isPast() || $c->state!=='queued')return;
        $runtime->configureForDelivery();
        // Use server-configured mail delivery; never expose code in API or logs.
        try {
            Mail::raw('Your Vertex Exam email verification code is '.Crypt::decryptString($this->ciphertext).'. It expires in 10 minutes.',
                fn($m)=>$m->to($c->email)->subject('Verify your Vertex Exam email'));
            $activity->record('smtp','email_verification','accepted',$c->email);
        } catch (\Throwable $e) {
            $activity->record('smtp','email_verification','failed',$c->email,null,'DELIVERY_FAILED');
            throw $e;
        }
        EmailVerificationChallenge::whereKey($c->id)->where('state','queued')->whereNull('consumed_at')
            ->where('expires_at','>',now())->update(['state'=>'accepted']);
    }
    public function failed(?Throwable $e):void {
        EmailVerificationChallenge::whereKey($this->challengeId)->where('state','queued')->update(['state'=>'failed']);
    }
}
