<?php
namespace App\Http\Controllers\Api\V1\Billing;
use App\Services\Billing\BillingEventReceiver;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
final class ProviderWebhookController {
    public function google(Request $r,BillingEventReceiver $receiver):JsonResponse {
        $jwt=(string)$r->bearerToken();
        if(!$receiver->googleIdentity($jwt))return response()->json(['ok'=>false],401);
        try{$receiver->google((array)$r->json()->all());}
        catch(\Throwable){return response()->json(['ok'=>false],400);}
        return response()->json(['ok'=>true]);
    }
    public function cashfree(Request $r,BillingEventReceiver $receiver):JsonResponse {
        try{$ok=$receiver->cashfree($r->getContent(),$r->header('x-webhook-timestamp'),$r->header('x-webhook-signature'));}
        catch(\Throwable){return response()->json(['ok'=>false],400);}
        return response()->json(['ok'=>$ok],$ok?200:401);
    }
}
