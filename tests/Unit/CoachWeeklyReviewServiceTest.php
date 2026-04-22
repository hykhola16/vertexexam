<?php

namespace Tests\Unit;

use App\Models\MockAttempt;
use App\Models\User;
use App\Services\CoachWeeklyReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoachWeeklyReviewServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_a_richer_weekly_review_preview_from_existing_signals(): void
    {
        $user = User::factory()->create();
        $mockAttempt = new MockAttempt();
        $mockAttempt->forceFill([
            'status' => 'submitted',
            'submitted_at' => now()->subDays(6),
        ]);

        $preview = app(CoachWeeklyReviewService::class)->build($user, [
            'overview' => [
                'accuracy' => 61.2,
                'mock_average' => 58.4,
                'streak' => 4,
            ],
            'readiness' => [
                'score' => 63.5,
                'band' => 'Building Momentum',
            ],
            'subject_performance' => [
                [
                    'id' => 10,
                    'name' => 'Mathematics',
                    'attempts' => 8,
                    'accuracy' => 52.5,
                    'mastery' => 'Recovering',
                ],
                [
                    'id' => 11,
                    'name' => 'Reasoning',
                    'attempts' => 12,
                    'accuracy' => 74.2,
                    'mastery' => 'Improving',
                ],
            ],
            'revision_queue' => [
                ['id' => 1],
                ['id' => 2],
                ['id' => 3],
            ],
            'trends' => [
                'timeline' => [
                    ['day' => 'Thu', 'date' => now()->subDays(6)->toDateString(), 'accuracy' => 0, 'volume' => 0],
                    ['day' => 'Fri', 'date' => now()->subDays(5)->toDateString(), 'accuracy' => 72, 'volume' => 8],
                    ['day' => 'Sat', 'date' => now()->subDays(4)->toDateString(), 'accuracy' => 65, 'volume' => 10],
                    ['day' => 'Sun', 'date' => now()->subDays(3)->toDateString(), 'accuracy' => 58, 'volume' => 7],
                    ['day' => 'Mon', 'date' => now()->subDays(2)->toDateString(), 'accuracy' => 81, 'volume' => 12],
                    ['day' => 'Tue', 'date' => now()->subDays(1)->toDateString(), 'accuracy' => 0, 'volume' => 0],
                    ['day' => 'Wed', 'date' => now()->toDateString(), 'accuracy' => 0, 'volume' => 0],
                ],
            ],
            'latest_submitted_mock' => $mockAttempt,
        ]);

        $this->assertSame('Weekly review preview', $preview['headline']);
        $this->assertSame(4, $preview['study_days']);
        $this->assertSame(37, $preview['weekly_practice_volume']);
        $this->assertSame('building', $preview['consistency_code']);
        $this->assertSame('due_revision', $preview['focus_code']);
        $this->assertSame('Building Momentum', $preview['readiness_band']);
        $this->assertSame(3, $preview['revision_due_count']);
        $this->assertSame(6, $preview['days_since_mock']);
        $this->assertSame('Mon', $preview['best_day']['day']);
        $this->assertSame('Mathematics', $preview['weakest_subject']['name']);
        $this->assertCount(3, $preview['highlights']);
        $this->assertStringContainsString('revision items are already due', $preview['summary']);
    }

    public function test_it_handles_sparse_new_user_signals_without_overclaiming(): void
    {
        $user = User::factory()->create();

        $preview = app(CoachWeeklyReviewService::class)->build($user, [
            'overview' => [
                'accuracy' => 0,
                'mock_average' => 0,
                'streak' => 0,
            ],
            'readiness' => [
                'score' => 22.0,
                'band' => 'Foundation Mode',
            ],
            'subject_performance' => [],
            'revision_queue' => [],
            'trends' => [
                'timeline' => [
                    ['day' => 'Thu', 'date' => now()->subDays(6)->toDateString(), 'accuracy' => 0, 'volume' => 0],
                    ['day' => 'Fri', 'date' => now()->subDays(5)->toDateString(), 'accuracy' => 0, 'volume' => 0],
                    ['day' => 'Sat', 'date' => now()->subDays(4)->toDateString(), 'accuracy' => 0, 'volume' => 0],
                    ['day' => 'Sun', 'date' => now()->subDays(3)->toDateString(), 'accuracy' => 0, 'volume' => 0],
                    ['day' => 'Mon', 'date' => now()->subDays(2)->toDateString(), 'accuracy' => 0, 'volume' => 0],
                    ['day' => 'Tue', 'date' => now()->subDays(1)->toDateString(), 'accuracy' => 0, 'volume' => 0],
                    ['day' => 'Wed', 'date' => now()->toDateString(), 'accuracy' => 0, 'volume' => 0],
                ],
            ],
            'latest_submitted_mock' => null,
        ]);

        $this->assertSame(0, $preview['study_days']);
        $this->assertSame('sparse', $preview['consistency_code']);
        $this->assertSame('mock_refresh', $preview['focus_code']);
        $this->assertSame('Foundation Mode', $preview['readiness_band']);
        $this->assertSame([], $preview['weakest_subject'] ?? []);
        $this->assertStringContainsString('No strong weekly pattern yet', $preview['summary']);
        $this->assertContains('No submitted mock yet, so benchmark freshness is still low.', $preview['highlights']);
    }
}
