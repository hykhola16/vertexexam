<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessViniChatJob;
use App\Models\ViniChatJob;
use App\Services\Vini\ViniOrchestratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ViniChatController extends Controller
{
    public function store(Request $request, ViniOrchestratorService $orchestratorService): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:2000'],
            'session_id' => ['nullable', 'string', 'max:100'],
            'delivery' => ['nullable', 'in:auto,websocket,polling,sync'],
        ]);

        $user = $request->user();
        $sessionId = $data['session_id'] ?? (string) Str::uuid();
        $requestId = (string) Str::uuid();
        $delivery = $data['delivery'] ?? 'auto';

        if (
            $delivery === 'sync'
            || $this->shouldForceSyncDelivery($delivery)
            || ! $orchestratorService->shouldQueue($data['message'], $user, $sessionId)
        ) {
            $response = $orchestratorService->handleWithRequestId($data['message'], $user, $sessionId, $requestId);

            return response()->json($response, $response['success'] ? 200 : 422, [
                'Connection' => 'keep-alive',
            ]);
        }

        $jobId = (string) Str::uuid();
        ViniChatJob::query()->create([
            'id' => $jobId,
            'user_id' => $user->id,
            'session_id' => $sessionId,
            'request_id' => $requestId,
            'status' => 'pending',
            'expires_at' => now()->addDay(),
        ]);

        ProcessViniChatJob::dispatch($jobId, $user->id, $data['message'], $sessionId, $requestId);

        return response()->json([
            'job_id' => $jobId,
            'request_id' => $requestId,
            'session_id' => $sessionId,
        ], 202, [
            'Connection' => 'keep-alive',
        ]);
    }

    protected function shouldForceSyncDelivery(string $delivery): bool
    {
        if ($delivery !== 'auto') {
            return false;
        }

        return app()->environment('local') && config('queue.default') !== 'sync';
    }
}
