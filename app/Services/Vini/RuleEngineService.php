<?php

namespace App\Services\Vini;

use App\Models\User;

class RuleEngineService
{
    public function respond(string $classification, User $user, array $normalized, array $context = []): ?array
    {
        return match ($classification) {
            'greeting' => [
                'answer' => 'Main Vini hoon. Aap exam, topic, formula, mock analysis, ya current affairs se juda sawal pooch sakte ho.',
                'source' => 'rule',
                'reason_code' => 'greeting',
            ],
            'irrelevant' => [
                'answer' => 'Main sirf exam preparation, study strategy, aur current-affairs related questions me help karta hoon. Aap ek focused study question poochiye.',
                'source' => 'rule',
                'reason_code' => 'irrelevant',
            ],
            'semi_related' => [
                'answer' => 'Exam prep ke liye short rule rakho: daily fixed slot, one focused topic, aur ek test/revision loop. Agar chaho to apna exact exam/topic batao, main uske hisaab se actionable plan dunga.',
                'source' => 'rule',
                'reason_code' => 'semi_related',
            ],
            default => null,
        };
    }

    public function lockedResponse(): array
    {
        return [
            'answer' => 'AI mentor abhi aapke current plan par enabled nahi hai.',
            'source' => 'locked',
            'reason_code' => 'ai_locked',
        ];
    }

    public function noCreditsResponse(): array
    {
        return [
            'answer' => 'Live AI answer ke liye AI coins khatam ho gaye hain. Cache, KB, aur static help free hai, lekin fresh AI answer ke liye coins chahiye.',
            'source' => 'credit_gate',
            'reason_code' => 'insufficient_credits',
        ];
    }

    public function simplifyNeedsContextResponse(): array
    {
        return [
            'answer' => 'Main simplify karke samjha dunga, bas pichhla topic ya question ek baar bata do.',
            'source' => 'rule',
            'reason_code' => 'simplify_missing_context',
        ];
    }

    public function failureFallback(string $classification): array
    {
        $answer = $classification === 'current_affairs'
            ? 'Fresh current-affairs answer abhi fetch nahi ho paya. Please thoda specific date/event ke saath dubara poochho.'
            : 'Fresh AI answer abhi unavailable hai. Please apna exam/topic thoda aur specific karke dobara poochho.';

        return [
            'answer' => $answer,
            'source' => 'fallback',
            'reason_code' => 'ai_unavailable',
        ];
    }
}
