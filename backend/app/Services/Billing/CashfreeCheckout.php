<?php
namespace App\Services\Billing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
final class CashfreeCheckout {
    public function __construct(private readonly BillingCatalog $catalog,private readonly CashfreeGateway $gateway,
        private readonly Entitlements $entitlements,private readonly GooglePlayGateway $google){}
    public function create(int $userId,string $slug,?string $externalToken=null,?string $taxState=null):array {
        $plan=$this->catalog->bySlug($slug);if(!$plan)throw new \DomainException('PLAN_NOT_AVAILABLE');
        if($externalToken!==null){
            if((string)DB::table('billing_policy')->where('key','cashfree_android_enabled')->value('value')!=='1')throw new \DomainException('CASHFREE_ANDROID_DISABLED');
            if(!$taxState || !in_array($taxState,self::INDIAN_STATES,true))throw new \DomainException('INDIAN_TAX_STATE_REQUIRED');
        }
        $user=DB::table('users')->where('id',$userId)->first(['id','name','phone_e164','email']);
        if(!$user||!preg_match('/^\+91[6-9][0-9]{9}$/',(string)$user->phone_e164))throw new \DomainException('VERIFIED_MOBILE_REQUIRED');
        $id=(string)Str::uuid();$external='vx_'.str_replace('-','',$id);
        $price=(int)$plan->web_price_paise;
        DB::table('billing_orders')->insert(['id'=>$id,'user_id'=>$userId,'billing_plan_id'=>$plan->id,
            'provider'=>'cashfree','amount_paise'=>$price,'currency'=>'INR','status'=>'created',
            'cf_order_id'=>$external,'external_transaction_token_ciphertext'=>$externalToken?Crypt::encryptString($externalToken):null,
            'external_transaction_id'=>$externalToken?$external:null,'external_transaction_tax_state'=>$externalToken?$taxState:null,
            'external_report_status'=>$externalToken?'awaiting_payment':'not_applicable','created_at'=>now(),'updated_at'=>now()]);
        try{$result=$this->gateway->createOrder(['order_id'=>$external,'order_amount'=>$price/100,
            'order_currency'=>'INR','customer_details'=>['customer_id'=>'vx'.$userId,
                'customer_name'=>$user->name,'customer_phone'=>substr($user->phone_e164,-10),
                'customer_email'=>$user->email ?: 'billing@vertexexam.in'],
            'order_meta'=>['return_url'=>rtrim(config('billing.web_origin'),'/').'/pricing.html?order_id='.$external],
            'order_note'=>'VertexExam '.$plan->slug.' Premium']);
        }catch(\Throwable $e){DB::table('billing_orders')->where('id',$id)->update(['status'=>'provider_error','updated_at'=>now()]);throw $e;}
        if(empty($result['payment_session_id']) || ($result['order_id']??null)!==$external){
            DB::table('billing_orders')->where('id',$id)->update(['status'=>'provider_error','updated_at'=>now()]);
            throw new \RuntimeException('INVALID_CASHFREE_ORDER_RESPONSE');
        }
        DB::table('billing_orders')->where('id',$id)->update(['status'=>'pending',
            'cf_payment_session_ciphertext'=>Crypt::encryptString($result['payment_session_id']),'updated_at'=>now()]);
        return ['order_id'=>$external,'payment_session_id'=>$result['payment_session_id'],
            'environment'=>$this->gateway->environment(),'amount_paise'=>$price,'currency'=>'INR'];
    }
    public function sync(string $external):array {
        $record=DB::table('billing_orders')->where('cf_order_id',$external)->first();
        if(!$record)throw new \DomainException('ORDER_NOT_FOUND');
        $verified=$this->gateway->order($external);
        if(($verified['order_id']??'')!==$external || ($verified['order_currency']??'')!==$record->currency ||
            (int)round(((float)($verified['order_amount']??-1))*100)!==(int)$record->amount_paise)
            throw new \RuntimeException('CASHFREE_ORDER_AMOUNT_MISMATCH');
        if(($verified['order_status']??'')!=='PAID')return ['status'=>'pending'];
        $payments=$this->gateway->payments($external);
        $eligible=array_values(array_filter($payments,fn($p)=>is_array($p)&&($p['payment_status']??'')==='SUCCESS' &&
            ($p['is_captured']??true)!==false && ($p['payment_currency']??$record->currency)===$record->currency &&
            (int)round(((float)($p['payment_amount']??-1))*100)===(int)$record->amount_paise));
        if(count($eligible)!==1)throw new \RuntimeException('CASHFREE_SUCCESS_PAYMENT_NOT_UNIQUE');
        $payment=$eligible[0];$paymentId=(string)($payment['cf_payment_id']??'');
        if(!$paymentId)throw new \RuntimeException('CASHFREE_PAYMENT_ID_MISSING');
        $refunds=$this->gateway->refunds($external);
        $completed=0;
        foreach($refunds as $refund)if(is_array($refund) && ($refund['refund_status']??'')==='SUCCESS')
            $completed+=(int)round(((float)($refund['refund_amount']??0))*100);
        if($completed>0){ // Do not grant on refund or partial refund; requires finance review.
            $this->entitlements->revokeProviderRef('cashfree',$paymentId,'REFUND_RECORDED');
            DB::table('billing_orders')->where('id',$record->id)->update(['status'=>'refunded','updated_at'=>now()]);
            return ['status'=>'refunded'];
        }
        $plan=DB::table('billing_plans')->where('id',$record->billing_plan_id)->first();
        $paidAt=isset($payment['payment_completion_time'])?Carbon::parse($payment['payment_completion_time']):now();
        $result=DB::transaction(function()use($record,$plan,$external,$paymentId,$paidAt){
            $locked=DB::table('billing_orders')->where('id',$record->id)->lockForUpdate()->first();
            if($locked->status==='refunded')return ['status'=>'refunded'];
            $existing=DB::table('billing_purchases')->where('provider','cashfree')->where('provider_ref_hash',hash('sha256',$paymentId))->first();
            $start=$existing && $existing->starts_at ? Carbon::parse($existing->starts_at) : $paidAt;
            // Web one-time prepaid access. Never shift expiry forward on a repeat webhook.
            $expiry=$existing?Carbon::parse($existing->expires_at):$start->copy()->addDays((int)$plan->duration_days);
            $purchaseId=$this->entitlements->upsertVerified((int)$record->user_id,(int)$plan->id,'cashfree',
                $paymentId,'PAID',true,$expiry,null,$record->id,$external,['product_id'=>null,'web_price_paise'=>$record->amount_paise,'started_at'=>$start->toIso8601String()]);
            DB::table('billing_orders')->where('id',$record->id)->update(['status'=>'paid',
                'cf_payment_id'=>$paymentId,'paid_at'=>$paidAt,'updated_at'=>now()]);
            return ['status'=>'paid','purchase_id'=>$purchaseId,'entitlement'=>$this->entitlements->forUser((int)$record->user_id)];
        },3);
        if(($result['status']??'')==='paid' && !empty($record->external_transaction_token_ciphertext))$this->reportExternal($record,$paidAt);
        return $result;
    }
    private const INDIAN_STATES=['ANDAMAN AND NICOBAR ISLANDS','ANDHRA PRADESH','ARUNACHAL PRADESH','ASSAM','BIHAR','CHANDIGARH','CHHATTISGARH','DADRA AND NAGAR HAVELI','DADRA AND NAGAR HAVELI AND DAMAN AND DIU','DAMAN AND DIU','DELHI','GOA','GUJARAT','HARYANA','HIMACHAL PRADESH','JAMMU AND KASHMIR','JHARKHAND','KARNATAKA','KERALA','LADAKH','LAKSHADWEEP','MADHYA PRADESH','MAHARASHTRA','MANIPUR','MEGHALAYA','MIZORAM','NAGALAND','ODISHA','PUDUCHERRY','PUNJAB','RAJASTHAN','SIKKIM','TAMIL NADU','TELANGANA','TRIPURA','UTTAR PRADESH','UTTARAKHAND','WEST BENGAL'];
    private function reportExternal(object $order,Carbon $paidAt):void {
        if($order->external_report_status==='reported')return;
        try{
            $token=Crypt::decryptString($order->external_transaction_token_ciphertext);
            // Listed plan prices are GST-inclusive at 18%; report the split in paise.
            $total=(int)$order->amount_paise;$tax=(int)round($total*18/118);$preTax=$total-$tax;
            $price=fn(int $paise)=>['currency'=>'INR','priceMicros'=>(string)($paise*10000)];
            $response=$this->google->reportExternalTransaction((string)$order->external_transaction_id,[
                'originalPreTaxAmount'=>$price($preTax),'originalTaxAmount'=>$price($tax),
                'transactionTime'=>$paidAt->toIso8601String(),
                'recurringTransaction'=>['externalTransactionToken'=>$token,'externalSubscription'=>['subscriptionType'=>'PREPAID']],
                'userTaxAddress'=>['regionCode'=>'IN','administrativeArea'=>$order->external_transaction_tax_state],
            ]);
            if(($response['transactionState']??'')!=='TRANSACTION_REPORTED')throw new \RuntimeException('GOOGLE_EXTERNAL_TRANSACTION_NOT_REPORTED');
            DB::table('billing_orders')->where('id',$order->id)->update(['external_report_status'=>'reported','external_reported_at'=>now(),'updated_at'=>now()]);
        }catch(\Throwable $e){
            DB::table('billing_orders')->where('id',$order->id)->update(['external_report_status'=>'retry','updated_at'=>now()]);
            report($e); // Entitlement remains active; the scheduled reconciler retries reporting.
        }
    }
}
