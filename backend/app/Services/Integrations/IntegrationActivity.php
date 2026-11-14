<?php
namespace App\Services\Integrations;
use Illuminate\Support\Facades\DB;
final class IntegrationActivity {
    public function record(string $provider, string $action, string $status, ?string $recipient = null,
        ?string $providerRequestId = null, ?string $errorCode = null, ?int $actorId = null): void {
        DB::table('integration_activity_logs')->insert([
            'provider'=>$provider, 'action'=>$action, 'status'=>$status,
            'recipient_hash'=>$recipient === null ? null : hash_hmac('sha256', $recipient, (string)config('app.key')),
            'provider_request_id'=>$providerRequestId ? substr($providerRequestId,0,128) : null,
            'error_code'=>$errorCode ? substr($errorCode,0,70) : null,
            'actor_id'=>$actorId, 'created_at'=>now(),
        ]);
    }
}
