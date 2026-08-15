<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ViniLog;
use App\Models\ViniReviewQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ViniResponseReportController extends Controller
{
    public function store(Request $request, string $requestId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'in:incorrect,harmful,outdated,other'],
            'details' => ['nullable', 'string', 'max:500'],
            'assistant_message' => ['required', 'string', 'max:10000'],
        ]);

        $user = $request->user();
        $log = ViniLog::query()
            ->where('user_id', $user->id)
            ->where('request_id', $requestId)
            ->first();

        $item = DB::transaction(function () use ($requestId, $validated, $user, $log): ViniReviewQueue {
            $item = ViniReviewQueue::query()
                ->where('user_id', $user->id)
                ->where('request_id', $requestId)
                ->lockForUpdate()
                ->first() ?? new ViniReviewQueue([
                    'user_id' => $user->id,
                    'request_id' => $requestId,
                ]);

            $reason = 'User report: '.$validated['reason'];
            if (! empty($validated['details'])) {
                $reason .= ' - '.trim($validated['details']);
            }

            $item->forceFill([
                'session_id' => data_get($log?->meta, 'session_id', $item->session_id),
                'query_hash' => $log?->raw_query_hash ?: $item->query_hash ?: hash('sha256', $requestId),
                'message_preview' => $log?->message_preview ?: $item->message_preview,
                'generated_answer' => mb_substr($validated['assistant_message'], 0, 10000),
                'intent' => $log?->classified_intent ?: $item->intent ?: 'user_report',
                'confidence' => $log?->confidence ?: $item->confidence,
                'answer_basis' => $log?->answer_basis ?: $item->answer_basis,
                'sources' => data_get($log?->meta, 'sources', $item->sources ?: []),
                'reason' => $reason,
                'status' => 'pending',
                'admin_notes' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ])->save();

            if ($log && ! $log->needs_review) {
                $log->forceFill(['needs_review' => true])->save();
            }

            return $item;
        });

        return response()->json([
            'success' => true,
            'message' => 'Thanks. This Vini response has been sent for review.',
            'report_id' => $item->id,
        ]);
    }
}
