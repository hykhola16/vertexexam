<?php
namespace App\Services\Billing;
use Illuminate\Support\Facades\DB;
final class BillingCatalog {
    public function plans():array {
        $supported=array_keys((array)config('billing.play.products',[]));
        return DB::table('billing_plans')->where('active',true)->whereNull('archived_at')->orderBy('duration_days')
            ->get(['id','slug','name','duration_days','web_price_paise','currency','play_product_id','play_base_plan_id'])
            ->map(fn($r)=>(array)$r+['android_client_supported'=>in_array($r->play_product_id,$supported,true)])->all();
    }
    public function bySlug(string $slug):?object {return DB::table('billing_plans')->where('slug',$slug)->where('active',1)->whereNull('archived_at')->first();}
    /** Historical Google purchases must remain resolvable after a plan is paused or archived. */
    public function byProduct(string $product):?object {return DB::table('billing_plans')->where('play_product_id',$product)->first();}
    public function androidClientSupports(string $product):bool {
        return array_key_exists($product,(array)config('billing.play.products',[]));
    }
}
