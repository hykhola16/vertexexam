<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Vini\ViniClassifierService;
use App\Services\Vini\ViniKnowledgeSearchService;
use App\Services\Vini\ViniOrchestratorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class ViniSmokeCommand extends Command
{
    protected $signature = 'vini:smoke {--with-gemini} {--user=}';

    protected $description = 'Run a local Vini smoke suite.';

    public function handle(
        ViniClassifierService $classifierService,
        ViniKnowledgeSearchService $knowledgeSearchService,
        ViniOrchestratorService $orchestratorService,
    ): int {
        $queries = [
            'haryana ka cm kon h',
            'pital ki nagri kise kahte hn',
            'Haryana me panipat ladayi kab hui',
            'ipl kon jitega',
            'meri weakness btao',
            'm score kaise badhau',
            'daily plan bnao',
            'revision kaise karu',
            'latest current affairs btao',
            'nayi latest movie ka naam btao',
            'pulser ka engine kitne cc ka hota h',
            'Haryana me kitne district hn',
            'gurugram ka naam pahle kya tha aur konsi city bolte h',
        ];

        $withGemini = (bool) $this->option('with-gemini');
        $user = $this->resolveUser();
        $searchReachable = $this->isSearchReachable();
        $rows = [];

        foreach ($queries as $query) {
            $classification = $classifierService->classify($query, []);
            $basis = $this->estimateAnswerBasis(
                $classification['intent'] ?? 'OFF_TOPIC',
                $classification['internal_intent'] ?? ($classification['intent'] ?? 'OFF_TOPIC'),
                $classification['needs_grounding'] ?? false,
                $query,
                $knowledgeSearchService,
                $user,
                $searchReachable
            );
            $confidence = $classification['confidence'] ?? 'low';
            $creditsWouldUse = in_array($basis, ['grounded_search', 'gemini_general'], true) ? 1 : 0;

            if ($withGemini && $user) {
                $response = $orchestratorService->handle($query, $user);
                $basis = $response['meta']['answer_basis'] ?? $basis;
                $confidence = $response['meta']['confidence'] ?? $confidence;
                $creditsWouldUse = (int) ($response['credits_used'] ?? $creditsWouldUse);
            }

            $rows[] = [
                'query' => $query,
                'intent' => $classification['intent'] ?? 'unknown',
                'needs_grounding' => ($classification['needs_grounding'] ?? false) ? 'yes' : 'no',
                'answer_basis' => $basis,
                'confidence' => $confidence,
                'credits_would_use' => $creditsWouldUse,
            ];
        }

        $this->table(['Query', 'Intent', 'Needs Grounding', 'Answer Basis', 'Confidence', 'Credits Would Use'], $rows);

        if ($withGemini && ! $user) {
            $this->warn('No user available, so live Gemini/orchestrator smoke was skipped.');
        }

        return self::SUCCESS;
    }

    protected function resolveUser(): ?User
    {
        $userId = $this->option('user');
        if ($userId) {
            return User::query()->find($userId);
        }

        return User::query()->first();
    }

    protected function estimateAnswerBasis(string $intent, string $internalIntent, bool $needsGrounding, string $query, ViniKnowledgeSearchService $knowledgeSearchService, ?User $user, bool $searchReachable): string
    {
        if ($internalIntent === 'PERSONALIZED_STUDY') {
            return 'app_intelligence';
        }

        return match ($intent) {
            'APP_FEATURE' => 'app_faq',
            'OFF_TOPIC' => 'rule',
            'CURRENT_AFFAIRS' => 'grounded_search',
            'EXAM_SUBJECT' => $this->estimateSubjectBasis($query, $needsGrounding, $knowledgeSearchService, $user, $searchReachable),
            default => 'rule',
        };
    }

    protected function estimateSubjectBasis(string $query, bool $needsGrounding, ViniKnowledgeSearchService $knowledgeSearchService, ?User $user, bool $searchReachable): string
    {
        if ($needsGrounding) {
            return 'grounded_search';
        }

        if (! $searchReachable) {
            return 'gemini_general';
        }

        $search = $knowledgeSearchService->search($query, $user);

        if (($search['found'] ?? false) && filled($search['direct_answer'] ?? null) && (float) ($search['score'] ?? 0) >= 0.8) {
            return 'retrieved_context';
        }

        return ($search['found'] ?? false) ? 'gemini_general' : 'gemini_general';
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
