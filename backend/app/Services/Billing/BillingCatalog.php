<?php
namespace App\Services\Billing;
use Illuminate\Support\Facades\DB;
final class BillingCatalog {
    public function plans():array {
        return DB::table('billing_plans')->where('active',true)->orderBy('duration_days')
            ->get(['id','slug','name','duration_days','web_price_paise','currency','play_product_id','play_base_plan_id'])->map(fn($r)=>(array)$r)->all();
    }
    public function bySlug(string $slug):?object {return DB::table('billing_plans')->where('slug',$slug)->where('active',1)->first();}
    public function byProduct(string $product):?object {return DB::table('billing_plans')->where('play_product_id',$product)->where('active',1)->first();}
}
