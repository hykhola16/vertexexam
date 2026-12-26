<?php
namespace App\Services\Billing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
final class GoogleSubscriptions {
    public function __construct(private readonly GooglePlayGateway $google,private readonly BillingCatalog $catalog,
        private readonly Entitlements $entitlements){}
    public function verifyForStudent(int $studentId,string $token,?string $claimedProduct=null):array {
        $tokenHash=hash('sha256',$token);
        $eventKey=hash('sha256','client-google-verify:'.$studentId.':'.$tokenHash);
        DB::table('billing_provider_events')->insertOrIgnore([
            'provider'=>'google_play','event_key_hash'=>$eventKey,'event_type'=>'client_purchase_verification',
            'reference'=>'student:'.$studentId,'status'=>'received','attempts'=>0,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('billing_provider_events')->where('provider','google_play')->where('event_key_hash',$eventKey)
            ->update(['status'=>'processing','attempts'=>DB::raw('attempts + 1'),'last_error'=>null,'updated_at'=>now()]);
        try{
            $result=$this->verifyProviderToken($studentId,$token,$claimedProduct);
            DB::table('billing_provider_events')->where('provider','google_play')->where('event_key_hash',$eventKey)
                ->update(['status'=>'processed','last_error'=>null,'processed_at'=>now(),'updated_at'=>now()]);
            return $result;
        }catch(\Throwable $e){
            $safe=$e instanceof \DomainException && preg_match('/^[A-Z0-9_]{3,100}$/',$e->getMessage())?$e->getMessage():'PROVIDER_VERIFICATION_FAILED';
            DB::table('billing_provider_events')->where('provider','google_play')->where('event_key_hash',$eventKey)
                ->update(['status'=>$e instanceof \DomainException?'rejected':'retry','last_error'=>$safe,'updated_at'=>now()]);
            throw $e;
        }
    }
    private function verifyProviderToken(int $studentId,string $token,?string $claimedProduct=null):array {
        if(strlen($token)<16 || strlen($token)>4096)throw new \DomainException('INVALID_PURCHASE_TOKEN');
        $details=$this->google->verify($token);
        $state=(string)($details['subscriptionState']??'UNKNOWN');
        $lines=$details['lineItems']??[];
        $known=[];
        foreach($lines as $line){
            if(!is_array($line))continue;
            $plan=$this->catalog->byProduct((string)($line['productId']??''));
            if($plan)$known[]=['plan'=>$plan,'line'=>$line];
        }
        if(count($known)!==1)throw new \DomainException('UNSUPPORTED_PLAY_PRODUCT_LINE_ITEMS');
        $matched=$known[0];$plan=$matched['plan'];$line=$matched['line'];
        if($claimedProduct!==null && $claimedProduct!==$plan->play_product_id)
            throw new \DomainException('PRODUCT_ID_MISMATCH');
        $accountHash=hash('sha256','vx:'.$studentId.':'.config('billing.play.package'));
        $external=$details['externalAccountIdentifiers']['obfuscatedExternalAccountId']??null;
        $known=DB::table('billing_purchases')->where('provider','google_play')
            ->where('provider_ref_hash',hash('sha256',$token))->first();
        $legacy=DB::table('billing_legacy_tokens')->where('purchase_token_hash',hash('sha256',$token))
            ->where('user_id',$studentId)->first();
        if($known && (int)$known->user_id!==$studentId)
            throw new \DomainException('PURCHASE_OWNED_BY_OTHER_ACCOUNT');
        $linked=$details['linkedPurchaseToken']??null;
        $prior=null;
        if(is_string($linked)&&$linked!==''){
            $prior=DB::table('billing_purchases')->where('provider','google_play')
                ->where('provider_ref_hash',hash('sha256',$linked))->first();
            if($prior && (int)$prior->user_id!==$studentId)
                throw new \DomainException('LINKED_PURCHASE_ACCOUNT_MISMATCH');
        }
        // Historical migrated tokens and Google-linked replacement tokens can have an old/no
        // obfuscated account identifier. A mismatching fresh identifier without such proof is denied.
        if($external!==null && !hash_equals($accountHash,(string)$external) && !$legacy && !$prior)
            throw new \DomainException('PLAY_PURCHASE_ACCOUNT_MISMATCH');
        if($external===null && !$known && !$legacy && !$prior)
            throw new \DomainException('PURCHASE_ACCOUNT_PROOF_REQUIRED');
        $fresh=!$known && !$legacy && !$prior;
        if($fresh && (!(bool)$plan->active || $plan->archived_at!==null || !$this->catalog->androidClientSupports((string)$plan->play_product_id)))
            throw new \DomainException('PLAY_PLAN_NOT_AVAILABLE_FOR_NEW_PURCHASES');
        // Existing historical/renewing purchases keep their original provider terms.
        // A NEW purchase must match the approved Play base plan for this product.
        $basePlan=(string)($line['offerDetails']['basePlanId']??'');
        if($fresh && $basePlan!==(string)$plan->play_base_plan_id)
            throw new \DomainException('UNAPPROVED_PLAY_BASE_PLAN');
        $expiry=isset($line['expiryTime'])?Carbon::parse($line['expiryTime']):null;
        $eligible=in_array($state,['SUBSCRIPTION_STATE_ACTIVE','SUBSCRIPTION_STATE_CANCELED','SUBSCRIPTION_STATE_IN_GRACE_PERIOD'],true);
        $summary=['product_id'=>$plan->play_product_id,'base_plan_id'=>$line['offerDetails']['basePlanId']??null,
            'acknowledgement_state'=>$details['acknowledgementState']??null,'auto_renew'=>$line['autoRenewingPlan']['autoRenewEnabled']??null,
            'acknowledgement_status'=>($details['acknowledgementState']??'')==='ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED'?'acknowledged':'not_required'];
        $id=$this->entitlements->upsertVerified($studentId,(int)$plan->id,'google_play',$token,$state,
            $eligible,$expiry,Crypt::encryptString($token),null,$line['latestSuccessfulOrderId']??null,$summary);
        if($legacy)DB::table('billing_legacy_tokens')->where('id',$legacy->id)->update(['status'=>'provider_verified','updated_at'=>now()]);
        // Only acknowledge PURCHASED, unacknowledged subscriptions; never acknowledge PENDING.
        if($eligible && ($details['acknowledgementState']??'')==='ACKNOWLEDGEMENT_STATE_PENDING'){
            try{
                $this->google->acknowledge($plan->play_product_id,$token);
                $summary['acknowledgement_status']='acknowledged';
                $summary['acknowledgement_state']='ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED';
            }catch(\Throwable $e){
                // Verification and entitlement are already provider-confirmed. Keep the
                // acknowledgement retryable by scheduled reconciliation instead of telling
                // the client that a successful payment failed verification.
                $summary['acknowledgement_status']='acknowledgement_pending';
                Log::warning('Google Play acknowledgement deferred for retry',['purchase_id'=>$id,'error'=>class_basename($e)]);
            }
            DB::table('billing_purchases')->where('id',$id)->update(['provider_summary'=>json_encode($summary,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
        }
        return ['purchase_id'=>$id,'provider'=>'google_play','state'=>$state,'plan'=>$plan->slug,
            'expires_at'=>$expiry?->toIso8601String(),'entitlement'=>$this->entitlements->forUser($studentId)];
    }
    /** RTDN doesn't supply a subscriptionId: derive everything from subscriptionsv2.get(token). */
    public function refreshKnownToken(string $token):array {
        $row=DB::table('billing_purchases')->where('provider','google_play')
            ->where('provider_ref_hash',hash('sha256',$token))->first();
        if(!$row){
            // On upgrade/replacement, the RTDN can arrive before Android reports the NEW token.
            // Resolve ownership solely by a provider-verified linkedPurchaseToken already owned in DB.
            $verified=$this->google->verify($token);
            $linked=$verified['linkedPurchaseToken']??null;
            if(!is_string($linked)||$linked==='')
                throw new \DomainException('UNLINKED_RTDN_TOKEN_REQUIRES_RECONCILIATION');
            $row=DB::table('billing_purchases')->where('provider','google_play')
                ->where('provider_ref_hash',hash('sha256',$linked))->first();
            if(!$row)throw new \DomainException('UNLINKED_RTDN_TOKEN_REQUIRES_RECONCILIATION');
        }
        return $this->verifyProviderToken((int)$row->user_id,$token);
    }
}
