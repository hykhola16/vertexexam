<?php

namespace App\Services\Vini;

use App\Models\User;
use App\Models\ViniKnowledge;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class KnowledgeBaseService
{
    protected ?bool $knowledgeTableAvailable = null;

    public function search(User $user, array $normalized, string $classification): ?array
    {
        if (! in_array($classification, ['exam_related', 'current_affairs'], true)) {
            return null;
        }

        if (! $this->knowledgeTableExists()) {
            return null;
        }

        $text = (string) ($normalized['normalized'] ?? '');
        if ($text === '') {
            return null;
        }

        $tokens = app(NormalizerService::class)->limitedTokens($normalized);

        $candidates = ViniKnowledge::query()
            ->where('is_active', true)
            ->when(
                $user->selected_exam_id,
                fn ($query) => $query->where(function ($builder) use ($user) {
                    $builder->whereNull('exam_id')->orWhere('exam_id', $user->selected_exam_id);
                })
            )
            ->orderByDesc('priority')
            ->limit((int) config('vini.kb.max_candidates', 12))
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $best = $candidates
            ->map(function (ViniKnowledge $entry) use ($text, $tokens, $classification) {
                $score = $this->scoreEntry($entry, $text, $tokens, $classification);

                return [
                    'entry' => $entry,
                    'score' => $score,
                ];
            })
            ->sortByDesc('score')
            ->first();

        if (! $best || (int) $best['score'] < (int) config('vini.kb.min_score', 45)) {
            return null;
        }

        /** @var ViniKnowledge $entry */
        $entry = $best['entry'];

        return [
            'answer' => (string) $entry->answer,
            'source' => 'kb',
            'reason_code' => 'knowledge_base_hit',
            'entry_id' => $entry->id,
            'title' => $entry->title,
            'score' => (int) $best['score'],
        ];
    }

    protected function scoreEntry(ViniKnowledge $entry, string $text, Collection $tokens, string $classification): int
    {
        $searchText = mb_strtolower(trim((string) ($entry->search_text ?: implode(' ', array_filter([
            $entry->title,
            $entry->question,
            is_array($entry->tags) ? implode(' ', $entry->tags) : null,
        ])))), 'UTF-8');
        $title = mb_strtolower((string) ($entry->title ?? ''), 'UTF-8');
        $question = mb_strtolower((string) ($entry->question ?? ''), 'UTF-8');
        $score = (int) ($entry->priority * 4);
        $matchedTokens = 0;
        $matchedText = false;

        if ($searchText === $text || $question === $text) {
            $score += 120;
            $matchedText = true;
        }

        if ($text !== '' && str_contains($searchText, $text)) {
            $score += 70;
            $matchedText = true;
        }

        if ($text !== '' && str_contains($title, $text)) {
            $score += 35;
            $matchedText = true;
        }

        foreach ($tokens as $token) {
            if ($token !== '' && str_contains($searchText, (string) $token)) {
                $score += 12;
                $matchedTokens++;
            }
        }

        if (! $matchedText && $matchedTokens === 0) {
            return 0;
        }

        if ($classification === 'current_affairs' && $entry->category === 'current_affairs') {
            $score += 25;
        }

        if ($classification === 'exam_related' && $entry->category === 'exam') {
            $score += 15;
        }

        return $score;
    }

    protected function knowledgeTableExists(): bool
    {
        if ($this->knowledgeTableAvailable !== null) {
            return $this->knowledgeTableAvailable;
        }

        return $this->knowledgeTableAvailable = Schema::hasTable('vini_knowledge');
    }
}
