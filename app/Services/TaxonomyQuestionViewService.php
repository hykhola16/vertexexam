<?php

namespace App\Services;

use App\Models\TaxonomyQuestion;
use App\Support\Mocks\MockExamRules;

class TaxonomyQuestionViewService
{
    public function buildQuestionPayload(TaxonomyQuestion $question, string $preferredLanguage = 'english', bool $includeReviewFields = false): array
    {
        $payload = $question->payload ?? [];
        $masterTopic = $question->categoryTopic?->masterTopic;
        $subject = $masterTopic?->subject;
        $exam = $subject?->exam;
        $diagram = $this->resolveDiagram($payload);

        return [
            'id' => $question->id,
            'subject_id' => $subject?->id,
            'topic_id' => $masterTopic?->id,
            'language' => $question->language,
            'difficulty' => $question->difficulty,
            'question_text' => $this->resolveQuestionText($payload, $preferredLanguage, $question->question_text),
            'question_text_en' => $this->resolveQuestionVariant($payload, 'question_text_en', $question->question_text),
            'question_text_hi' => $this->resolveQuestionVariant($payload, 'question_text_hi', ''),
            'metadata' => [
                'question_uid' => $question->question_uid,
                'category_topic_id' => $question->categoryTopic?->id,
                'category_topic_name' => $question->categoryTopic?->name,
                'master_topic_id' => $masterTopic?->id,
                'master_topic_name' => $masterTopic?->name,
                'source_name' => $question->source_name,
                'is_pyq' => (bool) $question->is_pyq,
                'pyq_year' => $question->pyq_year,
            ],
            'subject' => [
                'id' => $subject?->id,
                'name' => $subject?->name,
            ],
            'exam' => [
                'id' => $exam?->id,
                'name' => $exam?->name,
                'supports_optional_fifth_option' => (bool) $exam?->supports_optional_fifth_option,
            ],
            'topic' => [
                'id' => $masterTopic?->id,
                'name' => $masterTopic?->name,
            ],
            'diagram_url' => $diagram['url'] ?? null,
            'diagram' => $diagram,
            'options' => $this->buildOptions($question, $preferredLanguage, $includeReviewFields),
            'explanation' => $includeReviewFields
                ? $this->resolveExplanation($payload, $preferredLanguage)
                : null,
            'explanation_en' => $includeReviewFields ? $this->resolveQuestionVariant($payload, 'explanation_en', '') : null,
            'explanation_hi' => $includeReviewFields ? $this->resolveQuestionVariant($payload, 'explanation_hi', '') : null,
        ];
    }

    public function optionId(TaxonomyQuestion $question, string $optionKey): string
    {
        return 'tq-'.$question->id.'-'.$optionKey;
    }

    public function optionKeyFromId(string|int|null $selectedOptionId): ?string
    {
        if ($selectedOptionId === null || $selectedOptionId === '') {
            return null;
        }

        $selected = (string) $selectedOptionId;
        if (preg_match('/-([A-Z])$/', $selected, $matches)) {
            return strtoupper($matches[1]);
        }

        if (preg_match('/^[A-Z]$/', $selected)) {
            return strtoupper($selected);
        }

        return null;
    }

    public function correctOptionKey(TaxonomyQuestion $question): ?string
    {
        $correct = strtoupper((string) data_get($question->payload, 'correct_option'));

        return in_array($correct, ['A', 'B', 'C', 'D'], true) ? $correct : null;
    }

    protected function buildOptions(TaxonomyQuestion $question, string $preferredLanguage, bool $includeReviewFields): array
    {
        $payload = $question->payload ?? [];
        $correctKey = $this->correctOptionKey($question);
        $options = [];
        $supportsOptionalFifthOption = (bool) $question->categoryTopic?->masterTopic?->subject?->exam?->supports_optional_fifth_option;

        $optionKeys = ['A', 'B', 'C', 'D'];
        if ($supportsOptionalFifthOption) {
            $optionKeys[] = MockExamRules::NOT_ATTEMPTED_OPTION_KEY;
        }

        foreach ($optionKeys as $optionKey) {
            $text = $this->resolveOptionText($payload, $preferredLanguage, $optionKey);
            if ($text === null) {
                continue;
            }

            $options[] = [
                'id' => $this->optionId($question, $optionKey),
                'question_id' => $question->id,
                'option_key' => $optionKey,
                'option_text' => $text,
                'option_text_en' => $this->resolveOptionVariant($payload, $optionKey, 'en'),
                'option_text_hi' => $this->resolveOptionVariant($payload, $optionKey, 'hi'),
                'is_correct' => $includeReviewFields ? $correctKey === $optionKey : null,
            ];
        }

        return $options;
    }

