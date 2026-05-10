<?php

namespace App\Services;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TaxonomyBulkQuestionImportService
{
    /**
     * @param  array<string, mixed>  $options
     * @return array{imported:int, category_slugs:array<int, string>, question_ids:array<int, int>, mock_id:int|null}
     */
    public function import(string $jsonPayload, array $options = []): array
    {
        $decoded = $this->decodeJsonRows($jsonPayload);

        return $this->importRows($decoded, $options);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{imported:int, category_slugs:array<int, string>, question_ids:array<int, int>, mock_id:int|null}
     */
    public function importCsv(string $csvPayload, array $options = []): array
    {
        $decoded = $this->decodeCsvRows($csvPayload);

        return $this->importRows($decoded, $options);
    }

    /**
     * @param  array<int, mixed>  $decoded
     * @param  array<string, mixed>  $options
     * @return array{imported:int, category_slugs:array<int, string>, question_ids:array<int, int>, mock_id:int|null}
     */
    protected function importRows(array $decoded, array $options = []): array
    {
        if ($decoded === []) {
            throw ValidationException::withMessages([
                'json_payload' => 'Add at least one question object before importing.',
            ]);
        }

        $normalizedRows = [];
        $categorySlugs = [];

        foreach ($decoded as $index => $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages([
                    'json_payload' => 'Each bulk question entry must be a JSON object.',
                ]);
            }

            $validator = Validator::make($row, [
                'question_uid' => ['nullable', 'string', 'max:255'],
                'question_text_en' => ['nullable', 'string'],
                'question_text_hi' => ['nullable', 'string'],
                'option_a_en' => ['nullable', 'string'],
                'option_b_en' => ['nullable', 'string'],
                'option_c_en' => ['nullable', 'string'],
                'option_d_en' => ['nullable', 'string'],
                'option_a_hi' => ['nullable', 'string'],
                'option_b_hi' => ['nullable', 'string'],
                'option_c_hi' => ['nullable', 'string'],
                'option_d_hi' => ['nullable', 'string'],
                'correct_option' => ['required', 'string'],
                'explanation_en' => ['nullable', 'string'],
                'explanation_hi' => ['nullable', 'string'],
                'category_slug' => ['required', 'string'],
                'difficulty' => ['required', 'string'],
                'source' => ['required', 'string'],
                'tag' => ['nullable', 'string'],
                'is_active' => ['required'],
            ]);

            if ($validator->fails()) {
                $messages = [];

                foreach ($validator->errors()->all() as $message) {
                    $messages["json_payload"][] = 'Question '.($index + 1).': '.$message;
                }

                throw ValidationException::withMessages($messages);
            }

            $normalized = $validator->validated();
            $normalized['question_uid'] = $this->normalizeOptionalString($normalized['question_uid'] ?? null);
            $normalized['category_slug'] = trim((string) $normalized['category_slug']);
            $normalized['difficulty'] = strtolower(trim((string) $normalized['difficulty']));
            $normalized['correct_option'] = strtoupper(trim((string) $normalized['correct_option']));
            $normalized['source'] = trim((string) $normalized['source']);
            $normalized['tag'] = trim((string) ($normalized['tag'] ?? ''));
            $normalized['is_active'] = $this->normalizeBoolean($normalized['is_active'], $index + 1);
            $normalized = $this->normalizeLocalizedFields($normalized);

            $normalizedRows[] = $normalized;
            $categorySlugs[] = $normalized['category_slug'];
        }

        $slugMap = TaxonomyCategoryTopic::query()
            ->with('masterTopic.subject.exam')
            ->whereIn('slug', array_values(array_unique($categorySlugs)))
            ->get()
            ->keyBy('slug');

        $missingSlugs = array_values(array_diff(array_values(array_unique($categorySlugs)), $slugMap->keys()->all()));

        if ($missingSlugs !== []) {
            throw ValidationException::withMessages([
                'json_payload' => [
                    'These category slugs do not exist in Taxonomy V2: '.implode(', ', $missingSlugs),
                ],
            ]);
        }

        if (($options['create_pyq_mock'] ?? false) === true) {
            $this->validatePyqImportContext($normalizedRows, $slugMap, $options);
        }

        [$questionIds, $mockId] = DB::transaction(function () use ($normalizedRows, $slugMap, $options): array {
            $ids = [];

            foreach ($normalizedRows as $row) {
                $category = $slugMap->get($row['category_slug']);

                $question = TaxonomyQuestion::query()->create([
                    'taxonomy_category_topic_id' => $category->id,
                    'question_uid' => $row['question_uid'],
                    'question_text' => $this->resolveQuestionText($row),
                    'language' => $this->resolveStoredLanguage($row),
                    'difficulty' => $row['difficulty'],
                    'source_name' => $row['source'],
                    'payload' => [
                        'question_text_en' => $row['question_text_en'],
                        'question_text_hi' => $row['question_text_hi'],
                        'option_a_en' => $row['option_a_en'],
                        'option_b_en' => $row['option_b_en'],
                        'option_c_en' => $row['option_c_en'],
                        'option_d_en' => $row['option_d_en'],
                        'option_a_hi' => $row['option_a_hi'],
                        'option_b_hi' => $row['option_b_hi'],
                        'option_c_hi' => $row['option_c_hi'],
                        'option_d_hi' => $row['option_d_hi'],
                        'correct_option' => $row['correct_option'],
                        'explanation_en' => $row['explanation_en'],
                        'explanation_hi' => $row['explanation_hi'],
                        'category_slug' => $row['category_slug'],
                        'difficulty' => $row['difficulty'],
                        'source' => $row['source'],
                        'tag' => $row['tag'],
                        'is_active' => $row['is_active'],
                    ],
                    'is_active' => $row['is_active'],
                ]);

                $ids[] = $question->id;
            }

            $mockId = null;

            if (($options['create_pyq_mock'] ?? false) === true) {
                $mockId = $this->createPyqMock($normalizedRows, $slugMap, $ids, $options);
            }

            return [$ids, $mockId];
        });

        return [
            'imported' => count($questionIds),
            'category_slugs' => array_values(array_unique($categorySlugs)),
            'question_ids' => $questionIds,
            'mock_id' => $mockId,
        ];
    }

