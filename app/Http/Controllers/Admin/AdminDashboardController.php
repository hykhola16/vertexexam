<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\PracticeSession;
use App\Models\Referral;
use App\Models\Subscription;
use App\Models\TaxonomyMockAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AdminDashboardController extends Controller
{
    public function __invoke(): View
    {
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
