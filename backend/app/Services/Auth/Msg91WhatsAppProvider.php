<?php
namespace App\Services\Auth;
use App\Domain\Auth\Contracts\OtpDeliveryProvider;
use App\Domain\Auth\OtpPurpose;
use App\Services\SystemSettings;
use Illuminate\Support\Facades\Http;
use RuntimeException;
final class Msg91WhatsAppProvider implements OtpDeliveryProvider {
    public function __construct(private readonly SystemSettings $settings) {}
    private function setting(string $adminKey,string $envKey): string {
        return (string)($this->settings->readForServer('auth',$adminKey) ?: config('services.msg91.'.$envKey,''));
    }
    public function send(string $e164Phone, OtpPurpose $purpose, string $otp): array {
        // Super-admin settings may override the environment default; neither source is exposed to clients.
        if(!filter_var($this->setting('msg91_enabled','enabled'),FILTER_VALIDATE_BOOLEAN)) throw new RuntimeException('MSG91_NOT_ENABLED');
        $key=$this->setting('msg91_auth_key','auth_key');
        $sender=$this->setting('msg91_sender_number','integrated_number');
        $template=$this->setting(match($purpose){OtpPurpose::Registration=>'registration_template',OtpPurpose::Login=>'login_template',OtpPurpose::PasswordReset=>'password_reset_template',OtpPurpose::GsmSupporter=>'gsm_template'},match($purpose){OtpPurpose::Registration=>'registration_template',OtpPurpose::Login=>'login_template',OtpPurpose::PasswordReset=>'password_reset_template',OtpPurpose::GsmSupporter=>'gsm_template'});
        $namespace=$this->setting('msg91_template_namespace','template_namespace');
        if($key===''||$sender===''||$template===''||$namespace==='') throw new RuntimeException('MSG91_NOT_CONFIGURED');
        $component=(string)($this->settings->readForServer('auth','msg91_otp_component') ?: config('services.msg91.otp_component','body_1'));
        $buttonEnabled=filter_var($this->setting('msg91_otp_button_enabled','otp_button_enabled'),FILTER_VALIDATE_BOOLEAN);
        $buttonComponent=$this->setting('msg91_otp_button_component','otp_button_component') ?: 'button_1';
        $language=(string)($this->settings->readForServer('auth','msg91_language') ?: config('services.msg91.language','en_US'));
        // MSG91 templates must be approved for the integrated number; the component key is configurable.
        if(!preg_match('/^body_[1-9][0-9]*$/',$component)) throw new RuntimeException('MSG91_INVALID_COMPONENT');
        if($buttonEnabled&&!preg_match('/^button_[1-9][0-9]*$/',$buttonComponent)) throw new RuntimeException('MSG91_INVALID_BUTTON_COMPONENT');
        $components=[$component=>['type'=>'text','value'=>$otp]];
        if($buttonEnabled)$components[$buttonComponent]=['subtype'=>'url','type'=>'text','value'=>$otp];
        $payload=[
           'integrated_number'=>ltrim($sender,'+'),
           'content_type'=>'template',
           'payload'=>['messaging_product'=>'whatsapp','type'=>'template','template'=>[
               'name'=>$template,
               'language'=>['code'=>$language,'policy'=>'deterministic'],
               'namespace'=>$namespace,
               'to_and_components'=>[['to'=>[ltrim($e164Phone,'+')], 'components'=>$components]],
           ]],
        ];
        $response=Http::withHeaders(['authkey'=>$key,'accept'=>'application/json'])
            ->connectTimeout(5)->timeout(12)->post((string)config('services.msg91.endpoint'),$payload);
        $data=$response->json();
        if(!$response->successful() || !is_array($data) || ($data['hasError'] ?? false) === true || ($data['status'] ?? '') !== 'success') {
            throw new RuntimeException('MSG91_SEND_REJECTED');
        }
        return ['accepted'=>true,'provider'=>'msg91','request_id'=>substr((string)($data['request_id']??''),0,120)];
    }
}
