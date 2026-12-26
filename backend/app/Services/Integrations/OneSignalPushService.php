<?php
namespace App\Services\Integrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class OneSignalPushService
{
    public function __construct(private readonly RuntimeIntegrationConfig $runtime) {}

    public function send(string $audience, ?int $studentId, string $title, string $message, int $actorId): array
    {
        $appId=$this->runtime->value('onesignal','app_id');
        $apiKey=$this->runtime->value('onesignal','rest_api_key');
        if($this->runtime->value('onesignal','enabled')!=='true'||!$appId||!$apiKey)
            throw new RuntimeException('OneSignal is disabled or its App ID/API key is not configured.');
        if(!preg_match('/^[a-f0-9-]{36}$/iD',$appId))throw new RuntimeException('OneSignal App ID is invalid.');
        if($audience==='student'&&(! $studentId || !DB::table('users')->where('id',$studentId)->exists()))
            throw new RuntimeException('Student account was not found.');

        $logId=DB::table('onesignal_push_logs')->insertGetId([
            'actor_user_id'=>$actorId,'audience_type'=>$audience,'target_user_id'=>$audience==='student'?$studentId:null,
            'title'=>$title,'message'=>$message,'status'=>'sending','created_at'=>now(),'updated_at'=>now(),
        ]);
        $body=['app_id'=>$appId,'target_channel'=>'push','headings'=>['en'=>$title,'hi'=>$title],
            'contents'=>['en'=>$message,'hi'=>$message],'name'=>'VertexExam admin notification'];
        if($audience==='all')$body['included_segments']=['Subscribed Users'];
        else $body['include_aliases']=['external_id'=>[(string)$studentId]];
        try{
            $response=Http::acceptJson()->asJson()->withHeaders(['Authorization'=>'Key '.$apiKey])
                ->connectTimeout(5)->timeout(20)->post('https://api.onesignal.com/notifications',$body);
            if(!$response->successful())throw new RuntimeException('OneSignal rejected the push. Check credentials, segment and platform configuration.');
            $providerId=$response->json('id');
            if(!is_string($providerId)||$providerId==='')throw new RuntimeException('OneSignal did not accept any subscribed recipients.');
            DB::table('onesignal_push_logs')->where('id',$logId)->update([
                'provider_message_id'=>$providerId,'status'=>'accepted','updated_at'=>now(),
            ]);
            return ['log_id'=>$logId,'status'=>'accepted','provider_message_id'=>$providerId,
                'note'=>'OneSignal accepted the request; device delivery depends on permission and FCM configuration.'];
        }catch(\Throwable $e){
            DB::table('onesignal_push_logs')->where('id',$logId)->update([
                'status'=>'failed','error_code'=>$e instanceof RuntimeException?'ONESIGNAL_REJECTED':'ONESIGNAL_UNAVAILABLE','updated_at'=>now(),
            ]);
            if($e instanceof RuntimeException)throw $e;
            throw new RuntimeException('OneSignal is temporarily unavailable. Check server connectivity and try again.');
        }
    }
}
