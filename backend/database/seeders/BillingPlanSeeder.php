<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class BillingPlanSeeder extends Seeder {
    public function run():void {
        foreach([
            ['monthly','Monthly Premium',30,9900,'premium_monthly_129','monthly-auto'],
            ['half_yearly','Half-yearly Premium',180,39900,'premium_half_yearly','half-yearly-auto'],
            ['yearly','Yearly Premium',365,59900,'premium_yearly','yearly-auto'],
        ] as [$slug,$name,$days,$price,$product,$base]){
            DB::table('billing_plans')->insertOrIgnore(['slug'=>$slug,'name'=>$name,'duration_days'=>$days,
                'web_price_paise'=>$price,'currency'=>'INR','play_product_id'=>$product,
                'play_base_plan_id'=>$base,'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        }
        foreach(['free_practice_daily_questions'=>'10','free_mocks_period_days'=>'7','free_mocks_per_period'=>'1',
            'free_weak_subjects'=>'1','free_review_wrong_limit'=>'5'] as $key=>$value)
            DB::table('billing_policy')->insertOrIgnore(['key'=>$key,'value'=>$value,'created_at'=>now(),'updated_at'=>now()]);
    }
}
