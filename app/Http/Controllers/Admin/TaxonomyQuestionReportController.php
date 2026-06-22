<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomyQuestionReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class TaxonomyQuestionReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['open', 'reviewed', 'all'])],
            'issue_type' => ['nullable', Rule::in(['all', ...array_keys(TaxonomyQuestionReport::issueOptions())])],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $status = $filters['status'] ?? 'open';
        $issueType = $filters['issue_type'] ?? 'all';
        $search = trim((string) ($filters['search'] ?? ''));

        $baseQuery = TaxonomyQuestionReport::query()
            ->with(['question.categoryTopic.masterTopic.subject.exam', 'user', 'reviewer'])
            ->when($status === 'open', fn ($query) => $query->where('status', TaxonomyQuestionReport::STATUS_OPEN))
            ->when($status === 'reviewed', fn ($query) => $query->where('status', TaxonomyQuestionReport::STATUS_REVIEWED))
            ->when($issueType !== 'all', fn ($query) => $query->where('issue_type', $issueType))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';

                $query->where(function ($inner) use ($search, $like) {
                    $inner
                        ->where('taxonomy_question_id', $search)
                        ->orWhere('more_info', 'like', $like)
                        ->orWhereHas('user', function ($userQuery) use ($like) {
                            $userQuery
                                ->where('name', 'like', $like)
                                ->orWhere('email', 'like', $like);
                        })
                        ->orWhereHas('question', function ($questionQuery) use ($search, $like) {
                            $questionQuery
                                ->where('id', $search)
                                ->orWhere('question_uid', 'like', $like)
                                ->orWhere('question_text', 'like', $like)
                                ->orWhereHas('categoryTopic', function ($categoryQuery) use ($like) {
                                    $categoryQuery
                                        ->where('name', 'like', $like)
                                        ->orWhere('slug', 'like', $like)
                                        ->orWhereHas('masterTopic', function ($masterTopicQuery) use ($like) {
                                            $masterTopicQuery
                                                ->where('name', 'like', $like)
                                                ->orWhere('slug', 'like', $like)
                                                ->orWhereHas('subject', function ($subjectQuery) use ($like) {
                                                    $subjectQuery
                                                        ->where('name', 'like', $like)
                                                        ->orWhereHas('exam', fn ($examQuery) => $examQuery->where('name', 'like', $like));
                                                });
                                        });
                                });
                        });
                });
            });

        $groupedReports = (clone $baseQuery)
            ->selectRaw('taxonomy_question_id, COUNT(*) as total_reports, COUNT(DISTINCT user_id) as student_count, MAX(created_at) as last_reported_at')
            ->groupBy('taxonomy_question_id')
            ->orderByDesc('last_reported_at')
            ->paginate(12)
            ->appends($request->except('page'));

        $questionIds = collect($groupedReports->items())
            ->pluck('taxonomy_question_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $reportsByQuestion = $questionIds === []
            ? collect()
            : (clone $baseQuery)
                ->whereIn('taxonomy_question_id', $questionIds)
                ->latest('created_at')
                ->get()
                ->groupBy('taxonomy_question_id');

        $reportGroups = collect($groupedReports->items())
            ->map(function (object $row) use ($reportsByQuestion): array {
                $reports = $reportsByQuestion->get((int) $row->taxonomy_question_id, collect());
                $latestReport = $reports->first();

                return [
                    'question' => $latestReport?->question,
                    'reports' => $reports,
                    'latest_report' => $latestReport,
                    'student_count' => (int) ($row->student_count ?? 0),
                    'total_reports' => (int) ($row->total_reports ?? 0),
                    'last_reported_at' => filled($row->last_reported_at) ? Carbon::parse($row->last_reported_at) : null,
                    'issue_counts' => $reports
                        ->groupBy('issue_type')
                        ->map(fn (Collection $group) => $group->count())
                        ->all(),
                ];
            })
            ->values();

        return view('admin.reported-questions', [
            'filters' => [
                'status' => $status,
                'issue_type' => $issueType,
                'search' => $search,
            ],
            'issueOptions' => TaxonomyQuestionReport::issueOptions(),
            'reportGroups' => $reportGroups,
            'groupedReports' => $groupedReports,
            'stats' => [
                'open_questions' => (int) TaxonomyQuestionReport::query()
                    ->where('status', TaxonomyQuestionReport::STATUS_OPEN)
                    ->distinct('taxonomy_question_id')
                    ->count('taxonomy_question_id'),
                'open_reports' => (int) TaxonomyQuestionReport::query()
                    ->where('status', TaxonomyQuestionReport::STATUS_OPEN)
                    ->count(),
                'reported_students' => (int) TaxonomyQuestionReport::query()
                    ->distinct('user_id')
                    ->count('user_id'),
            ],
        ]);
    }

    public function updateStatus(Request $request, TaxonomyQuestion $taxonomyQuestion): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([TaxonomyQuestionReport::STATUS_OPEN, TaxonomyQuestionReport::STATUS_REVIEWED])],
        ]);

        TaxonomyQuestionReport::query()
            ->where('taxonomy_question_id', $taxonomyQuestion->id)
            ->update([
                'status' => $data['status'],
                'reviewed_by' => $data['status'] === TaxonomyQuestionReport::STATUS_REVIEWED
                    ? $request->user()->id
                    : null,
                'reviewed_at' => $data['status'] === TaxonomyQuestionReport::STATUS_REVIEWED
                    ? now()
                    : null,
            ]);

        return back()->with(
            'status',
            $data['status'] === TaxonomyQuestionReport::STATUS_REVIEWED
                ? 'Question reports marked as reviewed.'
                : 'Question reports reopened.'
        );
    }
}
