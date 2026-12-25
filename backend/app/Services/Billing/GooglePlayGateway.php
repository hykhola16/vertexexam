<?php
namespace App\Services\Billing;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
final class GooglePlayGateway {
    private function credentials():array {
        $path=(string)config('billing.play.credentials_path');
        if($path==='' || !is_file($path))throw new \RuntimeException('GOOGLE_PLAY_CREDENTIALS_NOT_CONFIGURED');
        $data=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if(!isset($data['client_email'],$data['private_key'],$data['token_uri']) ||
            $data['token_uri']!=='https://oauth2.googleapis.com/token')throw new \RuntimeException('INVALID_GOOGLE_CREDENTIALS');
        return $data;
    }
    private function jwtPart(array $data):string {return rtrim(strtr(base64_encode(json_encode($data,JSON_THROW_ON_ERROR)),'+/','-_'),'=');}
    private function token():string {
        return Cache::remember('vertex.billing.google_access_token',3000,function(){
            $credentials=$this->credentials();$at=time();
            $data=$this->jwtPart(['alg'=>'RS256','typ'=>'JWT']).'.'.$this->jwtPart([
                'iss'=>$credentials['client_email'],'scope'=>'https://www.googleapis.com/auth/androidpublisher',
                'aud'=>'https://oauth2.googleapis.com/token','iat'=>$at,'exp'=>$at+3500]);
            if(!openssl_sign($data,$signature,$credentials['private_key'],OPENSSL_ALGO_SHA256))
                throw new \RuntimeException('GOOGLE_AUTH_SIGNATURE_FAILED');
            $assertion=$data.'.'.rtrim(strtr(base64_encode($signature),'+/','-_'),'=');
            $r=Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token',[
                'grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$assertion]);
            if(!$r->successful() || !is_string($r->json('access_token')))
                throw new \RuntimeException('GOOGLE_OAUTH_UNAVAILABLE');
            return $r->json('access_token');
        });
    }
    public function verify(string $purchaseToken):array {
        $package=config('billing.play.package');
        $url='https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'.$package.
            '/purchases/subscriptionsv2/tokens/'.rawurlencode($purchaseToken);
        $r=Http::withToken($this->token())->acceptJson()->timeout(20)->get($url);
        if(!$r->successful())throw new \RuntimeException('GOOGLE_PURCHASE_VERIFICATION_FAILED_'.$r->status());
        return $r->json();
    }
    public function acknowledge(string $productId,string $purchaseToken):void {
        $url='https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'.config('billing.play.package').
            '/purchases/subscriptions/'.rawurlencode($productId).'/tokens/'.rawurlencode($purchaseToken).':acknowledge';
        $r=Http::withToken($this->token())->timeout(20)->withBody('{}','application/json')->send('POST',$url);
        if(!$r->successful())throw new \RuntimeException('GOOGLE_ACKNOWLEDGEMENT_FAILED_'.$r->status());
    }
    public function assertExternalReportingReady():void { $this->credentials(); }
    public function reportExternalTransaction(string $externalId,array $payload):array {
        $package=(string)config('billing.play.package');
        $url='https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'.rawurlencode($package).
            '/externalTransactions';
        $r=Http::withToken($this->token())->acceptJson()->timeout(20)->post($url.'?'.http_build_query(['externalTransactionId'=>$externalId]),$payload);
        if($r->successful())return (array)$r->json();
        // A retry after a lost response must be idempotent. Verify the already-created
        // record rather than issuing another report or treating a duplicate as success.
        if($r->status()===409){
            $get=Http::withToken($this->token())->acceptJson()->timeout(20)->get($url.'/'.rawurlencode($externalId));
            if($get->successful() && $get->json('transactionState')==='TRANSACTION_REPORTED')return (array)$get->json();
        }
        throw new \RuntimeException('GOOGLE_EXTERNAL_TRANSACTION_REPORT_FAILED_'.$r->status());
    }
}
