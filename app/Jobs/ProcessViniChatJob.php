<?php

namespace App\Jobs;

use App\Events\ViniResponseReady;
use App\Models\User;
use App\Models\ViniChatJob;
use App\Services\Vini\ViniOrchestratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessViniChatJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $jobId,
        public int $userId,
        public string $message,
        public string $sessionId,
        public string $requestId,
    ) {
    }

    public function handle(ViniOrchestratorService $orchestratorService): void
    {
        $job = ViniChatJob::query()->find($this->jobId);
        if (! $job) {
            return;
        }

        $job->forceFill(['status' => 'processing'])->save();

        $user = User::query()->find($this->userId);
        if (! $user) {
            $job->forceFill([
                'status' => 'failed',
                'error' => 'User not found.',
            ])->save();

            return;
        }

        try {
            $response = $orchestratorService->handleWithRequestId(
                $this->message,
                $user,
                $this->sessionId,
                $this->requestId,
            );

            $meta = is_array($response['meta'] ?? null) ? $response['meta'] : [];
            $meta['broadcast_failed'] = false;
            $meta['broadcast_error_message'] = null;
            $response['meta'] = $meta;

            $job->forceFill([
                'status' => 'completed',
                'response' => $response,
                'error' => null,
            ])->save();

            try {
                event(new ViniResponseReady($user->id, $this->sessionId, $this->requestId, $response));
            } catch (\Throwable $broadcastThrowable) {
                $response['meta']['broadcast_failed'] = true;
                $response['meta']['broadcast_error_message'] = $broadcastThrowable->getMessage();

                $job->forceFill([
                    'status' => 'completed',
                    'response' => $response,
                    'error' => null,
                ])->save();

                Log::warning('Vini response broadcast failed, keeping polling job completed.', [
                    'job_id' => $this->jobId,
                    'request_id' => $this->requestId,
                    'session_id' => $this->sessionId,
                    'user_id' => $this->userId,
                    'broadcast_failed' => true,
                    'broadcast_error_message' => $broadcastThrowable->getMessage(),
                ]);
            }
        } catch (\Throwable $throwable) {
            $job->forceFill([
                'status' => 'failed',
                'error' => $throwable->getMessage(),
            ])->save();
        }
    }
}
