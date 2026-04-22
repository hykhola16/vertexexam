<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MockTest;
use App\Models\PlanAccessRule;
use App\Models\Question;
use App\Models\SystemSetting;
use App\Models\Topic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', [
            'planRules' => PlanAccessRule::all(),
            'settings' => SystemSetting::orderBy('group')->get(),
        ]);
    }

    public function weaknessSystem(): View
    {
        $singleMockConfig = config('weakness_detection');
        $globalConfig = config('global_weakness');
        $defaultIdeal = (int) data_get($globalConfig, 'density.ideal_question_fallback', 5);

        $topicsUsingDefaultIdeal = Topic::query()
            ->with('subject.exam')
            ->where('ideal_question_count', $defaultIdeal)
            ->orderBy('subject_id')
            ->orderBy('display_order')
            ->orderBy('name')
            ->limit(40)
            ->get();

        $questionsMissingExpectedTime = Question::query()
            ->where(function ($query) {
                $query->whereNull('metadata')
                    ->orWhereRaw("JSON_EXTRACT(metadata, '$.expected_time') IS NULL");
            })
            ->count();

        $sectionalMocksMissingGeneratedType = MockTest::query()
            ->where('category', 'sectional')
            ->where(function ($query) {
                $query->whereNull('meta')
                    ->orWhereRaw("JSON_EXTRACT(meta, '$.generated_type') IS NULL");
            })
            ->count();

        return view('admin.settings.weakness-system', [
            'singleMockConfig' => $singleMockConfig,
            'globalConfig' => $globalConfig,
            'defaultIdeal' => $defaultIdeal,
            'topicsUsingDefaultIdeal' => $topicsUsingDefaultIdeal,
            'stats' => [
                'topics_total' => Topic::query()->count(),
                'topics_using_default_ideal' => Topic::query()->where('ideal_question_count', $defaultIdeal)->count(),
                'questions_missing_expected_time' => $questionsMissingExpectedTime,
                'sectional_mocks_missing_generated_type' => $sectionalMocksMissingGeneratedType,
            ],
            'implementationDecisions' => [
                [
                    'title' => 'Density source',
                    'value' => 'topics.ideal_question_count with default fallback 5 only when stored value is invalid/corrupted.',
                    'review_needed' => 'Manually tune topic ideals from admin topics screen; do not leave everything at 5.',
                ],
                [
                    'title' => 'Mock type resolution',
                    'value' => 'full => full, generated subject => subject, generated topic => topic, PYQ => full. Sectional fallback uses topic_id/subject_id meta when generated_type is absent.',
                    'review_needed' => 'Older/manual sectional mocks should carry generated_type explicitly for cleaner analytics.',
                ],
                [
                    'title' => 'No-data prior fallback',
                    'value' => 'topic data -> formula, else subject average, else overall average, else neutral 50.',
                    'review_needed' => 'Neutral 50 keeps UI stable, but long-term this should be validated against actual user outcomes.',
                ],
                [
                    'title' => 'Phase-1 UI scope',
                    'value' => 'Global weakness is stored backend-side; result screens continue to show per-mock weakness only.',
                    'review_needed' => 'Mentor/adaptive practice should consume global weakness only after manual validation.',
                ],
            ],
            'parameterCards' => [
                ['label' => 'Context Weights', 'value' => json_encode(data_get($globalConfig, 'context_weights', []))],
                ['label' => 'Decay', 'value' => json_encode(data_get($globalConfig, 'decay', []))],
                ['label' => 'Velocity', 'value' => json_encode(data_get($globalConfig, 'velocity', []))],
                ['label' => 'Prior', 'value' => json_encode(data_get($globalConfig, 'prior', []))],
                ['label' => 'Single Mock Time Config', 'value' => json_encode(data_get($singleMockConfig, 'TIME_CONFIG', []))],
                ['label' => 'Single Mock UI Thresholds', 'value' => json_encode(data_get($singleMockConfig, 'UI', []))],
            ],
            'advice' => [
                'Review ideal_question_count topic-by-topic. This is the most sensitive manual input in global weighting.',
                'Backfill expected_time per question from real attempt medians later; current difficulty fallback is safe but coarse.',
                'Audit difficulty labels. Wrong difficulty tagging directly distorts both single-mock and global reliability.',
                'Add explicit generated_type on every sectional mock, including admin-created mocks, to remove fallback inference.',
                'Track separate revisit_count and first_view_time later. Current was_revisited flag is binary and loses depth.',
                'Validate velocity thresholds using real historical data. +/-5 is stable for now but should be calibrated from score movement distributions.',
                'Consider per-exam context weights later if PYQ/full realism differs across exams.',
                'Compare global weakness ranks with actual practice outcomes before wiring mentor recommendations.',
                'Consider storing question-level expected_time confidence later, not just raw expected_time.',
                'Add drift monitoring for topics that remain at neutral 50 for too long; it usually signals missing coverage, not true balance.',
                'Use global weakness final_rank for prioritization, but keep raw global_weakness visible in debug/admin views for interpretation.',
                'If a topic has too many zero-data users, revisit whether taxonomy is too granular or question coverage is too sparse.',
            ],
        ]);
    }

    public function updateRule(Request $request, PlanAccessRule $planAccessRule): RedirectResponse
    {
        $data = $request->validate([
            'daily_mock_limit' => ['required', 'integer'],
            'weekly_mock_limit' => ['required', 'integer'],
            'daily_random_practice_limit' => ['required', 'integer'],
            'daily_subject_practice_limit' => ['required', 'integer'],
            'hard_only' => ['nullable', 'boolean'],
            'ai_enabled' => ['nullable', 'boolean'],
        ]);

        $planAccessRule->update($data);

        return back()->with('status', 'Plan rule updated.');
    }
}
