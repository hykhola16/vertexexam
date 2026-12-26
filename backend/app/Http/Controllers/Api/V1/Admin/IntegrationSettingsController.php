<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Jobs\Billing\ProcessBillingEvent;
use App\Domain\Auth\OtpPurpose;
use App\Domain\Auth\Contracts\OtpDeliveryProvider;
use App\Services\AuditWriter;
use App\Services\Billing\CashfreeGateway;
use App\Services\Integrations\IntegrationActivity;
use App\Services\Integrations\Msg91WhatsAppUtility;
use App\Services\Integrations\RuntimeIntegrationConfig;
use App\Services\SystemSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Strict, permission-gated, mask-only provider settings. No raw JSON or .env editing. */
final class IntegrationSettingsController {
    public function index(SystemSettings $settings, RuntimeIntegrationConfig $runtime): JsonResponse {
        $sections=['mail','cashfree','auth','app_update','onesignal'];
        $rows=array_values(array_filter($settings->catalogue(), fn($row)=>in_array($row['namespace'],$sections,true)));
        $creds=$runtime->cashfreeCredentials();
        $last=[];
        foreach(['smtp','cashfree','msg91'] as $provider) {
            $recent=DB::table('integration_activity_logs')->where('provider',$provider)->orderByDesc('id')->first(['status','action','created_at']);
            $last[$provider]=['last_test_status'=>$recent?->status, 'last_action'=>$recent?->action,
                'last_activity_at'=>$recent?->created_at,
                'failures_24h'=>DB::table('integration_activity_logs')->where('provider',$provider)->where('status','failed')
                    ->where('created_at','>=',now()->subDay())->count()];
        }
        return response()->json(['ok'=>true,'data'=>[
            'settings'=>$rows,
            'health'=>[
                'smtp'=>['configured'=>$runtime->mailReady(),'enabled'=>$runtime->value('mail','smtp_enabled')==='true',
                    'status'=>'configuration_only'],
                'cashfree'=>['environment'=>$creds['environment'],'configured'=>(bool)($creds['app_id']&&$creds['secret']),'webhook_ready'=>(bool)$creds['webhook_secret'],
                    'status'=>'configuration_only'],
            'onesignal'=>['enabled'=>$runtime->value('onesignal','enabled')==='true',
                'configured'=>(bool)($runtime->value('onesignal','app_id')&&$runtime->value('onesignal','rest_api_key')),
                'status'=>'configuration_only'],
            'msg91'=>['enabled'=>filter_var($runtime->value('auth','msg91_enabled',config('services.msg91.enabled')),FILTER_VALIDATE_BOOLEAN),
                    'configured'=>(bool)($runtime->value('auth','msg91_auth_key',config('services.msg91.auth_key'))
                        && $runtime->value('auth','msg91_sender_number',config('services.msg91.integrated_number'))
                        && $runtime->value('auth','msg91_template_namespace',config('services.msg91.template_namespace'))
                        && $runtime->value('auth','registration_template',config('services.msg91.registration_template'))
                        && $runtime->value('auth','login_template',config('services.msg91.login_template'))
                        && $runtime->value('auth','password_reset_template',config('services.msg91.password_reset_template'))
                        && $runtime->value('auth','gsm_template',config('services.msg91.gsm_template'))),
                    'status'=>'configuration_only'],
            ],
            'last_activity'=>$last,
            'note'=>'Configured does not prove provider connectivity, approved WhatsApp templates, or delivered messages.',
        ]]);
    }
    public function save(Request $request,SystemSettings $settings,RuntimeIntegrationConfig $runtime,string $namespace,string $key):JsonResponse {
        if (!in_array($namespace,['mail','auth','cashfree','app_update','onesignal'],true))return response()->json(['message'=>'Integration setting unavailable.'],404);
        $input=$request->validate([
            'value'=>['required','string','max:2048'],
            'expected_version'=>['required','integer','min:0'],
            'confirm_live'=>['sometimes','boolean'],
        ]);
        if ($namespace==='cashfree' && $key==='environment' && $input['value']==='production' && !($input['confirm_live']??false))
            throw ValidationException::withMessages(['confirm_live'=>'Confirm production mode explicitly.']);
        if($namespace==='onesignal'&&$key==='app_id'&&!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',$input['value']))
            throw ValidationException::withMessages(['value'=>'Enter the OneSignal App ID UUID.']);
        if($namespace==='onesignal'&&$key==='enabled'&&strtolower($input['value'])==='true'&&
            (!$runtime->value('onesignal','app_id') || !$runtime->value('onesignal','rest_api_key')))
            throw ValidationException::withMessages(['value'=>'Save the OneSignal App ID and REST API key before enabling push.']);
        try {$row=$settings->write($namespace,$key,$input['value'],(int)$input['expected_version'],
            (int)$request->user()->id,(string)$request->attributes->get('request_id'));}
        catch(InvalidArgumentException $e){return response()->json(['message'=>$e->getMessage(),'code'=>'INVALID_SETTING'],422);}
        return response()->json(['ok'=>true,'data'=>$row]);
    }

    public function pushHistory():JsonResponse {
        $rows=DB::table('onesignal_push_logs')->orderByDesc('id')->limit(50)->get([
            'id','actor_user_id','audience_type','target_user_id','title','message','provider_message_id','status','error_code','created_at']);
        return response()->json(['ok'=>true,'data'=>$rows]);
    }
    public function sendPush(Request $request,\App\Services\Integrations\OneSignalPushService $push,AuditWriter $audit):JsonResponse {
        $data=$request->validate(['audience'=>['required','in:all,student'],'student_id'=>['nullable','integer','min:1'],
            'title'=>['required','string','min:2','max:100'],'message'=>['required','string','min:2','max:1000']]);
        if($data['audience']==='student'&&!isset($data['student_id']))throw ValidationException::withMessages(['student_id'=>'Choose a student account ID.']);
        try{$result=$push->send($data['audience'],isset($data['student_id'])?(int)$data['student_id']:null,
            trim($data['title']),trim($data['message']),(int)$request->user()->id);}
        catch(\RuntimeException $e){return response()->json(['message'=>$e->getMessage(),'code'=>'ONESIGNAL_SEND_FAILED'],422);}
        $audit->record((int)$request->user()->id,'integrations.onesignal_push_sent','onesignal_push',
            (string)$result['log_id'],['audience'=>$data['audience'],'status'=>$result['status']]);
        return response()->json(['ok'=>true,'data'=>$result]);
    }
    public function sendTestEmail(Request $request,RuntimeIntegrationConfig $runtime,IntegrationActivity $activity,AuditWriter $audit):JsonResponse {
        $user=$request->user();
        if (!$user->email || !$user->email_verified_at)throw ValidationException::withMessages(['email'=>'Verify your admin email before testing SMTP.']);
        if (!$runtime->mailReady())throw ValidationException::withMessages(['smtp'=>'Save and enable complete SMTP settings first.']);
        try {
            $runtime->configureMail();
            Mail::raw('This is an authorized VertexExam SMTP connectivity test. No OTP or account details are included.',
                fn($m)=>$m->to($user->email)->subject('VertexExam SMTP Test'));
            $activity->record('smtp','test_email','accepted',$user->email,null,null,(int)$user->id);
            $audit->record((int)$user->id,'integrations.smtp_test','integration','smtp',['result'=>'accepted_not_delivered']);
            return response()->json(['ok'=>true,'data'=>['status'=>'accepted','note'=>'SMTP accepted the email; inbox delivery is not guaranteed.']]);
        }catch(\Throwable $e){
            $activity->record('smtp','test_email','failed',$user->email,null,'SMTP_TEST_FAILED',(int)$user->id);
            return response()->json(['message'=>'SMTP test failed. Check credentials, firewall and mail server.','code'=>'SMTP_TEST_FAILED'],422);
        }
    }
    public function checkCashfree(Request $request,CashfreeGateway $gateway,IntegrationActivity $activity,AuditWriter $audit):JsonResponse {
        $data=$request->validate(['order_id'=>['required','string','regex:/^(?:vx|gsm)_[a-f0-9]{32}$/D']]);
        try {
            $order=$gateway->order($data['order_id']);
            if(($order['order_id']??null)!==$data['order_id'])throw new \RuntimeException('PROVIDER_ORDER_MISMATCH');
            $activity->record('cashfree','test_order','accepted',null,null,null,(int)$request->user()->id);
            $audit->record((int)$request->user()->id,'integrations.cashfree_test','integration','cashfree',[
                'environment'=>$gateway->environment(),'result'=>'verified_order_reference']);
            return response()->json(['ok'=>true,'data'=>['environment'=>$gateway->environment(),
                'order_id'=>$data['order_id'],'status'=>$order['order_status']??'UNKNOWN',
                'note'=>'Read-only provider lookup: no payment created or entitlement granted.']]);
        }catch(\Throwable $e){
            $activity->record('cashfree','test_order','failed',null,null,'PROVIDER_ORDER_LOOKUP_FAILED',(int)$request->user()->id);
            return response()->json(['message'=>'Cashfree lookup failed. Verify credentials, environment and an existing VertexExam order ID.'],422);
        }
    }
    public function checkWebhookSignature(Request $request,CashfreeGateway $gateway):JsonResponse {
        $data=$request->validate(['raw_body'=>['required','string','max:131072'],
            'timestamp'=>['required','string','max:40'],'signature'=>['required','string','max:256']]);
        return response()->json(['ok'=>true,'data'=>['valid'=>$gateway->validWebhook($data['raw_body'],$data['timestamp'],$data['signature']),
            'note'=>'Diagnostic only; no payment fulfillment or webhook event is created.']]);
    }
    public function sendTestWhatsApp(Request $request, Msg91WhatsAppUtility $provider, AuditWriter $audit):JsonResponse {
        $data=$request->validate(['message_variable'=>['required','string','min:2','max:120'],
            'confirm_opt_in'=>['required','accepted']]);
        $user=$request->user();
        $phone=(string)$user->phone_e164;
        if (!$user->phone_verified_at || !preg_match('/^\\+91[6-9][0-9]{9}$/D',$phone))throw ValidationException::withMessages(['phone'=>'Verify your Admin mobile before sending a WhatsApp test.']);
        try {
            $result=$provider->sendApproved($phone,$data['message_variable'],true,(int)$user->id);
            $audit->record((int)$user->id,'integrations.whatsapp_test','integration','msg91',['result'=>'accepted_not_delivered']);
            return response()->json(['ok'=>true,'data'=>$result]);
        }catch(\Throwable $e){return response()->json(['message'=>'MSG91 WhatsApp test failed. Check approved utility template, sender and opt-in.'],422);}
    }
    public function sendTestOtpTemplate(Request $request,OtpDeliveryProvider $provider,
        IntegrationActivity $activity,AuditWriter $audit):JsonResponse {
        $data=$request->validate([
            'purpose'=>['required','in:registration,login,password_reset,gsm_supporter'],
            'confirm_opt_in'=>['required','accepted'],
        ]);
        $user=$request->user();$phone=(string)$user->phone_e164;
        if(!$user->phone_verified_at||!preg_match('/^\\+91[6-9][0-9]{9}$/D',$phone))
            throw ValidationException::withMessages(['phone'=>'Verify your Admin mobile before testing an OTP template.']);
        try {
            // Diagnostic only: this random code is deliberately not stored as an authentication challenge.
            $result=$provider->send($phone,OtpPurpose::from($data['purpose']),(string)random_int(100000,999999));
            $activity->record('msg91','otp_template_test','accepted',$phone,$result['request_id']??null,null,(int)$user->id);
            $audit->record((int)$user->id,'integrations.whatsapp_otp_test','integration','msg91',[
                'purpose'=>$data['purpose'],'result'=>'accepted_not_delivered']);
            return response()->json(['ok'=>true,'data'=>['status'=>'accepted','request_id'=>$result['request_id']??null,
                'purpose'=>$data['purpose'],'note'=>'MSG91 accepted a non-login test code; check provider delivery logs.']]);
        }catch(\Throwable $e){
            $activity->record('msg91','otp_template_test','failed',$phone,null,'OTP_TEMPLATE_TEST_FAILED',(int)$user->id);
            return response()->json(['message'=>'MSG91 OTP template test failed. Check sender, namespace, language, template and components.'],422);
        }
    }
    public function whatsappDelivery(Request $request,Msg91WhatsAppUtility $provider):JsonResponse {
        $data=$request->validate(['request_id'=>['required','string','regex:/^[a-zA-Z0-9_-]{6,128}$/D']]);
        // Only query request IDs that our application actually sent, to prevent arbitrary provider log browsing.
        if(!DB::table('integration_activity_logs')->where('provider','msg91')->where('provider_request_id',$data['request_id'])->exists())
            return response()->json(['message'=>'Unknown VertexExam message request.'],404);
        try {return response()->json(['ok'=>true,'data'=>$provider->deliveryReport($data['request_id'])]);}
        catch(\Throwable){return response()->json(['message'=>'Provider delivery report unavailable; try again later.'],503);}
    }
    public function activity(Request $request):JsonResponse {
        $data=$request->validate(['provider'=>['sometimes','in:smtp,cashfree,msg91,webhook']]);
        $q=DB::table('integration_activity_logs')->orderByDesc('id');
        if(isset($data['provider']))$q->where('provider',$data['provider']);
        return response()->json(['ok'=>true,'data'=>$q->paginate(30,['id','provider','action','status','provider_request_id','error_code','created_at'])]);
    }
    public function webhookEvents():JsonResponse {
        $rows=DB::table('billing_provider_events')->whereIn('provider',['cashfree','gsm_cashfree'])
            ->orderByDesc('id')->paginate(30,['id','provider','event_type','reference','status','attempts','created_at','processed_at']);
        return response()->json(['ok'=>true,'data'=>$rows]);
    }
    public function retryWebhook(Request $request,int $event,AuditWriter $audit):JsonResponse {
        $data=$request->validate(['reason'=>['required','string','min:8','max:250']]);
        $changed=DB::transaction(function()use($event){
            $q=DB::table('billing_provider_events')->where('id',$event)->lockForUpdate();$row=$q->first();
            if(!$row||!in_array($row->provider,['cashfree','gsm_cashfree'],true))return false;
            if(!in_array($row->status,['retry','dead_letter'],true))return false;
            $q->update(['status'=>'received','updated_at'=>now()]);return true;
        });
        if(!$changed)throw ValidationException::withMessages(['event'=>'Only failed Cashfree/GSM events can be retried.']);
        try { ProcessBillingEvent::dispatch($event)->onQueue('billing'); }
        catch(\Throwable $e) {
            DB::table('billing_provider_events')->where('id',$event)->where('status','received')
                ->update(['status'=>'dead_letter','updated_at'=>now()]);
            return response()->json(['message'=>'Billing queue unavailable; event remains retryable.'],503);
        }
        $audit->record((int)$request->user()->id,'integrations.webhook_requeued','billing_provider_event',(string)$event,
            ['reason'=>$data['reason'],'result'=>'queued_provider_reverification']);
        return response()->json(['ok'=>true,'data'=>['status'=>'queued','note'=>'Reverification happens on billing queue; no manual entitlement granted.']]);
    }
}
