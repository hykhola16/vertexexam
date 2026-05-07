<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TaxonomyPracticeSession;
use App\Services\PracticeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PracticeSessionController extends Controller
{
    public function store(Request $request, PracticeService $practiceService): JsonResponse
    {
        $payload = $request->validate([
            'exam_id' => ['nullable', 'exists:taxonomy_exams,id'],
            'subject_id' => ['nullable', 'exists:taxonomy_subjects,id'],
            'topic_id' => ['nullable', 'exists:taxonomy_master_topics,id'],
            'mode' => ['required', 'string'],
            'question_count' => ['nullable', 'integer', 'min:1', 'max:60'],
            'question_ids' => ['nullable', 'array'],
            'question_ids.*' => ['integer', 'exists:taxonomy_questions,id'],
            'taxonomy_question_ids' => ['nullable', 'array'],
            'taxonomy_question_ids.*' => ['integer', 'exists:taxonomy_questions,id'],
            'taxonomy_category_topic_ids' => ['nullable', 'array'],
            'taxonomy_category_topic_ids.*' => ['integer', 'exists:taxonomy_category_topics,id'],
            'taxonomy_master_topic_ids' => ['nullable', 'array'],
            'taxonomy_master_topic_ids.*' => ['integer', 'exists:taxonomy_master_topics,id'],
            'difficulty' => ['nullable', 'string'],
            'timed' => ['nullable', 'boolean'],
            'language' => ['nullable', 'string'],
            'explanation_mode' => ['nullable', 'string'],
            'mentor' => ['nullable', 'array'],
            'coverage_gap' => ['nullable', 'array'],
            'discovery' => ['nullable', 'array'],
            'smart_practice' => ['nullable', 'array'],
        ]);

        $session = $practiceService->createSession($request->user(), $payload);

        return response()->json($session, 201);
    }

    public function show(TaxonomyPracticeSession $practiceSession): JsonResponse
    {
        abort_unless($practiceSession->user_id === request()->user()->id, 403);

        return response()->json(app(PracticeService::class)->serializeSession($practiceSession));
    }

    public function answer(Request $request, TaxonomyPracticeSession $practiceSession, PracticeService $practiceService): JsonResponse
    {
        abort_unless($practiceSession->user_id === $request->user()->id, 403);

        $payload = $request->validate([
            'session_question_id' => ['required', 'exists:taxonomy_practice_session_questions,id'],
            'selected_option_id' => ['nullable', 'string'],
            'is_skipped' => ['nullable', 'boolean'],
            'bookmark' => ['nullable', 'boolean'],
            'time_spent_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json($practiceService->answer($practiceSession, $payload));
    }

    public function complete(TaxonomyPracticeSession $practiceSession, PracticeService $practiceService): JsonResponse
    {
        abort_unless($practiceSession->user_id === request()->user()->id, 403);

        return response()->json($practiceService->complete($practiceSession));
    }
}
