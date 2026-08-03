<?php

namespace App\Services;

use Closure;
use Illuminate\Cache\TaggableStore;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class StudentDashboardCacheService
{
    private const ROOT_PREFIX = 'student-dashboard';

    public function rememberCatalogQuestionCounts(array $examIds, Closure $resolver, int $ttlSeconds = 1800): array
    {
        $normalizedExamIds = collect($examIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();

        $suffix = md5(json_encode($normalizedExamIds));

        return $this->remember('catalog', "question-counts:{$suffix}", $resolver, $ttlSeconds);
    }

    public function rememberCatalogSubjects(int $examId, Closure $resolver, int $ttlSeconds = 1800): array
    {
        return $this->remember('catalog', "subjects:{$examId}", $resolver, $ttlSeconds);
    }

    public function rememberPricing(array $pricingState, Closure $resolver, int $ttlSeconds = 1800): array
    {
        $signature = md5(json_encode($this->normalizePricingState($pricingState)));

        return $this->remember('pricing', "state:{$signature}", $resolver, $ttlSeconds);
    }

    public function rememberCampaigns(Closure $resolver, int $ttlSeconds = 900): array
    {
        return $this->remember('campaigns', 'active', $resolver, $ttlSeconds);
    }

    public function flushCatalog(): void
    {
        $this->flushSection('catalog');
    }

    public function flushPricing(): void
    {
        $this->flushSection('pricing');
    }

    public function flushCampaigns(): void
    {
        $this->flushSection('campaigns');
    }

    public function flushAll(): void
    {
        foreach (['catalog', 'pricing', 'campaigns'] as $section) {
            $this->flushSection($section);
        }
    }

    protected function remember(string $section, string $keySuffix, Closure $resolver, int $ttlSeconds): array
    {
        if ($this->supportsTags()) {
            return Cache::tags($this->tagsFor($section))
                ->remember(
                    $this->taggedKey($section, $keySuffix),
                    now()->addSeconds($ttlSeconds),
                    static fn () => (array) $resolver()
                );
        }

        return Cache::remember(
            $this->versionedKey($section, $keySuffix),
            now()->addSeconds($ttlSeconds),
            static fn () => (array) $resolver()
        );
    }

    protected function flushSection(string $section): void
    {
        if ($this->supportsTags()) {
            Cache::tags($this->tagsFor($section))->flush();

            return;
        }

        Cache::forever($this->versionKey($section), $this->currentVersion($section) + 1);
    }

    protected function versionedKey(string $section, string $keySuffix): string
    {
        return sprintf(
            '%s:%s:v%d:%s',
            self::ROOT_PREFIX,
            $section,
            $this->currentVersion($section),
            $keySuffix
        );
    }

    protected function taggedKey(string $section, string $keySuffix): string
    {
        return sprintf('%s:%s:%s', self::ROOT_PREFIX, $section, $keySuffix);
    }

    protected function versionKey(string $section): string
    {
        return sprintf('%s:%s:version', self::ROOT_PREFIX, $section);
    }

    protected function currentVersion(string $section): int
    {
        return (int) Cache::get($this->versionKey($section), 1);
    }

    protected function tagsFor(string $section): array
    {
        return [self::ROOT_PREFIX, $section];
    }

    protected function supportsTags(): bool
    {
        return Cache::getStore() instanceof TaggableStore;
    }

    protected function normalizePricingState(array $pricingState): array
    {
        $normalized = Arr::only($pricingState, [
            'active',
            'source',
            'state',
            'referral_code',
            'partner_id',
            'partner_referred_user_id',
        ]);

        ksort($normalized);

        return $normalized;
    }
}
