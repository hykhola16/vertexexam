<?php
namespace App\Jobs\Billing;
use App\Services\Billing\{CashfreeCheckout,GoogleSubscriptions};
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
final class ProcessBillingEvent implements ShouldQueue {
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels;
    public int $tries=7;
    public array $backoff=[60,300,600,1800,3600,7200];
    public function __construct(public readonly int $eventId){}
    public function handle(GoogleSubscriptions $google,CashfreeCheckout $cashfree,\App\Services\Gsm\GsmPayment $gsm):void {
        $event=DB::table('billing_provider_events')->where('id',$this->eventId)->first();
        if(!$event||$event->status==='processed')return;
        DB::table('billing_provider_events')->where('id',$this->eventId)->increment('attempts');
        try{
            if($event->provider==='google_play')$google->refreshKnownToken(Crypt::decryptString($event->token_ciphertext));
            elseif($event->provider==='cashfree')$cashfree->sync($event->reference);
            elseif($event->provider==='gsm_cashfree')$gsm->sync($event->reference);
            else throw new \RuntimeException('UNKNOWN_BILLING_PROVIDER');
            DB::table('billing_provider_events')->where('id',$this->eventId)->update([
                'status'=>'processed','processed_at'=>now(),'last_error'=>null,'updated_at'=>now()]);
        }catch(\Throwable $e){DB::table('billing_provider_events')->where('id',$this->eventId)->update([
            'status'=>'retry','last_error'=>substr(get_class($e).':'.$e->getMessage(),0,3000),'updated_at'=>now()]);
            throw $e;}
    }
    public function failed(?\Throwable $e):void {DB::table('billing_provider_events')->where('id',$this->eventId)->update([
        'status'=>'dead_letter','last_error'=>substr((string)$e?->getMessage(),0,3000),'updated_at'=>now()]);}
}
