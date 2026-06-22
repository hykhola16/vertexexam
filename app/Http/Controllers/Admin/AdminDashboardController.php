<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PlatformSettingsService;
use App\Services\AdminBackupStatusService;
use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\PracticeSession;
use App\Models\Referral;
use App\Models\Subscription;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyQuestionReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AdminDashboardController extends Controller
{
    public function __invoke(
        AdminBackupStatusService $backupStatusService,
        PlatformSettingsService $platformSettings
    ): View
    {
        $viniSettings = $platformSettings->section('vini');

        return view('admin.dashboard', [
            'stats' => [
                'students' => $this->safeCount(User::class, ['role'], fn ($query) => $query->where('role', 'student')),
                'active_users' => $this->safeCount(User::class, ['role', 'status'], fn ($query) => $query->where('role', 'student')->where('status', 'active')),
                'trial_users' => $this->safeCount(User::class, ['role', 'plan_type'], fn ($query) => $query->where('role', 'student')->where('plan_type', 'trial')),
                'free_users' => $this->safeCount(User::class, ['role', 'plan_type'], fn ($query) => $query->where('role', 'student')->where('plan_type', 'free')),
                'premium_users' => $this->safeCount(User::class, ['role', 'plan_type'], fn ($query) => $query->where('role', 'student')->where('plan_type', 'premium')),
                'practice_volume' => $this->safeSum(PracticeSession::class, 'question_count'),
                'mock_volume' => $this->safeCount(TaxonomyMockAttempt::class),
                'referrals' => $this->safeCount(Referral::class),
                'revenue' => $this->safeSum(Subscription::class, 'amount_paid'),
                'community_posts' => $this->safeCount(Doubt::class),
                'community_replies' => $this->safeCount(DoubtReply::class),
                'reported_questions' => $this->safeDistinctCount(
                    TaxonomyQuestionReport::class,
                    'taxonomy_question_id',
                    ['status', 'taxonomy_question_id'],
                    fn ($query) => $query->where('status', TaxonomyQuestionReport::STATUS_OPEN),
                ),
            ],
            'recent_students' => $this->safeCollection(
                User::class,
                ['role', 'created_at'],
                fn ($query) => $query->where('role', 'student')->latest()->take(8)->get(),
            ),
            'community_snapshot' => [
                'pinned_admin' => $this->safeFirst(
                    Doubt::class,
                    ['pin_slot', 'created_at'],
                    fn ($query) => $query->with('user')->where('pin_slot', 'admin')->latest()->first(),
                ),
                'pinned_doubt' => $this->safeFirst(
                    Doubt::class,
                    ['pin_slot', 'created_at'],
                    fn ($query) => $query->with('user')->where('pin_slot', 'doubt')->latest()->first(),
                ),
            ],
            'backup_snapshot' => $backupStatusService->dashboardSnapshot(request()->user()),
            'reported_question_snapshot' => [
                'route' => route('admin.reported-questions.index'),
                'open_questions' => $this->safeDistinctCount(
                    TaxonomyQuestionReport::class,
                    'taxonomy_question_id',
                    ['status', 'taxonomy_question_id'],
                    fn ($query) => $query->where('status', TaxonomyQuestionReport::STATUS_OPEN),
                ),
                'open_reports' => $this->safeCount(
                    TaxonomyQuestionReport::class,
                    ['status'],
                    fn ($query) => $query->where('status', TaxonomyQuestionReport::STATUS_OPEN),
                ),
                'reported_students' => $this->safeDistinctCount(
                    TaxonomyQuestionReport::class,
                    'user_id',
                    ['user_id'],
                ),
            ],
            'vini_snapshot' => [
                'enabled' => (bool) ($viniSettings['enabled'] ?? true),
                'toggle_route' => route('admin.settings.vini.toggle'),
            ],
        ]);
    }

    private function safeCount(string $modelClass, array $requiredColumns = [], ?callable $callback = null): int
    {
        if (! $this->modelHasSchema($modelClass, $requiredColumns)) {
            return 0;
        }

        try {
            $query = $modelClass::query();

            if ($callback) {
                $query = $callback($query) ?? $query;
            }

            return (int) $query->count();
        } catch (Throwable) {
            return 0;
        }
    }

    private function safeSum(string $modelClass, string $column, ?callable $callback = null): int
    {
        if (! $this->modelHasSchema($modelClass, [$column])) {
            return 0;
        }

        try {
            $query = $modelClass::query();

            if ($callback) {
                $query = $callback($query) ?? $query;
            }

            return (int) ($query->sum($column) ?? 0);
        } catch (Throwable) {
            return 0;
        }
    }

    private function safeDistinctCount(
        string $modelClass,
        string $distinctColumn,
        array $requiredColumns = [],
        ?callable $callback = null
    ): int {
        if (! $this->modelHasSchema($modelClass, array_merge($requiredColumns, [$distinctColumn]))) {
            return 0;
        }

        try {
            $query = $modelClass::query();

            if ($callback) {
                $query = $callback($query) ?? $query;
            }

            return (int) $query->distinct($distinctColumn)->count($distinctColumn);
        } catch (Throwable) {
            return 0;
        }
    }

    private function safeCollection(string $modelClass, array $requiredColumns, callable $callback): Collection
    {
        if (! $this->modelHasSchema($modelClass, $requiredColumns)) {
            return collect();
        }

        try {
            return $callback($modelClass::query());
        } catch (Throwable) {
            return collect();
        }
    }

    private function safeFirst(string $modelClass, array $requiredColumns, callable $callback): ?Model
    {
        if (! $this->modelHasSchema($modelClass, $requiredColumns)) {
            return null;
        }

        try {
            return $callback($modelClass::query());
        } catch (Throwable) {
            return null;
        }
    }

    private function modelHasSchema(string $modelClass, array $requiredColumns = []): bool
    {
        $table = (new $modelClass())->getTable();

        if (! Schema::hasTable($table)) {
            return false;
        }

        foreach ($requiredColumns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                return false;
            }
        }

        return true;
    }
}
