<?php
namespace App\Http\Controllers\Api\V1\Billing;
use App\Services\Billing\BillingPlanManager;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Services\Billing\{CashfreeGateway,GooglePlayGateway};
final class AdminBillingController {
    public function overview():JsonResponse {
        return response()->json(['ok'=>true,'data'=>[
            'verified_active_purchases'=>DB::table('billing_purchases')->where('status','active')->where('expires_at','>',now())->count(),
            'paid_web_orders'=>DB::table('billing_orders')->where('status','paid')->count(),
            'pending_web_orders'=>DB::table('billing_orders')->where('status','pending')->count(),
            'android_external_reports_pending'=>DB::table('billing_orders')->where('external_report_status','retry')->count(),
            'android_external_reports_done'=>DB::table('billing_orders')->where('external_report_status','reported')->count(),
            'dead_letter_events'=>DB::table('billing_provider_events')->where('status','dead_letter')->count(),
            'legacy_review_count'=>DB::table('billing_legacy_mappings')->where('status','review')->count()]]);
    }
    public function plans(BillingPlanManager $plans):JsonResponse {
        return response()->json(['ok'=>true,'data'=>$plans->all()]);
    }
    public function createPlan(Request $r,BillingPlanManager $plans):JsonResponse {
        $d=$r->validate($this->planRules()+[
            'slug'=>['required','string','max:32','regex:/^[a-z][a-z0-9_-]{2,31}$/',Rule::unique('billing_plans','slug')],
            'name'=>'required|string|min:3|max:80','duration_days'=>'required|integer|min:1|max:3650',
            'web_price_paise'=>'required|integer|min:100|max:10000000',
            'play_product_id'=>['required','string','max:40','regex:/^[a-z0-9][a-z0-9_.]{0,39}$/',Rule::unique('billing_plans','play_product_id')],
            'play_base_plan_id'=>['required','string','max:63','regex:/^[a-z][a-z0-9-]{0,62}$/'],
            'active'=>'required|boolean',
        ]);
        $reason=$d['reason'];unset($d['reason'],$d['confirmed']);
        return response()->json(['ok'=>true,'data'=>$plans->create((int)$r->user()->id,$d,$reason)],201);
    }
    public function updatePlan(Request $r,string $slug,BillingPlanManager $plans):JsonResponse {
        $current=$plans->find($slug);
        $d=$r->validate($this->planRules()+[
            'expected_revision'=>'required|integer|min:1',
            'slug'=>['sometimes','required','string','max:32','regex:/^[a-z][a-z0-9_-]{2,31}$/',Rule::unique('billing_plans','slug')->ignore($current->id)],
            'name'=>'sometimes|required|string|min:3|max:80','duration_days'=>'sometimes|required|integer|min:1|max:3650',
            'web_price_paise'=>'sometimes|required|integer|min:100|max:10000000',
            'play_product_id'=>['sometimes','required','string','max:40','regex:/^[a-z0-9][a-z0-9_.]{0,39}$/',Rule::unique('billing_plans','play_product_id')->ignore($current->id)],
            'play_base_plan_id'=>['sometimes','required','string','max:63','regex:/^[a-z][a-z0-9-]{0,62}$/'],
            'active'=>'sometimes|required|boolean',
        ]);
        $reason=$d['reason'];$revision=(int)$d['expected_revision'];unset($d['reason'],$d['confirmed'],$d['expected_revision']);
        return response()->json(['ok'=>true,'data'=>$plans->update((int)$r->user()->id,$slug,$revision,$d,$reason)]);
    }
    public function archivePlan(Request $r,string $slug,BillingPlanManager $plans):JsonResponse {
        $d=$r->validate($this->operationRules());
        return response()->json(['ok'=>true,'data'=>$plans->archive((int)$r->user()->id,$slug,(int)$d['expected_revision'],$d['reason'])]);
    }
    public function deletePlan(Request $r,string $slug,BillingPlanManager $plans):JsonResponse {
        $d=$r->validate($this->operationRules());
        $plans->deleteUnused((int)$r->user()->id,$slug,(int)$d['expected_revision'],$d['reason']);
        return response()->json(['ok'=>true,'data'=>['deleted'=>true]]);
    }
    private function planRules():array {return ['confirmed'=>'required|accepted','reason'=>'required|string|min:8|max:500'];}
    private function operationRules():array {return $this->planRules()+['expected_revision'=>'required|integer|min:1'];}
    public function policy():JsonResponse {
        return response()->json(['ok'=>true,'data'=>DB::table('billing_policy')->pluck('value','key')]);
    }
    public function updatePolicy(Request $r,GooglePlayGateway $google,CashfreeGateway $cashfree):JsonResponse {
        $d=$r->validate(['free_practice_daily_questions'=>'sometimes|integer|min:0|max:100',
            'free_mocks_period_days'=>'sometimes|integer|min:1|max:60',
            'free_mocks_per_period'=>'sometimes|integer|min:0|max:30',
            'free_weak_subjects'=>'sometimes|integer|min:0|max:2',
            'free_review_wrong_limit'=>'sometimes|integer|min:0|max:100',
            'cashfree_android_enabled'=>'sometimes|boolean']);
        if(!$d)return response()->json(['ok'=>false,'error'=>'NO_POLICY_CHANGES'],422);
        if(filter_var($d['cashfree_android_enabled']??false,FILTER_VALIDATE_BOOLEAN)){
            try{$cashfree->assertReady();}catch(\Throwable){return response()->json(['ok'=>false,'error'=>'CASHFREE_CREDENTIALS_NOT_CONFIGURED'],422);}
            try{$google->assertExternalReportingReady();}catch(\Throwable){return response()->json(['ok'=>false,'error'=>'GOOGLE_EXTERNAL_REPORTING_NOT_CONFIGURED'],422);}
        }
        DB::transaction(function()use($d,$r){foreach($d as $key=>$value){
            DB::table('billing_policy')->updateOrInsert(['key'=>$key],['value'=>(string)$value,'updated_at'=>now()]);
        }
            DB::table('audit_logs')->insert(['actor_type'=>'user','actor_id'=>$r->user()->id,
                'action'=>'billing.policy.updated','entity_type'=>'billing_policy','entity_id'=>'billing_settings',
                'metadata'=>json_encode($d,JSON_THROW_ON_ERROR),'created_at'=>now()]);
        });
        return response()->json(['ok'=>true,'data'=>['updated'=>true]]);
    }
    public function purchases():JsonResponse {
        $page=DB::table('billing_purchases')
            ->select('id','user_id','billing_plan_id','provider','status','provider_state','expires_at','last_verified_at','provider_summary','created_at')
            ->orderByDesc('id')->paginate(30);
        $page->getCollection()->transform(function($row){$summary=json_decode((string)$row->provider_summary,true)?:[];
            unset($row->provider_summary);$row->acknowledgement_status=$row->provider==='google_play'?($summary['acknowledgement_status']??'unknown'):null;return $row;});
        return response()->json(['ok'=>true,'data'=>$page]);
    }
    public function orders():JsonResponse {
        return response()->json(['ok'=>true,'data'=>DB::table('billing_orders as o')
            ->join('billing_plans as p','p.id','=','o.billing_plan_id')
            ->select('o.id','o.user_id','p.name as plan_name','o.provider','o.status','o.amount_paise','o.currency','o.paid_at','o.external_report_status','o.created_at')
            ->orderByDesc('o.created_at')->paginate(30)]);
    }
    public function events():JsonResponse {
        $page=DB::table('billing_provider_events')->select('id','provider','event_type','reference','status','attempts','last_error','created_at')
            ->orderByDesc('id')->paginate(30);
        $page->getCollection()->transform(function($row){
            $raw=(string)($row->last_error??'');$row->last_error=$raw===''?null:(preg_match('/^[A-Z0-9_]{3,100}$/',$raw)?$raw:'PROVIDER_ERROR');return $row;
        });
        return response()->json(['ok'=>true,'data'=>$page]);
    }
}
