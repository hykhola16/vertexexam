<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\OtpChallenge;
use App\Models\OtpDeliveryAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
final class AuthAuditController extends Controller {
    public function providerStatus(\App\Services\SystemSettings $settings):JsonResponse {
        $configured=[];
        foreach(['msg91_auth_key','msg91_sender_number','registration_template','login_template','password_reset_template','gsm_template'] as $key)
            $configured[$key]=$settings->readForServer('auth',$key)!==null
                || !empty(config('services.msg91.'.match($key){
                    'msg91_auth_key'=>'auth_key','msg91_sender_number'=>'integrated_number',default=>$key
                }));
        $adminEnabled=$settings->readForServer('auth','msg91_enabled');
        $enabled=filter_var($adminEnabled??config('services.msg91.enabled',false),FILTER_VALIDATE_BOOLEAN);
        return response()->json(['ok'=>true,'data'=>[
            'provider'=>'msg91','enabled'=>$enabled,'configuration_present'=>$configured,
            'ready_for_provider_testing'=>$enabled && !in_array(false,$configured,true),
            'live_delivery_verified'=>false,
            'note'=>'Configuration presence is not proof of MSG91 sender/template approval or WhatsApp delivery.',
        ]]);
    }
    public function index(Request $request): JsonResponse {
        $d=$request->validate(['status'=>'sometimes|in:queued,accepted,failed,locked,consumed','purpose'=>'sometimes|in:registration,login,password_reset,gsm_supporter']);
        $query=OtpChallenge::query()->select(['id','phone_e164','purpose','state','wrong_attempts','send_count','created_at','expires_at']);
        if(isset($d['status'])) $query->where('state',$d['status']);
        if(isset($d['purpose'])) $query->where('purpose',$d['purpose']);
        $data=$query->latest()->paginate(30);
        $data->getCollection()->transform(fn($x)=>[
            'id'=>$x->id,'phone_masked'=>substr($x->phone_e164,0,3).'******'.substr($x->phone_e164,-2),
            'purpose'=>$x->purpose,'status'=>$x->state,'attempts'=>$x->wrong_attempts,
            'sends'=>$x->send_count,'created_at'=>$x->created_at,
        ]);
        return response()->json($data);
    }
}