    /**
     * @return array<int, mixed>
     */
    protected function decodeJsonRows(string $jsonPayload): array
    {
        $decoded = json_decode($jsonPayload, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw ValidationException::withMessages([
                'json_payload' => 'The JSON is invalid: '.json_last_error_msg(),
            ]);
        }

        if (! is_array($decoded) || array_is_list($decoded) === false) {
            throw ValidationException::withMessages([
                'json_payload' => 'Bulk question import expects a JSON array of question objects.',
            ]);
        }

        return $decoded;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function decodeCsvRows(string $csvPayload): array
    {
        $csvPayload = preg_replace('/^\xEF\xBB\xBF/', '', $csvPayload) ?? $csvPayload;
        $lines = preg_split("/\r\n|\n|\r/", $csvPayload) ?: [];
        $lines = array_values(array_filter($lines, fn ($line) => trim((string) $line) !== ''));

        if ($lines === []) {
            throw ValidationException::withMessages([
                'json_payload' => 'The CSV file is empty. Add at least one question row before importing.',
            ]);
        }

        $headers = str_getcsv((string) array_shift($lines));
        $headers = array_map(fn ($header) => trim((string) $header), $headers);

        if ($headers === [] || count(array_filter($headers)) === 0) {
            throw ValidationException::withMessages([
                'json_payload' => 'The CSV header row is missing or invalid.',
            ]);
        }

        $requiredHeaders = ['correct_option', 'category_slug', 'difficulty', 'source', 'is_active'];
        $missingHeaders = array_values(array_diff($requiredHeaders, $headers));

        if ($missingHeaders !== []) {
            throw ValidationException::withMessages([
                'json_payload' => 'The CSV is missing required columns: '.implode(', ', $missingHeaders),
            ]);
        }

        $rows = [];

        foreach ($lines as $index => $line) {
            $values = str_getcsv($line);

            if (count($values) > count($headers)) {
                throw ValidationException::withMessages([
                    'json_payload' => 'CSV row '.($index + 2).' has more values than the header columns.',
                ]);
            }

            $values = array_pad($values, count($headers), null);
            $row = [];

            foreach ($headers as $columnIndex => $header) {
                if ($header === '') {
                    continue;
                }

                $row[$header] = $values[$columnIndex];
            }

            $rows[] = $row;
        }

        return $rows;
    }

    protected function normalizeLocalizedFields(array $row): array
    {
        foreach ([
            'question_text_en',
            'question_text_hi',
            'option_a_en',
            'option_b_en',
            'option_c_en',
            'option_d_en',
            'option_a_hi',
            'option_b_hi',
            'option_c_hi',
            'option_d_hi',
            'explanation_en',
            'explanation_hi',
        ] as $field) {
            $row[$field] = $this->normalizeOptionalString($row[$field] ?? null);
        }

        return $row;
    }

    protected function normalizeOptionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  \Illuminate\Support\Collection<string, TaxonomyCategoryTopic>  $slugMap
     * @param  array<string, mixed>  $options
     */
    protected function validatePyqImportContext(array $rows, Collection $slugMap, array $options): void
    {
        $messages = [];
        $questionUids = collect($rows)
            ->map(fn (array $row, int $index) => [
                'row' => $index + 1,
                'value' => $row['question_uid'] ?? null,
            ]);

        $missingUidRows = $questionUids
            ->filter(fn (array $row) => ! filled($row['value']))
            ->pluck('row')
            ->values()
            ->all();

        if ($missingUidRows !== []) {
            $messages[] = 'PYQ mock import requires question_uid on every row. Missing rows: '.implode(', ', $missingUidRows).'.';
        }

        $duplicateUids = $questionUids
            ->pluck('value')
            ->filter()
            ->duplicates()
            ->unique()
            ->values()
            ->all();

        if ($duplicateUids !== []) {
            $messages[] = 'Duplicate question_uid values were found in this PYQ batch: '.implode(', ', $duplicateUids).'.';
        }

        $existingUids = TaxonomyQuestion::query()
            ->whereIn('question_uid', $questionUids->pluck('value')->filter()->values()->all())
            ->pluck('question_uid')
            ->filter()
            ->values()
            ->all();

        if ($existingUids !== []) {
            $messages[] = 'These question_uid values already exist in Taxonomy V2: '.implode(', ', $existingUids).'.';
        }

        $examIds = collect($rows)
            ->map(fn (array $row) => $slugMap->get($row['category_slug'])?->masterTopic?->subject?->taxonomy_exam_id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (count($examIds) !== 1) {
            $messages[] = 'All PYQ rows must belong to exactly one exam so one fixed-order mock can be created.';
        }

        if (! filled($options['mock_title'] ?? null)) {
            $messages[] = 'Mock title is required when PYQ auto mock mode is enabled.';
        }

        if (! filled($options['duration_minutes'] ?? null)) {
            $messages[] = 'Duration minutes is required when PYQ auto mock mode is enabled.';
        }

        if (! filled($options['mark_per_question'] ?? null)) {
            $messages[] = 'Marks per question is required when PYQ auto mock mode is enabled.';
        }

        if ($messages !== []) {
            throw ValidationException::withMessages([
                'json_payload' => $messages,
            ]);
        }
    }

    protected function resolveQuestionText(array $row): string
    {
        return (string) ($row['question_text_en'] ?? $row['question_text_hi'] ?? '');
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  \Illuminate\Support\Collection<string, TaxonomyCategoryTopic>  $slugMap
     * @param  array<int, int>  $questionIds
     * @param  array<string, mixed>  $options
     */
    protected function createPyqMock(array $rows, Collection $slugMap, array $questionIds, array $options): int
    {
        $firstCategory = $slugMap->get($rows[0]['category_slug']);
        $exam = $firstCategory?->masterTopic?->subject?->exam;
        $markPerQuestion = (float) ($options['mark_per_question'] ?? 1);
        $negativeMarkEnabled = (bool) ($options['negative_mark_enabled'] ?? false);
        $negativeMark = $negativeMarkEnabled ? (float) ($options['negative_mark'] ?? 0) : 0.0;
        $unselectedPenalty = (float) ($options['unselected_penalty'] ?? 0);
        $comment = $this->normalizeOptionalString($options['comment'] ?? null);
        $sourceNames = collect($rows)
            ->pluck('source')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $categoryPreview = collect($rows)
            ->map(fn (array $row) => $slugMap->get($row['category_slug']))
            ->filter()
            ->map(fn (TaxonomyCategoryTopic $category) => [
                'category_slug' => $category->slug,
                'category_name' => $category->name,
                'master_topic_name' => $category->masterTopic?->name,
                'subject_name' => $category->masterTopic?->subject?->name,
            ])
            ->unique('category_slug')
            ->values()
            ->all();

        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam?->id,
            'created_by' => $options['created_by'] ?? null,
            'name' => trim((string) $options['mock_title']),
            'slug' => $this->uniqueMockSlug(trim((string) $options['mock_title'])),
            'mock_type' => 'pyq',
            'total_questions' => count($questionIds),
            'duration_minutes' => (int) $options['duration_minutes'],
            'order_mode' => 'fixed',
            'comment' => $comment,
            'builder_payload' => [
                'import_mode' => 'pyq',
                'created_from' => 'taxonomy_bulk_questions',
                'question_uids' => collect($rows)->pluck('question_uid')->values()->all(),
                'question_ids' => array_values($questionIds),
                'source_names' => $sourceNames,
                'category_preview' => $categoryPreview,
            ],
            'summary_payload' => [
                'is_pyq' => true,
                'question_count' => count($questionIds),
                'mark_per_question' => $markPerQuestion,
                'negative_mark_enabled' => $negativeMarkEnabled,
                'negative_mark' => $negativeMark,
                'unselected_penalty' => $unselectedPenalty,
                'scoring_rule' => 'custom_pyq',
                'source_names' => $sourceNames,
            ],
            'is_active' => true,
        ]);

        foreach ($questionIds as $index => $questionId) {
            TaxonomyMockQuestion::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'taxonomy_question_id' => (int) $questionId,
                'position' => $index + 1,
                'selection_meta' => [
                    'source_type' => 'pyq_fixed',
                    'import_mode' => 'pyq',
                ],
            ]);
        }

