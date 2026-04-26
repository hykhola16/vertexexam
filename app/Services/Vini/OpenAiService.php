<?php

namespace App\Services\Vini;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiService
{
    public function generate(string $message, array $context, string $classification): array
    {
        $settings = (array) config('services.ai.openai', []);
        $apiKey = (string) ($settings['api_key'] ?? '');
        $endpoint = (string) ($settings['endpoint'] ?? '');
        $model = (string) ($settings['model'] ?? 'gpt-4.1-mini');

        if ($apiKey === '' || $endpoint === '') {
            throw new RuntimeException('OpenAI is not configured.');
        }

        $response = Http::timeout((int) ($settings['timeout'] ?? 20))
            ->withToken($apiKey)
            ->acceptJson()
            ->post($endpoint, [
                'model' => $model,
                'temperature' => (float) ($settings['temperature'] ?? 0.2),
                'max_tokens' => (int) ($settings['max_output_tokens'] ?? 320),
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => $this->buildPrompt($message, $context, $classification),
                    ],
                    [
                        'role' => 'user',
                        'content' => $message,
                    ],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('OpenAI request failed with status '.$response->status().'.');
        }

        $text = trim((string) data_get($response->json(), 'choices.0.message.content', ''));

        if ($text === '') {
            throw new RuntimeException('OpenAI returned an empty answer.');
        }

        return [
            'answer' => $text,
            'source' => 'openai',
            'reason_code' => 'openai_live',
            'model' => $model,
            'grounded' => false,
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
                ? 'Prioritize fresh factual accuracy and avoid stale claims.'
                : 'Answer directly and avoid extra theory unless needed.',
            'User question: '.$message,
        ])));
    }
}
