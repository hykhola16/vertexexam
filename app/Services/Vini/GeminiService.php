<?php

namespace App\Services\Vini;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiService
{
    public function generate(string $message, array $context, string $classification): array
    {
        if (! config('vini.gemini.enabled') || ! config('vini.gemini.api_key')) {
            throw new RuntimeException('Gemini is not configured.');
        }

        $grounding = $classification === 'current_affairs' && (bool) config('vini.gemini.current_affairs_search_enabled', true);
        $endpoint = rtrim((string) config('vini.gemini.endpoint'), '/').'/'.config('vini.gemini.model').':generateContent?key='.urlencode((string) config('vini.gemini.api_key'));

        $payload = [
            'contents' => [[
                'role' => 'user',
                'parts' => [[
                    'text' => $this->buildPrompt($message, $context, $classification),
                ]],
            ]],
            'generationConfig' => [
                'temperature' => (float) config('vini.gemini.temperature', 0.2),
                'maxOutputTokens' => (int) config('vini.gemini.max_output_tokens', 320),
            ],
        ];

        if ($grounding) {
            $payload['tools'] = [
                ['google_search' => new \stdClass()],
            ];
        }

        $response = Http::timeout((int) config('vini.gemini.timeout', 15))
            ->acceptJson()
            ->post($endpoint, $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Gemini request failed with status '.$response->status().'.');
        }

        $json = $response->json();
        $text = $this->extractText($json);

        if ($text === '') {
            throw new RuntimeException('Gemini returned an empty answer.');
        }

        return [
            'answer' => $text,
            'source' => 'gemini',
            'reason_code' => 'gemini_live',
            'model' => (string) config('vini.gemini.model'),
            'grounded' => $grounding,
        ];
    }

    protected function buildPrompt(string $message, array $context, string $classification): string
    {
        $exam = $context['exam_name'] ?? 'the selected exam';
        $language = $context['preferred_language'] ?? 'english';
        $coachHeadline = $context['coach_headline'] ?? null;
        $readinessBand = $context['readiness_band'] ?? null;
        $memory = is_array($context['memory'] ?? null) ? $context['memory'] : [];
        $recentMessages = collect($memory['recent_messages'] ?? [])
            ->filter(fn ($item) => is_string($item) && trim($item) !== '')
            ->take((int) config('vini.memory.max_messages', 3))
            ->values()
            ->all();
        $lastTopic = $memory['last_topic'] ?? null;
        $simplifyMode = (bool) ($context['simplify_mode'] ?? false);

        return trim(implode("\n", array_filter([
            'You are Vini, an exam mentor for Vertex Exam.',
            'Stay on-topic: only answer exam preparation or current-affairs questions relevant to competitive exams.',
            'Be concise, helpful, and practical.',
            'Preferred answer language: '.$language.'.',
            'Selected exam: '.$exam.'.',
            $readinessBand ? 'Student readiness band: '.$readinessBand.'.' : null,
            $coachHeadline ? 'Current coach focus: '.$coachHeadline.'.' : null,
            $lastTopic ? 'Last remembered topic: '.$lastTopic.'.' : null,
            ! empty($recentMessages) ? 'Recent user messages: '.implode(' | ', $recentMessages).'.' : null,
            $simplifyMode
                ? 'The user did not understand the earlier explanation. Re-explain in simpler language, step by step, with one short example and no jargon.'
                : null,
            $classification === 'current_affairs'
                ? 'If live grounding/search is available, prioritize fresh factual accuracy and avoid stale claims.'
                : 'Answer directly and avoid extra theory unless needed.',
            'User question: '.$message,
        ])));
    }

    protected function extractText(array $payload): string
    {
        $parts = data_get($payload, 'candidates.0.content.parts', []);
        if (! is_array($parts)) {
            return '';
        }

        $text = collect($parts)
            ->map(fn ($part) => is_array($part) ? (string) ($part['text'] ?? '') : '')
            ->filter()
            ->implode("\n");

        return trim($text);
    }
}
