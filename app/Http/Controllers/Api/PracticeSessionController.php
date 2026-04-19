<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Services\PracticeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PracticeSessionController extends Controller
{
    public function store(Request $request, PracticeService $practiceService): JsonResponse
    {
        $payload = $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'subject_id' => ['nullable', 'exists:subjects,id'],
            'topic_id' => ['nullable', 'exists:topics,id'],
            'mode' => ['required', 'string'],
            'question_count' => ['nullable', 'integer', 'min:5', 'max:60'],
            'question_ids' => ['nullable', 'array'],
            'question_ids.*' => ['integer', 'exists:questions,id'],
            'difficulty' => ['nullable', 'string'],
            'timed' => ['nullable', 'boolean'],
            'language' => ['nullable', 'string'],
            'explanation_mode' => ['nullable', 'string'],
        ]);

        $session = $practiceService->createSession($request->user(), $payload);

        return response()->json($session, 201);
    }

    public function show(PracticeSession $practiceSession): JsonResponse
    {
        abort_unless($practiceSession->user_id === request()->user()->id, 403);

        return response()->json(
            $practiceSession->load('sessionQuestions.question.options', 'subject', 'topic')
        );
    }

    public function answer(Request $request, PracticeSession $practiceSession, PracticeService $practiceService): JsonResponse
    {
        abort_unless($practiceSession->user_id === $request->user()->id, 403);

        $payload = $request->validate([
            'session_question_id' => ['required', 'exists:practice_session_questions,id'],
            'selected_option_id' => ['nullable', 'exists:question_options,id'],
            'is_skipped' => ['nullable', 'boolean'],
            'bookmark' => ['nullable', 'boolean'],
            'time_spent_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json($practiceService->answer($practiceSession, $payload));
    }

    public function complete(PracticeSession $practiceSession, PracticeService $practiceService): JsonResponse
    {
        abort_unless($practiceSession->user_id === request()->user()->id, 403);

        return response()->json($practiceService->complete($practiceSession));
    }

    public function report(Request $request, Question $question): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $question->reports()->create([
            'user_id' => $request->user()->id,
            'message' => $data['message'],
        ]);

        return response()->json(['status' => 'reported']);
    }
}
