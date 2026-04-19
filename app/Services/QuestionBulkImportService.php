<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionImportBatch;
use App\Models\QuestionTag;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;

class QuestionBulkImportService
{
    public function preview(User $admin, array $data, ?UploadedFile $file = null): QuestionImportBatch
    {
        $selectedExam = ! empty($data['exam_id']) ? Exam::query()->find($data['exam_id']) : null;
        $selectedSubject = ! empty($data['subject_id']) ? Subject::query()->find($data['subject_id']) : null;
        $format = $this->detectFormat($data['payload_text'] ?? '', $file);
        $rows = $this->parseRows($format, $data['payload_text'] ?? '', $file);

        $seenKeys = [];
        $validRows = [];
        $previewRows = [];
        $newTopicCount = 0;
        $newSubtopicCount = 0;
        $newTagCount = 0;
        $duplicateRows = 0;
        $invalidRows = 0;

        foreach ($rows as $index => $row) {
            $normalized = $this->normalizeRow(
                row: $row,
                rowNumber: $index + 1,
                selectedExam: $selectedExam,
                selectedSubject: $selectedSubject,
                seenKeys: $seenKeys
            );

            if (($normalized['actions']['new_topic'] ?? false) === true) {
                $newTopicCount++;
            }

            if (($normalized['actions']['new_subtopic'] ?? false) === true) {
                $newSubtopicCount++;
            }

            $newTagCount += count($normalized['actions']['new_tags'] ?? []);

            if (($normalized['is_duplicate'] ?? false) === true) {
                $duplicateRows++;
            }

            if ($normalized['is_valid'] && ! $normalized['is_duplicate']) {
                $validRows[] = $normalized;
            }

            if (! $normalized['is_valid'] && ! $normalized['is_duplicate']) {
                $invalidRows++;
            }

            $previewRows[] = $normalized;
        }

        $batch = QuestionImportBatch::create([
            'admin_user_id' => $admin->id,
            'exam_id' => $selectedExam?->id,
            'subject_id' => $selectedSubject?->id,
            'source_name' => trim($data['source_name'] ?? '') ?: ($file?->getClientOriginalName() ?: 'Pasted Import'),
            'format' => $format,
            'status' => 'previewed',
            'total_rows' => count($previewRows),
            'valid_rows' => count($validRows),
            'failed_rows' => $invalidRows,
            'duplicate_rows' => $duplicateRows,
            'payload_preview' => collect($previewRows)->take(5)->map(fn ($row) => [
                'row' => $row['row_number'],
                'question' => Str::limit($row['question_text'] ?? '', 90),
                'exam' => $row['exam_name'] ?? null,
                'subject' => $row['subject_name'] ?? null,
                'topic' => $row['topic_name'] ?? null,
                'subtopic' => $row['subtopic_name'] ?? null,
                'valid' => $row['is_valid'],
                'duplicate' => $row['is_duplicate'],
                'status' => $row['is_duplicate'] ? 'skipped' : ($row['is_valid'] ? 'ready' : 'invalid'),
                'errors' => $row['errors'],
            ])->all(),
            'notes' => [
                'preview_summary' => [
                    'new_topics' => $newTopicCount,
                    'new_subtopics' => $newSubtopicCount,
                    'new_tags' => $newTagCount,
                    'format_label' => strtoupper($format),
                    'skipped_duplicates' => $duplicateRows,
                ],
                'failure_samples' => collect($previewRows)
                    ->filter(fn ($row) => ! $row['is_valid'] && ! $row['is_duplicate'])
                    ->take(5)
                    ->map(fn ($row) => [
                        'row' => $row['row_number'],
                        'errors' => $row['errors'],
                    ])
                    ->values()
                    ->all(),
                'duplicate_samples' => collect($previewRows)
                    ->filter(fn ($row) => $row['is_duplicate'])
                    ->take(5)
                    ->map(fn ($row) => [
                        'row' => $row['row_number'],
                        'question' => Str::limit($row['question_text'] ?? '', 90),
                    ])
                    ->values()
                    ->all(),
            ],
        ]);

        Cache::put($this->cacheKey($batch), $validRows, now()->addHours(2));

        return $batch;
    }

