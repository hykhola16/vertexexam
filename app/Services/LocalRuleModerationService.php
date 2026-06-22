<?php

namespace App\Services;

use App\Models\ModerationRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LocalRuleModerationService
{
    public function __construct(
        protected TextNormalizationService $textNormalizationService
    ) {
    }

    public function moderateText(string $text, array $context = []): array
    {
        $normalized = $this->textNormalizationService->normalizeText($text);
        $rules = $this->rules();
        $matchedTerms = [];
        $categories = [];
        $riskScore = 0;
        $action = 'approve';
        $reason = 'No local rule matched.';
        $whitelistMatched = $this->matchedWhitelistPhrase($normalized['normalized']);

        foreach ($rules as $rule) {
            if (! $this->matchesRule($rule, $normalized)) {
                continue;
            }

            if ($whitelistMatched && $this->isWhitelistSafeRule($rule->normalized_word)) {
                continue;
            }

            $matchedTerms[] = $rule->word;
            $categories[] = $rule->category;
            $riskScore = max($riskScore, $this->severityScore($rule->severity));
            $action = $this->strictestAction($action, $rule->action);
            $reason = sprintf('%s rule matched.', Str::headline($rule->category));
        }

        $spamSignal = $this->spamSignal($normalized, $context);
        if ($spamSignal) {
            $matchedTerms[] = $spamSignal['term'];
            $categories[] = 'spam';
            $riskScore = max($riskScore, $spamSignal['risk_score']);
            $action = $this->strictestAction($action, $spamSignal['action']);
            $reason = $spamSignal['reason'];
        }

        $emojiSignal = $this->emojiSignal($normalized['original']);
        if ($emojiSignal) {
            $matchedTerms[] = $emojiSignal['term'];
            $categories[] = 'abuse';
            $riskScore = max($riskScore, $emojiSignal['risk_score']);
            $action = $this->strictestAction($action, $emojiSignal['action']);
            $reason = $emojiSignal['reason'];
        }

        if ($riskScore === 0) {
            $riskScore = 5;
        }

        return [
            'source' => 'local_rules',
            'action' => $action,
            'risk_score' => min(100, $riskScore),
            'reason' => $reason,
            'matched_terms' => array_values(array_unique($matchedTerms)),
            'categories' => array_values(array_unique($categories)),
            'normalized' => $normalized,
        ];
    }

    protected function rules(): Collection
    {
        return Cache::remember('moderation_rules.active', now()->addMinutes(10), function () {
            return ModerationRule::query()
                ->where('is_active', true)
                ->orderByDesc('is_regex')
                ->orderByDesc('severity')
                ->get();
        });
    }

    protected function matchesRule(ModerationRule $rule, array $normalized): bool
    {
        $word = trim((string) $rule->word);
        $normalizedWord = trim((string) $rule->normalized_word);
        $variations = collect($rule->variations ?? [])->filter()->map(fn ($value) => Str::lower((string) $value))->all();

        if ($rule->is_regex) {
            $pattern = $word;
            if (@preg_match($pattern, '') === false) {
                return false;
            }

            return preg_match($pattern, $normalized['original']) === 1
                || preg_match($pattern, $normalized['normalized']) === 1
                || preg_match($pattern, $normalized['compact']) === 1
                || preg_match($pattern, $normalized['devanagari']) === 1;
        }

        $checks = array_filter(array_merge([$normalizedWord], $variations));
        foreach ($checks as $check) {
            if ($check === '') {
                continue;
            }

            if ($normalized['compact'] !== '' && Str::contains($normalized['compact'], str_replace(' ', '', $check))) {
                return true;
            }

            if (preg_match('/(^|\s)'.preg_quote($check, '/').'($|\s)/u', $normalized['normalized']) === 1) {
                return true;
            }

            if ($normalized['devanagari'] !== '' && Str::contains($normalized['devanagari'], $check)) {
                return true;
            }
        }

        return false;
    }

    protected function spamSignal(array $normalized, array $context): ?array
    {
        $digitString = preg_replace('/\D+/', '', $normalized['original']) ?? '';
        if (strlen($digitString) >= 10) {
            return [
                'term' => 'phone_number',
                'action' => 'hold',
                'risk_score' => 70,
                'reason' => 'Contact sharing is restricted.',
            ];
        }

        if (preg_match('/\b(?:whatsapp|telegram|t\.me|dm me|contact me|join my group|call me)\b/i', $normalized['original']) === 1) {
            return [
                'term' => 'contact_invite',
                'action' => 'hold',
                'risk_score' => 78,
                'reason' => 'External contact invites are restricted.',
            ];
        }

        if (preg_match('/https?:\/\/|www\./i', $normalized['original']) === 1) {
            return [
                'term' => 'external_link',
                'action' => 'hold',
                'risk_score' => 66,
                'reason' => 'External links require review.',
            ];
        }

        $tokens = preg_split('/\s+/u', $normalized['normalized']) ?: [];
        $counts = array_count_values(array_filter($tokens, fn ($token) => mb_strlen($token) >= 3));
        if (! empty($counts) && max($counts) >= 10) {
            return [
                'term' => 'repetition_spam',
                'action' => 'hold',
                'risk_score' => 64,
                'reason' => 'Repeated content requires review.',
            ];
        }

        return null;
    }

    protected function emojiSignal(string $text): ?array
    {
        if (preg_match('/[🖕🍆🍑💦]/u', $text) !== 1) {
            return null;
        }

        return [
            'term' => 'emoji_abuse',
            'action' => 'hold',
            'risk_score' => 72,
            'reason' => 'Explicit emoji content requires review.',
        ];
    }

    protected function matchedWhitelistPhrase(string $normalizedText): ?string
    {
        foreach (config('moderation.whitelist_phrases', []) as $phrase) {
            if (Str::contains($normalizedText, Str::lower($phrase))) {
                return $phrase;
            }
        }

        return null;
    }

    protected function isWhitelistSafeRule(string $normalizedWord): bool
    {
        return in_array($normalizedWord, ['sex', 'sexual', 'gender'], true);
    }

    protected function severityScore(string $severity): int
    {
        return match (Str::lower($severity)) {
            'low' => 35,
            'medium' => 55,
            'high' => 78,
            'critical' => 96,
            default => 50,
        };
    }

    protected function strictestAction(string $current, string $next): string
    {
        $rank = ['approve' => 0, 'hold' => 1, 'block' => 2];

        return ($rank[$next] ?? 0) > ($rank[$current] ?? 0) ? $next : $current;
    }
}
