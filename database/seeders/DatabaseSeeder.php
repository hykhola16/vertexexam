<?php

namespace Database\Seeders;

use App\Models\AppNotification;
use App\Models\CommunityUpvote;
use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\Exam;
use App\Models\MarketingAsset;
use App\Models\MockAttempt;
use App\Models\MockAttemptAnswer;
use App\Models\MockTest;
use App\Models\PlanAccessRule;
use App\Models\PracticeSession;
use App\Models\PracticeSessionQuestion;
use App\Models\PricingPlan;
use App\Models\Question;
use App\Models\ReadinessSnapshot;
use App\Models\RecommendationSnapshot;
use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\RevisionItem;
use App\Models\Subject;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        mt_srand(20260419);

        if ($this->shouldResetExistingData()) {
            Schema::disableForeignKeyConstraints();
            foreach ([
                'recommendation_snapshots',
                'readiness_snapshots',
                'system_health_snapshots',
                'system_alerts',
                'system_alert_settings',
                'community_upvotes',
                'doubt_replies',
                'doubts',
                'app_notifications',
                'admin_notification_deliveries',
                'admin_notification_campaigns',
                'admin_mail_messages',
                'admin_mail_threads',
                'referral_rewards',
                'referrals',
                'bookmarks',
                'revision_items',
                'mock_attempt_answers',
                'mock_attempts',
                'mock_test_questions',
                'practice_session_questions',
                'practice_sessions',
                'subscriptions',
                'wallet_transactions',
                'question_reports',
                'user_activity_logs',
                'mock_tests',
                'question_options',
                'pricing_plans',
                'plan_access_rules',
                'questions',
                'topics',
                'subjects',
                'marketing_assets',
                'system_settings',
                'exams',
                'users',
            ] as $table) {
                DB::table($table)->truncate();
            }
            Schema::enableForeignKeyConstraints();
        }

        PlanAccessRule::upsert([
            [
                'plan_type' => 'trial',
                'daily_mock_limit' => 1,
                'weekly_mock_limit' => 7,
                'daily_random_practice_limit' => 0,
                'daily_subject_practice_limit' => 25,
                'hard_only' => true,
                'ai_enabled' => true,
                'allowed_modes' => json_encode(['subject', 'mixed', 'timed', 'pyq']),
                'ui_copy' => json_encode(['banner' => 'Trial unlocks real hard questions for 2 days.']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'plan_type' => 'free',
                'daily_mock_limit' => 0,
                'weekly_mock_limit' => 1,
                'daily_random_practice_limit' => 10,
                'daily_subject_practice_limit' => 0,
                'hard_only' => false,
                'ai_enabled' => false,
                'allowed_modes' => json_encode(['mixed']),
                'ui_copy' => json_encode(['banner' => 'Free mode gives 10 daily random questions and one weekly mock.']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'plan_type' => 'premium',
                'daily_mock_limit' => 20,
                'weekly_mock_limit' => 100,
                'daily_random_practice_limit' => 250,
                'daily_subject_practice_limit' => 250,
                'hard_only' => false,
                'ai_enabled' => true,
                'allowed_modes' => json_encode(['subject', 'topic', 'weak_subject', 'mixed', 'timed', 'pyq']),
                'ui_copy' => json_encode(['banner' => 'Premium unlocks full AI mentor, revision engine and analytics depth.']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ], ['plan_type'], [
            'daily_mock_limit',
            'weekly_mock_limit',
            'daily_random_practice_limit',
            'daily_subject_practice_limit',
            'hard_only',
            'ai_enabled',
            'allowed_modes',
            'ui_copy',
            'updated_at',
        ]);

        User::query()->updateOrCreate(['email' => 'admin@vertexexam.ai'], [
            'name' => 'Vertex Admin',
            'email' => 'admin@vertexexam.ai',
            'phone' => '9999999000',
            'state' => 'Haryana',
            'district' => 'Hisar',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
            'selected_exam_id' => null,
            'plan_type' => 'premium',
            'trial_started_at' => now()->subDays(4),
            'trial_ends_at' => now()->subDays(2),
            'premium_ends_at' => now()->addYear(),
            'referral_code' => 'ADMINVTX',
            'email_verified_at' => now(),
        ]);

        $defaultSelectedExamId = \App\Models\TaxonomyExam::query()->value('id');
        $storedSelectedExamId = $defaultSelectedExamId
            ? app(\App\Services\ExamCatalogBridgeService::class)->prepareStoredSelectedExamId($defaultSelectedExamId, 'users')
            : null;

        $this->seedDemoStudent([
            'name' => 'Premium Demo',
            'email' => 'premium@vertexexam.ai',
            'phone' => '9999999001',
            'selected_exam_id' => $storedSelectedExamId,
            'plan_type' => 'premium',
            'trial_started_at' => now()->subDays(10),
            'trial_ends_at' => now()->subDays(8),
            'premium_ends_at' => now()->addMonth(),
            'referral_code' => 'PREMVTX1',
        ]);

        $this->seedDemoStudent([
            'name' => 'Trial Demo',
            'email' => 'trial@vertexexam.ai',
            'phone' => '9999999002',
            'selected_exam_id' => $storedSelectedExamId,
            'plan_type' => 'trial',
            'trial_started_at' => now()->subDay(),
            'trial_ends_at' => now()->addDay(),
            'premium_ends_at' => null,
            'referral_code' => 'TRIALVTX',
        ]);

        $this->seedDemoStudent([
            'name' => 'Free Demo',
            'email' => 'free@vertexexam.ai',
            'phone' => '9999999003',
            'selected_exam_id' => $storedSelectedExamId,
            'plan_type' => 'free',
            'trial_started_at' => now()->subDays(5),
            'trial_ends_at' => now()->subDays(3),
            'premium_ends_at' => null,
            'referral_code' => 'FREEVTX1',
        ]);

        SystemSetting::upsert([
            [
                'group' => 'ai',
                'key' => 'ai.daily_budget',
                'value' => json_encode(['coins' => 300, 'priority' => 'premium_first']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'group' => 'readiness',
                'key' => 'readiness.weights',
                'value' => json_encode(['practice' => 35, 'revision' => 20, 'mock' => 20, 'consistency' => 15, 'coverage' => 10]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'group' => 'platform',
                'key' => 'platform.seed_mode',
                'value' => json_encode(['mode' => 'clean_admin_baseline']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ], ['group', 'key'], ['value', 'updated_at']);
    }

    protected function shouldResetExistingData(): bool
    {
        if (app()->environment('testing')) {
            return true;
        }

        return filter_var((string) env('DB_SEED_DESTRUCTIVE', false), FILTER_VALIDATE_BOOL);
    }

    protected function seedPracticeData(User $user, Exam $exam, array $subjects, int $sets, float $accuracyRate): void
    {
        $subjectCollection = collect($subjects)->values();

        for ($i = 0; $i < $sets; $i++) {
            $subject = $subjectCollection[$i % $subjectCollection->count()];
            $questions = Question::query()
                ->where('exam_id', $exam->id)
                ->where('subject_id', $subject->id)
                ->inRandomOrder()
                ->take(6)
                ->get();

            $session = PracticeSession::create([
                'user_id' => $user->id,
                'exam_id' => $exam->id,
                'subject_id' => $subject->id,
                'topic_id' => $questions->first()?->topic_id,
                'mode' => ['mixed', 'subject', 'timed'][$i % 3],
                'difficulty' => ['easy', 'medium', 'hard'][$i % 3],
                'status' => 'completed',
                'question_count' => $questions->count(),
                'started_at' => now()->subDays($sets - $i)->subMinutes(40),
                'completed_at' => now()->subDays($sets - $i)->subMinutes(15),
                'created_at' => now()->subDays($sets - $i),
                'updated_at' => now()->subDays($sets - $i),
                'timed' => $i % 3 === 2,
            ]);

            foreach ($questions as $index => $question) {
                $correct = mt_rand(1, 100) <= ($accuracyRate * 100);
                $option = $question->options()->when($correct, fn ($query) => $query->where('is_correct', true), fn ($query) => $query->where('is_correct', false))->inRandomOrder()->first();

                PracticeSessionQuestion::create([
                    'practice_session_id' => $session->id,
                    'question_id' => $question->id,
                    'selected_option_id' => $option?->id,
                    'is_correct' => $correct,
                    'is_bookmarked' => ! $correct && $index % 3 === 0,
                    'is_skipped' => false,
                    'time_spent_seconds' => rand(24, 78),
                    'position' => $index + 1,
                    'created_at' => $session->created_at,
                    'updated_at' => $session->updated_at,
                ]);
            }

            $session->update([
                'answered_count' => $questions->count(),
                'correct_count' => $session->sessionQuestions()->where('is_correct', true)->count(),
                'wrong_count' => $session->sessionQuestions()->where('is_correct', false)->count(),
                'skipped_count' => 0,
                'time_spent_seconds' => $session->sessionQuestions()->sum('time_spent_seconds'),
            ]);
        }
    }

    protected function seedMockAttempt(User $user, MockTest $mockTest, float $accuracyRate): void
    {
        $attempt = MockAttempt::create([
            'mock_test_id' => $mockTest->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'started_at' => now()->subDays(2),
            'submitted_at' => now()->subDays(2)->addMinutes($mockTest->duration_minutes),
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);

        foreach ($mockTest->questions as $question) {
            $correct = mt_rand(1, 100) <= ($accuracyRate * 100);
            $option = $question->options()->when($correct, fn ($query) => $query->where('is_correct', true), fn ($query) => $query->where('is_correct', false))->inRandomOrder()->first();

            MockAttemptAnswer::create([
                'mock_attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'selected_option_id' => $option?->id,
                'is_correct' => $correct,
                'is_marked_for_review' => ! $correct && rand(0, 1) === 1,
                'is_bookmarked' => ! $correct && rand(0, 1) === 1,
                'time_spent_seconds' => rand(30, 90),
                'position' => $question->pivot->position,
                'created_at' => $attempt->created_at,
                'updated_at' => $attempt->updated_at,
            ]);
        }

        $correctCount = $attempt->answers()->where('is_correct', true)->count();
        $wrongCount = $attempt->answers()->where('is_correct', false)->count();
        $total = $attempt->answers()->count();

        $attempt->update([
            'score' => ($correctCount * 4) - $wrongCount,
            'accuracy' => round(($correctCount / max(1, $total)) * 100, 1),
            'correct_count' => $correctCount,
            'wrong_count' => $wrongCount,
            'skipped_count' => 0,
            'time_spent_seconds' => $attempt->answers()->sum('time_spent_seconds'),
            'analysis' => [
                'weak_areas' => $attempt->answers()
                    ->where('is_correct', false)
                    ->with('question.topic')
                    ->get()
                    ->groupBy(fn ($answer) => $answer->question?->topic?->name ?? 'General')
                    ->map->count()
                    ->sortDesc()
                    ->take(3),
                'careless_mistakes' => max(1, (int) floor($wrongCount / 4)),
                'speed_flag' => 'Review time spent on harder questions',
            ],
        ]);
    }

    protected function seedCommunityData(User $admin, User $premiumUser, User $trialUser, User $freeUser, \Illuminate\Support\Collection $circleUsers): void
    {
        [$amit, $priya, $rahul, $rohit] = $circleUsers->all();

        $doubts = [
            [
                'user' => $admin,
                'title' => 'Weekly strategy update for HSSC Group D',
                'description' => 'Focus on one full mock, one revision loop, and one subject recovery sprint this week. Coverage + review speed will matter more than raw attempt count.',
                'tags' => ['Announcement', 'Haryana GK', 'Concept'],
                'image_url' => null,
                'post_type' => 'announcement',
                'is_admin_post' => true,
                'pin_slot' => 'admin',
                'created_at' => now()->subMinutes(20),
            ],
            [
                'user' => $amit,
                'title' => 'Need help with this circuit problem',
                'description' => 'Can someone explain the solution to this circuit? I am really stuck at the current distribution step.',
                'tags' => ['Physics', 'PYQ'],
                'image_url' => '/images/community/circuit-problem.svg',
                'pin_slot' => 'doubt',
                'created_at' => now()->subHours(2),
            ],
            [
                'user' => $priya,
                'title' => 'Doubt about calculus limits',
                'description' => 'I can solve direct substitution questions, but limits with factorization still confuse me. How should I approach them fast?',
                'tags' => ['Mathematics', 'Concept'],
                'image_url' => null,
                'created_at' => now()->subHours(5),
            ],
            [
                'user' => $rahul,
                'title' => 'Question about World War II',
                'description' => 'I keep mixing up the alliance names and event order. Is there a quick memory technique for History revision?',
                'tags' => ['History', 'Solved'],
                'image_url' => null,
                'is_solved' => true,
                'created_at' => now()->subDay(),
            ],
            [
                'user' => $rohit,
                'title' => 'Question on Organic Reactions',
                'description' => 'I am having trouble understanding this reaction mechanism. Can someone help explain it in simpler terms?',
                'tags' => ['Chemistry', 'PYQ'],
                'image_url' => '/images/community/organic-reaction.svg',
                'created_at' => now()->subHour(),
            ],
        ];

        foreach ($doubts as $seededDoubt) {
            $doubt = Doubt::create([
                'user_id' => $seededDoubt['user']->id,
                'title' => $seededDoubt['title'],
                'description' => $seededDoubt['description'],
                'post_type' => $seededDoubt['post_type'] ?? 'doubt',
                'is_admin_post' => $seededDoubt['is_admin_post'] ?? false,
                'pin_slot' => $seededDoubt['pin_slot'] ?? null,
                'image_url' => $seededDoubt['image_url'] ?? null,
                'tags' => $seededDoubt['tags'],
                'is_solved' => $seededDoubt['is_solved'] ?? false,
                'created_at' => $seededDoubt['created_at'],
                'updated_at' => $seededDoubt['created_at'],
            ]);

            $replySeeds = match ($doubt->title) {
                'Weekly strategy update for HSSC Group D' => [
                    ['user' => $premiumUser, 'text' => 'This weekly split looks sharp. I am taking the full mock first, then revision.', 'upvotes' => 5, 'created_at' => now()->subMinutes(12)],
                ],
                'Need help with this circuit problem' => [
                    ['user' => $premiumUser, 'text' => 'Start by reducing the parallel branch first. Once the equivalent resistance is simplified, current split becomes much easier.', 'upvotes' => 7, 'created_at' => now()->subMinutes(54)],
                    ['user' => $trialUser, 'text' => 'I solved a similar PYQ by marking current directions before applying KCL. Try that once.', 'upvotes' => 3, 'created_at' => now()->subMinutes(36)],
                ],
                'Question on Organic Reactions' => [
                    ['user' => $premiumUser, 'text' => 'Break the reaction into two parts: identify the leaving group, then see where the electrophile attacks.', 'upvotes' => 9, 'created_at' => now()->subMinutes(28)],
                    ['user' => $freeUser, 'text' => 'Make a short note of directing groups. It helps a lot in mechanism questions.', 'upvotes' => 4, 'created_at' => now()->subMinutes(14)],
                ],
                default => [
                    ['user' => $premiumUser, 'text' => 'Try grouping this topic into a 3-step revision flow: concept, one solved example, then one timed question.', 'upvotes' => 2, 'created_at' => now()->subMinutes(18)],
                ],
            };

            foreach ($replySeeds as $replySeed) {
                $reply = DoubtReply::create([
                    'doubt_id' => $doubt->id,
                    'user_id' => $replySeed['user']->id,
                    'text' => $replySeed['text'],
                    'upvotes_count' => $replySeed['upvotes'],
                    'created_at' => $replySeed['created_at'],
                    'updated_at' => $replySeed['created_at'],
                ]);

                foreach ([$premiumUser, $trialUser, $freeUser, $amit, $priya, $rahul, $rohit] as $index => $voter) {
                    if ($index < $replySeed['upvotes']) {
                        CommunityUpvote::create([
                            'user_id' => $voter->id,
                            'upvoteable_type' => DoubtReply::class,
                            'upvoteable_id' => $reply->id,
                            'created_at' => $replySeed['created_at'],
                            'updated_at' => $replySeed['created_at'],
                        ]);
                    }
                }
            }

            $doubt->update([
                'replies_count' => $doubt->replies()->count(),
            ]);
        }

        $upvotePlan = [
            'Weekly strategy update for HSSC Group D' => [$premiumUser, $trialUser, $freeUser, $amit, $priya],
            'Need help with this circuit problem' => [$premiumUser, $trialUser, $freeUser, $priya, $rahul, $rohit],
            'Doubt about calculus limits' => [$premiumUser, $trialUser, $amit, $rahul],
            'Question about World War II' => [$premiumUser, $priya],
            'Question on Organic Reactions' => [$premiumUser, $trialUser, $freeUser, $amit, $priya, $rahul, $rohit],
        ];

        Doubt::query()->each(function (Doubt $doubt) use ($upvotePlan) {
            foreach ($upvotePlan[$doubt->title] ?? [] as $voter) {
                CommunityUpvote::create([
                    'user_id' => $voter->id,
                    'upvoteable_type' => Doubt::class,
                    'upvoteable_id' => $doubt->id,
                    'created_at' => $doubt->created_at,
                    'updated_at' => $doubt->created_at,
                ]);
            }

            $doubt->update([
                'upvotes_count' => $doubt->upvotes()->count(),
            ]);
        });
    }

    protected function topicQuestionTemplates(string $subjectName, string $topicName): array
    {
        return [
            [
                'question' => "In {$subjectName} - {$topicName}, which option best matches the exam-focused concept being tested?",
                'options' => [
                    'A' => "{$topicName} concept applied correctly",
                    'B' => "{$topicName} concept applied partially",
                    'C' => "An unrelated {$subjectName} rule",
                    'D' => 'A distractor statement with mixed logic',
                ],
                'correct' => 'A',
                'difficulty' => 'hard',
                'explanation' => "The correct choice directly reflects the expected {$topicName} concept in a structured exam-style way.",
                'hint' => "Look for the option that stays closest to the core {$topicName} idea.",
            ],
            [
                'question' => "A student is revising {$topicName}. Which answer should Vertex recommend as the strongest exam-safe pick?",
                'options' => [
                    'A' => "A confusing shortcut without verification",
                    'B' => "The most reliable {$topicName} answer pattern",
                    'C' => "A guess based on elimination only",
                    'D' => 'An overgeneralized statement',
                ],
                'correct' => 'B',
                'difficulty' => 'medium',
                'explanation' => "Exam-safe answers prioritize the most reliable pattern or rule rather than risky shortcuts.",
                'hint' => 'Choose the option that sounds dependable under time pressure.',
            ],
        ];
    }

    protected function seedDemoStudent(array $attributes): User
    {
        return User::query()->updateOrCreate(['email' => $attributes['email']], [
            'name' => $attributes['name'],
            'email' => $attributes['email'],
            'phone' => $attributes['phone'],
            'phone_country_code' => '+91',
            'state' => 'Haryana',
            'district' => 'Hisar',
            'password' => Hash::make('password'),
            'status' => 'active',
            'selected_exam_id' => $attributes['selected_exam_id'] ?? null,
            'plan_type' => $attributes['plan_type'],
            'trial_started_at' => $attributes['trial_started_at'] ?? null,
            'trial_ends_at' => $attributes['trial_ends_at'] ?? null,
            'premium_ends_at' => $attributes['premium_ends_at'] ?? null,
            'referral_code' => $attributes['referral_code'],
            'email_verified_at' => now(),
        ]);
    }
}
