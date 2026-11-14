<?php
namespace App\Services\Billing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
final class Entitlements {
    /** A purchase is never trusted unless provider verified; no client-controlled premium flag. */
    public function forUser(int $userId):array {
        $rows=DB::table('billing_purchases as p')->join('billing_plans as plan','plan.id','=','p.billing_plan_id')
            ->where('p.user_id',$userId)->where('p.status','active')->whereNull('p.revoked_at')
            ->where('p.expires_at','>',now())->orderByDesc('p.expires_at')
            ->get(['p.id','p.provider','p.expires_at','plan.slug as plan','p.last_verified_at']);
        $admin=DB::table('admin_premium_grants')->where('user_id',$userId)
            ->where('status','active')->whereNull('revoked_at')->where('starts_at','<=',now())
            ->where('expires_at','>',now())->orderByDesc('expires_at')->first();
        $gsm=\App\Services\Gsm\GsmPolicy::studentCoverage($userId);
        $sources=$rows->map(fn($r)=>['provider'=>$r->provider,'plan'=>$r->plan,'expires_at'=>$r->expires_at])->all();
        if($gsm)$sources[]=['provider'=>'gsm_sponsorship','plan'=>'village_sponsored','expires_at'=>$gsm->expires_at];
        if($admin)$sources[]=['provider'=>'admin_grant','plan'=>'complimentary_premium','expires_at'=>$admin->expires_at];
        $premium=$rows->isNotEmpty()||$gsm!==null||$admin!==null;
        $expiry=$rows->first()?->expires_at;
        if($gsm && (!$expiry || strtotime($gsm->expires_at)>strtotime($expiry)))$expiry=$gsm->expires_at;
        if($admin && (!$expiry || strtotime($admin->expires_at)>strtotime($expiry)))$expiry=$admin->expires_at;
        return ['tier'=>$premium?'premium':'free','premium'=>$premium,'expires_at'=>$expiry,'sources'=>$sources];
    }
    public function active(int $userId):bool {return $this->forUser($userId)['premium'];}
    /** Historical provider records are append-only in identity. Reconcile only mutable status and expiry. */
    public function upsertVerified(int $userId,int $planId,string $provider,string $providerRef,
        string $state,bool $eligible,?Carbon $expiry,?string $ciphertext=null,?string $orderId=null,
        ?string $providerOrder=null,array $summary=[]):int {
        $hash=hash('sha256',$providerRef);
        return DB::transaction(function()use($userId,$planId,$provider,$hash,$state,$eligible,$expiry,$ciphertext,$orderId,$providerOrder,$summary){
            $row=DB::table('billing_purchases')->where('provider',$provider)->where('provider_ref_hash',$hash)->lockForUpdate()->first();
            if($row && (int)$row->user_id!==$userId)throw new \DomainException('PURCHASE_OWNED_BY_OTHER_ACCOUNT');
            $now=now();$wasRevoked=$row && $row->revoked_at!==null;
            $status=$eligible && $expiry && $expiry->isFuture() && !$wasRevoked?'active':'inactive';
            $attributes=['billing_plan_id'=>$planId,'product_id'=>$summary['product_id']??null,'provider_state'=>$state,
                'status'=>$status,'expires_at'=>$expiry,'last_verified_at'=>$now,'provider_order_id'=>$providerOrder,
                'provider_summary'=>json_encode($summary,JSON_THROW_ON_ERROR),'updated_at'=>$now];
            if(isset($summary['started_at']) && (!$row || !$row->starts_at))
                $attributes['starts_at']=Carbon::parse($summary['started_at']);
            if($ciphertext!==null)$attributes['token_ciphertext']=$ciphertext;
            if($orderId!==null)$attributes['billing_order_id']=$orderId;
            if($row){DB::table('billing_purchases')->where('id',$row->id)->update($attributes);return (int)$row->id;}
            return (int)DB::table('billing_purchases')->insertGetId($attributes+[
                'user_id'=>$userId,'provider'=>$provider,'provider_ref_hash'=>$hash,'created_at'=>$now]);
        },3);
    }
    public function revokeProviderRef(string $provider,string $providerRef,string $state):void {
        DB::table('billing_purchases')->where('provider',$provider)
            ->where('provider_ref_hash',hash('sha256',$providerRef))
            ->update(['status'=>'revoked','provider_state'=>$state,'revoked_at'=>now(),'updated_at'=>now()]);
    }
}
