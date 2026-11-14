<?php
namespace App\Services\Integrations;
use App\Services\SystemSettings;
use Illuminate\Support\Facades\Http;
use RuntimeException;
final class Msg91WhatsAppUtility {
    public function __construct(private readonly SystemSettings $settings,private readonly IntegrationActivity $activity) {}
    private function value(string $key,string $configKey):string {
        return (string)($this->settings->readForServer('auth',$key) ?? config('services.msg91.'.$configKey,''));
    }
    /** Send only a previously approved utility template. Receipt means accepted by API, NOT delivered. */
    public function sendApproved(string $recipient, string $variable, bool $consentConfirmed=false, ?int $actorId=null):array {
        if (!$consentConfirmed) throw new RuntimeException('WHATSAPP_OPT_IN_REQUIRED');
        if (!preg_match('/^\\+[1-9][0-9]{8,14}$/D',$recipient)) throw new RuntimeException('INVALID_RECIPIENT');
        if (trim($variable)==='' || strlen($variable)>120 || preg_match('/[\\x00-\\x1F]/',$variable)) throw new RuntimeException('INVALID_TEMPLATE_VARIABLE');
        if ($this->value('msg91_enabled','enabled')!=='true' && !filter_var($this->value('msg91_enabled','enabled'),FILTER_VALIDATE_BOOLEAN)) throw new RuntimeException('MSG91_DISABLED');
        if ($this->settings->readForServer('auth','msg91_utility_enabled')!=='true') throw new RuntimeException('WHATSAPP_UTILITY_DISABLED');
        $key=$this->value('msg91_auth_key','auth_key');$sender=$this->value('msg91_sender_number','integrated_number');
        $template=(string)$this->settings->readForServer('auth','msg91_utility_template');
        $language=$this->value('msg91_language','language') ?: 'en_US';
        $component=$this->settings->readForServer('auth','msg91_utility_component') ?: 'body_1';
        if (!$key||!$sender||!preg_match('/^[A-Za-z0-9_.-]{1,100}$/D',$template)||!preg_match('/^body_[1-9][0-9]*$/D',$component)) throw new RuntimeException('WHATSAPP_TEMPLATE_NOT_CONFIGURED');
        $payload=['integrated_number'=>ltrim($sender,'+'),'content_type'=>'template',
            'payload'=>['type'=>'template','template'=>[
                'name'=>$template,'language'=>['code'=>$language,'policy'=>'deterministic'],
                'to_and_components'=>[['to'=>[ltrim($recipient,'+')],
                    'components'=>[$component=>['type'=>'text','value'=>$variable]]]],
            ]]];
        try {
            $r=Http::withHeaders(['authkey'=>$key,'accept'=>'application/json'])->connectTimeout(5)->timeout(12)
                ->post((string)config('services.msg91.endpoint'),$payload);
            $data=$r->json();
            if(!$r->successful()||!is_array($data)||($data['hasError']??false)===true||($data['status']??'')!=='success') throw new RuntimeException('MSG91_UTILITY_REJECTED');
            $requestId=substr((string)($data['request_id']??''),0,128);
            $this->activity->record('msg91','utility_template','accepted',$recipient,$requestId,null,$actorId);
            return ['accepted'=>true,'delivery_status'=>'unknown','request_id'=>$requestId];
        }catch(\Throwable $e){
            $this->activity->record('msg91','utility_template','failed',$recipient,null,'PROVIDER_SEND_FAILED',$actorId);
            throw new RuntimeException('MSG91_UTILITY_SEND_FAILED',0,$e);
        }
    }
    /** Provider report API: returns only whitelisted fields; no message bodies or customer numbers. */
    public function deliveryReport(string $requestId):array {
        if(!preg_match('/^[a-zA-Z0-9_-]{6,128}$/D',$requestId))throw new RuntimeException('INVALID_REQUEST_ID');
        $key=$this->value('msg91_auth_key','auth_key');if(!$key)throw new RuntimeException('MSG91_NOT_CONFIGURED');
        $r=Http::withHeaders(['authkey'=>$key,'accept'=>'application/json'])->connectTimeout(5)->timeout(12)
            ->get('https://control.msg91.com/api/v5/report/logs/wa',[
                'startDate'=>now()->subDays(2)->format('Y-m-d'),'endDate'=>now()->format('Y-m-d'),
                'requestId'=>$requestId,'limit'=>'10','fields'=>'requestId,status,requestedAt,sentTime,deliveryTime,templateName,failureReason']);
        if(!$r->successful()||!is_array($r->json()))throw new RuntimeException('MSG91_REPORT_UNAVAILABLE');
        $body=$r->json();$entries=$body['data']??[];
        if(!is_array($entries))throw new RuntimeException('MSG91_REPORT_UNAVAILABLE');
        $result=[];
        foreach(array_slice($entries,0,10) as $entry){
            if(!is_array($entry) || (string)($entry['requestId']??'')!==$requestId)continue;
            $result[]=['request_id'=>$requestId,'status'=>substr((string)($entry['status']??'unknown'),0,32),
                'requested_at'=>$entry['requestedAt']??null,'sent_at'=>$entry['sentTime']??null,
                'delivered_at'=>$entry['deliveryTime']??null,'template_name'=>substr((string)($entry['templateName']??''),0,100),
                'failure_reason'=>isset($entry['failureReason'])?'Provider reported failure':null];
        }
        return $result;
    }
}
