<?php

namespace App\Services;

use App\Models\AiQuestionJob;
use App\Models\AiQuestionJobCategory;
use App\Models\AiQuestionJobSubject;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class AiQuestionGenerationService
{
    public function __construct(
        protected PlatformSettingsService $platformSettings,
    ) {
    }

    /**
     * @return array{
     *     provider:string,
     *     model:string,
     *     prompt:string,
     *     request_payload:array<string, mixed>,
     *     response_payload:array<string, mixed>,
     *     questions:array<int, array<string, mixed>>,
     *     input_tokens:int,
     *     output_tokens:int,
     *     estimated_cost_usd:float
     * }
     */
    public function generateBatch(
        AiQuestionJob $job,
        AiQuestionJobSubject $jobSubject,
        AiQuestionJobCategory $jobCategory,
        int $questionCount
    ): array {
        $settings = $this->platformSettings->section('ai_questions');
        $provider = (string) ($settings['active_provider'] ?? 'gemini');
        $prompt = $this->buildPrompt($job, $jobSubject, $jobCategory, $questionCount);

        return match ($provider) {
            'openai' => $this->generateWithOpenAi($settings, $prompt),
            default => $this->generateWithGemini($settings, $prompt),
        };
    }

    public function buildPrompt(
        AiQuestionJob $job,
        AiQuestionJobSubject $jobSubject,
        AiQuestionJobCategory $jobCategory,
        int $questionCount
    ): string {
        $exam = $job->exam?->name ?? 'Unknown Exam';
        $subject = $jobSubject->subject?->name ?? 'Unknown Subject';
        $masterTopic = $jobCategory->masterTopic?->name ?? 'Unknown Master Topic';
        $category = $jobCategory->categoryTopic?->name ?? 'Unknown Category';
        $categorySlug = $jobCategory->categoryTopic?->slug ?? '';
        $difficultyMix = $this->difficultyMixForCount($questionCount);
        $difficultyLine = collect($difficultyMix)
            ->map(fn (int $count, string $difficulty) => $difficulty.': '.$count)
            ->implode(', ');
        $categoryRule = trim((string) ($jobCategory->category_rule_text ?: 'Follow the category topic exactly and stay exam-relevant.'));
        $subjectRule = trim((string) $jobSubject->rule_text);

        return trim(<<<PROMPT
You are generating exam-ready MCQ questions for the Vertex Exam admin panel.

Return only valid JSON. Do not add markdown, commentary, or code fences.

Required JSON shape:
{
  "questions": [
    {
      "question_uid": "",
      "question_text_en": "",
      "question_text_hi": "",
      "option_a_en": "",
      "option_b_en": "",
      "option_c_en": "",
      "option_d_en": "",
      "option_a_hi": "",
      "option_b_hi": "",
      "option_c_hi": "",
      "option_d_hi": "",
      "correct_option": "A",
      "explanation_en": "",
      "explanation_hi": "",
      "difficulty": "easy",
      "source_name": "AI Generated",
      "tag": ""
    }
  ]
}

Generation rules:
- Generate exactly {$questionCount} questions.
- Exam: {$exam}
- Subject: {$subject}
- Master topic: {$masterTopic}
- Category topic: {$category}
- Category slug: {$categorySlug}
- Language mode: {$job->language_mode}
- Explanation mode: {$job->explanation_mode}
- Options count: {$job->options_count}. Only provide A, B, C, D options.
- question_uid must stay blank because these are normal questions, not PYQ.
- difficulty must be one of: easy, medium, hard.
- Use this difficulty mix in this batch: {$difficultyLine}
- Keep source_name as "AI Generated" unless the rules explicitly require something else.
- tag should be a short lowercase label relevant to the category.
- Questions must be unique, factually sound, and exam-relevant.
- Never include option_e.
- Do not repeat the same idea with small wording changes.

Subject rule book:
{$subjectRule}

Category rule book:
{$categoryRule}
PROMPT);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{
     *     provider:string,
     *     model:string,
     *     prompt:string,
     *     request_payload:array<string, mixed>,
     *     response_payload:array<string, mixed>,
     *     questions:array<int, array<string, mixed>>,
     *     input_tokens:int,
     *     output_tokens:int,
     *     estimated_cost_usd:float
     * }
     */
    protected function generateWithGemini(array $settings, string $prompt): array
    {
        $apiKey = trim((string) ($settings['gemini_api_key'] ?? ''));
        if ($apiKey === '') {
            throw new RuntimeException('AI Questions Gemini API key is missing in admin settings.');
        }

        $model = trim((string) ($settings['gemini_model'] ?? 'gemini-2.5-flash-lite'));
        $timeout = (int) ($settings['gemini_timeout'] ?? 40);
        $temperature = (float) ($settings['gemini_temperature'] ?? 0.3);
        $maxOutputTokens = (int) ($settings['gemini_max_output_tokens'] ?? 8192);
        $endpoint = $this->geminiEndpoint((string) ($settings['gemini_endpoint'] ?? ''), $model);
        $requestPayload = [
            'contents' => [[
                'parts' => [[
                    'text' => $prompt,
                ]],
            ]],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxOutputTokens,
                'responseMimeType' => 'application/json',
            ],
        ];

        $response = $this->postWithRetry(
            endpoint: $endpoint,
            payload: $requestPayload,
            apiKey: $apiKey,
            timeout: $timeout,
            providerLabel: 'Gemini'
        );

        $responsePayload = $response->json();
        $rawText = collect((array) data_get($responsePayload, 'candidates.0.content.parts', []))
            ->map(fn ($part) => is_array($part) ? (string) ($part['text'] ?? '') : '')
            ->filter()
            ->implode("\n");

        return [
            'provider' => 'gemini',
            'model' => $model,
            'prompt' => $prompt,
            'request_payload' => $requestPayload,
            'response_payload' => is_array($responsePayload) ? $responsePayload : [],
            'questions' => $this->decodeQuestionPayload($rawText),
            'input_tokens' => (int) data_get($responsePayload, 'usageMetadata.promptTokenCount', 0),
            'output_tokens' => (int) data_get($responsePayload, 'usageMetadata.candidatesTokenCount', 0),
            'estimated_cost_usd' => 0.0,
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{
     *     provider:string,
     *     model:string,
     *     prompt:string,
     *     request_payload:array<string, mixed>,
     *     response_payload:array<string, mixed>,
     *     questions:array<int, array<string, mixed>>,
     *     input_tokens:int,
     *     output_tokens:int,
     *     estimated_cost_usd:float
     * }
     */
    protected function generateWithOpenAi(array $settings, string $prompt): array
    {
        $apiKey = trim((string) ($settings['openai_api_key'] ?? ''));
        if ($apiKey === '') {
            throw new RuntimeException('AI Questions OpenAI API key is missing in admin settings.');
        }

        $model = trim((string) ($settings['openai_model'] ?? 'gpt-4.1-mini'));
        $timeout = (int) ($settings['openai_timeout'] ?? 40);
        $temperature = (float) ($settings['openai_temperature'] ?? 0.3);
        $maxOutputTokens = (int) ($settings['openai_max_output_tokens'] ?? 8192);
        $endpoint = trim((string) ($settings['openai_endpoint'] ?? 'https://api.openai.com/v1/chat/completions'));
        $requestPayload = [
            'model' => $model,
            'temperature' => $temperature,
            'max_tokens' => $maxOutputTokens,
            'response_format' => [
                'type' => 'json_object',
            ],
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'You generate exam questions as strict JSON only.',
                ],
                [
                    'role' => 'user',
                    'content' => $prompt,
                ],
            ],
        ];

        $response = $this->postWithRetry(
            endpoint: $endpoint,
            payload: $requestPayload,
            apiKey: $apiKey,
            timeout: $timeout,
            providerLabel: 'OpenAI',
            bearerToken: true
        );

        $responsePayload = $response->json();
        $rawContent = data_get($responsePayload, 'choices.0.message.content', '');
        $rawText = is_array($rawContent)
            ? collect($rawContent)->map(function ($item) {
                if (! is_array($item)) {
                    return '';
                }

                return (string) ($item['text'] ?? data_get($item, 'content.0.text', ''));
            })->filter()->implode("\n")
            : (string) $rawContent;

        return [
            'provider' => 'openai',
            'model' => $model,
            'prompt' => $prompt,
            'request_payload' => $requestPayload,
            'response_payload' => is_array($responsePayload) ? $responsePayload : [],
            'questions' => $this->decodeQuestionPayload($rawText),
            'input_tokens' => (int) data_get($responsePayload, 'usage.prompt_tokens', 0),
            'output_tokens' => (int) data_get($responsePayload, 'usage.completion_tokens', 0),
            'estimated_cost_usd' => 0.0,
        ];
    }

    protected function postWithRetry(
        string $endpoint,
        array $payload,
        string $apiKey,
        int $timeout,
        string $providerLabel,
        bool $bearerToken = false
    ) {
        $retryableStatuses = [408, 425, 429, 500, 502, 503, 504];
        $attempts = 3;
        $lastResponse = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $request = Http::timeout(max($timeout, 5))
                ->acceptJson()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                ]);

            $request = $bearerToken
                ? $request->withToken($apiKey)
                : $request->withHeaders(['x-goog-api-key' => $apiKey]);

            $lastResponse = $request->post($endpoint, $payload);

            if ($lastResponse->successful()) {
                return $lastResponse;
            }

            $status = (int) $lastResponse->status();
            if ($attempt >= $attempts || ! in_array($status, $retryableStatuses, true)) {
                $body = trim((string) $lastResponse->body());
                $preview = $body !== '' ? ' Response: '.Str::limit($body, 280) : '';

                throw new RuntimeException($providerLabel.' request failed with status '.$status.'.'.$preview);
            }

            usleep((int) (250000 * $attempt));
        }

        $status = $lastResponse ? (int) $lastResponse->status() : 0;
        throw new RuntimeException($providerLabel.' request failed with status '.$status.'.');
    }

    protected function geminiEndpoint(string $baseEndpoint, string $model): string
    {
        $baseEndpoint = rtrim($baseEndpoint, '/');

        if (Str::contains($baseEndpoint, ':generateContent')) {
            return $baseEndpoint;
        }

        return $baseEndpoint.'/'.$model.':generateContent';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function decodeQuestionPayload(string $rawText): array
    {
        $candidateStrings = array_values(array_unique(array_filter([
            $this->extractFencedJson($rawText),
            $this->balancedJsonObject($rawText),
            trim($rawText),
        ], fn ($value) => is_string($value) && trim($value) !== '')));

        foreach ($candidateStrings as $candidate) {
            $decoded = json_decode($candidate, true);

            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                continue;
            }

            if (isset($decoded['questions']) && is_array($decoded['questions'])) {
                return $this->normalizeQuestionRows($decoded['questions']);
            }

            if (array_is_list($decoded)) {
                return $this->normalizeQuestionRows($decoded);
            }
        }

        throw new RuntimeException('AI Questions provider response could not be parsed as the required JSON question array.');
    }

    protected function extractFencedJson(string $rawText): ?string
    {
        $matches = [];
        if (preg_match('/```json\s*([\s\S]*?)\s*```/i', $rawText, $matches) !== 1) {
            return null;
        }

        $candidate = trim((string) ($matches[1] ?? ''));

        return $candidate !== '' ? $candidate : null;
    }

    protected function balancedJsonObject(string $text): ?string
    {
        $start = strpos($text, '{');
        if ($start === false) {
            return null;
        }

        $depth = 0;
        $inString = false;
        $escape = false;
        $length = strlen($text);

        for ($index = $start; $index < $length; $index++) {
            $char = $text[$index];

            if ($inString) {
                if ($escape) {
                    $escape = false;
                } elseif ($char === '\\') {
                    $escape = true;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"') {
                $inString = true;

                continue;
            }

            if ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;

                if ($depth === 0) {
                    return substr($text, $start, ($index - $start) + 1);
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $questions
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeQuestionRows(array $questions): array
    {
        return collect($questions)
            ->filter(fn ($question) => is_array($question))
            ->map(function (array $question) {
                return [
                    'question_uid' => trim((string) ($question['question_uid'] ?? '')),
                    'question_text_en' => trim((string) ($question['question_text_en'] ?? '')),
                    'question_text_hi' => trim((string) ($question['question_text_hi'] ?? '')),
                    'option_a_en' => trim((string) ($question['option_a_en'] ?? '')),
                    'option_b_en' => trim((string) ($question['option_b_en'] ?? '')),
                    'option_c_en' => trim((string) ($question['option_c_en'] ?? '')),
                    'option_d_en' => trim((string) ($question['option_d_en'] ?? '')),
                    'option_a_hi' => trim((string) ($question['option_a_hi'] ?? '')),
                    'option_b_hi' => trim((string) ($question['option_b_hi'] ?? '')),
                    'option_c_hi' => trim((string) ($question['option_c_hi'] ?? '')),
                    'option_d_hi' => trim((string) ($question['option_d_hi'] ?? '')),
                    'correct_option' => Str::upper(trim((string) ($question['correct_option'] ?? ''))),
                    'explanation_en' => trim((string) ($question['explanation_en'] ?? '')),
                    'explanation_hi' => trim((string) ($question['explanation_hi'] ?? '')),
                    'difficulty' => Str::lower(trim((string) ($question['difficulty'] ?? 'easy'))),
                    'source_name' => trim((string) ($question['source_name'] ?? 'AI Generated')) ?: 'AI Generated',
                    'tag' => trim((string) ($question['tag'] ?? '')),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, int>
     */
    protected function difficultyMixForCount(int $questionCount): array
    {
        $count = max($questionCount, 1);
        $base = intdiv($count, 3);
        $remainder = $count % 3;

        return [
            'easy' => $base + ($remainder > 0 ? 1 : 0),
            'medium' => $base + ($remainder > 1 ? 1 : 0),
            'hard' => $base,
        ];
    }
}
