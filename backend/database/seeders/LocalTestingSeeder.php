<?php

namespace Database\Seeders;

use App\Domain\Mocks\ExamBlueprintCoverage;
use App\Models\Exam;
use App\Models\ExamMicroConcept;
use App\Models\ExamSubject;
use App\Models\MockTest;
use App\Models\QuestionExamAssignment;
use App\Models\Role;
use App\Models\User;
use App\Services\Mocks\MockAssembler;
use App\Services\Mocks\MockManager;
use App\Services\Questions\PatternManager;
use App\Services\Questions\QuestionImportPolicy;
use App\Services\Questions\QuestionManager;
use App\Services\Taxonomy\SyllabusPublisher;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Repeatable local QA data for the student website and Android app.
 *
 * It deliberately uses the real question review and mock publication services so
 * the generated records obey the same immutable snapshots and approval rules as
 * production data. It must never run outside local/testing environments.
 */
final class LocalTestingSeeder extends Seeder
{
    private const EXAM_SLUG = 'hssc-cet-group-d-demo';
    private const MOCK_SLUG = 'local-qa-100';
    private const QUESTION_COUNT = 300;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The local testing seeder is restricted to local/testing environments.');
        }

        $admin = User::where('email', 'admin@vertexexam.local')->firstOrFail();
        $author = User::firstOrCreate(
            ['email' => 'local.content@vertexexam.local'],
            [
                'name' => 'Local Demo Content Author',
                'phone_e164' => '+919900009998',
                'password' => 'LocalContent@2026',
                'status' => 'active',
                'locale' => 'hi',
                'phone_verified_at' => now(),
                'email_verified_at' => now(),
            ]
        );
        if ($role = Role::where('slug', 'content_manager')->first()) {
            $author->roles()->syncWithoutDetaching([$role->id]);
        }

        $exam = Exam::where('slug', self::EXAM_SLUG)->first();
        if (! $exam) {
            $this->call(HsscCetGroupDDemoSeeder::class);
            $exam = Exam::where('slug', self::EXAM_SLUG)->firstOrFail();
        }

        $exam = $this->normalizeLanguageSubjects($exam, (int) $admin->id);
        $this->ensurePattern($exam, (int) $admin->id);
        $this->seedQuestions($exam, (int) $author->id, (int) $admin->id);
        $mock = $this->seedMock($exam, (int) $admin->id);

        $approved = QuestionExamAssignment::where('exam_id', $exam->id)
            ->where('status', 'approved')->count();
        $paperCount = $mock->active_version_id
            ? \App\Models\MockTestQuestion::where('mock_test_version_id', $mock->active_version_id)->count()
            : 0;

        $this->command?->info("Local QA ready: {$approved} approved questions; mock {$mock->slug} has {$paperCount} questions.");
    }

    private function normalizeLanguageSubjects(Exam $exam, int $actorId): Exam
    {
        $changed = false;
        // Bring older demo rows forward to the currently enforced syllabus preset.
        foreach (ExamSubject::where('exam_id', $exam->id)->get() as $subject) {
            if ((int) $subject->easy_pct !== 20 || (int) $subject->medium_pct !== 50 || (int) $subject->hard_pct !== 30) {
                $subject->fill(['easy_pct' => 20, 'medium_pct' => 50, 'hard_pct' => 30]);
                $subject->revision = (int) $subject->revision + 1;
                $subject->save();
                $changed = true;
            }
        }
        foreach ([
            'english' => ['name_en' => 'English', 'name_hi' => 'अंग्रेजी'],
            'hindi' => ['name_en' => 'Hindi', 'name_hi' => 'हिंदी'],
        ] as $code => $names) {
            $subject = ExamSubject::where('exam_id', $exam->id)->where('code', $code)->first();
            if ($subject && ($subject->name_en !== $names['name_en'] || $subject->name_hi !== $names['name_hi'])) {
                $subject->fill($names);
                $subject->revision = (int) $subject->revision + 1;
                $subject->save();
                $changed = true;
            }
        }

        if ($exam->status !== 'published' || ! $exam->published_syllabus_version_id || $changed) {
            app(SyllabusPublisher::class)->publish($exam->fresh(), $actorId, (int) $exam->revision);
        }

        return $exam->fresh();
    }

    private function ensurePattern(Exam $exam, int $actorId): void
    {
        $manager = app(PatternManager::class);
        if ($manager->current($exam)) {
            return;
        }

        $draft = $manager->draft($exam, [
            'fifth_option_mode' => 'decline',
            'answer_choice_count' => 4,
            'correct_marks' => '1.000',
            'wrong_marks' => '-0.250',
            'explicit_skip_marks' => '0.000',
            'blank_marks' => '0.000',
            'source_reference' => 'Local QA demo marking pattern',
            'source_note' => 'Synthetic local testing data only.',
        ], $actorId);
        $manager->publish($exam, (int) $draft->version, $actorId);
    }

    private function seedQuestions(Exam $exam, int $authorId, int $reviewerId): void
    {
        $manager = app(QuestionManager::class);
        $subjects = ExamSubject::where('exam_id', $exam->id)->where('is_active', true)
            ->orderBy('sort_order')->get();
        $subjectCounts = ExamBlueprintCoverage::apportion(
            self::QUESTION_COUNT,
            $subjects->mapWithKeys(fn (ExamSubject $subject) => [(int) $subject->id => (int) $subject->weight_bps])->all()
        );
        $sequence = 0;

        foreach ($subjects as $subject) {
            $concepts = ExamMicroConcept::where('exam_id', $exam->id)
                ->where('exam_subject_id', $subject->id)->where('is_active', true)
                ->orderBy('sort_order')->orderBy('id')->get();
            if ($concepts->isEmpty()) {
                throw new RuntimeException("No active concepts for local subject {$subject->code}.");
            }

            $difficultyCounts = ExamBlueprintCoverage::apportion((int) $subjectCounts[$subject->id], [
                'easy' => (int) $subject->easy_pct,
                'medium' => (int) $subject->medium_pct,
                'hard' => (int) $subject->hard_pct,
            ]);

            foreach ($difficultyCounts as $difficulty => $quantity) {
                for ($offset = 0; $offset < $quantity; $offset++) {
                    $sequence++;
                    $key = sprintf('local-qa-%03d', $sequence);
                    $assignment = QuestionExamAssignment::where('exam_id', $exam->id)
                        ->where('source_metadata->local_demo_key', $key)->first();
                    if (! $assignment) {
                        $concept = $concepts[($sequence - 1) % $concepts->count()];
                        $assignment = $manager->create($exam, $this->questionPayload(
                            $subject,
                            (int) $concept->id,
                            $difficulty,
                            $sequence,
                            $key
                        ), $authorId);
                    }
                    if (in_array($assignment->status, ['draft', 'rejected'], true)) {
                        $assignment = $manager->submit($exam, $assignment, $authorId);
                    }
                    if ($assignment->status === 'in_review') {
                        $manager->review($exam, $assignment, 'approve', $reviewerId);
                    }
                }
            }
        }
    }

    /** @return array<string,mixed> */
    private function questionPayload(ExamSubject $subject, int $conceptId, string $difficulty, int $number, string $key): array
    {
        $mode = QuestionImportPolicy::subjectLanguageMode($subject->name_en);
        $answer = $number + 1;
        $payload = [
            'exam_subject_id' => (int) $subject->id,
            'exam_micro_concept_id' => $conceptId,
            'correct_label' => 'A',
            'effective_difficulty' => $difficulty,
            'expected_seconds' => QuestionImportPolicy::expectedSeconds($difficulty),
            'source_metadata' => [
                'source_type' => 'original',
                'local_demo_key' => $key,
                'verified_pyq' => false,
            ],
            'options' => [],
        ];

        if ($mode !== 'hi') {
            $payload['stem_en'] = "{$subject->name_en} local test question {$number}: What is {$number} + 1?";
            $payload['explanation_en'] = "Adding 1 to {$number} gives {$answer}. This is synthetic local QA content.";
        }
        if ($mode !== 'en') {
            $payload['stem_hi'] = "{$subject->name_hi} स्थानीय परीक्षण प्रश्न {$number}: {$number} + 1 कितना है?";
            $payload['explanation_hi'] = "{$number} में 1 जोड़ने पर {$answer} मिलता है। यह केवल स्थानीय परीक्षण सामग्री है।";
        }

        foreach (['A', 'B', 'C', 'D'] as $offset => $label) {
            $option = ['label' => $label];
            if ($mode !== 'hi') {
                $option['text_en'] = (string) ($answer + $offset);
            }
            if ($mode !== 'en') {
                $option['text_hi'] = (string) ($answer + $offset);
            }
            $payload['options'][] = $option;
        }

        return $payload;
    }

    private function seedMock(Exam $exam, int $actorId): MockTest
    {
        $mockManager = app(MockManager::class);
        $assembler = app(MockAssembler::class);
        $mock = MockTest::where('exam_id', $exam->id)->where('slug', self::MOCK_SLUG)->first();
        if (! $mock) {
            $mock = $mockManager->create($exam, [
                'slug' => self::MOCK_SLUG,
                'name_en' => 'Local QA Full Mock - 100 Questions',
                'name_hi' => 'लोकल QA फुल मॉक - 100 प्रश्न',
                'test_type' => 'full',
            ], $actorId);
        }

        if ($mock->status === 'published' && $mock->active_version_id
            && (int) $mock->versions()->whereKey($mock->active_version_id)->value('question_count') === 100) {
            return $mock;
        }

        $subjects = ExamSubject::where('exam_id', $exam->id)->where('is_active', true)
            ->orderBy('sort_order')->get();
        $subjectCounts = ExamBlueprintCoverage::apportion(
            100,
            $subjects->mapWithKeys(fn (ExamSubject $subject) => [(int) $subject->id => (int) $subject->weight_bps])->all()
        );
        $allocations = [];
        foreach ($subjects as $subject) {
            $difficultyCounts = ExamBlueprintCoverage::apportion((int) $subjectCounts[$subject->id], [
                'easy' => (int) $subject->easy_pct,
                'medium' => (int) $subject->medium_pct,
                'hard' => (int) $subject->hard_pct,
            ]);
            foreach ($difficultyCounts as $difficulty => $quantity) {
                if ($quantity > 0) {
                    $allocations[] = [
                        'exam_subject_id' => (int) $subject->id,
                        'exam_micro_concept_id' => null,
                        'difficulty' => $difficulty,
                        'question_count' => $quantity,
                    ];
                }
            }
        }

        // A previous interrupted local run may already have advanced the draft.
        // Always use the database revision immediately before optimistic locking.
        $mock = $mock->fresh();
        $mock = $mockManager->configure($exam, $mock, [
            'expected_revision' => (int) $mock->revision,
            'name_en' => 'Local QA Full Mock - 100 Questions',
            'name_hi' => 'लोकल QA फुल मॉक - 100 प्रश्न',
            'blueprint' => [
                'question_count' => 100,
                'duration_seconds' => 6000,
                'selection_mode' => 'auto',
                'question_order_mode' => 'fixed',
                'option_shuffle' => false,
                'max_attempts' => 50,
                'is_free' => true,
                'show_result_immediately' => true,
                'instructions_en' => 'Local testing mock. Select one answer for each question.',
                'instructions_hi' => 'स्थानीय परीक्षण मॉक। प्रत्येक प्रश्न के लिए एक उत्तर चुनें।',
                'access_rules' => ['cooldown_mocks' => 0, 'cooldown_days' => 0],
            ],
            'allocations' => $allocations,
            'manual_assignment_ids' => [],
        ], $actorId);

        $assembler->publish($exam, $mock, (int) $mock->revision, $actorId);

        return $mock->fresh();
    }
}
