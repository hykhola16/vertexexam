<?php
namespace App\Http\Controllers\Api\V1\Billing;
use App\Services\Billing\BillingCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
final class AdminBillingController {
    public function overview():JsonResponse {
        return response()->json(['ok'=>true,'data'=>[
            'verified_active_purchases'=>DB::table('billing_purchases')->where('status','active')->where('expires_at','>',now())->count(),
            'paid_web_orders'=>DB::table('billing_orders')->where('status','paid')->count(),
            'pending_web_orders'=>DB::table('billing_orders')->where('status','pending')->count(),
            'dead_letter_events'=>DB::table('billing_provider_events')->where('status','dead_letter')->count(),
            'legacy_review_count'=>DB::table('billing_legacy_mappings')->where('status','review')->count()]]);
    }
    public function plans(BillingCatalog $catalog):JsonResponse{return response()->json(['ok'=>true,'data'=>$catalog->plans()]);}
    public function updatePlan(Request $r,string $slug):JsonResponse {
        $d=$r->validate(['web_price_paise'=>'sometimes|integer|min:100|max:10000000','active'=>'sometimes|boolean']);
        if(!$d)return response()->json(['ok'=>false,'error'=>'EMPTY_UPDATE'],422);
        $id=DB::table('billing_plans')->where('slug',$slug)->value('id');if(!$id)abort(404);
        DB::transaction(function()use($d,$id,$r){
            $before=DB::table('billing_plans')->where('id',$id)->lockForUpdate()->first();
            DB::table('billing_plans')->where('id',$id)->update($d+['updated_at'=>now()]);
            DB::table('audit_logs')->insert(['actor_type'=>'user','actor_id'=>$r->user()->id,'action'=>'billing.plan.updated',
                'entity_type'=>'billing_plan','entity_id'=>(string)$id,'metadata'=>json_encode(['from'=>$before->web_price_paise,'to'=>$d['web_price_paise']??$before->web_price_paise]),
                'created_at'=>now()]);
        });
        return response()->json(['ok'=>true,'data'=>['updated'=>true]]);
    }
    public function policy():JsonResponse {
        return response()->json(['ok'=>true,'data'=>DB::table('billing_policy')->pluck('value','key')]);
    }
    public function updatePolicy(Request $r):JsonResponse {
        $d=$r->validate(['free_practice_daily_questions'=>'sometimes|integer|min:0|max:100',
            'free_mocks_period_days'=>'sometimes|integer|min:1|max:60',
            'free_mocks_per_period'=>'sometimes|integer|min:0|max:30',
            'free_weak_subjects'=>'sometimes|integer|min:0|max:2',
            'free_review_wrong_limit'=>'sometimes|integer|min:0|max:50']);
        if(!$d)return response()->json(['ok'=>false,'error'=>'NO_POLICY_CHANGES'],422);
        DB::transaction(function()use($d,$r){foreach($d as $key=>$value){
            DB::table('billing_policy')->updateOrInsert(['key'=>$key],['value'=>(string)$value,'updated_at'=>now()]);
        }
            DB::table('audit_logs')->insert(['actor_type'=>'user','actor_id'=>$r->user()->id,
                'action'=>'billing.policy.updated','entity_type'=>'billing_policy','entity_id'=>'free_limits',
                'metadata'=>json_encode($d,JSON_THROW_ON_ERROR),'created_at'=>now()]);
        });
        return response()->json(['ok'=>true,'data'=>['updated'=>true]]);
    }
    public function purchases():JsonResponse {
        return response()->json(['ok'=>true,'data'=>DB::table('billing_purchases')
            ->select('id','user_id','billing_plan_id','provider','status','provider_state','expires_at','last_verified_at','created_at')
            ->orderByDesc('id')->paginate(30)]);
    }
    public function events():JsonResponse {
        return response()->json(['ok'=>true,'data'=>DB::table('billing_provider_events')
            ->select('id','provider','event_type','status','attempts','last_error','created_at')
            ->orderByDesc('id')->paginate(30)]);
    }
}
