<?php
namespace App\Services\Gsm;
use App\Services\Billing\CashfreeGateway;
use App\Services\Gsm\GsmPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
final class GsmPayment {
    public function __construct(private readonly CashfreeGateway $gateway){}
    public function create(string $id,string $secret):array {
        $row=DB::table('gsm_contributions')->where('id',$id)->where('secret_hash',hash('sha256',$secret))->first();
        if(!$row)abort(404);
        if(in_array($row->status,['paid','refunded'],true))throw new \DomainException('PAYMENT_ALREADY_FINAL');
        // An existing pending annual checkout must not silently charge a second fee
        // after another supporter funded this village. Ask them to register optional support.
        if($row->kind==='annual_service' && GsmPolicy::coverageFunded((int)$row->village_group_id))
            throw new \DomainException('GROUP_ALREADY_SPONSORED_REGISTER_ADDITIONAL_SUPPORT');
        // The admin fee is the source of truth. If the fee changed after this
        // contribution was created, replace only the unpaid Cashfree order with
        // a fresh order at the current fee. Paid/refunded rows are blocked above.
        $currentFee=(int)(GsmPolicy::settings()->annual_fee_paise??0);
        if($row->kind==='annual_service' && $currentFee>0 && (int)$row->amount_paise!==$currentFee)
            $row=$this->repriceAnnual($row,$currentFee);
        $generation=max(1,(int)($row->cf_order_generation??1));
        $order=(string)($row->cf_order_id?:$this->orderId((string)$row->id,$generation));
        if($row->cf_order_id && $row->cf_order_id!==$order)throw new \RuntimeException('ORDER_REFERENCE_MISMATCH');
        if(!$row->cf_order_id){
            $updated=DB::table('gsm_contributions')->where('id',$id)->whereNull('cf_order_id')
                ->update(['cf_order_id'=>$order,'cf_order_generation'=>$generation,'updated_at'=>now()]);
            if(!$updated)throw new \DomainException('PAYMENT_INIT_IN_PROGRESS');
            $row->cf_order_id=$order;
        }
        // A previous create may have succeeded at Cashfree and timed out locally. Requery before retrying.
        $session=null;
        try{
            $existing=$this->gateway->order($order);
            if(($existing['order_id']??null)===$order && !empty($existing['payment_session_id']))$session=$existing;
            elseif(($existing['order_status']??'')==='PAID')throw new \DomainException('CHECK_PAYMENT_STATUS');
        }catch(\DomainException $e){throw $e;}
        catch(\Throwable $e){
            // Only a definite 404 permits re-creating the same deterministic ID.
            if(!str_contains($e->getMessage(),'CASHFREE_PROVIDER_ERROR_404'))throw $e;
        }
        if(!$session){
            try{$session=$this->gateway->createOrder(['order_id'=>$order,'order_amount'=>$row->amount_paise/100,
                'order_currency'=>'INR','customer_details'=>['customer_id'=>'gsm'.substr(str_replace('-','',$id),0,18),
                'customer_name'=>$row->supporter_name,'customer_phone'=>$row->phone,
                'customer_email'=>$row->email ?: 'billing@vertexexam.in'],
                'order_meta'=>['return_url'=>rtrim(config('billing.web_origin'),'/').'/gsm/register?order_id='.$order],
                'order_note'=>'Vertex Exam GSM Annual Village Service / Additional Support']);}
            catch(\Throwable $e){DB::table('gsm_contributions')->where('id',$id)->update(['status'=>'provider_error','updated_at'=>now()]);throw $e;}
        }
        if(($session['order_id']??'')!==$order||empty($session['payment_session_id'])||
           (int)round(((float)($session['order_amount']??-1))*100)!==(int)$row->amount_paise)
            throw new \RuntimeException('INVALID_PAYMENT_SESSION');
        DB::table('gsm_contributions')->where('id',$id)->update(['status'=>'pending','updated_at'=>now()]);
        return ['order_id'=>$order,'payment_session_id'=>$session['payment_session_id'],
            'environment'=>app(\App\Services\Billing\CashfreeGateway::class)->environment(),'amount_paise'=>$row->amount_paise];
    }
    private function orderId(string $contributionId,int $generation):string {
        $plain=str_replace('-','',$contributionId);
        return 'gsm_'.($generation===1?$plain:substr(hash('sha256',$plain.'|'.$generation),0,32));
    }
    /**
     * Cashfree order IDs and amounts are immutable. Terminate the old unpaid
     * order, retain its audit row, and switch the contribution to a new ID.
     */
    private function repriceAnnual(object $row,int $newAmount):object {
        $oldOrder=(string)($row->cf_order_id??'');
        $providerStatus=null;
        if($oldOrder){
            try{$existing=$this->gateway->order($oldOrder);$providerStatus=(string)($existing['order_status']??'');}
            catch(\Throwable $e){
                if(!str_contains($e->getMessage(),'CASHFREE_PROVIDER_ERROR_404'))throw $e;
                $existing=null;
            }
            if(!$providerStatus && $existing!==null)throw new \RuntimeException('PAYMENT_REPRICE_UNCONFIRMED');
            if($providerStatus==='PAID'){
                try{$this->sync($oldOrder);}catch(\Throwable $e){throw new \DomainException('PAYMENT_REPRICE_BLOCKED');}
                throw new \DomainException('PAYMENT_ALREADY_FINAL');
            }
            if(in_array($providerStatus,['ACTIVE','TERMINATION_REQUESTED'],true)){
                $terminated=$this->gateway->terminateOrder($oldOrder);
                $providerStatus=(string)($terminated['order_status']??'');
                if($providerStatus==='PAID')throw new \DomainException('PAYMENT_ALREADY_FINAL');
                if($providerStatus==='TERMINATION_REQUESTED')throw new \DomainException('PAYMENT_REPRICE_PENDING');
                if($providerStatus!=='TERMINATED')throw new \RuntimeException('PAYMENT_REPRICE_UNCONFIRMED');
            }elseif($providerStatus && !in_array($providerStatus,['EXPIRED','TERMINATED'],true)){
                throw new \RuntimeException('PAYMENT_REPRICE_UNCONFIRMED');
            }
        }
        if(!$oldOrder){
            DB::table('gsm_contributions')->where('id',$row->id)->update(['amount_paise'=>$newAmount,'updated_at'=>now()]);
            if($row->gsm_draft_id)DB::table('gsm_registration_drafts')->where('id',$row->gsm_draft_id)->update(['amount_paise'=>$newAmount,'updated_at'=>now()]);
            $row->amount_paise=$newAmount;
            return $row;
        }
        $generation=max(1,(int)($row->cf_order_generation??1))+1;
        $newOrder=$this->orderId((string)$row->id,$generation);
        DB::transaction(function()use($row,$oldOrder,$newOrder,$newAmount,$generation,$providerStatus):void{
            $updated=DB::table('gsm_contributions')->where('id',$row->id)->where('cf_order_id',$oldOrder)
                ->whereNotIn('status',['paid','refunded'])->update(['amount_paise'=>$newAmount,'cf_order_id'=>$newOrder,
                    'cf_order_generation'=>$generation,'cf_payment_id'=>null,'status'=>'pending','updated_at'=>now()]);
            if(!$updated)throw new \DomainException('PAYMENT_INIT_IN_PROGRESS');
            DB::table('gsm_payment_order_revisions')->insertOrIgnore(['contribution_id'=>$row->id,'order_id'=>$oldOrder,
                'amount_paise'=>(int)$row->amount_paise,'provider_status'=>$providerStatus?:null,'reason'=>'admin_fee_changed',
                'created_at'=>now(),'updated_at'=>now()]);
            if($row->gsm_draft_id)DB::table('gsm_registration_drafts')->where('id',$row->gsm_draft_id)
                ->update(['amount_paise'=>$newAmount,'status'=>'payment_pending','updated_at'=>now()]);
        },3);
        $row->amount_paise=$newAmount;$row->cf_order_id=$newOrder;$row->cf_order_generation=$generation;
        return $row;
    }
    /** Never confirm from browser callback, customer screenshot or unsigned webhook. Re-query Cashfree. */
    public function sync(string $order):array {
        $row=DB::table('gsm_contributions')->where('cf_order_id',$order)->first();
        if(!$row && DB::table('gsm_payment_order_revisions')->where('order_id',$order)->exists())return ['status'=>'superseded'];
        if(!$row)abort(404);
        $verified=$this->gateway->order($order);
        if(($verified['order_id']??'')!==$order || ($verified['order_currency']??'')!=='INR' ||
            (int)round(((float)($verified['order_amount']??-1))*100)!==(int)$row->amount_paise)throw new \RuntimeException('GSM_CASHFREE_AMOUNT_MISMATCH');
        if(($verified['order_status']??'')!=='PAID')return ['status'=>'pending'];
        $eligible=array_values(array_filter($this->gateway->payments($order),fn($p)=>is_array($p)&&($p['payment_status']??'')==='SUCCESS'
            && ($p['is_captured']??true)!==false && ($p['payment_currency']??'INR')==='INR'
            && (int)round(((float)($p['payment_amount']??-1))*100)===(int)$row->amount_paise));
        if(count($eligible)!==1||empty($eligible[0]['cf_payment_id']))throw new \RuntimeException('GSM_PAYMENT_NOT_UNIQUE');
        $payment=$eligible[0];$refundAmount=0;
        foreach($this->gateway->refunds($order) as $refund)if(is_array($refund)&&($refund['refund_status']??'')==='SUCCESS')$refundAmount+=(int)round(((float)($refund['refund_amount']??0))*100);
        if($refundAmount>0 && $refundAmount<(int)$row->amount_paise)throw new \DomainException('GSM_PARTIAL_REFUND_REQUIRES_ADMIN_RECONCILIATION');
        if($refundAmount>=(int)$row->amount_paise){DB::transaction(function()use($row){
            DB::table('gsm_contributions')->where('id',$row->id)->update(['status'=>'refunded','refunded_at'=>now(),'updated_at'=>now()]);
            if($row->gsm_draft_id)DB::table('gsm_registration_drafts')->where('id',$row->gsm_draft_id)
                ->where('contribution_id',$row->id)->update(['status'=>'refunded','current_step'=>4,
                    'last_activity_at'=>now(),'updated_at'=>now()]);
            GsmVillageRequests::markRefunded($row->id);$this->refreshCoverage((int)$row->village_group_id);
        });return ['status'=>'refunded'];}
        DB::transaction(function()use($row,$payment){
            $locked=DB::table('gsm_contributions')->where('id',$row->id)->lockForUpdate()->first();
            if($locked->status==='refunded')throw new \DomainException('REFUND_REVIEW_REQUIRED');
            $alreadyFundedByAnother=$locked->kind==='annual_service'
                && GsmPolicy::coverageFunded((int)$locked->village_group_id);
            DB::table('gsm_contributions')->where('id',$locked->id)->update(['status'=>'paid',
                'paid_at'=>$locked->paid_at?:Carbon::parse($payment['payment_completion_time']??now()),
                'cf_payment_id'=>(string)$payment['cf_payment_id'],'updated_at'=>now()]);
            if($locked->gsm_draft_id)DB::table('gsm_registration_drafts')->where('id',$locked->gsm_draft_id)
                ->where('contribution_id',$locked->id)->update(['status'=>'paid','current_step'=>4,
                    'last_activity_at'=>now(),'updated_at'=>now()]);
            if($alreadyFundedByAnother) {
                // A simultaneous provider payment may still settle. Keep financial evidence
                // and alert administrators; do NOT silently extend the village coverage.
                DB::table('gsm_contributions')->where('id',$locked->id)
                    ->update(['admin_note'=>'Second annual payment after another village sponsor: refund/reconcile manually']);
                GsmPolicy::audit(null,'gsm.duplicate_annual_paid_review','contribution',$locked->id,
                    ['village_group_id'=>$locked->village_group_id]);
            }
            GsmVillageRequests::activatePaid($locked->id);
            $this->refreshCoverage((int)$locked->village_group_id);
        },3);
        return ['status'=>'paid','coverage'=>GsmPolicy::groupEligible((int)$row->village_group_id)?'active':'scheduled_or_pending'];
    }
    /** Reconciliation is idempotent. Past annual payments cannot silently renew expired memberships. */
    public function refreshCoverage(int $groupId):void {
        $settings=GsmPolicy::settings();
        $current=DB::table('gsm_coverages')->where('village_group_id',$groupId)->lockForUpdate()->first();
        $funding=$current ? DB::table('gsm_contributions')->where('id',$current->funding_contribution_id)
            ->where('status','paid')->where('kind','annual_service')->first() : null;
        $expired=$current && $current->expires_at && Carbon::parse($current->expires_at)->lte(now());
        if($expired) {
            // Renewal is a NEW verified annual payment made after the previous period expired.
            // Two same-period annual contributions must not buy two memberships automatically.
            $funding=DB::table('gsm_contributions')->where('village_group_id',$groupId)->where('status','paid')
                ->where('kind','annual_service')->where('paid_at','>=',$current->expires_at)
                ->orderBy('paid_at')->first();
        } elseif (!$funding) {
            // Before expiry, refund of the funding payment may be covered by another verified
            // annual-service payment; additional voluntary support never grants membership.
            $funding=DB::table('gsm_contributions')->where('village_group_id',$groupId)->where('status','paid')
                ->where('kind','annual_service')->orderBy('paid_at')->first();
        }
        if(!$funding) {
            DB::table('gsm_coverages')->where('village_group_id',$groupId)
                ->update(['status'=>'inactive','updated_at'=>now()]);
            return;
        }
        $keepPeriod=$current && !$expired && (string)$current->funding_contribution_id===(string)$funding->id;
        $start=$keepPeriod && $current->starts_at ? Carbon::parse($current->starts_at) : GsmPolicy::start($settings);
        $values=['funding_contribution_id'=>$funding->id,'status'=>$start?'active':'pending_campaign',
            'starts_at'=>$start,'expires_at'=>$start?$start->copy()->addYear():null,'updated_at'=>now()];
        if($current)DB::table('gsm_coverages')->where('id',$current->id)->update($values);
        else DB::table('gsm_coverages')->insert($values+['village_group_id'=>$groupId,'created_at'=>now()]);
    }
}
