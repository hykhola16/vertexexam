<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use App\Services\Billing\{CashfreeCheckout,GoogleSubscriptions};
class ReconcileBilling extends Command {
    protected $signature='billing:reconcile {--limit=50}';
    protected $description='Provider-verify due Google subscriptions and pending Cashfree payments without trusting cached local state';
    public function handle(GoogleSubscriptions $play,CashfreeCheckout $cashfree):int {
        $limit=max(1,min(200,(int)$this->option('limit')));$fail=0;$done=0;
        $google=DB::table('billing_purchases')->where('provider','google_play')
            ->whereNotNull('token_ciphertext')->where(function($q){$q->where('status','active')->orWhere('status','pending');})
            ->orderBy('last_verified_at')->limit($limit)->get();
        foreach($google as $row){try{$play->refreshKnownToken(Crypt::decryptString($row->token_ciphertext));$done++;}
            catch(\Throwable $e){$fail++;$this->warn('Google purchase #'.$row->id.': '.get_class($e));}}
        $orders=DB::table('billing_orders')->whereIn('status',['pending','paid'])->orderBy('updated_at')->limit($limit)->get();
        foreach($orders as $order){try{$cashfree->sync($order->cf_order_id);$done++;}
            catch(\Throwable $e){$fail++;$this->warn('Cashfree order '.substr($order->id,0,12).': '.get_class($e));}}
        $this->info('Provider verified: '.$done.'; failures: '.$fail);
        return $fail?1:0;
    }
}
