<?php

namespace App\Services;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyQuestion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TaxonomyBulkQuestionImportService
{
    /**
     * @return array{imported:int, category_slugs:array<int, string>, question_ids:array<int, int>}
     */
    public function import(string $jsonPayload): array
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

        $questionIds = DB::transaction(function () use ($normalizedRows, $slugMap): array {
            $ids = [];

            foreach ($normalizedRows as $row) {
                $category = $slugMap->get($row['category_slug']);

                $question = TaxonomyQuestion::query()->create([
                    'taxonomy_category_topic_id' => $category->id,
                    'question_uid' => null,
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

            return $ids;
        });

        return [
            'imported' => count($questionIds),
            'category_slugs' => array_values(array_unique($categorySlugs)),
            'question_ids' => $questionIds,
        ];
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

    protected function resolveQuestionText(array $row): string
    {
        return (string) ($row['question_text_en'] ?? $row['question_text_hi'] ?? '');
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
}