    public function importPreviewBatch(QuestionImportBatch $batch): QuestionImportBatch
    {
        /** @var array<int, array<string, mixed>> $rows */
        $rows = Cache::get($this->cacheKey($batch), []);
        $imported = 0;
        $failed = 0;
        $failures = [];

        foreach ($rows as $row) {
            try {
                DB::transaction(function () use ($row, $batch) {
                    $exam = Exam::query()->findOrFail($row['exam_id']);
                    $subject = Subject::query()->whereKey($row['subject_id'])->where('exam_id', $exam->id)->firstOrFail();
                    $topic = $this->ensureTopicTree($subject, $row['topic_name'] ?? null, $row['subtopic_name'] ?? null);
                    $tagIds = $this->ensureTags($exam, $row['tags'] ?? []);

                    $question = Question::create([
                        'exam_id' => $exam->id,
                        'subject_id' => $subject->id,
                        'topic_id' => $topic?->id,
                        'question_text' => $row['question_text'],
                        'difficulty' => $row['difficulty'],
                        'language' => $row['language'],
                        'question_type' => 'mcq',
                        'explanation' => $row['explanation'] ?: null,
                        'source_name' => $row['source_name'] ?: $batch->source_name,
                        'is_pyq' => (bool) ($row['is_pyq'] ?? false),
                        'pyq_year' => $row['pyq_year'] ?: null,
                        'metadata' => [
                            'tags' => $row['tags'] ?? [],
                            'import_batch_id' => $batch->id,
                            'topic_name' => $row['topic_name'] ?? null,
                            'subtopic_name' => $row['subtopic_name'] ?? null,
                        ],
                    ]);

                    foreach ($row['options'] as $key => $value) {
                        $question->options()->create([
                            'option_key' => $key,
                            'option_text' => $value,
                            'is_correct' => $row['answer_key'] === $key,
                        ]);
                    }

                    if (! empty($tagIds)) {
                        $question->tags()->sync($tagIds);
                    }
                });

                $imported++;
            } catch (\Throwable $throwable) {
                $failed++;
                $failures[] = [
                    'row' => $row['row_number'] ?? null,
                    'question' => Str::limit($row['question_text'] ?? '', 90),
                    'error' => $throwable->getMessage(),
                ];
            }
        }

        $batch->update([
            'status' => $failed > 0 ? 'completed_with_failures' : 'completed',
            'imported_rows' => $imported,
            'failed_rows' => max($batch->failed_rows, $failed),
            'imported_at' => now(),
            'notes' => array_merge($batch->notes ?? [], [
                'import_summary' => [
                    'imported_rows' => $imported,
                    'runtime_failed_rows' => $failed,
                ],
                'import_failures' => collect($failures)->take(5)->values()->all(),
            ]),
        ]);

        Cache::forget($this->cacheKey($batch));

        return $batch->fresh();
    }

