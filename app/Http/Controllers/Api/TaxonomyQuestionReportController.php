<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyQuestionReport;
use App\Services\TaxonomyQuestionViewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaxonomyQuestionReportController extends Controller
{
    public function store(
        Request $request,
        TaxonomyMockAttempt $mockAttempt,
        TaxonomyQuestionViewService $questionViewService
    ): JsonResponse {
        abort_unless((int) $mockAttempt->user_id === (int) $request->user()->id, 403);

        if ((string) $mockAttempt->status !== 'submitted') {
            throw ValidationException::withMessages([
                'attempt' => 'Questions can only be reported from submitted solution review.',
            ]);
        }

        $data = $request->validate([
            'answer_id' => ['required', 'integer', 'exists:taxonomy_mock_attempt_answers,id'],
            'issue_type' => ['required', Rule::in(array_keys(TaxonomyQuestionReport::issueOptions()))],
            'more_info' => ['nullable', 'string', 'max:1000'],
        ]);

        $answer = $mockAttempt->answers()
            ->with('question.categoryTopic.masterTopic.subject.exam')
            ->whereKey((int) $data['answer_id'])
            ->firstOrFail();

        $question = $answer->question;

        $report = TaxonomyQuestionReport::query()->updateOrCreate(
            [
                'taxonomy_question_id' => $question->id,
                'user_id' => $request->user()->id,
            ],
            [
                'taxonomy_mock_attempt_id' => $mockAttempt->id,
                'taxonomy_mock_attempt_answer_id' => $answer->id,
                'issue_type' => $data['issue_type'],
                'more_info' => filled($data['more_info'] ?? null)
                    ? trim((string) $data['more_info'])
                    : null,
                'reported_via' => $request->is('api/*') ? 'mobile' : 'web',
                'question_snapshot' => $questionViewService->buildQuestionPayload($question, 'english', true),
                'status' => TaxonomyQuestionReport::STATUS_OPEN,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]
        );

        $studentReportCount = TaxonomyQuestionReport::query()
            ->where('taxonomy_question_id', $question->id)
            ->distinct('user_id')
            ->count('user_id');

        return response()->json([
            'reported' => true,
            'message' => 'Thanks. Your report has been submitted for review.',
            'result' => [
                'report_id' => $report->id,
                'taxonomy_question_id' => $question->id,
                'issue_type' => $report->issue_type,
                'student_report_count' => $studentReportCount,
            ],
        ]);
    }

    public function storeFromPractice(
        Request $request,
        TaxonomyPracticeSession $practiceSession,
        TaxonomyQuestionViewService $questionViewService
    ): JsonResponse {
        abort_unless((int) $practiceSession->user_id === (int) $request->user()->id, 403);

        $data = $request->validate([
            'session_question_id' => ['required', 'integer', 'exists:taxonomy_practice_session_questions,id'],
            'issue_type' => ['required', Rule::in(array_keys(TaxonomyQuestionReport::issueOptions()))],
            'more_info' => ['nullable', 'string', 'max:1000'],
        ]);

        $sessionQuestion = $practiceSession->sessionQuestions()
            ->with('question.categoryTopic.masterTopic.subject.exam')
            ->whereKey((int) $data['session_question_id'])
            ->firstOrFail();

        $question = $sessionQuestion->question;

        $report = TaxonomyQuestionReport::query()->updateOrCreate(
            [
                'taxonomy_question_id' => $question->id,
                'user_id' => $request->user()->id,
            ],
            [
                'taxonomy_mock_attempt_id' => null,
                'taxonomy_mock_attempt_answer_id' => null,
                'issue_type' => $data['issue_type'],
                'more_info' => filled($data['more_info'] ?? null)
                    ? trim((string) $data['more_info'])
                    : null,
                'reported_via' => $request->is('api/*') ? 'mobile' : 'web',
                'question_snapshot' => $questionViewService->buildQuestionPayload($question, 'english', true),
                'status' => TaxonomyQuestionReport::STATUS_OPEN,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]
        );

        $studentReportCount = TaxonomyQuestionReport::query()
            ->where('taxonomy_question_id', $question->id)
            ->distinct('user_id')
            ->count('user_id');

        return response()->json([
            'reported' => true,
            'message' => 'Thanks. Your report has been submitted for review.',
            'result' => [
                'report_id' => $report->id,
                'taxonomy_question_id' => $question->id,
                'issue_type' => $report->issue_type,
                'student_report_count' => $studentReportCount,
            ],
        ]);
    }
}
