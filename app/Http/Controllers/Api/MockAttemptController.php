<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Services\MockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MockAttemptController extends Controller
{
    public function store(Request $request, MockService $mockService, TaxonomyMock $mockTest): JsonResponse
    {
        return response()->json($mockService->start($request->user(), $mockTest), 201);
    }

    public function show(TaxonomyMockAttempt $mockAttempt): JsonResponse
    {
        abort_unless($mockAttempt->user_id === request()->user()->id, 403);

        return response()->json(app(MockService::class)->load($mockAttempt));
    }

    public function answer(Request $request, TaxonomyMockAttempt $mockAttempt, MockService $mockService): JsonResponse
    {
        abort_unless($mockAttempt->user_id === $request->user()->id, 403);

        $payload = $request->validate([
            'answer_id' => ['required', 'exists:taxonomy_mock_attempt_answers,id'],
            'selected_option_id' => ['nullable', 'string'],
            'mark_for_review' => ['nullable', 'boolean'],
            'bookmark' => ['nullable', 'boolean'],
            'time_spent_seconds' => ['nullable', 'integer', 'min:0'],
            'elapsed_seconds' => ['nullable', 'integer', 'min:0'],
            'option_switch_count' => ['nullable', 'integer', 'min:0'],
            'final_answer_changed' => ['nullable', 'boolean'],
            'was_revisited' => ['nullable', 'boolean'],
        ]);

        return response()->json($mockService->answer($mockAttempt, $payload));
    }

    public function pause(TaxonomyMockAttempt $mockAttempt, MockService $mockService): JsonResponse
    {
        abort_unless($mockAttempt->user_id === request()->user()->id, 403);

        return response()->json($mockService->pause($mockAttempt));
    }

    public function resume(TaxonomyMockAttempt $mockAttempt, MockService $mockService): JsonResponse
    {
        abort_unless($mockAttempt->user_id === request()->user()->id, 403);

        return response()->json($mockService->resume($mockAttempt));
    }

    public function violation(TaxonomyMockAttempt $mockAttempt, MockService $mockService): JsonResponse
    {
        abort_unless($mockAttempt->user_id === request()->user()->id, 403);

        return response()->json($mockService->registerViolation($mockAttempt));
    }

    public function submit(Request $request, TaxonomyMockAttempt $mockAttempt, MockService $mockService): JsonResponse
    {
        abort_unless($mockAttempt->user_id === $request->user()->id, 403);

        $payload = $request->validate([
            'force' => ['nullable', 'boolean'],
        ]);

        return response()->json($mockService->submit($mockAttempt, (bool) ($payload['force'] ?? false)));
    }
}
