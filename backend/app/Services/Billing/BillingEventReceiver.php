<?php
namespace App\Services\Billing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use App\Jobs\Billing\ProcessBillingEvent;
final class BillingEventReceiver {
    public function __construct(private readonly CashfreeGateway $cashfree){}
    /** Pub/Sub push OIDC verified with Google, with exact configured expected audience and service identity. */
    public function googleIdentity(string $bearer):bool {
        $aud=(string)config('billing.play.pubsub_audience');$email=(string)config('billing.play.pubsub_service_email');
        if(!$aud||!$email||strlen($bearer)>8192||!$bearer)return false;
        try{$r=Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo',['id_token'=>$bearer]);
            if(!$r->successful())return false;
            $claims=$r->json();return is_array($claims)
                && in_array($claims['iss']??'', ['https://accounts.google.com','accounts.google.com'],true)
                && ($claims['aud']??null)===$aud && ($claims['email']??null)===$email
                && in_array($claims['email_verified']??null,[true,'true','1'],true);
        }catch(\Throwable){return false;}
    }
    public function google(array $pubsub):bool {
        $message=$pubsub['message']??null;
        if(!is_array($message)||!is_string($message['messageId']??null)||!is_string($message['data']??null))
            throw new \DomainException('MALFORMED_PUBSUB_MESSAGE');
        $raw=base64_decode($message['data'],true);
        if($raw===false||strlen($raw)>32768)throw new \DomainException('INVALID_PUBSUB_DATA');
        $rtdn=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if(($rtdn['packageName']??'')!==config('billing.play.package'))
            throw new \DomainException('WRONG_PACKAGE_NOTIFICATION');
        $notification=$rtdn['subscriptionNotification']??null;
        if(!is_array($notification) || empty($notification['purchaseToken']))return false; // non-subscription notification ignored
        $token=(string)$notification['purchaseToken'];
        $key=hash('sha256',$message['messageId']);
        $id=DB::table('billing_provider_events')->insertOrIgnore(['provider'=>'google_play','event_key_hash'=>$key,
            'event_type'=>'SUBSCRIPTION_'.($notification['notificationType']??'UNKNOWN'),
            'token_ciphertext'=>Crypt::encryptString($token),'status'=>'received',
            'created_at'=>now(),'updated_at'=>now()]);
        if($id){$event=DB::table('billing_provider_events')->where('provider','google_play')->where('event_key_hash',$key)->first();
            ProcessBillingEvent::dispatch((int)$event->id)->onQueue('billing');}
        return true;
    }
    public function cashfree(string $raw,?string $timestamp,?string $signature):bool {
        if(!$this->cashfree->validWebhook($raw,$timestamp,$signature))return false;
        if(strlen($raw)>131072)throw new \DomainException('OVERSIZED_CASHFREE_WEBHOOK');
        $event=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        $order=(string)($event['data']['order']['order_id']??'');
        if(!preg_match('/^(?:vx|gsm)_[a-f0-9]{32}$/',$order))return true; // unknown unrelated order safely ignored
        $type=(string)($event['type']??'UNKNOWN');
        $providerKey=(string)($event['data']['payment']['cf_payment_id']??$event['data']['refund']['cf_refund_id']??'');
        // Include event type + provider identifiers; different events cannot collapse into one.
        $key=hash('sha256',$type.'|'.$order.'|'.$providerKey.'|'.hash('sha256',$raw));
        $provider=str_starts_with($order,'gsm_')?'gsm_cashfree':'cashfree';
        $created=DB::table('billing_provider_events')->insertOrIgnore(['provider'=>$provider,'event_key_hash'=>$key,
            'event_type'=>substr($type,0,100),'reference'=>$order,'status'=>'received',
            'created_at'=>now(),'updated_at'=>now()]);
        if($created){$row=DB::table('billing_provider_events')->where('provider',$provider)->where('event_key_hash',$key)->first();
            ProcessBillingEvent::dispatch((int)$row->id)->onQueue('billing');}
        return true;
    }
}
