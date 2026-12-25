<?php
namespace App\Http\Controllers\Api\V1\Billing;
use App\Services\Billing\{BillingCatalog,CashfreeCheckout,Entitlements,GoogleSubscriptions};
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Support\Facades\DB;
final class StudentBillingController {
    private function fail(\Throwable $e):JsonResponse {
        if($e instanceof \DomainException)return response()->json(['ok'=>false,'error'=>$e->getMessage()],409);
        report($e);return response()->json(['ok'=>false,'error'=>'BILLING_PROVIDER_UNAVAILABLE','message'=>'Payment status cannot be confirmed yet. Retry.'],503);
    }
    public function plans(BillingCatalog $catalog):JsonResponse {
        $cashfreePolicyEnabled=(string)DB::table('billing_policy')->where('key','cashfree_android_enabled')->value('value')==='1';
        $hasTaxAddress=DB::table('gsm_student_addresses')->where('user_id',request()->user()->id)->exists();
        $cashfreeAndroidEnabled=$cashfreePolicyEnabled && $hasTaxAddress;
        return response()->json(['ok'=>true,'data'=>['plans'=>$catalog->plans(),'trial'=>false,'ads'=>false,
            'cashfree_android_enabled'=>$cashfreeAndroidEnabled,
            'cashfree_android_requires_address'=>$cashfreePolicyEnabled && !$hasTaxAddress]]);
    }
    public function entitlement(Request $r,Entitlements $service):JsonResponse{return response()->json(['ok'=>true,'data'=>$service->forUser((int)$r->user()->id)+['account'=>['id'=>(int)$r->user()->id],'access_policy'=>app(\App\Services\Billing\FreePremiumPolicy::class)->status($r->user())]]);}
    public function history(Request $r):JsonResponse {
        $perPage=max(1,min(50,(int)$r->input('per_page',20)));
        $rows=DB::table('billing_purchases as p')->join('billing_plans as plan','p.billing_plan_id','=','plan.id')
            ->leftJoin('billing_orders as order','p.billing_order_id','=','order.id')
            ->where('p.user_id',$r->user()->id)->orderByDesc('p.id')
            ->select('p.id','p.provider','p.status','p.provider_state','p.starts_at','p.expires_at',
                'p.created_at','p.provider_order_id','p.product_id','p.provider_summary',
                'order.amount_paise','order.currency','order.cf_order_id','order.cf_payment_id',
                'plan.name as plan_name','plan.slug as plan')->paginate($perPage);
        $rows->getCollection()->transform(function(object $row):object {
            $summary=[];
            if(is_string($row->provider_summary) && $row->provider_summary!=='')
                $summary=json_decode($row->provider_summary,true) ?: [];
            $cashfree=$row->provider==='cashfree';
            $providerReference=$cashfree
                ?(((string)($row->cf_order_id ?: $row->cf_payment_id)) ?: null)
                :(((string)($row->provider_order_id ?: '')) ?: null);
            $row->purchase_date=$row->starts_at ?: $row->created_at;
            $row->access_start=$row->starts_at;
            $row->access_expiry=$row->expires_at;
            $row->order_reference=$cashfree?(string)($row->cf_order_id ?: ''):$providerReference;
            $row->payment_reference=$cashfree?(string)($row->cf_payment_id ?: ''):null;
            // A local purchase id is safe to share with support when a provider
            // reference is not available (for example, a pending Play record).
            $row->support_reference=$providerReference ?: 'purchase-'.$row->id;
            $row->renewal_type=$cashfree?'one_time_prepaid':(((bool)($summary['auto_renew']??false))?'auto_renewing':'subscription');
            $row->auto_renew=$cashfree?false:(bool)($summary['auto_renew']??false);
            $row->play_subscription_management_url=$cashfree?null:
                'https://play.google.com/store/account/subscriptions?package='.rawurlencode((string)config('billing.play.package'))
                .($row->product_id?'&sku='.rawurlencode((string)$row->product_id):'');
            unset($row->provider_summary,$row->token_ciphertext);
            return $row;
        });
        return response()->json(['ok'=>true,'data'=>$rows]);
    }
    public function verifyGoogle(Request $r,GoogleSubscriptions $service):JsonResponse {
        $d=$r->validate(['purchase_token'=>'required|string|min:16|max:4096','product_id'=>'nullable|string|max:100']);
        try{return response()->json(['ok'=>true,'data'=>$service->verifyForStudent((int)$r->user()->id,
            $d['purchase_token'],$d['product_id']??null)]);}
        catch(\Throwable $e){return $this->fail($e);}
    }
    public function cashfreeOrder(Request $r,CashfreeCheckout $service):JsonResponse {
        $d=$r->validate(['plan'=>['required','string','max:32','regex:/^[a-z][a-z0-9_-]{2,31}$/']]);
        try{return response()->json(['ok'=>true,'data'=>$service->create((int)$r->user()->id,$d['plan'])],201);}
        catch(\Throwable $e){return $this->fail($e);}
    }
    public function androidCashfreeOrder(Request $r,CashfreeCheckout $service):JsonResponse {
        $d=$r->validate(['plan'=>['required','string','max:32','regex:/^[a-z][a-z0-9_-]{2,31}$/'],
            'external_transaction_token'=>'required|string|min:16|max:4096']);
        $address=DB::table('gsm_student_addresses')->where('user_id',$r->user()->id)->first(['area','other_state']);
        if(!$address)return response()->json(['ok'=>false,'error'=>'INDIAN_TAX_STATE_REQUIRED'],422);
        $state=$address->area==='haryana_village'||$address->area==='haryana_urban'?'HARYANA':strtoupper(trim((string)$address->other_state));
        $aliases=['ORISSA'=>'ODISHA','PONDICHERRY'=>'PUDUCHERRY','NCT OF DELHI'=>'DELHI','JAMMU & KASHMIR'=>'JAMMU AND KASHMIR'];
        $state=$aliases[$state]??$state;
        try{return response()->json(['ok'=>true,'data'=>$service->create((int)$r->user()->id,$d['plan'],$d['external_transaction_token'],$state)],201);}
        catch(\Throwable $e){return $this->fail($e);}
    }
    public function cashfreeStatus(Request $r,string $order,CashfreeCheckout $service):JsonResponse {
        if(!DB::table('billing_orders')->where('cf_order_id',$order)->where('user_id',$r->user()->id)->exists())abort(404);
        try{return response()->json(['ok'=>true,'data'=>$service->sync($order)]);}
        catch(\Throwable $e){return $this->fail($e);}
    }
}
