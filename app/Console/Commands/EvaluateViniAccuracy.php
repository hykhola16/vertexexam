<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\ViniTestQuery;
use App\Services\Vini\ViniClassifierService;
use App\Services\Vini\ViniKnowledgeSearchService;
use App\Services\Vini\ViniOrchestratorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

class EvaluateViniAccuracy extends Command
{
    protected $signature = 'vini:evaluate-accuracy {--with-gemini}';

    protected $description = 'Evaluate classifier and routing quality for Vini test queries.';

    public function handle(
        ViniClassifierService $classifierService,
        ViniKnowledgeSearchService $knowledgeSearchService,
        ViniOrchestratorService $orchestratorService,
    ): int {
        $queries = ViniTestQuery::query()->get();
        if ($queries->isEmpty()) {
            $this->warn('No stored test queries found. Generating a persisted corpus first.');
            Artisan::call('vini:generate-test-queries', ['--persist' => true]);
            $queries = ViniTestQuery::query()->get();
        }

        if ($queries->isEmpty()) {
            $this->error('No stored test queries found even after generation.');

            return self::FAILURE;
        }

        $searchReachable = $this->isSearchReachable();
        $classifierCorrect = 0;
        $groundingCorrect = 0;
        $personalizedTotal = 0;
        $personalizedCorrect = 0;
        $offTopicFalsePositive = 0;
        $offTopicFalseNegative = 0;
        $searchCandidates = 0;
        $searchHits = 0;

        foreach ($queries as $query) {
            $result = $classifierService->classify($query->query, []);
            $intent = $result['intent'] ?? null;
            $internalIntent = $result['internal_intent'] ?? $intent;
            $grounding = (bool) ($result['needs_grounding'] ?? false);

            if ($intent === $query->expected_intent) {
                $classifierCorrect++;
            }

            if ($grounding === (bool) $query->expected_grounding) {
                $groundingCorrect++;
            }

            if (in_array('personalized', (array) ($query->tags ?? []), true)) {
                $personalizedTotal++;
                if ($internalIntent === 'PERSONALIZED_STUDY' && $intent === 'EXAM_SUBJECT') {
                    $personalizedCorrect++;
                }
            }

            if ($intent === 'OFF_TOPIC' && $query->expected_intent !== 'OFF_TOPIC') {
                $offTopicFalsePositive++;
            }

            if ($intent !== 'OFF_TOPIC' && $query->expected_intent === 'OFF_TOPIC') {
                $offTopicFalseNegative++;
            }

            if ($query->expected_intent === 'EXAM_SUBJECT') {
                $searchCandidates++;
                if ($searchReachable) {
                    $search = $knowledgeSearchService->search($query->query);
                    if (($search['found'] ?? false) === true) {
                        $searchHits++;
                    }
                }
            }
        }

        $sourceCoverageRate = 'Skipped';
        $reviewRate = 'Skipped';
        if ($this->option('with-gemini')) {
            [$sourceCoverageRate, $reviewRate] = $this->runLimitedGeminiEvaluation($queries, $orchestratorService);
        }

        $total = max(1, $queries->count());
        $this->table(['Metric', 'Value'], [
            ['classifier_accuracy', round(($classifierCorrect / $total) * 100, 2).'%' ],
            ['grounding_decision_accuracy', round(($groundingCorrect / $total) * 100, 2).'%' ],
            ['off_topic_false_positive', (string) $offTopicFalsePositive],
            ['off_topic_false_negative', (string) $offTopicFalseNegative],
            ['personalized_routing_accuracy', $personalizedTotal > 0 ? round(($personalizedCorrect / $personalizedTotal) * 100, 2).'%' : 'N/A'],
            ['search_hit_rate', $searchReachable && $searchCandidates > 0 ? round(($searchHits / $searchCandidates) * 100, 2).'%' : 'Skipped (search unavailable)'],
            ['source_coverage_rate', $sourceCoverageRate],
            ['review_rate', $reviewRate],
        ]);

        return self::SUCCESS;
    }

    protected function runLimitedGeminiEvaluation($queries, ViniOrchestratorService $orchestratorService): array
    {
        $user = User::query()->first();
        if (! $user) {
            return ['Skipped (no user)', 'Skipped (no user)'];
        }

        $sample = $queries
            ->whereIn('expected_intent', ['CURRENT_AFFAIRS', 'EXAM_SUBJECT'])
            ->take(12)
            ->values();

        if ($sample->isEmpty()) {
            return ['Skipped (no sample)', 'Skipped (no sample)'];
        }

        $sourceCovered = 0;
        $reviewed = 0;

        foreach ($sample as $query) {
            try {
                $response = $orchestratorService->handle($query->query, $user);
                if (! empty($response['meta']['sources'] ?? [])) {
                    $sourceCovered++;
                }
                if (($response['meta']['needs_review'] ?? false) === true) {
                    $reviewed++;
                }
            } catch (\Throwable) {
            }
        }

        $count = max(1, $sample->count());

        return [
            round(($sourceCovered / $count) * 100, 2).'%',
            round(($reviewed / $count) * 100, 2).'%',
        ];
    }

    protected function isSearchReachable(): bool
    {
        $driver = (string) config('scout.driver');
        $host = rtrim((string) config('scout.meilisearch.host'), '/');

        if ($driver !== 'meilisearch' || $host === '') {
            return false;
        }

        try {
            $response = Http::timeout(2)->get($host.'/health');

            return $response->successful() && (($response->json('status') ?? null) === 'available');
        } catch (\Throwable) {
            return false;
        }
    }
}
