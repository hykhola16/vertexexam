<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MockAttempt;
use App\Models\MockTest;
use App\Services\MockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MockAttemptController extends Controller
{
    public function store(Request $request, MockService $mockService, MockTest $mockTest): JsonResponse
    {
        return response()->json($mockService->start($request->user(), $mockTest), 201);
    }

    public function show(MockAttempt $mockAttempt): JsonResponse
    {
        abort_unless($mockAttempt->user_id === request()->user()->id, 403);

        return response()->json($mockAttempt->load('answers.question.options', 'mockTest.exam'));
    }

    public function answer(Request $request, MockAttempt $mockAttempt, MockService $mockService): JsonResponse
    {
        abort_unless($mockAttempt->user_id === $request->user()->id, 403);

        $payload = $request->validate([
            'answer_id' => ['required', 'exists:mock_attempt_answers,id'],
            'selected_option_id' => ['nullable', 'exists:question_options,id'],
            'mark_for_review' => ['nullable', 'boolean'],
            'bookmark' => ['nullable', 'boolean'],
            'time_spent_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json($mockService->answer($mockAttempt, $payload));
    }

    public function submit(MockAttempt $mockAttempt, MockService $mockService): JsonResponse
    {
        abort_unless($mockAttempt->user_id === request()->user()->id, 403);

        return response()->json($mockService->submit($mockAttempt));
    }
}