        return (int) $mock->id;
    }

    protected function resolveStoredLanguage(array $row): string
    {
        $hasEnglish = collect([
            $row['question_text_en'] ?? null,
            $row['option_a_en'] ?? null,
            $row['option_b_en'] ?? null,
            $row['option_c_en'] ?? null,
            $row['option_d_en'] ?? null,
            $row['explanation_en'] ?? null,
        ])->contains(fn ($value) => filled($value));

        $hasHindi = collect([
            $row['question_text_hi'] ?? null,
            $row['option_a_hi'] ?? null,
            $row['option_b_hi'] ?? null,
            $row['option_c_hi'] ?? null,
            $row['option_d_hi'] ?? null,
            $row['explanation_hi'] ?? null,
        ])->contains(fn ($value) => filled($value));

        if ($hasEnglish && $hasHindi) {
            return 'bilingual';
        }

        if ($hasHindi) {
            return 'hindi';
        }

        return 'english';
    }

    protected function normalizeBoolean(mixed $value, int $rowNumber): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value) && strtolower(trim($value)) === 'yes') {
            return true;
        }

        if (! is_bool($value)) {
            throw ValidationException::withMessages([
                'json_payload' => [
                    'Question '.$rowNumber.': is_active must be true/false, or the string "yes" which is auto-converted to true.',
                ],
            ]);
        }
    }

    protected function uniqueMockSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'taxonomy-pyq-mock';
        $slug = $base;
        $counter = 2;

        while (TaxonomyMock::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
