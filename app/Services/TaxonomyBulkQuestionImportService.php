<?php

namespace App\Services;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Support\Mocks\MockExamRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TaxonomyBulkQuestionImportService
{
    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function preview(string $jsonPayload, array $options = []): array
    {
        return $this->previewRows($this->decodeJsonRows($jsonPayload), $options);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function previewCsv(string $csvPayload, array $options = []): array
    {
        return $this->previewRows($this->decodeCsvRows($csvPayload), $options);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function previewSpreadsheet(string $filePayload, string $extension, array $options = []): array
    {
        return $this->previewRows($this->decodeSpreadsheetRows($filePayload, $extension), $options);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{imported:int, category_slugs:array<int, string>, question_ids:array<int, int>, mock_id:int|null}
     */
    public function import(string $jsonPayload, array $options = []): array
    {
        return $this->commitPreview($this->preview($jsonPayload, $options), $options);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{imported:int, category_slugs:array<int, string>, question_ids:array<int, int>, mock_id:int|null}
     */
    public function importCsv(string $csvPayload, array $options = []): array
    {
        return $this->commitPreview($this->previewCsv($csvPayload, $options), $options);
    }

    /**
     * @param  array<int, mixed>  $decoded
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function previewRows(array $decoded, array $options = []): array
    {
        if ($decoded === []) {
            throw ValidationException::withMessages([
                'json_payload' => 'Add at least one question object before previewing the import.',
            ]);
        }

        $options = $this->normalizeOptions($options);
        $overwriteExistingQuestions = (bool) ($options['overwrite_existing_questions'] ?? false);
        $rows = [];

        foreach ($decoded as $index => $row) {
            $rows[] = $this->normalizePreviewRow($row, $index + 1);
        }

        $rowCollection = collect($rows);
        $questionUids = $rowCollection
            ->pluck('normalized.question_uid')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $existingUidQuery = $this->existingQuestionsQuery($options);
        $existingUidMap = $existingUidQuery
            ->when($questionUids !== [], fn ($query) => $query->whereIn('question_uid', $questionUids))
            ->get(['id', 'question_uid', 'deleted_at'])
            ->keyBy('question_uid');

        $rows = array_map(function (array $row) use ($existingUidMap) {
            return $this->hydrateTaxonomyContext($row, $existingUidMap);
        }, $rows);

        $existingCategoryIds = collect($rows)
            ->pluck('matched_ids.category_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $existingQuestionsByCategoryQuery = $this->existingQuestionsQuery($options);
        $existingQuestionsByCategory = $existingQuestionsByCategoryQuery
            ->when(
                $existingCategoryIds !== [],
                fn ($query) => $query->whereIn('taxonomy_category_topic_id', $existingCategoryIds),
                fn ($query) => $query->whereRaw('1 = 0')
            )
            ->get(['id', 'taxonomy_category_topic_id', 'question_uid', 'question_text', 'payload', 'deleted_at'])
            ->groupBy('taxonomy_category_topic_id');

        $fingerprints = [];

        foreach ($rows as $index => $row) {
            if ($row['errors'] === []) {
                $normalized = $row['normalized'];
                $existingQuestion = filled($normalized['question_uid'] ?? null) && $existingUidMap->has($normalized['question_uid'])
                    ? $existingUidMap->get($normalized['question_uid'])
                    : null;
                $existingQuestionId = $existingQuestion instanceof TaxonomyQuestion
                    ? (int) $existingQuestion->id
                    : null;

                if ($existingQuestionId) {
                    $rows[$index]['duplicate_reason'] = $existingQuestion->trashed()
                        ? 'question_uid already exists in bin and will be restored + updated on import.'
                        : 'question_uid already exists and will be updated on import.';
                    $rows[$index]['matched_ids']['existing_question_id'] = $existingQuestionId;
                } else {
                    $batchFingerprint = $this->duplicateFingerprint($row);

                    if ($batchFingerprint !== null) {
                        if (isset($fingerprints[$batchFingerprint])) {
                            $rows[$index]['status'] = 'duplicate';
                            $rows[$index]['duplicate_reason'] = 'Same question already exists in this upload preview.';
                        } else {
                            $fingerprints[$batchFingerprint] = true;
                        }
                    }
                }

                if (
                    $rows[$index]['status'] === 'ready'
                    && ! $existingQuestionId
                ) {
                    $matchedExistingQuestion = $this->findMatchingExistingQuestion(
                        $row,
                        $existingQuestionsByCategory->get($row['matched_ids']['category_id'] ?? 0, collect())
                    );

                    if ($matchedExistingQuestion instanceof TaxonomyQuestion) {
                        if ($overwriteExistingQuestions) {
                            $rows[$index]['duplicate_reason'] = $matchedExistingQuestion->trashed()
                                ? 'Same question exists in bin and will be restored, updated, and linked on import.'
                                : 'Same question already exists in the question bank and will be updated + linked on import.';
                            $rows[$index]['matched_ids']['existing_question_id'] = (int) $matchedExistingQuestion->id;
                        } else {
                            $rows[$index]['status'] = 'duplicate';
                            $rows[$index]['duplicate_reason'] = 'Same question already exists in this category.';
                        }
                    }
                }
            }

            if ($rows[$index]['errors'] !== []) {
                $rows[$index]['status'] = 'error';
            }
        }

        $globalErrors = $this->validatePyqPreview($rows, $options);
        $summary = $this->buildSummary($rows);

        return [
            'rows' => array_values($rows),
            'raw_rows' => array_values(array_map(fn (array $row) => $row['form'], $rows)),
            'summary' => $summary,
            'global_errors' => $globalErrors,
            'options' => $options,
            'can_commit' => $summary['ready'] > 0 && $globalErrors === [],
        ];
    }

    /**
     * @param  array<string, mixed>  $preview
     * @param  array<string, mixed>  $fallbackOptions
     * @return array{imported:int, category_slugs:array<int, string>, question_ids:array<int, int>, mock_id:int|null, skipped:int, errors:int, search_warning:?string}
     */
    public function commitPreview(array $preview, array $fallbackOptions = []): array
    {
        $options = $this->normalizeOptions($preview['options'] ?? $fallbackOptions);
        $rows = collect($preview['rows'] ?? [])
            ->filter(fn ($row) => is_array($row) && ($row['status'] ?? null) === 'ready')
            ->values();

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages([
                'json_payload' => 'There are no valid preview rows ready to import.',
            ]);
        }

        if (($preview['global_errors'] ?? []) !== []) {
            throw ValidationException::withMessages([
                'json_payload' => $preview['global_errors'],
            ]);
        }

        $result = TaxonomyQuestion::withoutSyncingToSearch(function () use ($rows, $options): array {
            return DB::transaction(function () use ($rows, $options): array {
                $questionIds = [];
                $categorySlugs = [];
                $importedRows = [];
                $createdCounts = [
                    'exams' => 0,
                    'subjects' => 0,
                    'master_topics' => 0,
                    'category_topics' => 0,
                ];
                $skipped = 0;

                foreach ($rows as $row) {
                    $normalized = $row['normalized'];
                    $context = $this->resolveOrCreateTaxonomyContext($normalized, $createdCounts);
                    $category = $context['category'];
                    $existingQuestion = $this->findExistingQuestionForCommit($normalized, $category, $options);

                    if (
                        ! $existingQuestion
                        && ! ($options['overwrite_existing_questions'] ?? false)
                        && $this->questionExistsAtCommit($normalized, $category)
                    ) {
                        $skipped++;

                        continue;
                    }

                    $question = $existingQuestion
                        ? $this->updateQuestionFromNormalized($existingQuestion, $normalized, $context, $options)
                        : $this->createQuestionFromNormalized($normalized, $context, $options);

                    $questionIds[] = $question->id;
                    $categorySlugs[] = $category->slug;
                    $importedRows[] = [
                        'normalized' => $normalized,
                        'category' => $category,
                        'question_id' => $question->id,
                    ];
                }

                $mockId = null;

                if (($options['create_pyq_mock'] ?? false) === true && $questionIds !== []) {
                    $mockId = $this->createPyqMock($importedRows, $options);
                } elseif (($options['append_to_mock_id'] ?? null) && $questionIds !== [] && $this->targetMockType($options) === 'pyq') {
                    $mockId = $this->appendToPyqMock($importedRows, $options);
                } elseif (($options['append_to_mock_id'] ?? null) && $questionIds !== [] && $this->targetMockType($options) === 'expert') {
                    $mockId = $this->appendToExpertMock($importedRows, $options);
                }

                return [
                    'imported' => count($questionIds),
                    'category_slugs' => array_values(array_unique($categorySlugs)),
                    'question_ids' => $questionIds,
                    'mock_id' => $mockId,
                    'skipped' => $skipped,
                    'errors' => 0,
                    'created_counts' => $createdCounts,
                ];
            });
        });

        $result['search_warning'] = $this->syncImportedQuestionsToSearch($result['question_ids']);

        return $result;
    }

    /**
     * @param  array<int, int>  $questionIds
     */
    protected function syncImportedQuestionsToSearch(array $questionIds): ?string
    {
        if ($questionIds === []) {
            return null;
        }

        try {
            TaxonomyQuestion::query()
                ->with('categoryTopic.masterTopic.subject.exam')
                ->whereIn('id', $questionIds)
                ->get()
                ->each(function (TaxonomyQuestion $question): void {
                    if ($question->shouldBeSearchable()) {
                        $question->searchable();

                        return;
                    }

                    $question->unsearchable();
                });

            return null;
        } catch (Throwable $exception) {
            Log::warning('Taxonomy bulk import search sync failed after commit.', [
                'question_ids' => $questionIds,
                'search_index' => (new TaxonomyQuestion())->searchableAs(),
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return 'Questions imported, but search index sync is unavailable right now. Search results may lag until Meilisearch is back.';
        }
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
                'json_payload' => 'The CSV file is empty. Add at least one question row before previewing.',
            ]);
        }

        $headers = str_getcsv((string) array_shift($lines));
        $headers = array_map(fn ($header) => trim((string) $header), $headers);

        if ($headers === [] || count(array_filter($headers)) === 0) {
            throw ValidationException::withMessages([
                'json_payload' => 'The CSV header row is missing or invalid.',
            ]);
        }

        $requiredHeaders = [
            'exam',
            'subject',
            'master_topic',
            'category_topic',
            'question_text_en',
            'question_text_hi',
            'option_a_en',
            'option_b_en',
            'option_c_en',
            'option_d_en',
            'option_e_en',
            'option_a_hi',
            'option_b_hi',
            'option_c_hi',
            'option_d_hi',
            'option_e_hi',
            'correct_option',
            'explanation_en',
            'explanation_hi',
            'difficulty',
            'source',
            'tag',
            'is_active',
        ];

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

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function decodeSpreadsheetRows(string $filePayload, string $extension): array
    {
        $normalizedExtension = Str::lower(trim($extension));

        return match ($normalizedExtension) {
            'xlsx' => $this->decodeXlsxRows($filePayload),
            'xls' => $this->decodeLegacyExcelRows($filePayload),
            default => throw ValidationException::withMessages([
                'json_payload' => 'Only .xlsx or .xls spreadsheet files are supported for Excel import.',
            ]),
        };
    }

    /**
     * @param  mixed  $row
     * @return array<string, mixed>
     */
    protected function normalizePreviewRow(mixed $row, int $rowNumber): array
    {
        $errors = [];

        if (! is_array($row)) {
            return [
                'row_number' => $rowNumber,
                'status' => 'error',
                'status_label' => 'Error',
                'errors' => ['Each question row must be a JSON object.'],
                'duplicate_reason' => null,
                'language_rule' => 'unknown',
                'language_label' => 'Unknown',
                'display_question' => 'Invalid row',
                'taxonomy_path' => ['exam' => null, 'subject' => null, 'master_topic' => null, 'category_topic' => null],
                'will_create' => ['exam' => false, 'subject' => false, 'master_topic' => false, 'category_topic' => false],
                'matched_ids' => [],
                'normalized' => [],
                'form' => [],
            ];
        }

        $input = $this->normalizeInputRowKeys($row);
        $validator = Validator::make($input, [
            'question_uid' => ['nullable', 'string', 'max:255'],
            'exam' => ['nullable', 'string', 'max:255'],
            'exam_slug' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'subject_slug' => ['nullable', 'string', 'max:255'],
            'master_topic' => ['nullable', 'string', 'max:255'],
            'master_topic_slug' => ['nullable', 'string', 'max:255'],
            'category_topic' => ['nullable', 'string', 'max:255'],
            'category_slug' => ['nullable', 'string', 'max:255'],
            'question_text_en' => ['nullable', 'string'],
            'question_text_hi' => ['nullable', 'string'],
            'option_a_en' => ['nullable', 'string'],
            'option_b_en' => ['nullable', 'string'],
            'option_c_en' => ['nullable', 'string'],
            'option_d_en' => ['nullable', 'string'],
            'option_e_en' => ['nullable', 'string'],
            'option_a_hi' => ['nullable', 'string'],
            'option_b_hi' => ['nullable', 'string'],
            'option_c_hi' => ['nullable', 'string'],
            'option_d_hi' => ['nullable', 'string'],
            'option_e_hi' => ['nullable', 'string'],
            'correct_option' => ['nullable', 'string'],
            'explanation_en' => ['nullable', 'string'],
            'explanation_hi' => ['nullable', 'string'],
            'difficulty' => ['nullable', 'string', 'max:40'],
            'source' => ['nullable', 'string', 'max:255'],
            'tag' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required'],
        ]);

        if ($validator->fails()) {
            $errors = array_merge($errors, $validator->errors()->all());
        }

        $normalized = $validator->validated();
        $normalized = $this->normalizeLocalizedFields($normalized);

        foreach ([
            'question_uid',
            'exam',
            'exam_slug',
            'subject',
            'subject_slug',
            'master_topic',
            'master_topic_slug',
            'category_topic',
            'category_slug',
            'source',
            'tag',
        ] as $field) {
            $normalized[$field] = $this->normalizeOptionalString($normalized[$field] ?? null);
        }

        $normalized['difficulty'] = $this->normalizeOptionalString($normalized['difficulty'] ?? null);
        $normalized['correct_option'] = $this->normalizeOptionalString($normalized['correct_option'] ?? null);

        if (! $this->hasLegacyCategoryOnlyShape($normalized)) {
            foreach (['exam', 'subject', 'master_topic', 'category_topic'] as $field) {
                if (! filled($normalized[$field] ?? null)) {
                    $errors[] = str_replace('_', ' ', $field).' is required.';
                }
            }
        }

        if (! filled($normalized['correct_option'] ?? null)) {
            $errors[] = 'correct_option is required.';
        } else {
            $normalized['correct_option'] = strtoupper((string) $normalized['correct_option']);

            if (! in_array($normalized['correct_option'], ['A', 'B', 'C', 'D'], true)) {
                $errors[] = 'correct_option must be one of A, B, C, or D.';
            }
        }

        if (! filled($normalized['difficulty'] ?? null)) {
            $errors[] = 'difficulty is required.';
        } else {
            $normalized['difficulty'] = Str::lower((string) $normalized['difficulty']);

            if (! in_array($normalized['difficulty'], ['easy', 'medium', 'hard'], true)) {
                $errors[] = 'difficulty must be easy, medium, or hard.';
            }
        }

        if (! filled($normalized['source'] ?? null)) {
            $errors[] = 'source is required.';
        }

        try {
            $normalized['is_active'] = $this->normalizeBoolean($input['is_active'] ?? null, $rowNumber);
        } catch (ValidationException $exception) {
            $errors = array_merge($errors, (array) $exception->errors()['json_payload']);
            $normalized['is_active'] = true;
        }

        $languageRule = $this->resolveLanguageRule($normalized['subject'] ?? null, $normalized['subject_slug'] ?? null);
        $errors = array_merge($errors, $this->validateLanguageFields($normalized, $languageRule));

        $form = $this->prepareFormRow($normalized, $input);

        return [
            'row_number' => $rowNumber,
            'status' => $errors === [] ? 'ready' : 'error',
            'status_label' => $errors === [] ? 'Ready' : 'Error',
            'errors' => array_values(array_unique($errors)),
            'duplicate_reason' => null,
            'language_rule' => $languageRule,
            'language_label' => $this->languageRuleLabel($languageRule),
            'display_question' => $normalized['question_text_en'] ?? $normalized['question_text_hi'] ?? 'Untitled question',
            'taxonomy_path' => [
                'exam' => $normalized['exam'] ?? null,
                'subject' => $normalized['subject'] ?? null,
                'master_topic' => $normalized['master_topic'] ?? null,
                'category_topic' => $normalized['category_topic'] ?? null,
            ],
            'will_create' => ['exam' => false, 'subject' => false, 'master_topic' => false, 'category_topic' => false],
            'matched_ids' => [],
            'normalized' => $normalized,
            'form' => $form,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  \Illuminate\Support\Collection<string, TaxonomyQuestion>  $existingUidMap
     * @return array<string, mixed>
     */
    protected function hydrateTaxonomyContext(array $row, Collection $existingUidMap): array
    {
        if ($row['errors'] !== []) {
            return $row;
        }

        $normalized = $row['normalized'];
        $taxonomy = $this->matchTaxonomyPath($normalized);
        $row['errors'] = array_values(array_unique(array_merge($row['errors'], $taxonomy['errors'])));
        $row['taxonomy_path'] = $taxonomy['path'];
        $row['will_create'] = $taxonomy['will_create'];
        $row['matched_ids'] = $taxonomy['matched_ids'];
        $row['display_question'] = $normalized['question_text_en'] ?? $normalized['question_text_hi'] ?? 'Untitled question';

        if ($normalized['question_uid'] && $existingUidMap->has($normalized['question_uid'])) {
            $row['matched_ids']['existing_question_id'] = $existingUidMap->get($normalized['question_uid'])?->id;
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return array<string, mixed>
     */
    protected function matchTaxonomyPath(array $normalized): array
    {
        $errors = [];
        $willCreate = [
            'exam' => false,
            'subject' => false,
            'master_topic' => false,
            'category_topic' => false,
        ];
        $matchedIds = [
            'exam_id' => null,
            'subject_id' => null,
            'master_topic_id' => null,
            'category_id' => null,
        ];

        if ($this->hasLegacyCategoryOnlyShape($normalized)) {
            $legacyMatch = $this->findCategoryBySlugAcrossHierarchy((string) $normalized['category_slug']);

            if ($legacyMatch['category']) {
                $category = $legacyMatch['category'];
                $masterTopic = $category->masterTopic;
                $subject = $masterTopic?->subject;
                $exam = $subject?->exam;

                return [
                    'errors' => $legacyMatch['errors'],
                    'will_create' => $willCreate,
                    'matched_ids' => [
                        'exam_id' => $exam?->id,
                        'subject_id' => $subject?->id,
                        'master_topic_id' => $masterTopic?->id,
                        'category_id' => $category->id,
                    ],
                    'path' => [
                        'exam' => $exam?->name,
                        'subject' => $subject?->name,
                        'master_topic' => $masterTopic?->name,
                        'category_topic' => $category->name,
                    ],
                ];
            }

            return [
                'errors' => $legacyMatch['errors'] !== []
                    ? $legacyMatch['errors']
                    : ['category_slug does not exist. Provide exam, subject, master_topic, and category_topic to create a new taxonomy path.'],
                'will_create' => $willCreate,
                'matched_ids' => $matchedIds,
                'path' => [
                    'exam' => $normalized['exam'] ?? null,
                    'subject' => $normalized['subject'] ?? null,
                    'master_topic' => $normalized['master_topic'] ?? null,
                    'category_topic' => $normalized['category_topic'] ?? null,
                ],
            ];
        }

        $exam = $this->findExam($normalized['exam'] ?? null, $normalized['exam_slug'] ?? null);
        if (! $exam) {
            $willCreate['exam'] = true;
        } else {
            $matchedIds['exam_id'] = $exam->id;
        }

        $subject = $exam ? $this->findSubject($exam->id, $normalized['subject'] ?? null, $normalized['subject_slug'] ?? null) : null;
        if (! $subject) {
            $willCreate['subject'] = true;
        } else {
            $matchedIds['subject_id'] = $subject->id;
        }

        $masterTopic = $subject ? $this->findMasterTopic($subject->id, $normalized['master_topic'] ?? null, $normalized['master_topic_slug'] ?? null) : null;
        if (! $masterTopic) {
            $willCreate['master_topic'] = true;
        } else {
            $matchedIds['master_topic_id'] = $masterTopic->id;
        }

        $category = $masterTopic ? $this->findCategoryTopic($masterTopic->id, $normalized['category_topic'] ?? null, $normalized['category_slug'] ?? null) : null;
        if (! $category) {
            $willCreate['category_topic'] = true;
        } else {
            $matchedIds['category_id'] = $category->id;
        }

        return [
            'errors' => $errors,
            'will_create' => $willCreate,
            'matched_ids' => $matchedIds,
            'path' => [
                'exam' => $exam?->name ?? $normalized['exam'],
                'subject' => $subject?->name ?? $normalized['subject'],
                'master_topic' => $masterTopic?->name ?? $normalized['master_topic'],
                'category_topic' => $category?->name ?? $normalized['category_topic'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return array<int, string>
     */
    protected function validateLanguageFields(array $normalized, string $languageRule): array
    {
        $errors = [];
        $englishFields = [
            'question_text_en' => 'question_text_en',
            'option_a_en' => 'option_a_en',
            'option_b_en' => 'option_b_en',
            'option_c_en' => 'option_c_en',
            'option_d_en' => 'option_d_en',
            'explanation_en' => 'explanation_en',
        ];
        $hindiFields = [
            'question_text_hi' => 'question_text_hi',
            'option_a_hi' => 'option_a_hi',
            'option_b_hi' => 'option_b_hi',
            'option_c_hi' => 'option_c_hi',
            'option_d_hi' => 'option_d_hi',
            'explanation_hi' => 'explanation_hi',
        ];

        if ($languageRule === 'english_only') {
            foreach ($englishFields as $field => $label) {
                if (! filled($normalized[$field] ?? null)) {
                    $errors[] = $label.' is required for English subject uploads.';
                }
            }

            $filledHindi = array_keys(array_filter($hindiFields, fn ($label, $field) => filled($normalized[$field] ?? null), ARRAY_FILTER_USE_BOTH));
            if ($filledHindi !== []) {
                $errors[] = 'English subject accepts only English content. Remove Hindi fields: '.implode(', ', $filledHindi).'.';
            }
        } elseif ($languageRule === 'hindi_only') {
            foreach ($hindiFields as $field => $label) {
                if (! filled($normalized[$field] ?? null)) {
                    $errors[] = $label.' is required for Hindi subject uploads.';
                }
            }

            $filledEnglish = array_keys(array_filter($englishFields, fn ($label, $field) => filled($normalized[$field] ?? null), ARRAY_FILTER_USE_BOTH));
            if ($filledEnglish !== []) {
                $errors[] = 'Hindi subject accepts only Hindi content. Remove English fields: '.implode(', ', $filledEnglish).'.';
            }
        } else {
            foreach ($englishFields + $hindiFields as $field => $label) {
                if (! filled($normalized[$field] ?? null)) {
                    $errors[] = $label.' is required for bilingual subject uploads.';
                }
            }
        }

        return $errors;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $options
     * @return array<int, string>
     */
    protected function validatePyqPreview(array $rows, array $options): array
    {
        if (! $this->isPyqImport($options) && ! $this->isExpertMockImport($options)) {
            return [];
        }

        $errors = [];
        $readyRows = collect($rows)->where('status', 'ready')->values();

        if ($readyRows->isEmpty()) {
            $errors[] = 'PYQ import needs at least one valid question row ready to import.';

            return $errors;
        }

        if ($this->isPyqImport($options)) {
            $missingUidRows = $readyRows
                ->filter(fn ($row) => ! filled($row['normalized']['question_uid'] ?? null))
                ->pluck('row_number')
                ->all();

            if ($missingUidRows !== []) {
                $errors[] = 'PYQ import requires question_uid on every valid row. Missing rows: '.implode(', ', $missingUidRows).'.';
            }
        }

        $examIds = $readyRows
            ->pluck('matched_ids.exam_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $examNames = $readyRows
            ->pluck('taxonomy_path.exam')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (count($examNames) !== 1 || count($examIds) > 1) {
            $errors[] = 'PYQ import can only continue when all valid rows belong to exactly one exam.';
        }

        if (($options['append_to_mock_id'] ?? null) !== null) {
            $targetMock = TaxonomyMock::query()->with('exam')->find((int) $options['append_to_mock_id']);

            if (! $targetMock) {
                $errors[] = 'Selected target mock no longer exists. Reload the page and start preview again.';

                return $errors;
            }

            if (! in_array((string) $targetMock->mock_type, ['pyq', 'expert'], true)) {
                $errors[] = 'Questions can only be appended into an existing PYQ or Expert mock.';
            }

            $targetExamName = $this->fingerprintValue($targetMock->exam?->name);
            $importExamName = $this->fingerprintValue((string) ($examNames[0] ?? ''));

            if ($targetExamName !== '' && $importExamName !== '' && $targetExamName !== $importExamName) {
                $mockLabel = (string) $targetMock->mock_type === 'expert' ? 'Expert mock' : 'Existing PYQ mock';
                $errors[] = $mockLabel.' exam and uploaded rows exam do not match. Upload questions for '.$targetMock->exam?->name.' only.';
            }
        }

        return $errors;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{total:int, ready:int, duplicates:int, errors:int}
     */
    protected function buildSummary(array $rows): array
    {
        return [
            'total' => count($rows),
            'ready' => collect($rows)->where('status', 'ready')->count(),
            'duplicates' => collect($rows)->where('status', 'duplicate')->count(),
            'errors' => collect($rows)->where('status', 'error')->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function duplicateFingerprint(array $row): ?string
    {
        $normalized = $row['normalized'];
        $path = [
            $row['taxonomy_path']['exam'] ?? $normalized['exam'] ?? '',
            $row['taxonomy_path']['subject'] ?? $normalized['subject'] ?? '',
            $row['taxonomy_path']['master_topic'] ?? $normalized['master_topic'] ?? '',
            $row['taxonomy_path']['category_topic'] ?? $normalized['category_topic'] ?? '',
        ];
        $content = [
            $normalized['question_text_en'] ?? '',
            $normalized['question_text_hi'] ?? '',
            $normalized['correct_option'] ?? '',
        ];

        if (! filled(implode('', $content))) {
            return null;
        }

        return implode('|', array_map(fn ($value) => $this->fingerprintValue($value), array_merge($path, $content)));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  \Illuminate\Support\Collection<int, TaxonomyQuestion>  $existingQuestions
     */
    protected function matchesExistingQuestion(array $row, Collection $existingQuestions): bool
    {
        return $this->findMatchingExistingQuestion($row, $existingQuestions) instanceof TaxonomyQuestion;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  \Illuminate\Support\Collection<int, TaxonomyQuestion>  $existingQuestions
     */
    protected function findMatchingExistingQuestion(array $row, Collection $existingQuestions): ?TaxonomyQuestion
    {
        $normalized = $row['normalized'];

        return $existingQuestions->first(function (TaxonomyQuestion $question) use ($normalized) {
            if (filled($normalized['question_uid'] ?? null) && $question->question_uid === $normalized['question_uid']) {
                return true;
            }

            $payload = (array) ($question->payload ?? []);

            return $this->fingerprintValue($payload['question_text_en'] ?? $question->question_text) === $this->fingerprintValue($normalized['question_text_en'] ?? '')
                && $this->fingerprintValue($payload['question_text_hi'] ?? '') === $this->fingerprintValue($normalized['question_text_hi'] ?? '');
        });
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    protected function findExistingQuestionForCommit(array $normalized, TaxonomyCategoryTopic $category, array $options): ?TaxonomyQuestion
    {
        if (filled($normalized['question_uid'] ?? null)) {
            $existingByUid = $this->existingQuestionsQuery($options)
                ->where('question_uid', $normalized['question_uid'])
                ->first();

            if ($existingByUid) {
                return $existingByUid;
            }
        }

        if (! ($options['overwrite_existing_questions'] ?? false)) {
            return null;
        }

        return $this->findMatchingExistingQuestion(
            ['normalized' => $normalized],
            $this->existingQuestionsQuery($options)
                ->where('taxonomy_category_topic_id', $category->id)
                ->get(['id', 'taxonomy_category_topic_id', 'question_uid', 'question_text', 'payload', 'deleted_at'])
        );
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    protected function questionExistsAtCommit(array $normalized, TaxonomyCategoryTopic $category): bool
    {
        return TaxonomyQuestion::query()
            ->where('taxonomy_category_topic_id', $category->id)
            ->get(['id', 'question_text', 'payload'])
            ->contains(function (TaxonomyQuestion $question) use ($normalized) {
                $payload = (array) ($question->payload ?? []);

                return $this->fingerprintValue($payload['question_text_en'] ?? $question->question_text) === $this->fingerprintValue($normalized['question_text_en'] ?? '')
                    && $this->fingerprintValue($payload['question_text_hi'] ?? '') === $this->fingerprintValue($normalized['question_text_hi'] ?? '');
            });
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @param  array{exam:TaxonomyExam,subject:TaxonomySubject,master_topic:TaxonomyMasterTopic,category:TaxonomyCategoryTopic}  $context
     */
    protected function createQuestionFromNormalized(array $normalized, array $context, array $options): TaxonomyQuestion
    {
        return TaxonomyQuestion::query()->create($this->questionAttributesFromNormalized($normalized, $context, $options));
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @param  array{exam:TaxonomyExam,subject:TaxonomySubject,master_topic:TaxonomyMasterTopic,category:TaxonomyCategoryTopic}  $context
     */
    protected function updateQuestionFromNormalized(TaxonomyQuestion $question, array $normalized, array $context, array $options): TaxonomyQuestion
    {
        if (method_exists($question, 'trashed') && $question->trashed()) {
            $question->restore();
        }

        $question->fill($this->questionAttributesFromNormalized($normalized, $context, $options))->save();

        return $question->refresh();
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @param  array{exam:TaxonomyExam,subject:TaxonomySubject,master_topic:TaxonomyMasterTopic,category:TaxonomyCategoryTopic}  $context
     * @return array<string, mixed>
     */
    protected function questionAttributesFromNormalized(array $normalized, array $context, array $options): array
    {
        return [
            'taxonomy_category_topic_id' => $context['category']->id,
            'question_uid' => $this->normalizeOptionalString($normalized['question_uid'] ?? null),
            'question_text' => $this->resolveQuestionText($normalized),
            'language' => $this->resolveStoredLanguage($normalized),
            'difficulty' => $normalized['difficulty'],
            'source_name' => $normalized['source'],
            'is_pyq' => $this->isPyqImport($options),
            'pyq_year' => null,
            'payload' => $this->applyOptionalFifthOptionDefaults([
                'question_text_en' => $normalized['question_text_en'],
                'question_text_hi' => $normalized['question_text_hi'],
                'option_a_en' => $normalized['option_a_en'],
                'option_b_en' => $normalized['option_b_en'],
                'option_c_en' => $normalized['option_c_en'],
                'option_d_en' => $normalized['option_d_en'],
                'option_e_en' => $normalized['option_e_en'] ?? null,
                'option_a_hi' => $normalized['option_a_hi'],
                'option_b_hi' => $normalized['option_b_hi'],
                'option_c_hi' => $normalized['option_c_hi'],
                'option_d_hi' => $normalized['option_d_hi'],
                'option_e_hi' => $normalized['option_e_hi'] ?? null,
                'correct_option' => $normalized['correct_option'],
                'explanation_en' => $normalized['explanation_en'],
                'explanation_hi' => $normalized['explanation_hi'],
                'exam' => $context['exam']->name,
                'subject' => $context['subject']->name,
                'master_topic' => $context['master_topic']->name,
                'category_topic' => $context['category']->name,
                'category_slug' => $context['category']->slug,
                'difficulty' => $normalized['difficulty'],
                'source' => $normalized['source'],
                'tag' => $normalized['tag'],
                'is_active' => $normalized['is_active'],
            ], (bool) $context['exam']->supports_optional_fifth_option),
            'is_active' => $normalized['is_active'],
        ];
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @param  array<string, int>  $createdCounts
     * @return array{exam:TaxonomyExam,subject:TaxonomySubject,master_topic:TaxonomyMasterTopic,category:TaxonomyCategoryTopic}
     */
    protected function resolveOrCreateTaxonomyContext(array $normalized, array &$createdCounts): array
    {
        $exam = $this->findExam($normalized['exam'] ?? null, $normalized['exam_slug'] ?? null);

        if (! $exam) {
            $exam = TaxonomyExam::query()->create([
                'name' => (string) $normalized['exam'],
                'slug' => $this->uniqueSlug(TaxonomyExam::class, $normalized['exam_slug'] ?: $normalized['exam']),
                'description' => null,
                'is_active' => true,
            ]);
            $createdCounts['exams']++;
        }

        $subject = $this->findSubject($exam->id, $normalized['subject'] ?? null, $normalized['subject_slug'] ?? null);

        if (! $subject) {
            $subject = TaxonomySubject::query()->create([
                'taxonomy_exam_id' => $exam->id,
                'name' => (string) $normalized['subject'],
                'slug' => $this->uniqueScopedSlug(
                    TaxonomySubject::class,
                    ['taxonomy_exam_id' => $exam->id],
                    $normalized['subject_slug'] ?: $normalized['subject']
                ),
                'description' => null,
                'is_active' => true,
            ]);
            $createdCounts['subjects']++;
        }

        $masterTopic = $this->findMasterTopic($subject->id, $normalized['master_topic'] ?? null, $normalized['master_topic_slug'] ?? null);

        if (! $masterTopic) {
            $masterTopic = TaxonomyMasterTopic::query()->create([
                'taxonomy_subject_id' => $subject->id,
                'name' => (string) $normalized['master_topic'],
                'slug' => $this->uniqueScopedSlug(
                    TaxonomyMasterTopic::class,
                    ['taxonomy_subject_id' => $subject->id],
                    $normalized['master_topic_slug'] ?: $normalized['master_topic']
                ),
                'description' => null,
                'sort_order' => 1,
                'is_active' => true,
            ]);
            $createdCounts['master_topics']++;
        }

        $category = $this->findCategoryTopic($masterTopic->id, $normalized['category_topic'] ?? null, $normalized['category_slug'] ?? null);

        if (! $category) {
            $category = TaxonomyCategoryTopic::query()->create([
                'taxonomy_master_topic_id' => $masterTopic->id,
                'name' => (string) $normalized['category_topic'],
                'slug' => $this->uniqueScopedSlug(
                    TaxonomyCategoryTopic::class,
                    ['taxonomy_master_topic_id' => $masterTopic->id],
                    $normalized['category_slug'] ?: $normalized['category_topic']
                ),
                'description' => null,
                'pattern_description' => null,
                'sort_order' => 1,
                'is_uc' => false,
                'is_active' => true,
            ]);
            $createdCounts['category_topics']++;
        }

        return [
            'exam' => $exam,
            'subject' => $subject,
            'master_topic' => $masterTopic,
            'category' => $category,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $importedRows
     */
    protected function createPyqMock(array $importedRows, array $options): int
    {
        $firstCategory = $importedRows[0]['category'];
        $exam = $firstCategory->masterTopic?->subject?->exam;
        $markPerQuestion = (float) ($options['mark_per_question'] ?? 1);
        $negativeMarkEnabled = (bool) ($options['negative_mark_enabled'] ?? false);
        $negativeMark = $negativeMarkEnabled ? (float) ($options['negative_mark'] ?? 0) : 0.0;
        $unselectedPenalty = (float) ($options['unselected_penalty'] ?? 0);
        $comment = $this->normalizeOptionalString($options['comment'] ?? null);

        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam?->id,
            'name' => (string) ($options['mock_title'] ?? 'PYQ Mock'),
            'slug' => $this->uniqueMockSlug((string) ($options['mock_title'] ?? 'pyq-mock')),
            'mock_type' => 'pyq',
            'total_questions' => count($importedRows),
            'duration_minutes' => (int) ($options['duration_minutes'] ?? 60),
            'order_mode' => 'fixed',
            'comment' => $comment,
            'builder_payload' => [
                'import_mode' => 'pyq',
                'question_ids' => array_values(array_map(fn ($row) => $row['question_id'], $importedRows)),
            ],
            'summary_payload' => [
                'is_pyq' => true,
                'question_count' => count($importedRows),
                'mark_per_question' => $markPerQuestion,
                'negative_mark_enabled' => $negativeMarkEnabled,
                'negative_mark' => $negativeMark,
                'unselected_penalty' => $unselectedPenalty,
            ],
            'created_by' => $options['created_by'] ?? null,
            'is_active' => true,
        ]);

        foreach ($importedRows as $index => $row) {
            TaxonomyMockQuestion::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'taxonomy_question_id' => $row['question_id'],
                'position' => $index + 1,
                'selection_meta' => [
                    'source_type' => 'pyq_fixed',
                    'import_source' => 'taxonomy_bulk_questions',
                ],
            ]);
        }

        return $mock->id;
    }

    /**
     * @param  array<int, array<string, mixed>>  $importedRows
     */
    protected function appendToPyqMock(array $importedRows, array $options): int
    {
        $mock = TaxonomyMock::query()
            ->with('exam')
            ->lockForUpdate()
            ->findOrFail((int) $options['append_to_mock_id']);

        if ((string) $mock->mock_type !== 'pyq') {
            throw ValidationException::withMessages([
                'json_payload' => 'Only PYQ mocks can receive fixed-order question imports.',
            ]);
        }

        $nextPosition = (int) ($mock->mockQuestions()->max('position') ?? 0);
        $existingQuestionIds = $mock->mockQuestions()->pluck('taxonomy_question_id')->all();
        $incomingQuestionIds = collect($importedRows)
            ->pluck('question_id')
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $questionId) => in_array($questionId, $existingQuestionIds, true))
            ->unique()
            ->values()
            ->all();
        $maxQuestions = (int) data_get($mock->summary_payload, 'max_questions', data_get($mock->builder_payload, 'max_questions', 0));

        if ($maxQuestions > 0 && (count($existingQuestionIds) + count($incomingQuestionIds)) > $maxQuestions) {
            throw ValidationException::withMessages([
                'json_payload' => sprintf(
                    'This expert mock max %d questions allow karta hai. Current upload se limit cross ho rahi hai.',
                    $maxQuestions
                ),
            ]);
        }

        foreach ($importedRows as $row) {
            if (in_array($row['question_id'], $existingQuestionIds, true)) {
                continue;
            }

            $nextPosition++;

            TaxonomyMockQuestion::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'taxonomy_question_id' => $row['question_id'],
                'position' => $nextPosition,
                'selection_meta' => [
                    'source_type' => 'pyq_fixed',
                    'import_source' => 'taxonomy_bulk_questions',
                    'import_mode' => 'append_existing_pyq',
                ],
            ]);
        }

        $markPerQuestion = (float) ($options['mark_per_question'] ?? data_get($mock->summary_payload, 'mark_per_question', 1));
        $negativeMarkEnabled = (bool) ($options['negative_mark_enabled'] ?? data_get($mock->summary_payload, 'negative_mark_enabled', false));
        $negativeMark = $negativeMarkEnabled
            ? (float) ($options['negative_mark'] ?? data_get($mock->summary_payload, 'negative_mark', 0))
            : 0.0;
        $unselectedPenalty = (float) ($options['unselected_penalty'] ?? data_get($mock->summary_payload, 'unselected_penalty', 0));
        $builderPayload = (array) ($mock->builder_payload ?? []);
        $summaryPayload = (array) ($mock->summary_payload ?? []);
        $existingBuilderQuestionIds = array_values(array_filter((array) data_get($builderPayload, 'question_ids', [])));
        $builderPayload['import_mode'] = 'pyq';
        $builderPayload['question_ids'] = array_values(array_unique(array_merge(
            $existingBuilderQuestionIds,
            array_values(array_map(fn ($row) => $row['question_id'], $importedRows))
        )));
        $summaryPayload['is_pyq'] = true;
        $summaryPayload['question_count'] = (int) $mock->mockQuestions()->count();
        $summaryPayload['mark_per_question'] = $markPerQuestion;
        $summaryPayload['negative_mark_enabled'] = $negativeMarkEnabled;
        $summaryPayload['negative_mark'] = $negativeMark;
        $summaryPayload['unselected_penalty'] = $unselectedPenalty;

        $mock->update([
            'name' => (string) ($options['mock_title'] ?: $mock->name),
            'total_questions' => (int) $mock->mockQuestions()->count(),
            'duration_minutes' => (int) ($options['duration_minutes'] ?? $mock->duration_minutes),
            'comment' => $this->normalizeOptionalString($options['comment'] ?? $mock->comment),
            'builder_payload' => $builderPayload,
            'summary_payload' => $summaryPayload,
        ]);

        return $mock->id;
    }

    /**
     * @param  array<int, array<string, mixed>>  $importedRows
     */
    protected function appendToExpertMock(array $importedRows, array $options): int
    {
        $mock = TaxonomyMock::query()
            ->with('exam')
            ->lockForUpdate()
            ->findOrFail((int) $options['append_to_mock_id']);

        if ((string) $mock->mock_type !== 'expert') {
            throw ValidationException::withMessages([
                'json_payload' => 'Only Expert mocks can receive expert fixed-order question imports.',
            ]);
        }

        $nextPosition = (int) ($mock->mockQuestions()->max('position') ?? 0);
        $existingQuestionIds = $mock->mockQuestions()->pluck('taxonomy_question_id')->all();

        foreach ($importedRows as $row) {
            if (in_array($row['question_id'], $existingQuestionIds, true)) {
                continue;
            }

            $nextPosition++;

            TaxonomyMockQuestion::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'taxonomy_question_id' => $row['question_id'],
                'position' => $nextPosition,
                'selection_meta' => [
                    'source_type' => 'expert_fixed',
                    'import_source' => 'taxonomy_expert_mock',
                    'import_mode' => 'append_existing_expert',
                ],
            ]);
        }

        $markPerQuestion = (float) ($options['mark_per_question'] ?? data_get($mock->summary_payload, 'mark_per_question', 1));
        $negativeMarkEnabled = (bool) ($options['negative_mark_enabled'] ?? data_get($mock->summary_payload, 'negative_mark_enabled', false));
        $negativeMark = $negativeMarkEnabled
            ? (float) ($options['negative_mark'] ?? data_get($mock->summary_payload, 'negative_mark', 0))
            : 0.0;
        $unselectedPenalty = (float) ($options['unselected_penalty'] ?? data_get($mock->summary_payload, 'unselected_penalty', 0));
        $builderPayload = (array) ($mock->builder_payload ?? []);
        $summaryPayload = (array) ($mock->summary_payload ?? []);
        $existingBuilderQuestionIds = array_values(array_filter((array) data_get($builderPayload, 'question_ids', [])));
        $builderPayload['import_mode'] = 'expert';
        $builderPayload['is_expert'] = true;
        $builderPayload['question_ids'] = array_values(array_unique(array_merge(
            $existingBuilderQuestionIds,
            array_values(array_map(fn ($row) => $row['question_id'], $importedRows))
        )));
        $summaryPayload['is_pyq'] = false;
        $summaryPayload['is_expert'] = true;
        $summaryPayload['question_count'] = (int) $mock->mockQuestions()->count();
        $summaryPayload['mark_per_question'] = $markPerQuestion;
        $summaryPayload['negative_mark_enabled'] = $negativeMarkEnabled;
        $summaryPayload['negative_mark'] = $negativeMark;
        $summaryPayload['unselected_penalty'] = $unselectedPenalty;
        $adminActive = (bool) data_get($summaryPayload, 'admin_active', data_get($builderPayload, 'admin_active', true));

        $mock->update([
            'name' => (string) ($options['mock_title'] ?: $mock->name),
            'total_questions' => (int) $mock->mockQuestions()->count(),
            'duration_minutes' => (int) ($options['duration_minutes'] ?? $mock->duration_minutes),
            'comment' => $this->normalizeOptionalString($options['comment'] ?? $mock->comment),
            'builder_payload' => $builderPayload,
            'summary_payload' => $summaryPayload,
            'is_active' => $mock->mockQuestions()->exists() && $adminActive,
        ]);

        return $mock->id;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function normalizeOptions(array $options): array
    {
        return [
            'create_pyq_mock' => (bool) ($options['create_pyq_mock'] ?? false),
            'append_to_mock_id' => isset($options['append_to_mock_id']) ? (int) $options['append_to_mock_id'] : null,
            'target_mock_type' => $this->normalizeOptionalString($options['target_mock_type'] ?? null),
            'created_by' => $options['created_by'] ?? null,
            'mock_title' => $this->normalizeOptionalString($options['mock_title'] ?? null),
            'duration_minutes' => isset($options['duration_minutes']) ? (int) $options['duration_minutes'] : null,
            'mark_per_question' => isset($options['mark_per_question']) ? (float) $options['mark_per_question'] : null,
            'negative_mark_enabled' => (bool) ($options['negative_mark_enabled'] ?? false),
            'negative_mark' => isset($options['negative_mark']) ? (float) $options['negative_mark'] : null,
            'unselected_penalty' => isset($options['unselected_penalty']) ? (float) $options['unselected_penalty'] : null,
            'comment' => $this->normalizeOptionalString($options['comment'] ?? null),
            'overwrite_existing_questions' => (bool) ($options['overwrite_existing_questions'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function prepareFormRow(array $row, array $input): array
    {
        return [
            'question_uid' => $row['question_uid'] ?? '',
            'exam' => $row['exam'] ?? '',
            'exam_slug' => $row['exam_slug'] ?? '',
            'subject' => $row['subject'] ?? '',
            'subject_slug' => $row['subject_slug'] ?? '',
            'master_topic' => $row['master_topic'] ?? '',
            'master_topic_slug' => $row['master_topic_slug'] ?? '',
            'category_topic' => $row['category_topic'] ?? '',
            'category_slug' => $row['category_slug'] ?? '',
            'question_text_en' => $row['question_text_en'] ?? '',
            'question_text_hi' => $row['question_text_hi'] ?? '',
            'option_a_en' => $row['option_a_en'] ?? '',
            'option_b_en' => $row['option_b_en'] ?? '',
            'option_c_en' => $row['option_c_en'] ?? '',
            'option_d_en' => $row['option_d_en'] ?? '',
            'option_e_en' => $row['option_e_en'] ?? '',
            'option_a_hi' => $row['option_a_hi'] ?? '',
            'option_b_hi' => $row['option_b_hi'] ?? '',
            'option_c_hi' => $row['option_c_hi'] ?? '',
            'option_d_hi' => $row['option_d_hi'] ?? '',
            'option_e_hi' => $row['option_e_hi'] ?? '',
            'correct_option' => $row['correct_option'] ?? '',
            'explanation_en' => $row['explanation_en'] ?? '',
            'explanation_hi' => $row['explanation_hi'] ?? '',
            'difficulty' => $row['difficulty'] ?? '',
            'source' => $row['source'] ?? '',
            'tag' => $row['tag'] ?? '',
            'is_active' => $this->normalizeBooleanForForm($input['is_active'] ?? $row['is_active'] ?? true),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function normalizeInputRowKeys(array $row): array
    {
        $normalized = [];

        foreach ($row as $key => $value) {
            $field = Str::lower(trim((string) $key));
            $field = str_replace([' ', '-'], '_', $field);

            $mappedField = match ($field) {
                'exam_name' => 'exam',
                'subject_name' => 'subject',
                'master_topic_name', 'topic_name' => 'master_topic',
                'category_name', 'category_topic_name' => 'category_topic',
                'answer' => 'correct_option',
                default => $field,
            };

            $normalized[$mappedField] = $value;
        }

        return $normalized;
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
            'option_e_en',
            'option_a_hi',
            'option_b_hi',
            'option_c_hi',
            'option_d_hi',
            'option_e_hi',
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

    protected function applyOptionalFifthOptionDefaults(array $payload, bool $supportsOptionalFifthOption): array
    {
        if (! $supportsOptionalFifthOption) {
            return $payload;
        }

        if (trim((string) ($payload['option_e_en'] ?? '')) === '') {
            $payload['option_e_en'] = MockExamRules::NOT_ATTEMPTED_TEXT_EN;
        }

        if (trim((string) ($payload['option_e_hi'] ?? '')) === '') {
            $payload['option_e_hi'] = MockExamRules::NOT_ATTEMPTED_TEXT_HI;
        }

        return $payload;
    }

    protected function normalizeBoolean(mixed $value, int $rowNumber): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $normalized = Str::lower(trim((string) $value));

        return match ($normalized) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => throw ValidationException::withMessages([
                'json_payload' => [
                    'Question '.$rowNumber.': is_active must be true/false, yes/no, or 1/0.',
                ],
            ]),
        };
    }

    protected function normalizeBooleanForForm(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $normalized = Str::lower(trim((string) $value));

        return in_array($normalized, ['0', 'false', 'no', 'off'], true) ? 'false' : 'true';
    }

    protected function hasLegacyCategoryOnlyShape(array $normalized): bool
    {
        return filled($normalized['category_slug'] ?? null)
            && ! filled($normalized['exam'] ?? null)
            && ! filled($normalized['subject'] ?? null)
            && ! filled($normalized['master_topic'] ?? null)
            && ! filled($normalized['category_topic'] ?? null);
    }

    protected function resolveLanguageRule(?string $subject, ?string $subjectSlug = null): string
    {
        $subjectText = Str::lower(trim((string) ($subjectSlug ?: $subject ?: '')));

        if ($subjectText === '') {
            return 'bilingual_required';
        }

        if (Str::contains($subjectText, ['english', 'eng', 'angrezi'])) {
            return 'english_only';
        }

        if (Str::contains($subjectText, ['hindi', 'hind', 'hindi-language'])) {
            return 'hindi_only';
        }

        return 'bilingual_required';
    }

    protected function languageRuleLabel(string $languageRule): string
    {
        return match ($languageRule) {
            'english_only' => 'English only',
            'hindi_only' => 'Hindi only',
            default => 'English + Hindi required',
        };
    }

    protected function resolveQuestionText(array $row): string
    {
        return (string) ($row['question_text_en'] ?? $row['question_text_hi'] ?? '');
    }

    protected function resolveStoredLanguage(array $row): string
    {
        $hasEnglish = filled($row['question_text_en'] ?? null);
        $hasHindi = filled($row['question_text_hi'] ?? null);

        if ($hasEnglish && $hasHindi) {
            return 'bilingual';
        }

        return $hasHindi ? 'hindi' : 'english';
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return array<int, string>
     */
    protected function ensurePathMatchesExisting(
        array $normalized,
        ?TaxonomyExam $exam,
        ?TaxonomySubject $subject,
        ?TaxonomyMasterTopic $masterTopic,
        ?TaxonomyCategoryTopic $category
    ): array {
        $errors = [];
        $checks = [
            ['field' => 'exam', 'value' => $exam?->name, 'label' => 'exam'],
            ['field' => 'subject', 'value' => $subject?->name, 'label' => 'subject'],
            ['field' => 'master_topic', 'value' => $masterTopic?->name, 'label' => 'master_topic'],
            ['field' => 'category_topic', 'value' => $category?->name, 'label' => 'category_topic'],
        ];

        foreach ($checks as $check) {
            $provided = $normalized[$check['field']] ?? null;

            if (filled($provided) && $this->fingerprintValue($provided) !== $this->fingerprintValue($check['value'])) {
                $errors[] = $check['label'].' does not match category_slug '.$category?->slug.'. Expected '.$check['value'].'.';
            }
        }

        return $errors;
    }

    protected function findExam(?string $name, ?string $slug = null): ?TaxonomyExam
    {
        return TaxonomyExam::query()
            ->when(filled($slug), fn ($query) => $query->orWhere('slug', $slug))
            ->when(filled($name), fn ($query) => $query->orWhereRaw('LOWER(name) = ?', [Str::lower((string) $name)]))
            ->first();
    }

    protected function findSubject(int $examId, ?string $name, ?string $slug = null): ?TaxonomySubject
    {
        return TaxonomySubject::query()
            ->where('taxonomy_exam_id', $examId)
            ->where(function ($query) use ($name, $slug) {
                if (filled($slug)) {
                    $query->orWhere('slug', $slug);
                }

                if (filled($name)) {
                    $query->orWhereRaw('LOWER(name) = ?', [Str::lower((string) $name)]);
                }
            })
            ->first();
    }

    protected function findMasterTopic(int $subjectId, ?string $name, ?string $slug = null): ?TaxonomyMasterTopic
    {
        return TaxonomyMasterTopic::query()
            ->where('taxonomy_subject_id', $subjectId)
            ->where(function ($query) use ($name, $slug) {
                if (filled($slug)) {
                    $query->orWhere('slug', $slug);
                }

                if (filled($name)) {
                    $query->orWhereRaw('LOWER(name) = ?', [Str::lower((string) $name)]);
                }
            })
            ->first();
    }

    protected function findCategoryTopic(int $masterTopicId, ?string $name, ?string $slug = null): ?TaxonomyCategoryTopic
    {
        return TaxonomyCategoryTopic::query()
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->where(function ($query) use ($name, $slug) {
                if (filled($slug)) {
                    $query->orWhere('slug', $slug);
                }

                if (filled($name)) {
                    $query->orWhereRaw('LOWER(name) = ?', [Str::lower((string) $name)]);
                }
            })
            ->first();
    }

    /**
     * @return array{category:?TaxonomyCategoryTopic, errors:array<int, string>}
     */
    protected function findCategoryBySlugAcrossHierarchy(string $slug): array
    {
        $matches = TaxonomyCategoryTopic::query()
            ->with('masterTopic.subject.exam')
            ->where('slug', $slug)
            ->get();

        if ($matches->count() === 1) {
            return [
                'category' => $matches->first(),
                'errors' => [],
            ];
        }

        if ($matches->count() > 1) {
            return [
                'category' => null,
                'errors' => ['category_slug matches multiple exams or master topics. Provide exam, subject, master_topic, and category_topic with the slug.'],
            ];
        }

        return [
            'category' => null,
            'errors' => [],
        ];
    }

    protected function uniqueSlug(string $modelClass, string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'item';
        $slug = $base;
        $counter = 2;

        while (
            $modelClass::query()
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    protected function uniqueScopedSlug(string $modelClass, array $scope, string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'item';
        $slug = $base;
        $counter = 2;

        while (
            $modelClass::query()
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->where($scope)
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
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

    protected function fingerprintValue(?string $value): string
    {
        return preg_replace('/\s+/', ' ', Str::lower(trim((string) $value))) ?? '';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function decodeXlsxRows(string $filePayload): array
    {
        if (! class_exists(\ZipArchive::class)) {
            throw ValidationException::withMessages([
                'json_payload' => 'Excel .xlsx import needs the PHP Zip extension on this server.',
            ]);
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'taxonomy-xlsx-');

        if ($tmpFile === false) {
            throw ValidationException::withMessages([
                'json_payload' => 'Unable to create a temporary file for Excel parsing.',
            ]);
        }

        file_put_contents($tmpFile, $filePayload);

        try {
            $zip = new \ZipArchive();

            if ($zip->open($tmpFile) !== true) {
                throw ValidationException::withMessages([
                    'json_payload' => 'The uploaded .xlsx file could not be opened. Re-save it as a standard Excel workbook and try again.',
                ]);
            }

            $sheetPath = $this->resolveFirstWorksheetPath($zip);
            $sheetXml = $zip->getFromName($sheetPath);

            if ($sheetXml === false) {
                throw ValidationException::withMessages([
                    'json_payload' => 'The uploaded .xlsx workbook does not contain a readable worksheet.',
                ]);
            }

            $sharedStrings = $this->readSharedStrings($zip);
            $rows = $this->extractWorksheetRows($sheetXml, $sharedStrings);
            $zip->close();

            return $this->rowsFromTabularData($rows, 'The Excel sheet is empty. Add a header row and at least one question row before previewing.');
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function decodeLegacyExcelRows(string $filePayload): array
    {
        $trimmed = ltrim($filePayload);

        if (Str::startsWith(Str::lower($trimmed), ['<html', '<table', '<!doctype html'])) {
            $rows = $this->extractHtmlTableRows($trimmed);

            return $this->rowsFromTabularData($rows, 'The Excel file is empty. Add a header row and at least one question row before previewing.');
        }

        $lines = preg_split("/\r\n|\n|\r/", $filePayload) ?: [];
        $lines = array_values(array_filter($lines, fn ($line) => trim((string) $line) !== ''));

        if ($lines !== [] && str_contains((string) $lines[0], "\t")) {
            $rows = array_map(fn ($line) => explode("\t", (string) $line), $lines);

            return $this->rowsFromTabularData($rows, 'The Excel file is empty. Add a header row and at least one question row before previewing.');
        }

        throw ValidationException::withMessages([
            'json_payload' => 'Legacy binary .xls files are not supported by this importer. Save the sheet as .xlsx, or use CSV/JSON, then upload again.',
        ]);
    }

    protected function isPyqImport(array $options): bool
    {
        return (bool) ($options['create_pyq_mock'] ?? false)
            || (filled($options['append_to_mock_id'] ?? null) && $this->targetMockType($options) === 'pyq');
    }

    protected function isExpertMockImport(array $options): bool
    {
        return filled($options['append_to_mock_id'] ?? null) && $this->targetMockType($options) === 'expert';
    }

    protected function targetMockType(array $options): ?string
    {
        $targetMockType = $this->normalizeOptionalString($options['target_mock_type'] ?? null);

        return $targetMockType !== null ? Str::lower($targetMockType) : null;
    }

    protected function shouldSearchTrashedExistingQuestions(array $options): bool
    {
        return (bool) ($options['overwrite_existing_questions'] ?? false);
    }

    protected function existingQuestionsQuery(array $options)
    {
        $query = TaxonomyQuestion::query();

        if ($this->shouldSearchTrashedExistingQuestions($options)) {
            $query->withTrashed();
        }

        return $query;
    }

    protected function resolveFirstWorksheetPath(\ZipArchive $zip): string
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookXml === false || $relsXml === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $workbook = simplexml_load_string($workbookXml);
        $rels = simplexml_load_string($relsXml);

        if (! $workbook || ! $rels) {
            return 'xl/worksheets/sheet1.xml';
        }

        $relationshipMap = [];

        $relsNamespaces = $rels->getNamespaces(true);
        $relsChildren = $rels->children($relsNamespaces[''] ?? null);

        foreach ($relsChildren->Relationship ?? [] as $relationship) {
            $relationshipMap[(string) $relationship['Id']] = 'xl/'.ltrim((string) $relationship['Target'], '/');
        }

        $workbookNamespaces = $workbook->getNamespaces(true);
        $workbookChildren = $workbook->children($workbookNamespaces[''] ?? null);
        $sheet = $workbookChildren->sheets->sheet[0] ?? null;

        if (! $sheet) {
            return 'xl/worksheets/sheet1.xml';
        }

        $sheetAttributes = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $relationshipId = (string) ($sheetAttributes['id'] ?? '');

        return $relationshipMap[$relationshipId] ?? 'xl/worksheets/sheet1.xml';
    }

    /**
     * @return array<int, string>
     */
    protected function readSharedStrings(\ZipArchive $zip): array
    {
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');

        if ($sharedXml === false) {
            return [];
        }

        $dom = new \DOMDocument();
        if (! $dom->loadXML($sharedXml)) {
            return [];
        }

        $xpath = new \DOMXPath($dom);
        $values = [];

        foreach ($xpath->query('//*[local-name()="si"]') ?? [] as $item) {
            $parts = [];

            foreach ($xpath->query('./*[local-name()="t"]', $item) ?? [] as $textNode) {
                $parts[] = (string) $textNode->textContent;
            }

            foreach ($xpath->query('./*[local-name()="r"]/*[local-name()="t"]', $item) ?? [] as $runNode) {
                $parts[] = (string) $runNode->textContent;
            }

            $values[] = implode('', $parts);
        }

        return $values;
    }

    /**
     * @param  array<int, string>  $sharedStrings
     * @return array<int, array<int, string|null>>
     */
    protected function extractWorksheetRows(string $sheetXml, array $sharedStrings): array
    {
        $dom = new \DOMDocument();

        if (! $dom->loadXML($sheetXml)) {
            throw ValidationException::withMessages([
                'json_payload' => 'The uploaded .xlsx worksheet could not be parsed.',
            ]);
        }

        $xpath = new \DOMXPath($dom);
        $rows = [];

        foreach ($xpath->query('//*[local-name()="sheetData"]/*[local-name()="row"]') ?? [] as $rowNode) {
            $values = [];

            foreach ($xpath->query('./*[local-name()="c"]', $rowNode) ?? [] as $cell) {
                $reference = (string) $cell->getAttribute('r');
                $columnIndex = $this->spreadsheetColumnIndex($reference);
                $cellType = (string) $cell->getAttribute('t');
                $value = null;

                if ($cellType === 'inlineStr') {
                    $valueNode = $xpath->query('./*[local-name()="is"]/*[local-name()="t"]', $cell)->item(0);
                    $value = $valueNode ? (string) $valueNode->textContent : '';
                } else {
                    $rawNode = $xpath->query('./*[local-name()="v"]', $cell)->item(0);
                    $rawValue = $rawNode ? (string) $rawNode->textContent : '';
                    $value = match ($cellType) {
                        's' => $sharedStrings[(int) $rawValue] ?? '',
                        'b' => $rawValue === '1' ? 'true' : 'false',
                        default => $rawValue,
                    };
                }

                $values[$columnIndex] = $value;
            }

            if ($values === []) {
                continue;
            }

            ksort($values);
            $maxIndex = max(array_keys($values));
            $normalizedRow = [];

            for ($index = 0; $index <= $maxIndex; $index++) {
                $normalizedRow[] = $values[$index] ?? null;
            }

            $rows[] = $normalizedRow;
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string|null>>
     */
    protected function extractHtmlTableRows(string $html): array
    {
        $dom = new \DOMDocument();
        $previousState = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previousState);

        if (! $loaded) {
            throw ValidationException::withMessages([
                'json_payload' => 'The uploaded Excel file could not be parsed as an HTML table.',
            ]);
        }

        $xpath = new \DOMXPath($dom);
        $rowNodes = $xpath->query('//table//tr');
        $rows = [];

        if (! $rowNodes) {
            return [];
        }

        foreach ($rowNodes as $rowNode) {
            $cells = [];

            foreach ($rowNode->childNodes as $cellNode) {
                if (! in_array($cellNode->nodeName, ['th', 'td'], true)) {
                    continue;
                }

                $cells[] = trim((string) $cellNode->textContent);
            }

            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, array<int, string|null>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function rowsFromTabularData(array $rows, string $emptyMessage): array
    {
        if ($rows === []) {
            throw ValidationException::withMessages([
                'json_payload' => $emptyMessage,
            ]);
        }

        $headers = array_map(fn ($header) => trim((string) $header), array_shift($rows) ?? []);

        if ($headers === [] || count(array_filter($headers)) === 0) {
            throw ValidationException::withMessages([
                'json_payload' => 'The spreadsheet header row is missing or invalid.',
            ]);
        }

        $requiredHeaders = [
            'exam',
            'subject',
            'master_topic',
            'category_topic',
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
            'correct_option',
            'explanation_en',
            'explanation_hi',
            'difficulty',
            'source',
            'tag',
            'is_active',
        ];

        $missingHeaders = array_values(array_diff($requiredHeaders, $headers));

        if ($missingHeaders !== []) {
            throw ValidationException::withMessages([
                'json_payload' => 'The spreadsheet is missing required columns: '.implode(', ', $missingHeaders),
            ]);
        }

        $normalizedRows = [];

        foreach ($rows as $rowIndex => $row) {
            $row = array_pad($row, count($headers), null);
            $normalizedRow = [];

            foreach ($headers as $columnIndex => $header) {
                if ($header === '') {
                    continue;
                }

                $normalizedRow[$header] = $row[$columnIndex];
            }

            if (count(array_filter($normalizedRow, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $normalizedRows[] = $normalizedRow;
        }

        if ($normalizedRows === []) {
            throw ValidationException::withMessages([
                'json_payload' => 'The spreadsheet does not contain any question rows after the header.',
            ]);
        }

        return $normalizedRows;
    }

    protected function spreadsheetColumnIndex(string $reference): int
    {
        $columnLetters = preg_replace('/[^A-Z]/i', '', $reference) ?? '';

        if ($columnLetters === '') {
            return 0;
        }

        $index = 0;

        foreach (str_split(Str::upper($columnLetters)) as $letter) {
            $index = ($index * 26) + (ord($letter) - 64);
        }

        return max($index - 1, 0);
    }
}
