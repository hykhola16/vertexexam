<?php

namespace App\Console\Commands;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Services\TaxonomyBulkQuestionImportService;
use App\Services\TaxonomyMockBuilderService;
use App\Support\HsscGroupD\QuestionBankGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class SeedHsscGroupDContentCommand extends Command
{
    protected $signature = 'taxonomy:seed-hssc-group-d-content
        {--exam=hssc-group-d : Target taxonomy exam slug}
        {--refresh : Delete existing taxonomy questions and mocks for the target exam before seeding}
        {--write-artifacts : Write generated JSON batches under artifacts/generated/hssc-group-d}
        {--skip-mocks : Import questions only and skip mock creation}';

    protected $description = 'Seed HSSC Group D taxonomy questions and mocks using admin-compatible services';

    public function handle(
        QuestionBankGenerator $generator,
        TaxonomyBulkQuestionImportService $importService,
        TaxonomyMockBuilderService $mockBuilder
    ): int {
        $exam = TaxonomyExam::query()
            ->with([
                'subjects.masterTopics.categoryTopics' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name'),
            ])
            ->where('slug', (string) $this->option('exam'))
            ->first();

        if (! $exam) {
            $this->error('Target taxonomy exam was not found.');

            return self::FAILURE;
        }

        if ((bool) $this->option('refresh')) {
            $this->purgeExamContent($exam->id);
            $this->info('Existing taxonomy questions and mocks were deleted for the target exam.');
        } elseif ($this->examHasContent($exam->id)) {
            $this->error('Target exam already has taxonomy questions or mocks. Re-run with --refresh to rebuild.');

            return self::FAILURE;
        }

        $categories = TaxonomyCategoryTopic::query()
            ->with('masterTopic.subject')
            ->whereHas('masterTopic.subject', fn ($query) => $query->where('taxonomy_exam_id', $exam->id))
            ->whereHas('masterTopic', fn ($query) => $query->where('slug', 'not like', 'uc-%'))
            ->where('is_active', true)
            ->where('is_uc', false)
            ->orderBy('taxonomy_master_topic_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $rows = $generator->build($exam, $categories);

        if ($rows === []) {
            $this->error('Question generator returned no rows.');

            return self::FAILURE;
        }

        if ((bool) $this->option('write-artifacts')) {
            $this->writeArtifacts($rows);
        }

        $imported = 0;
        TaxonomyQuestion::withoutSyncingToSearch(function () use (&$imported, $rows, $importService) {
            foreach (array_chunk($rows, 250) as $index => $chunk) {
                $result = $importService->import(
                    json_encode($chunk, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?: '[]'
                );

                $imported += $result['imported'];
                $this->line(sprintf('Imported batch %d: %d questions.', $index + 1, $result['imported']));
            }
        });

        $mockCount = 0;
        if (! (bool) $this->option('skip-mocks')) {
            $mockCount = $this->seedMocks($exam, $mockBuilder, $generator);
        }

        $questionCount = TaxonomyQuestion::query()
            ->whereHas('categoryTopic.masterTopic.subject', fn ($query) => $query->where('taxonomy_exam_id', $exam->id))
            ->count();

        $totalMocks = TaxonomyMock::query()->where('taxonomy_exam_id', $exam->id)->count();

        $this->info(sprintf(
            'Seed complete for %s: %d questions and %d mocks.',
            $exam->name,
            $questionCount,
            $totalMocks
        ));

        $this->table(
            ['Metric', 'Value'],
            [
                ['Imported questions', $imported],
                ['Stored questions', $questionCount],
                ['Generated mocks', $mockCount],
                ['Stored mocks', $totalMocks],
            ]
        );

        return self::SUCCESS;
    }

    protected function examHasContent(int $examId): bool
    {
        $hasQuestions = TaxonomyQuestion::query()
            ->whereHas('categoryTopic.masterTopic.subject', fn ($query) => $query->where('taxonomy_exam_id', $examId))
            ->exists();

        $hasMocks = TaxonomyMock::query()->where('taxonomy_exam_id', $examId)->exists();

        return $hasQuestions || $hasMocks;
    }

    protected function purgeExamContent(int $examId): void
    {
        DB::transaction(function () use ($examId) {
            $mockIds = TaxonomyMock::query()
                ->where('taxonomy_exam_id', $examId)
                ->pluck('id');

            if ($mockIds->isNotEmpty()) {
                DB::table('taxonomy_mock_attempt_answers')
                    ->whereIn('taxonomy_mock_attempt_id', function ($query) use ($mockIds) {
                        $query->select('id')
                            ->from('taxonomy_mock_attempts')
                            ->whereIn('taxonomy_mock_id', $mockIds);
                    })
                    ->delete();

                DB::table('taxonomy_mock_attempts')
                    ->whereIn('taxonomy_mock_id', $mockIds)
                    ->delete();

                TaxonomyMockQuestion::query()->whereIn('taxonomy_mock_id', $mockIds)->delete();
                TaxonomyMock::query()->whereIn('id', $mockIds)->delete();
            }

            $questionIds = TaxonomyQuestion::query()
                ->whereHas('categoryTopic.masterTopic.subject', fn ($query) => $query->where('taxonomy_exam_id', $examId))
                ->pluck('id');

            if ($questionIds->isNotEmpty()) {
                DB::table('practice_session_questions')
                    ->whereIn('taxonomy_question_id', $questionIds)
                    ->delete();

                TaxonomyQuestion::query()->whereIn('id', $questionIds)->delete();
            }
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function writeArtifacts(array $rows): void
    {
        $dir = base_path('artifacts/generated/hssc-group-d/questions');
        File::ensureDirectoryExists($dir);

        foreach (glob($dir.'/*.json') ?: [] as $file) {
            @unlink($file);
        }

        foreach (array_chunk($rows, 250) as $index => $chunk) {
            File::put(
                $dir.'/batch-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT).'.json',
                json_encode($chunk, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }
    }

    protected function seedMocks(
        TaxonomyExam $exam,
        TaxonomyMockBuilderService $mockBuilder,
        QuestionBankGenerator $generator
    ): int {
        $created = 0;

        foreach ($generator->fullMockBlueprints($exam) as $input) {
            $mockBuilder->create($input);
            $created++;
        }

        foreach ($generator->subjectMockBlueprints($exam) as $input) {
            $mockBuilder->create($input);
            $created++;
        }

        foreach ($generator->topicMockBlueprints($exam) as $input) {
            $mockBuilder->create($input);
            $created++;
        }

        foreach ($generator->pyqMockBlueprints($exam) as $blueprint) {
            $this->createPyqMock($exam->id, $blueprint);
            $created++;
        }

        return $created;
    }

    /**
     * @param  array{name:string, duration_minutes:int, question_ids:array<int, int>, comment:?string, source_names:array<int, string>}  $blueprint
     */
    protected function createPyqMock(int $examId, array $blueprint): void
    {
        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $examId,
            'name' => $blueprint['name'],
            'slug' => $this->uniqueMockSlug($blueprint['name']),
            'mock_type' => 'pyq',
            'total_questions' => count($blueprint['question_ids']),
            'duration_minutes' => $blueprint['duration_minutes'],
            'order_mode' => 'fixed',
            'comment' => $blueprint['comment'],
            'builder_payload' => [
                'import_mode' => 'pyq',
                'created_from' => 'taxonomy_seed_hssc_group_d_content',
                'question_ids' => $blueprint['question_ids'],
                'source_names' => $blueprint['source_names'],
            ],
            'summary_payload' => [
                'is_pyq' => true,
                'question_count' => count($blueprint['question_ids']),
                'mark_per_question' => 1.0,
                'negative_mark_enabled' => false,
                'negative_mark' => 0.0,
                'unselected_penalty' => 1.0,
                'scoring_rule' => 'hssc_group_d_fixed',
                'source_names' => $blueprint['source_names'],
            ],
            'is_active' => true,
        ]);

        foreach ($blueprint['question_ids'] as $index => $questionId) {
            TaxonomyMockQuestion::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'taxonomy_question_id' => $questionId,
                'position' => $index + 1,
                'selection_meta' => [
                    'source_type' => 'pyq_fixed',
                    'created_from' => 'taxonomy_seed_hssc_group_d_content',
                ],
            ]);
        }
    }

    protected function uniqueMockSlug(string $name): string
    {
        $base = \Illuminate\Support\Str::slug($name) ?: 'hssc-group-d-pyq-mock';
        $slug = $base;
        $counter = 2;

        while (TaxonomyMock::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
