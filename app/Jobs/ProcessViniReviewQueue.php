<?php

namespace App\Jobs;

use App\Models\ViniFaqCache;
use App\Models\ViniReviewQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
class ProcessViniReviewQueue implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(): void
    {
        $pending = ViniReviewQueue::query()
            ->where('status', 'pending')
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->groupBy(fn (ViniReviewQueue $item) => $item->query_hash ?: (string) $item->id);

        foreach ($pending as $items) {
            $primary = $items->sortBy('id')->first();
            if (! $primary) {
                continue;
            }

            $duplicates = $items->slice(1)->values();
            $labels = $this->buildLabels($primary);

            if ($duplicates->isNotEmpty()) {
                $labels[] = 'duplicate_query';
            }

            $primary->forceFill([
                'reason' => implode(',', array_values(array_unique($labels))),
                'admin_notes' => $this->mergeNotes($primary->admin_notes, [
                    'review_group_size='.(int) $items->count(),
                    $duplicates->isNotEmpty() ? 'duplicate_pending_ids='.$duplicates->pluck('id')->implode(',') : null,
                ]),
            ])->save();

            foreach ($duplicates as $duplicate) {
                $duplicate->forceFill([
                    'admin_notes' => $this->mergeNotes($duplicate->admin_notes, [
                        'duplicate_of='.$primary->id,
                        'review_group_size='.(int) $items->count(),
                    ]),
                    'reason' => implode(',', array_values(array_unique(array_merge($labels, ['duplicate_query'])))),
                ])->save();
            }

            $this->incrementFaqHitCount($primary, $items->count());
        }
    }

    protected function buildLabels(ViniReviewQueue $item): array
    {
        $labels = [];
        $reason = (string) ($item->reason ?? '');
        $sources = is_array($item->sources) ? $item->sources : [];

        if (str_contains($reason, 'classifier_miss')) {
            $labels[] = 'classifier_miss';
        }

        if (($item->confidence ?? 'low') === 'low') {
            $labels[] = 'low_confidence';
        }

        if (empty($sources)) {
            $labels[] = 'no_source';
        }

        $hasStaleSource = collect($sources)->contains(function (array $source) {
            if (empty($source['published_at'] ?? null)) {
                return false;
            }

            try {
                return now()->parse((string) $source['published_at'])->lt(now()->subMonths(6));
            } catch (\Throwable) {
                return false;
            }
        });

        if ($hasStaleSource) {
            $labels[] = 'stale_source';
        }

        if (($item->answer_basis ?? null) === 'gemini_general' && empty($sources)) {
            $labels[] = 'no_search_result';
        }

        return array_values(array_unique($labels));
    }

    protected function incrementFaqHitCount(ViniReviewQueue $item, int $hits): void
    {
        $message = trim((string) ($item->message_preview ?? ''));
        if ($message === '') {
            return;
        }

        $hash = hash('sha256', mb_strtolower($message, 'UTF-8'));
        ViniFaqCache::query()
            ->where('normalized_query_hash', $hash)
            ->increment('hit_count', max(1, $hits));
    }

    protected function mergeNotes(?string $existing, array $notes): string
    {
        $lines = collect(explode("\n", (string) $existing))
            ->merge(array_filter($notes))
            ->filter()
            ->map(fn (string $line) => trim($line))
            ->unique()
            ->values();

        return $lines->implode("\n");
    }
}
