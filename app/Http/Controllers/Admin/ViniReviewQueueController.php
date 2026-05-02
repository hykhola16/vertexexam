<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ViniReviewQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ViniReviewQueueController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status', 'pending');

        return response()->json(
            ViniReviewQueue::query()
                ->when($status, fn ($query) => $query->where('status', $status))
                ->latest()
                ->paginate(25)
        );
    }

    public function show(ViniReviewQueue $viniReviewQueue): JsonResponse
    {
        return response()->json($viniReviewQueue);
    }

    public function approve(Request $request, ViniReviewQueue $viniReviewQueue): JsonResponse
    {
        $viniReviewQueue->forceFill([
            'status' => 'approved',
            'admin_notes' => $request->input('admin_notes'),
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        return response()->json(['success' => true, 'item' => $viniReviewQueue->fresh()]);
    }

    public function reject(Request $request, ViniReviewQueue $viniReviewQueue): JsonResponse
    {
        $viniReviewQueue->forceFill([
            'status' => 'rejected',
            'admin_notes' => $request->input('admin_notes'),
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        return response()->json(['success' => true, 'item' => $viniReviewQueue->fresh()]);
    }

    public function fix(Request $request, ViniReviewQueue $viniReviewQueue): JsonResponse
    {
        $data = $request->validate([
            'admin_notes' => ['nullable', 'string'],
            'generated_answer' => ['nullable', 'string'],
        ]);

        $viniReviewQueue->forceFill([
            'status' => 'fixed',
            'generated_answer' => $data['generated_answer'] ?? $viniReviewQueue->generated_answer,
            'admin_notes' => $data['admin_notes'] ?? $viniReviewQueue->admin_notes,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        return response()->json(['success' => true, 'item' => $viniReviewQueue->fresh()]);
    }
}
