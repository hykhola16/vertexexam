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
        $payload = $request->validate([
            'client_request_id' => ['nullable', 'uuid'],
        ]);

        return response()->json(
            $mockService->start(
                $request->user(),
                $mockTest,
                $payload['client_request_id'] ?? $request->header('X-Request-ID')
            ),
            201
        );
    }

    public function show(TaxonomyMockAttempt $mockAttempt): JsonResponse
    {
        abort_unless($mockAttempt->user_id === request()->user()->id, 403);

        return response()->json(app(MockService::class)->load($mockAttempt));
    }

    public function answer(Request $request, TaxonomyMockAttempt $mockAttempt, MockService $mockService): JsonResponse
    {
        abort_unless($mockAttempt->user_id === $request->user()->id, 403);

        $payload = $this->validateAnswerPayload($request);

        return response()->json($mockService->answer($mockAttempt, $payload));
    }

    public function answerV2(Request $request, TaxonomyMockAttempt $mockAttempt, MockService $mockService): JsonResponse
    {
        abort_unless($mockAttempt->user_id === $request->user()->id, 403);

        $payload = $this->validateAnswerPayload($request, true);
        $result = $mockService->answerV2($mockAttempt, $payload);

        return response()->json($result['data'], $result['http_status']);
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

    protected function validateAnswerPayload(Request $request, bool $versioned = false): array
    {
        $rules = [
            'answer_id' => ['required', 'exists:taxonomy_mock_attempt_answers,id'],
            'selected_option_id' => ['nullable', 'string'],
            'mark_for_review' => ['nullable', 'boolean'],
            'bookmark' => ['nullable', 'boolean'],
            'time_spent_seconds' => ['nullable', 'integer', 'min:0'],
            'elapsed_seconds' => ['nullable', 'integer', 'min:0'],
            'option_switch_count' => ['nullable', 'integer', 'min:0'],
            'final_answer_changed' => ['nullable', 'boolean'],
            'was_revisited' => ['nullable', 'boolean'],
        ];

        if ($versioned) {
            $rules['operation_id'] = ['required', 'uuid'];
            $rules['expected_version'] = ['required', 'integer', 'min:0'];
        }

        return $request->validate($rules);
    }
}