    protected function detectFormat(string $payloadText, ?UploadedFile $file): string
    {
        if ($file) {
            $extension = strtolower($file->getClientOriginalExtension());

            return match ($extension) {
                'json' => 'json',
                'csv' => 'csv',
                'xlsx' => 'xlsx',
                default => throw new RuntimeException('Unsupported file format. Use JSON, CSV, or Excel (.xlsx).'),
            };
        }

        $trimmed = ltrim($payloadText);
        if ($trimmed === '') {
            throw new RuntimeException('Paste JSON/CSV payload or upload a file before previewing.');
        }

        return str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[') ? 'json' : 'csv';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function parseRows(string $format, string $payloadText, ?UploadedFile $file): array
    {
        return match ($format) {
            'json' => $this->parseJsonRows($file ? $this->readUploadedFile($file) : $payloadText),
            'csv' => $this->parseCsvRows($file ? $this->readUploadedFile($file) : $payloadText),
            'xlsx' => $this->parseXlsxRows($file),
            default => throw new RuntimeException('Unsupported import format.'),
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function parseJsonRows(string $content): array
    {
        $decoded = json_decode($content, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Invalid JSON payload.');
        }

        if (isset($decoded['questions']) && is_array($decoded['questions'])) {
            return array_values($decoded['questions']);
        }

        if (array_is_list($decoded)) {
            return array_values($decoded);
        }

        throw new RuntimeException('JSON must contain a "questions" array or a top-level array of question rows.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function parseCsvRows(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $headers = null;
        $rows = [];

        while (($line = fgetcsv($handle)) !== false) {
            if ($line === [null] || $line === false) {
                continue;
            }

            if (! $headers) {
                $headers = array_map(fn ($header) => $this->normalizeHeader((string) $header), $line);
                continue;
            }

            $row = [];
            foreach ($headers as $index => $header) {
                $row[$header] = $line[$index] ?? null;
            }
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function parseXlsxRows(?UploadedFile $file): array
    {
        if (! $file) {
            throw new RuntimeException('Upload an Excel (.xlsx) file to use Excel import.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($file->getRealPath()) !== true) {
            throw new RuntimeException('Unable to open Excel file.');
        }

        $sharedStrings = [];
        $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedStringsXml !== false) {
            $xml = simplexml_load_string($sharedStringsXml);
            if ($xml instanceof SimpleXMLElement) {
                foreach ($xml->si as $item) {
                    $text = '';
                    if (isset($item->t)) {
                        $text = (string) $item->t;
                    } else {
                        foreach ($item->r as $run) {
                            $text .= (string) $run->t;
                        }
                    }
                    $sharedStrings[] = $text;
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('Excel import currently reads the first worksheet only.');
        }

        $xml = simplexml_load_string($sheetXml);
        if (! $xml instanceof SimpleXMLElement) {
            throw new RuntimeException('Invalid worksheet data.');
        }

        $xml->registerXPathNamespace('sheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rows = [];

        foreach ($xml->xpath('//sheet:sheetData/sheet:row') as $rowNode) {
            $row = [];
            foreach ($rowNode->c as $cell) {
                $reference = (string) $cell['r'];
                $column = preg_replace('/\d+/', '', $reference);
                $index = $this->columnToIndex($column);
                $type = (string) $cell['t'];
                $value = '';

                if ($type === 's') {
                    $value = $sharedStrings[(int) $cell->v] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string) $cell->is->t;
                } else {
                    $value = (string) $cell->v;
                }

                $row[$index] = $value;
            }

            if (! empty($row)) {
                ksort($row);
                $rows[] = array_values($row);
            }
        }

        if (empty($rows)) {
            return [];
        }

        $headers = array_map(fn ($header) => $this->normalizeHeader((string) $header), array_shift($rows));

        return collect($rows)
            ->map(function (array $row) use ($headers) {
                $normalized = [];
                foreach ($headers as $index => $header) {
                    $normalized[$header] = $row[$index] ?? null;
                }

                return $normalized;
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $seenKeys
     * @return array<string, mixed>
     */
    protected function normalizeRow(array $row, int $rowNumber, ?Exam $selectedExam, ?Subject $selectedSubject, array &$seenKeys): array
    {
        $errors = [];
        $questionText = trim((string) ($row['question'] ?? $row['question_text'] ?? ''));
        $exam = $this->resolveExam($row, $selectedExam);
        $subject = $this->resolveSubject($row, $exam, $selectedSubject);
        $topicName = trim((string) ($row['topic'] ?? ''));
        $subtopicName = trim((string) ($row['sub_topic'] ?? $row['subtopic'] ?? $row['sub_topic_name'] ?? ''));
        $options = $this->extractOptions($row);
        $answerKey = strtoupper(trim((string) ($row['answer_key'] ?? $row['answer'] ?? $row['correct_option'] ?? '')));
        $tags = $this->extractTags($row);

        if (! $exam) {
            $errors[] = 'Exam could not be resolved from payload or selected defaults.';
        }

        if (! $subject) {
            $errors[] = 'Subject could not be resolved for the selected exam.';
        }

        if ($questionText === '') {
            $errors[] = 'Question text is missing.';
        }

        if (count($options) < 4) {
            $errors[] = 'At least 4 options are required.';
        }

        if ($subtopicName !== '' && $topicName === '') {
            $errors[] = 'Sub topic cannot be created without a parent topic.';
        }

        if ($answerKey === '' || ! array_key_exists($answerKey, $options)) {
            $errors[] = 'Answer key must match one of the filled options.';
        }

        $duplicateKey = null;
        $isDuplicate = false;

        if ($exam && $subject && $questionText !== '') {
            $duplicateKey = $exam->id.'|'.$subject->id.'|'.$this->canonicalQuestionKey($questionText);

            if (in_array($duplicateKey, $seenKeys, true)) {
                $errors[] = 'Duplicate row detected inside this import batch, so it will be skipped.';
                $isDuplicate = true;
            } else {
                $seenKeys[] = $duplicateKey;
            }

            if (
                Question::query()
                    ->where('exam_id', $exam->id)
                    ->where('subject_id', $subject->id)
                    ->whereRaw('LOWER(TRIM(question_text)) = ?', [Str::lower(trim($questionText))])
                    ->exists()
            ) {
                $errors[] = 'A matching question already exists for this exam and subject, so it will be skipped.';
                $isDuplicate = true;
            }
        }

        $actions = [
            'new_topic' => false,
            'new_subtopic' => false,
            'new_tags' => [],
        ];

        if ($subject && $topicName !== '') {
            $existingTopic = Topic::query()
                ->where('subject_id', $subject->id)
                ->whereNull('parent_id')
                ->where('slug', Str::slug($topicName))
                ->first();

            $actions['new_topic'] = ! $existingTopic;

            if ($subtopicName !== '') {
                $parentTopic = $existingTopic ?: Topic::query()
                    ->where('subject_id', $subject->id)
                    ->whereNull('parent_id')
                    ->where('slug', Str::slug($topicName))
                    ->first();

                $existingSubtopic = $parentTopic
                    ? Topic::query()
                        ->where('subject_id', $subject->id)
                        ->where('parent_id', $parentTopic->id)
                        ->where('slug', Str::slug($subtopicName))
                        ->first()
                    : null;

                $actions['new_subtopic'] = ! $existingSubtopic;
            }
        }

        if ($exam && ! empty($tags)) {
            $existingTagSlugs = QuestionTag::query()
                ->where('exam_id', $exam->id)
                ->whereIn('slug', collect($tags)->map(fn ($tag) => Str::slug($tag))->all())
                ->pluck('slug')
                ->all();

            $actions['new_tags'] = collect($tags)
                ->filter(fn ($tag) => ! in_array(Str::slug($tag), $existingTagSlugs, true))
                ->values()
                ->all();
        }

        return [
            'row_number' => $rowNumber,
            'is_valid' => count($errors) === 0 || $isDuplicate,
            'errors' => $errors,
            'is_duplicate' => $isDuplicate,
            'exam_id' => $exam?->id,
            'exam_name' => $exam?->name,
            'subject_id' => $subject?->id,
            'subject_name' => $subject?->name,
            'topic_name' => $topicName !== '' ? $topicName : null,
            'subtopic_name' => $subtopicName !== '' ? $subtopicName : null,
            'tags' => $tags,
            'question_text' => $questionText,
            'options' => $options,
            'answer_key' => $answerKey,
            'difficulty' => strtolower(trim((string) ($row['difficulty'] ?? 'medium'))) ?: 'medium',
            'language' => strtolower(trim((string) ($row['language'] ?? 'english'))) ?: 'english',
            'explanation' => trim((string) ($row['explanation'] ?? '')),
            'source_name' => trim((string) ($row['source_name'] ?? '')),
            'is_pyq' => filter_var($row['is_pyq'] ?? false, FILTER_VALIDATE_BOOL),
            'pyq_year' => ! empty($row['pyq_year']) ? (int) $row['pyq_year'] : null,
            'actions' => $actions,
        ];
    }

    protected function resolveExam(array $row, ?Exam $selectedExam): ?Exam
    {
        $value = trim((string) ($row['exam'] ?? $row['exam_name'] ?? ''));

        if ($value === '') {
            return $selectedExam;
        }

        return Exam::query()
            ->where('name', $value)
            ->orWhere('slug', Str::slug($value))
            ->orWhere('code', $value)
            ->first();
    }

    protected function resolveSubject(array $row, ?Exam $exam, ?Subject $selectedSubject): ?Subject
    {
        if (! $exam) {
            return null;
        }

        $value = trim((string) ($row['subject'] ?? $row['subject_name'] ?? ''));

        if ($value === '') {
            return $selectedSubject && $selectedSubject->exam_id === $exam->id ? $selectedSubject : null;
        }

        return Subject::query()
            ->where('exam_id', $exam->id)
            ->where(function ($query) use ($value) {
                $query->where('name', $value)
                    ->orWhere('slug', Str::slug($value));
            })
            ->first();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    protected function extractOptions(array $row): array
    {
        $keys = ['A', 'B', 'C', 'D', 'E'];
        $options = [];

        if (isset($row['options']) && is_array($row['options'])) {
            $values = array_values($row['options']);
            foreach ($keys as $index => $key) {
                $value = trim((string) ($row['options'][$key] ?? $row['options'][strtolower($key)] ?? $values[$index] ?? ''));
                if ($value !== '') {
                    $options[$key] = $value;
                }
            }

            return $options;
        }

        foreach ($keys as $key) {
            $value = trim((string) ($row['option_'.strtolower($key)] ?? $row['option_'.$key] ?? ''));
            if ($value !== '') {
                $options[$key] = $value;
            }
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<int, string>
     */
    protected function extractTags(array $row): array
    {
        $value = $row['tags'] ?? $row['tag'] ?? [];

        if (is_array($value)) {
            return collect($value)
                ->map(fn ($tag) => trim((string) $tag))
                ->filter()
                ->values()
                ->take(10)
                ->all();
        }

        return collect(preg_split('/[,|]/', (string) $value))
            ->map(fn ($tag) => trim((string) $tag))
            ->filter()
            ->values()
            ->take(10)
            ->all();
    }

    protected function ensureTopicTree(Subject $subject, ?string $topicName, ?string $subtopicName): ?Topic
    {
        if (! $topicName) {
            return null;
        }

        $topic = Topic::query()->firstOrCreate([
            'subject_id' => $subject->id,
            'parent_id' => null,
            'slug' => Str::slug($topicName),
        ], [
            'name' => $topicName,
            'sort_order' => (($subject->topics()->max('sort_order') ?? 0) + 1),
        ]);

        if (! $subtopicName) {
            return $topic;
        }

        return Topic::query()->firstOrCreate([
            'subject_id' => $subject->id,
            'parent_id' => $topic->id,
            'slug' => Str::slug($subtopicName),
        ], [
            'name' => $subtopicName,
            'sort_order' => (($subject->topics()->max('sort_order') ?? 0) + 1),
        ]);
    }

    /**
     * @param  array<int, string>  $tags
     * @return array<int, int>
     */
    protected function ensureTags(Exam $exam, array $tags): array
    {
        return collect($tags)
            ->map(function (string $tag) use ($exam) {
                return QuestionTag::query()->firstOrCreate([
                    'exam_id' => $exam->id,
                    'slug' => Str::slug($tag),
                ], [
                    'name' => $tag,
                ])->id;
            })
            ->values()
            ->all();
    }

    protected function normalizeHeader(string $value): string
    {
        return Str::of($value)
            ->trim()
            ->lower()
            ->replace('-', '_')
            ->replace(' ', '_')
            ->replace('.', '')
            ->toString();
    }

    protected function columnToIndex(string $column): int
    {
        $column = strtoupper($column);
        $index = 0;

        for ($i = 0; $i < strlen($column); $i++) {
            $index = ($index * 26) + (ord($column[$i]) - 64);
        }

        return $index - 1;
    }

    protected function canonicalQuestionKey(string $questionText): string
    {
        return Str::lower(preg_replace('/\s+/', ' ', trim($questionText)) ?? trim($questionText));
    }

    protected function cacheKey(QuestionImportBatch $batch): string
    {
        return 'question-import-preview-'.$batch->id;
    }

    protected function readUploadedFile(UploadedFile $file): string
    {
        $content = file_get_contents($file->getRealPath());

        if ($content === false) {
            throw new RuntimeException('Unable to read the uploaded file.');
        }

        return $content;
    }
}