    protected function resolveQuestionText(array $payload, string $preferredLanguage, string $fallback): string
    {
        $english = trim((string) ($payload['question_text_en'] ?? ''));
        $hindi = trim((string) ($payload['question_text_hi'] ?? ''));

        if ($preferredLanguage === 'hindi') {
            return $hindi !== '' ? $hindi : ($english !== '' ? $english : $fallback);
        }

        return $english !== '' ? $english : ($hindi !== '' ? $hindi : $fallback);
    }

    protected function resolveQuestionVariant(array $payload, string $key, string $fallback = ''): string
    {
        $value = trim((string) ($payload[$key] ?? ''));

        return $value !== '' ? $value : trim((string) $fallback);
    }

    protected function resolveExplanation(array $payload, string $preferredLanguage): ?string
    {
        $english = trim((string) ($payload['explanation_en'] ?? ''));
        $hindi = trim((string) ($payload['explanation_hi'] ?? ''));

        if ($preferredLanguage === 'hindi') {
            return $hindi !== '' ? $hindi : ($english !== '' ? $english : null);
        }

        return $english !== '' ? $english : ($hindi !== '' ? $hindi : null);
    }

    protected function resolveOptionText(array $payload, string $preferredLanguage, string $optionKey): ?string
    {
        if ($optionKey === MockExamRules::NOT_ATTEMPTED_OPTION_KEY) {
            return $this->resolveExplicitSkipText($payload, $preferredLanguage);
        }

        $suffix = strtolower($optionKey);
        $english = trim((string) ($payload["option_{$suffix}_en"] ?? ''));
        $hindi = trim((string) ($payload["option_{$suffix}_hi"] ?? ''));

        if ($preferredLanguage === 'hindi') {
            $value = $hindi !== '' ? $hindi : $english;
        } else {
            $value = $english !== '' ? $english : $hindi;
        }

        return $value !== '' ? $value : null;
    }

    protected function resolveOptionVariant(array $payload, string $optionKey, string $languageSuffix): string
    {
        if ($optionKey === MockExamRules::NOT_ATTEMPTED_OPTION_KEY) {
            return $this->resolveExplicitSkipVariant($payload, $languageSuffix);
        }

        $suffix = strtolower($optionKey);

        return trim((string) ($payload["option_{$suffix}_{$languageSuffix}"] ?? ''));
    }

    protected function resolveExplicitSkipText(array $payload, string $preferredLanguage): string
    {
        $english = $this->normalizeExplicitSkipVariant($payload['option_e_en'] ?? null, 'en');
        $hindi = $this->normalizeExplicitSkipVariant($payload['option_e_hi'] ?? null, 'hi');

        if ($preferredLanguage === 'hindi') {
            return $hindi !== '' ? $hindi : ($english !== '' ? $english : MockExamRules::NOT_WILLING_TO_ANSWER_TEXT_HI);
        }

        return $english !== '' ? $english : ($hindi !== '' ? $hindi : MockExamRules::NOT_WILLING_TO_ANSWER_TEXT_EN);
    }

    protected function resolveExplicitSkipVariant(array $payload, string $languageSuffix): string
    {
        $value = $this->normalizeExplicitSkipVariant(
            $payload['option_e_'.($languageSuffix === 'hi' ? 'hi' : 'en')] ?? null,
            $languageSuffix
        );

        if ($value !== '') {
            return $value;
        }

        return $languageSuffix === 'hi'
            ? MockExamRules::NOT_WILLING_TO_ANSWER_TEXT_HI
            : MockExamRules::NOT_WILLING_TO_ANSWER_TEXT_EN;
    }

    protected function normalizeExplicitSkipVariant(mixed $value, string $languageSuffix): string
    {
        $normalized = trim((string) $value);

        if ($normalized === '') {
            return '';
        }

        if ($languageSuffix === 'hi') {
            return in_array($normalized, [
                MockExamRules::NOT_ATTEMPTED_TEXT_HI,
                'प्रयास नहीं किया',
                'उत्तर नहीं देना चाहते',
            ], true) ? '' : $normalized;
        }

        return in_array(mb_strtolower($normalized), [
            mb_strtolower(MockExamRules::NOT_ATTEMPTED_TEXT_EN),
            'not attempted',
            'not willing to answer',
        ], true) ? '' : $normalized;
    }

    protected function resolveDiagram(array $payload): ?array
    {
        $path = trim((string) ($payload['diagram_path'] ?? ''));
        if ($path === '') {
            return null;
        }

        return [
            'url' => app(TaxonomyQuestionDiagramService::class)->publicUrl($path),
            'width' => (int) ($payload['diagram_width'] ?? 0),
            'height' => (int) ($payload['diagram_height'] ?? 0),
            'size_bytes' => (int) ($payload['diagram_size_bytes'] ?? 0),
            'mime_type' => (string) ($payload['diagram_mime_type'] ?? 'image/webp'),
        ];
    }
}
