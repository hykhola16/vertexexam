<?php

namespace App\Services\Vini;

use App\Services\PlatformSettingsService;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ViniGeminiService
{
    public function __construct(
        protected PlatformSettingsService $platformSettings,
        protected ViniSafetyService $safetyService,
    ) {
    }

    public function ask(string $prompt, array $options = []): array
    {
        $apiKey = (string) config('vini.gemini.api_key');
        if ($apiKey === '') {
            throw new RuntimeException('Gemini API key is not configured.');
        }

        $grounding = (bool) ($options['grounding'] ?? false);
        $model = (string) ($options['model']
            ?? $this->platformSettings->get('vini.gemini_model', config('vini.gemini.model', 'gemini-2.5-flash')));
        $timeout = (int) ($options['timeout'] ?? config('vini.gemini.timeout', 15));
        $temperature = (float) ($options['temperature'] ?? config('vini.gemini.temperature', 0.3));
        $endpoint = rtrim((string) config('vini.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta/models'), '/')
            .'/'.$model.':generateContent';
        $retries = (int) config('vini.gemini.max_retries', 2);

        $attempt = $this->sendStructuredRequest($endpoint, $apiKey, $timeout, $prompt, $temperature, $grounding, $retries);

        if ($this->shouldAttemptRepairForDelivery($attempt['message'], $attempt['raw_text'], $attempt['parse_failed'])) {
            $attempt = $this->sendPlainTextRepairRequest(
                $endpoint,
                $apiKey,
                $timeout,
                $this->buildRepairPrompt($prompt, $grounding),
                min($temperature, 0.2),
                $grounding,
                $retries
            );
        }

        if ($this->shouldForceSafeClarificationForDelivery($attempt['message'], $attempt['raw_text'], $attempt['parse_failed'])) {
            $attempt['parsed']['type'] = 'final';
            $attempt['parsed']['confidence'] = 'low';
            $attempt['parsed']['needs_review'] = true;
            $attempt['message'] = 'Abhi Vini answer ko complete format me laane me issue aa gaya. Kripya wahi sawaal dobara bhejiye.';
        }

        return [
            'type' => $attempt['parsed']['type'] ?? 'final',
            'message' => $attempt['message'],
            'confidence' => $attempt['parsed']['confidence'] ?? 'low',
            'needs_review' => (bool) ($attempt['parsed']['needs_review'] ?? $attempt['parse_failed']),
            'sources' => $attempt['sources'],
            'raw' => $attempt['json'],
            'debug' => $attempt['debug'] ?? [],
        ];
    }

    protected function sendStructuredRequest(
        string $endpoint,
        string $apiKey,
        int $timeout,
        string $prompt,
        float $temperature,
        bool $grounding,
        int $retries
    ): array {
        $payload = [
            'contents' => [[
                'parts' => [[
                    'text' => $this->safetyService->redactPII($prompt),
                ]],
            ]],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => (int) config('vini.gemini.max_output_tokens', 900),
                'responseMimeType' => 'application/json',
            ],
        ];

        if ($grounding) {
            $payload['tools'] = $this->groundingTools();
        }

        [$response, $debug] = $grounding
            ? $this->requestWithGroundingFallbacks($endpoint, $apiKey, $timeout, $payload, $retries)
            : [$this->request($endpoint, $apiKey, $timeout, $payload, $retries), []];
        $json = $response->json();
        $rawText = $this->extractText($json);
        [$parsed, $parseFailed] = $this->extractStructuredResponse($rawText);
        $sources = $this->extractSources($json, $parsed['sources'] ?? []);
        $message = $this->normalizeUserMessage((string) ($parsed['message'] ?? trim($rawText)));

        return [
            'json' => $json,
            'raw_text' => $rawText,
            'parsed' => $parsed,
            'parse_failed' => $parseFailed,
            'message' => $message,
            'sources' => $sources,
            'debug' => $debug,
        ];
    }

    protected function sendPlainTextRepairRequest(
        string $endpoint,
        string $apiKey,
        int $timeout,
        string $prompt,
        float $temperature,
        bool $grounding,
        int $retries
    ): array {
        $payload = [
            'contents' => [[
                'parts' => [[
                    'text' => $this->safetyService->redactPII($prompt),
                ]],
            ]],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => min((int) config('vini.gemini.max_output_tokens', 900), 320),
            ],
        ];

        if ($grounding) {
            $payload['tools'] = $this->groundingTools();
        }

        $response = $this->request($endpoint, $apiKey, $timeout, $payload, $retries);
        $json = $response->json();
        $rawText = $this->extractText($json);
        $message = $this->normalizeUserMessage($this->stripCodeFences($rawText));
        $sources = $this->extractSources($json, []);

        return [
            'json' => $json,
            'raw_text' => $rawText,
            'parsed' => [
                'type' => 'final',
                'message' => $message,
                'confidence' => 'low',
                'needs_review' => true,
                'sources' => $sources,
            ],
            'parse_failed' => $this->looksLikeStructuredOutput($rawText),
            'message' => $message,
            'sources' => $sources,
            'debug' => [],
        ];
    }

    protected function requestWithGroundingFallbacks(
        string $endpoint,
        string $apiKey,
        int $timeout,
        array $payload,
        int $retries
    ): array {
        $attempts = $this->groundingPayloadVariants($payload);
        $errors = [];

        foreach ($attempts as $index => $variant) {
            try {
                $response = $this->request($endpoint, $apiKey, $timeout, $variant, $retries);

                return [$response, [
                    'grounding_variant' => $index + 1,
                    'grounding_error_code' => $errors[0]['code'] ?? null,
                    'grounding_error_message' => $errors[0]['message'] ?? null,
                ]];
            } catch (\Throwable $thrown) {
                $errors[] = $this->groundingDebugFromThrowable($thrown);
            }
        }

        $last = end($errors) ?: ['code' => 'grounding_request_failed', 'message' => 'Grounding request failed.'];

        throw new RuntimeException((string) ($last['message'] ?? 'Grounding request failed.'), 0);
    }

    protected function buildRepairPrompt(string $prompt, bool $grounding): string
    {
        $studentQuestion = $this->extractStudentQuestion($prompt);
        $groundingLine = $grounding
            ? 'If the question needs a current fact and you are unsure, say that clearly in one line.'
            : 'Answer from standard exam knowledge in a safe, simple way.';

        return trim(<<<PROMPT
You are Vini Ma'am, an exam-prep teacher.

Student question:
{$studentQuestion}

Rules:
- Respond in simple Hinglish.
- Plain text only.
- No JSON.
- No markdown headings.
- No bullet lists.
- Use 2 to 4 complete sentences.
- Keep the answer under 90 words.
- {$groundingLine}
PROMPT);
    }

    protected function extractStudentQuestion(string $prompt): string
    {
        $taggedMatch = [];
        if (preg_match('/<student_question>\s*(?:<!\[CDATA\[)?\s*([\s\S]*?)\s*(?:\]\]>)?\s*<\/student_question>/i', $prompt, $taggedMatch) === 1) {
            $question = trim((string) ($taggedMatch[1] ?? ''));
            if ($question !== '') {
                return $question;
            }
        }

        $studentAskedMatch = [];
        if (preg_match('/Student asked:\s*([\s\S]*?)\s*Rules:/i', $prompt, $studentAskedMatch) === 1) {
            $question = trim((string) ($studentAskedMatch[1] ?? ''));
            if ($question !== '') {
                return $question;
            }
        }

        return trim($prompt);
    }

    protected function request(string $endpoint, string $apiKey, int $timeout, array $payload, int $retries)
    {
        $attempt = 0;
        $exception = null;

        while ($attempt <= $retries) {
            try {
                $response = Http::timeout($timeout)
                    ->acceptJson()
                    ->withHeaders([
                        'x-goog-api-key' => $apiKey,
                        'Content-Type' => 'application/json',
                    ])
                    ->post($endpoint, $payload);

                if ($response->successful()) {
                    return $response;
                }

                $exception = new RuntimeException('Gemini request failed with status '.$response->status().'.');
            } catch (\Throwable $thrown) {
                $exception = $thrown;
            }

            if ($attempt === $retries) {
                break;
            }

            usleep((int) (pow(2, $attempt) * 250000));
            $attempt++;
        }

        throw new RuntimeException($exception?->getMessage() ?: 'Gemini request failed.');
    }

    protected function extractText(array $payload): string
    {
        $parts = data_get($payload, 'candidates.0.content.parts', []);

        return collect($parts)
            ->map(fn ($part) => is_array($part) ? (string) ($part['text'] ?? '') : '')
            ->filter()
            ->implode("\n");
    }

    protected function extractStructuredResponse(string $rawText): array
    {
        $candidates = array_values(array_unique(array_filter([
            $this->extractFencedJson($rawText),
            $this->extractAnyFencedBlock($rawText),
            $this->balancedJsonObject($rawText),
            trim($rawText),
        ], fn ($value) => is_string($value) && trim($value) !== '')));

        foreach ($candidates as $candidate) {
            $decoded = $this->decodeStructuredPayload($candidate);
            if (is_array($decoded)) {
                return [$this->normalizeParsedPayload($decoded), false];
            }
        }

        $partialMessage = $this->extractMessageFromJsonLikeText($rawText);
        if ($partialMessage !== null) {
            return [[
                'type' => 'final',
                'message' => $partialMessage,
                'confidence' => 'low',
                'needs_review' => true,
                'sources' => [],
            ], true];
        }

        if ($this->looksLikeStructuredOutput($rawText)) {
            return [[
                'type' => 'final',
                'message' => 'Abhi Vini answer ko complete format me laane me issue aa gaya. Kripya wahi sawaal dobara bhejiye.',
                'confidence' => 'low',
                'needs_review' => true,
                'sources' => [],
            ], true];
        }

        return [[
            'type' => 'final',
            'message' => $this->stripCodeFences($rawText),
            'confidence' => 'low',
            'needs_review' => true,
            'sources' => [],
        ], true];
    }

    protected function extractFencedJson(string $rawText): ?string
    {
        $fenced = [];
        if (! preg_match('/```json\s*([\s\S]*?)\s*```/i', $rawText, $fenced)) {
            return null;
        }

        $candidate = trim((string) ($fenced[1] ?? ''));

        return $candidate !== '' ? $candidate : null;
    }

    protected function extractAnyFencedBlock(string $rawText): ?string
    {
        $fenced = [];
        if (! preg_match('/```(?:[a-z0-9_-]+)?\s*([\s\S]*?)\s*```/i', $rawText, $fenced)) {
            return null;
        }

        $candidate = trim((string) ($fenced[1] ?? ''));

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

        for ($i = $start; $i < $length; $i++) {
            $char = $text[$i];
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
                    return substr($text, $start, ($i - $start) + 1);
                }
            }
        }

        return null;
    }

    protected function decodeStructuredPayload(string $candidate): ?array
    {
        $decoded = json_decode(trim($candidate), true);

        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }

        if (! is_array($decoded)) {
            return null;
        }

        if (array_is_list($decoded)) {
            $decoded = collect($decoded)->first(fn ($item) => is_array($item));
            if (! is_array($decoded)) {
                return null;
            }
        }

        foreach (['response', 'data', 'result'] as $key) {
            if (isset($decoded[$key]) && is_array($decoded[$key])) {
                $decoded = $decoded[$key];
                break;
            }
        }

        return is_array($decoded) ? $decoded : null;
    }

    protected function extractSources(array $payload, array $parsedSources = []): array
    {
        $groundingChunks = data_get($payload, 'candidates.0.groundingMetadata.groundingChunks', []);
        $sources = collect($groundingChunks)->map(function ($chunk) {
            $web = $chunk['web'] ?? [];
            $url = (string) ($web['uri'] ?? '');
            $publishedAt = $web['publishedAt']
                ?? $web['date']
                ?? data_get($chunk, 'retrievedContext.publishedAt')
                ?? null;

            return [
                'title' => $web['title'] ?? null,
                'url' => $url !== '' ? $url : null,
                'domain' => $url !== '' ? parse_url($url, PHP_URL_HOST) : null,
                'published_at' => is_string($publishedAt) && trim($publishedAt) !== '' ? $publishedAt : null,
            ];
        })->filter(fn (array $source) => $source['title'] || $source['url'])->values();

        if ($sources->isNotEmpty()) {
            return $sources->all();
        }

        return collect($parsedSources)->map(function (array $source) {
            $url = (string) ($source['url'] ?? '');

            return [
                'title' => $source['title'] ?? null,
                'url' => $url !== '' ? $url : null,
                'domain' => $source['domain'] ?? ($url !== '' ? parse_url($url, PHP_URL_HOST) : null),
                'published_at' => $source['published_at'] ?? null,
            ];
        })->values()->all();
    }

    protected function groundingTools(): array
    {
        $configured = config('vini.gemini.grounding_tools', ['google_search']);
        $tools = collect(is_array($configured) ? $configured : [$configured])
            ->map(fn ($tool) => $this->groundingToolPayload($tool))
            ->filter()
            ->values()
            ->all();

        return ! empty($tools) ? $tools : [['google_search' => new \stdClass()]];
    }

    protected function groundingToolPayload(mixed $tool): ?array
    {
        $name = is_string($tool) ? trim($tool) : '';

        return match ($name) {
            'googleSearch' => ['googleSearch' => new \stdClass()],
            'google_search_retrieval' => [
                'google_search_retrieval' => [
                    'dynamic_retrieval_config' => [
                        'mode' => 'MODE_DYNAMIC',
                        'dynamic_threshold' => 0.7,
                    ],
                ],
            ],
            'google_search', '' => ['google_search' => new \stdClass()],
            default => null,
        };
    }

    protected function groundingPayloadVariants(array $payload): array
    {
        $variants = [];

        $variants[] = $payload;

        $withoutResponseMime = $payload;
        unset($withoutResponseMime['generationConfig']['responseMimeType']);
        $variants[] = $withoutResponseMime;

        return $variants;
    }

    protected function groundingDebugFromThrowable(\Throwable $thrown): array
    {
        $message = trim($thrown->getMessage());
        if ($message === '') {
            $message = 'Grounding request failed.';
        }

        return [
            'code' => 'grounding_request_failed',
            'message' => $message,
        ];
    }

    protected function normalizeParsedPayload(array $payload): array
    {
        array_walk_recursive($payload, function (&$value) {
            if (! is_string($value)) {
                return;
            }

            $value = preg_replace('/(?<!\\\\)\\\\([A-Za-z]+)/', '\\\\$1', $value) ?? $value;
        });

        $message = $payload['message']
            ?? $payload['answer']
            ?? $payload['text']
            ?? data_get($payload, 'content.message')
            ?? data_get($payload, 'content.text')
            ?? '';

        if (is_array($message)) {
            $message = collect($message)
                ->map(fn ($value) => is_scalar($value) ? (string) $value : '')
                ->filter()
                ->implode("\n");
        }

        $message = is_string($message) ? trim($message) : '';

        if ($message !== '') {
            $nested = $this->decodeStructuredPayload($message);
            if (is_array($nested)) {
                return $this->normalizeParsedPayload($nested + $payload);
            }
        }

        return [
            'type' => in_array(($payload['type'] ?? 'final'), ['final', 'clarification', 'off_topic'], true)
                ? (string) $payload['type']
                : 'final',
            'message' => $message !== ''
                ? $message
                : ($this->extractMessageFromJsonLikeText((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?? ''),
            'confidence' => in_array(($payload['confidence'] ?? 'low'), ['high', 'medium', 'low'], true)
                ? (string) $payload['confidence']
                : 'low',
            'needs_review' => (bool) ($payload['needs_review'] ?? false),
            'sources' => is_array($payload['sources'] ?? null) ? $payload['sources'] : [],
        ];
    }

    protected function stripCodeFences(string $text): string
    {
        $stripped = preg_replace('/```(?:[a-z0-9_-]+)?\s*([\s\S]*?)\s*```/i', '$1', trim($text));

        return trim(is_string($stripped) ? $stripped : $text);
    }

    protected function looksLikeStructuredOutput(string $text): bool
    {
        $trimmed = ltrim($text);

        return str_starts_with($trimmed, '{')
            || str_starts_with($trimmed, '[')
            || str_starts_with(strtolower($trimmed), '```json')
            || preg_match('/"(type|message|confidence|sources)"\s*:/', $trimmed) === 1;
    }

    protected function shouldAttemptRepair(string $message, string $rawText, bool $parseFailed): bool
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return true;
        }

        if ($parseFailed && $this->looksLikeStructuredOutput($rawText)) {
            return true;
        }

        if (preg_match('/^[\-\s]*Vini Ma\'?am$/i', $trimmed) === 1) {
            return true;
        }

        if (mb_strlen($trimmed) < 24) {
            return true;
        }

        if ($parseFailed && preg_match('/[.!?।]\s*$/u', $trimmed) !== 1) {
            return true;
        }

        return false;
    }

    protected function shouldForceSafeClarification(string $message, string $rawText, bool $parseFailed): bool
    {
        $trimmed = trim($message);

        if ($trimmed === '') {
            return true;
        }

        if (preg_match('/^[\-\s]*Vini Ma\'?am$/i', $trimmed) === 1) {
            return true;
        }

        return $parseFailed && $this->looksLikeStructuredOutput($rawText) && mb_strlen($trimmed) < 24;
    }

    protected function shouldAttemptRepairForDelivery(string $message, string $rawText, bool $parseFailed): bool
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return true;
        }

        if ($parseFailed && $this->looksLikeStructuredOutput($rawText)) {
            return true;
        }

        if (preg_match('/^[\-\s]*Vini Ma\'?am$/i', $trimmed) === 1) {
            return true;
        }

        return false;
    }

    protected function shouldForceSafeClarificationForDelivery(string $message, string $rawText, bool $parseFailed): bool
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return true;
        }

        if (preg_match('/^[\-\s]*Vini Ma\'?am$/i', $trimmed) === 1) {
            return true;
        }

        if ($this->looksLikeStructuredOutput($trimmed)) {
            return true;
        }

        return false;
    }

    protected function normalizeUserMessage(string $message): string
    {
        $normalized = trim($message);
        if ($normalized === '') {
            return '';
        }

        $normalized = preg_replace('/\s+-\s+Vini Ma\'?am$/u', '', $normalized) ?? $normalized;
        $normalized = trim($normalized);

        if (preg_match('/[.!?।]\s*$/u', $normalized) === 1) {
            return $normalized;
        }

        $lastSentenceOffset = $this->lastSentenceBoundaryOffset($normalized);
        if ($lastSentenceOffset !== null) {
            $candidate = trim(mb_substr($normalized, 0, $lastSentenceOffset + 1));
            if ($candidate !== '') {
                return $candidate;
            }
        }

        return $normalized;
    }

    protected function lastSentenceBoundaryOffset(string $text): ?int
    {
        $offsets = [];
        foreach (['.', '!', '?', '।'] as $mark) {
            $position = mb_strrpos($text, $mark);
            if ($position !== false) {
                $offsets[] = (int) $position;
            }
        }

        if (empty($offsets)) {
            return null;
        }

        $lastOffset = max($offsets);

        return $lastOffset >= (int) floor(mb_strlen($text) * 0.35) ? $lastOffset : null;
    }

    protected function extractMessageFromJsonLikeText(string $text): ?string
    {
        $messageKeyOffset = stripos($text, '"message"');
        if ($messageKeyOffset === false) {
            return null;
        }

        $colonOffset = strpos($text, ':', $messageKeyOffset);
        if ($colonOffset === false) {
            return null;
        }

        $openingQuoteOffset = strpos($text, '"', $colonOffset + 1);
        if ($openingQuoteOffset === false) {
            return null;
        }

        $buffer = '';
        $escape = false;
        $length = strlen($text);

        for ($index = $openingQuoteOffset + 1; $index < $length; $index++) {
            $char = $text[$index];

            if ($escape) {
                $buffer .= '\\'.$char;
                $escape = false;
                continue;
            }

            if ($char === '\\') {
                $escape = true;
                continue;
            }

            if ($char === '"') {
                $remainder = substr($text, $index + 1);
                if (preg_match('/^\s*[,}]/', $remainder) === 1) {
                    break;
                }
            }

            $buffer .= $char;
        }

        $normalized = preg_replace('/\\\\u[0-9a-fA-F]{0,3}$/', '', $buffer) ?? $buffer;
        $normalized = preg_replace('/\\\\$/', '', $normalized) ?? $normalized;
        $normalized = trim($normalized);
        if ($normalized === '') {
            return null;
        }

        $decoded = json_decode('"'.$normalized.'"');
        if (! is_string($decoded)) {
            $decoded = stripcslashes($normalized);
        }

        $decoded = trim((string) $decoded);

        return $decoded !== '' ? $decoded : null;
    }
}
