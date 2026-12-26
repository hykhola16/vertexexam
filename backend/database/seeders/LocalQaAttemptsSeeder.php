<?php

namespace Database\Seeders;

use App\Models\{Exam,MockTest,TestAttempt,User,UserExamPreference};
use App\Services\Attempts\AttemptEngine;
use App\Services\Mocks\{MockAssembler,MockManager};
use App\Services\Results\ResultEngine;
use App\Services\Weakness\WeaknessAnalysisService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Local-only QA attempts for Result and Weakness parity screenshots. */
final class LocalQaAttemptsSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The local QA attempts seeder is restricted to local/testing environments.');
        }

        $exam = Exam::where('slug', 'hssc-cet-group-d-demo')->where('status', 'published')->firstOrFail();
        $mock = MockTest::where('exam_id', $exam->id)->where('slug', 'local-qa-100')->where('status', 'published')->firstOrFail();
        $version = $mock->versions()->whereKey($mock->active_version_id)->firstOrFail();

        $free = User::updateOrCreate(['phone_e164' => '+919900001111'], [
            'name' => 'QA Free Student', 'email' => 'qa-free@vertexexam.local',
            'password' => 'FreeQa@2026', 'status' => 'active', 'locale' => 'en',
            'phone_verified_at' => now(), 'email_verified_at' => now(),
        ]);
        $premium = User::updateOrCreate(['phone_e164' => '+919900001112'], [
            'name' => 'QA Premium Student', 'email' => 'qa-premium@vertexexam.local',
            'password' => 'PremiumQa@2026', 'status' => 'active', 'locale' => 'en',
            'phone_verified_at' => now(), 'email_verified_at' => now(),
        ]);

        foreach ([$free, $premium] as $student) {
            UserExamPreference::updateOrCreate(
                ['user_id' => $student->id, 'exam_slug' => $exam->slug],
                ['is_primary' => true]
            );
        }

        DB::table('admin_premium_grants')->where('user_id', $premium->id)
            ->where('status', 'active')->whereNull('revoked_at')->update(['expires_at' => now()->addDays(365), 'updated_at' => now()]);
        if (! DB::table('admin_premium_grants')->where('user_id', $premium->id)->where('status', 'active')->whereNull('revoked_at')->where('expires_at', '>', now())->exists()) {
            DB::table('admin_premium_grants')->insert([
                'user_id' => $premium->id, 'starts_at' => now(), 'expires_at' => now()->addDays(365),
                'status' => 'active', 'reason' => 'Local QA Result and Weakness screenshot access',
                'granted_by' => User::where('email', 'admin@vertexexam.local')->value('id'),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $engine = app(AttemptEngine::class);
        $results = app(ResultEngine::class);
        foreach ([[$free, false, 1], [$premium, true, 5]] as [$student, $isPremium, $targetRuns]) {
            $existing = (int) TestAttempt::where('user_id', $student->id)->where('mock_test_id', $mock->id)
                ->whereIn('status', ['submitted', 'auto_submitted'])->count();
            for ($run = $existing; $run < $targetRuns; $run++) {
                $this->completeAttempt($engine, $results, $student, $exam, $mock, $version, $isPremium, $run);
            }
        }

        // Publish four additional auto-selected full mocks. Each paper has a
        // different deterministic selection, giving Weakness real independent
        // question evidence across separate completed tests.
        $manager = app(MockManager::class);
        $assembler = app(MockAssembler::class);
        $adminId = (int) User::where('email', 'admin@vertexexam.local')->value('id');
        for ($index = 2; $index <= 5; $index++) {
            $slug = 'local-qa-100-'.$index;
            $clone = MockTest::where('exam_id', $exam->id)->where('slug', $slug)->first();
            if (! $clone) {
                $clone = $manager->cloneMock($exam, $mock, [
                    'slug' => $slug, 'name_en' => 'Local QA Full Mock - 100 Questions - '.$index,
                    'name_hi' => 'Local QA Full Mock - 100 Questions - '.$index,
                ], $adminId);
            }
            $clone = $clone->fresh();
            if ($clone->status !== 'published' || ! $clone->active_version_id) {
                $assembler->publish($exam, $clone, (int) $clone->revision, $adminId);
            }
            $clone = $clone->fresh();
            $cloneVersion = $clone->versions()->whereKey($clone->active_version_id)->firstOrFail();
            if (! TestAttempt::where('user_id', $premium->id)->where('mock_test_id', $clone->id)
                ->whereIn('status', ['submitted', 'auto_submitted'])->exists()) {
                $this->completeAttempt($engine, $results, $premium, $exam, $clone, $cloneVersion, true, $index);
            }
        }

        foreach ([$free, $premium] as $student) {
            app(WeaknessAnalysisService::class)->recompute((int) $student->id, $exam);
            $this->command?->info(($student->id === $premium->id ? 'Premium' : 'Free').' QA student ready: '.$student->phone_e164);
        }
    }

    private function completeAttempt(AttemptEngine $engine, ResultEngine $results, User $student, Exam $exam,
        MockTest $mock, object $version, bool $isPremium, int $run): void
    {
        $attempt = $engine->start($student, $exam, $mock, $exam->slug, (int) $version->id, true);
        for ($position = 1; $position <= 100; $position++) {
            $correct = $isPremium ? (($position + $run) % 5 !== 0) : (($position + $run) % 3 !== 0);
            $engine->save((int) $student->id, (int) $attempt->id, $position, [
                'selected_label' => $correct ? 'A' : 'B', 'marked_for_review' => false,
                'expected_revision' => 0, 'client_sequence' => 1,
                'idempotency_key' => 'local-qa-'.$student->id.'-'.$attempt->id.'-'.$position,
            ]);
        }
        $engine->submit((int) $student->id, (int) $attempt->id);
        $results->ensure((int) $attempt->id);
    }
}
