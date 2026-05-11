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

        $payload = [
            'contents' => [[
                'parts' => [[
                    'text' => $this->safetyService->redactPII($prompt),
                ]],
            ]],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => (int) config('vini.gemini.max_output_tokens', 640),
            ],
        ];

        if ($grounding) {
            $payload['tools'] = $this->groundingTools();
        } else {
            $payload['generationConfig']['responseMimeType'] = 'application/json';
        }

        $response = $this->request($endpoint, $apiKey, $timeout, $payload, (int) config('vini.gemini.max_retries', 2));
        $json = $response->json();
        $rawText = $this->extractText($json);
        [$parsed, $parseFailed] = $this->extractStructuredResponse($rawText);
        $sources = $this->extractSources($json, $parsed['sources'] ?? []);

        return [
            'type' => $parsed['type'] ?? 'final',
            'message' => $parsed['message'] ?? trim($rawText),
            'confidence' => $parsed['confidence'] ?? 'low',
            'needs_review' => (bool) ($parsed['needs_review'] ?? $parseFailed),
            'sources' => $sources,
            'raw' => $json,
        ];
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

        return [[
            'type' => 'final',
            'message' => $this->extractMessageFromJsonLikeText($rawText) ?? $this->stripCodeFences($rawText),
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
        $configured = config('vini.gemini.grounding_tools', ['google_search', 'googleSearch']);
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
            'google_search', '' => ['google_search' => new \stdClass()],
            default => null,
        };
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

    protected function extractMessageFromJsonLikeText(string $text): ?string
    {
        $messageMatch = [];
        if (! preg_match('/"message"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/s', $text, $messageMatch)) {
            return null;
        }

        $decoded = json_decode('"'.$messageMatch[1].'"');
        if (! is_string($decoded)) {
            return null;
        }

        $decoded = trim($decoded);

        return $decoded !== '' ? $decoded : null;
    }
}
