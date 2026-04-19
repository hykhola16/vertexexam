<?php

namespace App\Services;

use App\Models\MockAttemptAnswer;
use App\Models\PracticeSessionQuestion;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    public function overview(User $user): array
    {
        $practiceAnswers = PracticeSessionQuestion::query()
            ->whereHas('session', fn ($query) => $query->where('user_id', $user->id))
            ->whereNotNull('is_correct')
            ->get();

        $mockAnswers = MockAttemptAnswer::query()
            ->whereHas('attempt', fn ($query) => $query->where('user_id', $user->id))
            ->whereNotNull('is_correct')
            ->get();

        $allAnswers = $practiceAnswers->concat($mockAnswers);
        $attempted = $allAnswers->count();
        $correct = $allAnswers->where('is_correct', true)->count();
        $studySeconds = (int) $user->practiceSessions()->sum('time_spent_seconds') + (int) $user->mockAttempts()->sum('time_spent_seconds');

        return [
            'attempted' => $attempted,
            'accuracy' => $attempted > 0 ? round(($correct / $attempted) * 100, 1) : 0,
            'study_hours' => round($studySeconds / 3600, 1),
            'streak' => $this->calculateStreak($user),
            'mock_average' => round((float) $user->mockAttempts()->avg('score'), 1),
        ];
    }

    public function subjectPerformance(User $user): array
    {
        return DB::table('practice_session_questions')
            ->join('practice_sessions', 'practice_sessions.id', '=', 'practice_session_questions.practice_session_id')
            ->join('questions', 'questions.id', '=', 'practice_session_questions.question_id')
            ->join('subjects', 'subjects.id', '=', 'questions.subject_id')
            ->where('practice_sessions.user_id', $user->id)
            ->selectRaw('subjects.id, subjects.name, subjects.icon, COUNT(*) as attempts, SUM(CASE WHEN practice_session_questions.is_correct = 1 THEN 1 ELSE 0 END) as corrects, AVG(practice_session_questions.time_spent_seconds) as avg_time')
            ->groupBy('subjects.id', 'subjects.name', 'subjects.icon')
            ->orderByDesc('attempts')
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'icon' => $row->icon,
                'attempts' => (int) $row->attempts,
                'accuracy' => $row->attempts ? round(($row->corrects / $row->attempts) * 100, 1) : 0,
                'avg_time' => round((float) $row->avg_time, 1),
                'mastery' => $this->masteryLabel($row->attempts ? ($row->corrects / $row->attempts) * 100 : 0),
            ])
            ->toArray();
    }

    public function trends(User $user): array
    {
        $days = collect(range(6, 0))->map(function (int $offset) use ($user) {
            $date = Carbon::today()->subDays($offset);
            $answers = PracticeSessionQuestion::query()
                ->whereHas('session', fn ($query) => $query
                    ->where('user_id', $user->id)
                    ->whereDate('created_at', $date))
                ->whereNotNull('is_correct')
                ->get();

            $attempts = $answers->count();
            $accuracy = $attempts ? round(($answers->where('is_correct', true)->count() / $attempts) * 100, 1) : 0;

            return [
                'day' => $date->format('D'),
                'date' => $date->toDateString(),
                'accuracy' => $accuracy,
                'volume' => $attempts,
            ];
        });

        return [
            'accuracy' => $days->pluck('accuracy'),
            'study_volume' => $days->pluck('volume'),
            'timeline' => $days->toArray(),
        ];
    }

    public function milestones(User $user): array
    {
        $overview = $this->overview($user);
        $mocks = $user->mockAttempts()->count();
        $subjects = collect($this->subjectPerformance($user));

        return collect([
            ['title' => '100 Questions Solved', 'done' => $overview['attempted'] >= 100, 'share_type' => 'progress'],
            ['title' => '7 Day Streak', 'done' => $overview['streak'] >= 7, 'share_type' => 'streak'],
            ['title' => '5 Mocks Completed', 'done' => $mocks >= 5, 'share_type' => 'mock_result'],
            ['title' => 'One Subject Mastered', 'done' => $subjects->contains(fn ($subject) => $subject['accuracy'] >= 75), 'share_type' => 'improvement'],
        ])->toArray();
    }

    protected function calculateStreak(User $user): int
    {
        $days = collect(
            $user->practiceSessions()
                ->selectRaw('DATE(created_at) as study_day')
                ->groupBy('study_day')
                ->pluck('study_day')
        )->map(fn ($date) => Carbon::parse($date)->toDateString());

        $streak = 0;
        $cursor = Carbon::today();

        while ($days->contains($cursor->toDateString())) {
            $streak++;
            $cursor->subDay();
        }

        return $streak;
    }

    protected function masteryLabel(float $accuracy): string
    {
        return match (true) {
            $accuracy >= 80 => 'Mastering',
            $accuracy >= 65 => 'Improving',
            $accuracy >= 45 => 'Recovering',
            default => 'Weak',
        };
    }
}
