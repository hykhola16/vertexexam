<?php
namespace App\Services\Billing;
use Illuminate\Support\Facades\Http;
use App\Services\Integrations\RuntimeIntegrationConfig;
final class CashfreeGateway {
    public function __construct(private readonly RuntimeIntegrationConfig $integration) {}
    public function environment():string {return $this->integration->cashfreeEnvironment();}
    public function assertReady():void {$c=$this->integration->cashfreeCredentials();if(empty($c['app_id'])||empty($c['secret']))throw new \RuntimeException('CASHFREE_NOT_CONFIGURED');}
    private function endpoint():string {
        return $this->environment()==='production'?'https://api.cashfree.com/pg':'https://sandbox.cashfree.com/pg';
    }
    private function call(string $method,string $path,array $body=[]):array {
        $creds=$this->integration->cashfreeCredentials();$key=$creds['app_id'];$secret=$creds['secret'];
        if(!$key||!$secret)throw new \RuntimeException('CASHFREE_NOT_CONFIGURED');
        $req=Http::withHeaders(['x-client-id'=>$key,'x-client-secret'=>$secret,
            'x-api-version'=>config('billing.cashfree.api_version'),'x-request-id'=>\Illuminate\Support\Str::uuid()->toString()])
            ->acceptJson()->timeout(20);
        $url=$this->endpoint().$path;
        $r=match($method){
            'GET'=>$req->get($url),
            'PATCH'=>$req->patch($url,$body),
            default=>$req->post($url,$body),
        };
        if(!$r->successful() || !is_array($r->json()))throw new \RuntimeException('CASHFREE_PROVIDER_ERROR_'.$r->status());
        return $r->json();
    }
    public function createOrder(array $data):array {return $this->call('POST','/orders',$data);}
    public function order(string $orderId):array {return $this->call('GET','/orders/'.rawurlencode($orderId));}
    /** Cashfree only terminates unpaid orders; a paid order must be reconciled instead. */
    public function terminateOrder(string $orderId):array {
        return $this->call('PATCH','/orders/'.rawurlencode($orderId),['order_status'=>'TERMINATE']);
    }
    public function payments(string $orderId):array {return $this->call('GET','/orders/'.rawurlencode($orderId).'/payments');}
    public function refunds(string $orderId):array {return $this->call('GET','/orders/'.rawurlencode($orderId).'/refunds');}
    public function validWebhook(string $raw,?string $timestamp,?string $signature):bool {
        $creds=$this->integration->cashfreeCredentials();$secret=(string)($creds['webhook_secret'] ?? '');
        if(!$secret || !ctype_digit((string)$timestamp) || !$signature || abs(time()-(int)$timestamp)>300)return false;
        return hash_equals(base64_encode(hash_hmac('sha256',$timestamp.$raw,$secret,true)),$signature);
    }
}
