<?php

namespace App\Services\Vini;

use App\Models\Question;
use App\Models\TaxonomyQuestion;
use App\Models\User;
use App\Services\Vini\KnowledgeBaseService as LegacyKnowledgeBaseService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ViniKnowledgeSearchService
{
    protected array $strongEntityTokens = [
        'panipat',
        'pital',
        'peetal',
        'brass',
        'nagari',
        'nagri',
        'gurugram',
        'gurgaon',
        'surajkund',
        'haryana',
    ];

    public function __construct(
        protected ViniEntityExtractorService $entityExtractor,
        protected ViniCacheService $cacheService,
        protected LegacyKnowledgeBaseService $legacyKnowledgeBaseService,
    ) {
    }

    public function search(string $query, ?User $user = null, array $options = []): array
    {
        $normalized = $this->cacheService->normalize($query);
        $cacheKey = 'vini:search:'.sha1($normalized.'|'.($user?->selected_exam_id ?: 'all'));
        $cached = $this->cacheService->get($cacheKey);
        if (is_array($cached)) {
            return $cached + ['cache_hit' => true];
        }

        $entityData = $this->entityExtractor->extract($query);
        $threshold = (float) config('vini.search.threshold', 0.5);
        $attempts = $this->buildSearchAttempts($query, $entityData);

        $results = $this->performSearchPass($attempts, $user, $options, true);
        if ($this->shouldRetryWithoutExamFilter($results, $user, $threshold)) {
            $results = $results->merge($this->performSearchPass($attempts, $user, $options, false));
        }

        $results = $this->finalizeResults($results);
        $accepted = $results->filter(fn (array $row) => (bool) ($row['accepted'] ?? false))->values();
        $top = $accepted->first();

        if (! $top) {
            $legacy = $this->legacyKnowledgeBaseService->search(
                $user ?? new User(),
                [
                    'normalized' => $normalized,
                    'tokens' => $this->extractImportantTokens($entityData['normalized_query'] ?? $normalized)->all(),
                ],
                'exam_related'
            );

            if ($legacy) {
                $response = [
                    'found' => true,
                    'context' => htmlspecialchars((string) ($legacy['answer'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    'sources' => [[
                        'title' => $legacy['title'] ?? 'Legacy Vini knowledge',
                        'url' => null,
                        'domain' => 'local_question_bank',
                        'model' => 'LegacyKnowledgeBase',
                        'id' => $legacy['entry_id'] ?? null,
                        'score' => 0.85,
                    ]],
                    'score' => 0.85,
                    'confidence' => 'medium',
                    'needs_review' => false,
                    'engine' => 'legacy_kb',
                    'direct_answer' => $legacy['answer'] ?? null,
                    'cache_hit' => false,
                    'debug' => [
                        'attempted_queries' => $attempts->pluck('query')->values()->all(),
                        'best_score' => 0.85,
                        'matched_tokens' => [],
                        'accepted_reason' => 'legacy_fallback',
                    ],
                ];

                $this->cacheService->put($cacheKey, $response, (int) config('vini.search.cache_ttl_seconds', 86400));

                return $response;
            }

            return [
                'found' => false,
                'context' => '',
                'sources' => [],
                'score' => 0.0,
                'confidence' => 'low',
                'needs_review' => true,
                'engine' => $this->detectEngine(),
                'cache_hit' => false,
                'debug' => [
                    'attempted_queries' => $attempts->pluck('query')->values()->all(),
                    'best_score' => 0.0,
                    'matched_tokens' => [],
                    'accepted_reason' => 'no_result',
                ],
            ];
        }

        $context = $this->trimContext(
            $accepted
                ->take((int) config('vini.search.max_results', 5))
                ->map(fn (array $row) => $this->buildContextChunk($row))
                ->implode("\n\n---\n\n"),
            (int) config('vini.search.context_token_limit', 1500)
        );

        $response = [
            'found' => true,
            'context' => htmlspecialchars($context, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'sources' => $accepted->take((int) config('vini.search.max_results', 5))->map(fn (array $row) => [
                'title' => 'Question #'.$row['id'],
                'url' => $row['url'],
                'domain' => 'local_question_bank',
                'model' => class_basename($row['model']),
                'id' => $row['id'],
                'score' => round((float) $row['score'], 2),
            ])->values()->all(),
            'score' => (float) $top['score'],
            'confidence' => (string) ($top['confidence'] ?? 'medium'),
            'needs_review' => (bool) ($top['needs_review'] ?? false),
            'engine' => $this->detectEngine(),
            'direct_answer' => $top['direct_answer'],
            'cache_hit' => false,
            'debug' => [
                'attempted_queries' => $attempts->pluck('query')->values()->all(),
                'best_score' => (float) $top['score'],
                'matched_tokens' => $top['matched_tokens'] ?? [],
                'accepted_reason' => $top['accepted_reason'] ?? 'accepted',
            ],
        ];

        $this->cacheService->put($cacheKey, $response, (int) config('vini.search.cache_ttl_seconds', 86400));

        return $response;
    }

    protected function buildSearchAttempts(string $query, array $entityData): Collection
    {
        $normalized = (string) ($entityData['normalized_query'] ?? $this->cacheService->normalize($query));
        $stripped = $this->stripWeakStopwords($normalized);
        $rewrites = collect($entityData['rewrites'] ?? [])->filter();
        $looseTokens = $this->extractImportantTokens(implode(' ', array_filter([$query, $normalized, $stripped, $rewrites->implode(' ')])));
        $looseQueries = $this->buildLooseQueries($looseTokens);

        return collect([
            ['label' => 'original', 'query' => trim($query)],
            ['label' => 'normalized', 'query' => $normalized],
            ['label' => 'stripped', 'query' => $stripped],
        ])->merge($rewrites->map(fn (string $rewrite) => ['label' => 'rewrite', 'query' => $rewrite]))
            ->merge($looseQueries->map(fn (string $loose) => ['label' => 'loose', 'query' => $loose]))
            ->filter(fn (array $attempt) => $attempt['query'] !== '')
            ->unique(fn (array $attempt) => $attempt['query'])
            ->values();
    }

    protected function stripWeakStopwords(string $query): string
    {
        $weakStopwords = [
            'ka', 'ki', 'ke', 'ko', 'me', 'mein', 'hai', 'h', 'hn',
            'kya', 'kise', 'kaun', 'kon', 'btao', 'batao', 'bata',
        ];

        return collect(preg_split('/\s+/u', $query) ?: [])
            ->filter(fn (string $token) => $token !== '' && ! in_array($token, $weakStopwords, true))
            ->implode(' ');
    }

    protected function buildLooseQueries(Collection $tokens): Collection
    {
        $tokens = $tokens->take(6)->values();
        if ($tokens->isEmpty()) {
            return collect();
        }

        $spaceQuery = $tokens->implode(' ');
        $orQuery = $tokens->implode(' OR ');

        return collect([$spaceQuery, $orQuery])->filter()->values();
    }

    protected function performSearchPass(Collection $attempts, ?User $user, array $options, bool $applyExamFilter): Collection
    {
        $results = collect();

        foreach ($attempts as $attempt) {
            $results = $results->merge($this->searchModels(
                (string) ($attempt['query'] ?? ''),
                $user,
                $options,
                $applyExamFilter,
                (string) ($attempt['label'] ?? 'original')
            ));
        }

        return $results;
    }

    protected function shouldRetryWithoutExamFilter(Collection $results, ?User $user, float $threshold): bool
    {
        if (! $user?->selected_exam_id) {
            return false;
        }

        $top = $results->sortByDesc('score')->first();

        return ! $top || ! ($top['accepted'] ?? false) || (float) ($top['score'] ?? 0) < $threshold;
    }

    protected function finalizeResults(Collection $results): Collection
    {
        return $results
            ->groupBy(fn (array $row) => $row['model'].':'.$row['id'])
            ->map(function (Collection $group) {
                return $group->sort(function (array $left, array $right) {
                    return $this->compareRows($left, $right);
                })->first();
            })
            ->sort(function (array $left, array $right) {
                return $this->compareRows($left, $right);
            })
            ->take((int) config('vini.search.max_results', 5))
            ->values();
    }

    protected function compareRows(array $left, array $right): int
    {
        $comparisons = [
            ($right['accepted'] ?? false) <=> ($left['accepted'] ?? false),
            ($right['score'] ?? 0) <=> ($left['score'] ?? 0),
            ($right['exact_phrase_match'] ?? false) <=> ($left['exact_phrase_match'] ?? false),
            ($right['entity_match_count'] ?? 0) <=> ($left['entity_match_count'] ?? 0),
            ($right['is_active'] ?? false) <=> ($left['is_active'] ?? false),
            ($right['created_timestamp'] ?? 0) <=> ($left['created_timestamp'] ?? 0),
        ];

        foreach ($comparisons as $comparison) {
            if ($comparison !== 0) {
                return $comparison > 0 ? 1 : -1;
            }
        }

        return 0;
    }

    protected function searchModels(string $query, ?User $user, array $options, bool $applyExamFilter = true, string $attemptLabel = 'original'): Collection
    {
        if (! method_exists(Question::class, 'search') && ! method_exists(TaxonomyQuestion::class, 'search')) {
            return collect();
        }

        $max = (int) ($options['max_results'] ?? config('vini.search.max_results', 5));
        $examId = $applyExamFilter ? $user?->selected_exam_id : null;
        $rawResults = collect()
            ->merge($this->runScoutRawSearch(Question::class, $query, $max, $examId, $attemptLabel))
            ->merge($this->runScoutRawSearch(TaxonomyQuestion::class, $query, $max, $examId, $attemptLabel));

        if ($rawResults->isNotEmpty()) {
            return $rawResults;
        }

        return collect()
            ->merge($this->runScoutSearch(Question::class, $query, $max, $examId, $attemptLabel))
            ->merge($this->runScoutSearch(TaxonomyQuestion::class, $query, $max, $examId, $attemptLabel));
    }

    protected function runScoutRawSearch(string $modelClass, string $query, int $max, ?int $examId = null, string $attemptLabel = 'original'): Collection
    {
        if (! method_exists($modelClass, 'search')) {
            return collect();
        }

        $driver = $this->detectEngine();
        if (! in_array($driver, ['meilisearch', 'typesense'], true)) {
            return collect();
        }

        try {
            $builder = $modelClass::search($query)->take($max);

            if ($examId && method_exists($builder, 'where')) {
                $builder->where('exam_id', $examId);
            }

            if ($driver === 'meilisearch') {
                $builder->options(['showRankingScore' => true]);
            }

            $raw = $builder->raw();

            return $this->hydrateRawScoutHits($modelClass, is_array($raw) ? $raw : [], $query, $attemptLabel);
        } catch (\Throwable) {
            return collect();
        }
    }

    protected function runScoutSearch(string $modelClass, string $query, int $max, ?int $examId = null, string $attemptLabel = 'original'): Collection
    {
        if (! method_exists($modelClass, 'search')) {
            return collect();
        }

        try {
            $builder = $modelClass::search($query);
            if ($examId && method_exists($builder, 'where')) {
                $builder->where('exam_id', $examId);
            }

            return collect($builder->take($max)->get())
                ->map(fn (Model $model) => $this->mapResult($model, $query, $attemptLabel))
                ->values();
        } catch (\Throwable) {
            return collect();
        }
    }

    protected function hydrateRawScoutHits(string $modelClass, array $raw, string $query, string $attemptLabel): Collection
    {
        $hits = collect($raw['hits'] ?? []);
        if ($hits->isEmpty()) {
            return collect();
        }

        $ids = $hits
            ->map(fn (array $hit) => (string) ($hit['id'] ?? data_get($hit, 'document.id', '')))
            ->filter()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        $models = $this->loadScoutModelsByIds($modelClass, $ids);

        return $hits->map(function (array $hit) use ($models, $query, $attemptLabel) {
            $id = (string) ($hit['id'] ?? data_get($hit, 'document.id', ''));
            $model = $models->get($id);

            if (! $model instanceof Model) {
                return null;
            }

            return $this->mapResult($model, $query, $attemptLabel, $hit);
        })->filter()->values();
    }

    protected function loadScoutModelsByIds(string $modelClass, Collection $ids): Collection
    {
        if ($modelClass === Question::class) {
            return Question::query()
                ->with(['exam:id,name', 'subject:id,name', 'topic:id,name'])
                ->whereKey($ids->all())
                ->get()
                ->keyBy(fn (Question $question) => (string) $question->getKey());
        }

        if ($modelClass === TaxonomyQuestion::class) {
            return TaxonomyQuestion::query()
                ->with(['categoryTopic.masterTopic.subject.exam'])
                ->whereKey($ids->all())
                ->get()
                ->keyBy(fn (TaxonomyQuestion $question) => (string) $question->getKey());
        }

        return collect();
    }

    protected function mapResult(Model $model, string $query, string $attemptLabel, ?array $hit = null): array
    {
        $payload = $this->parsePayload($model);
        $questionText = trim((string) ($model->question_text ?? ''));
        $questionHi = trim((string) ($payload['question_text_hi'] ?? ''));
        $questionEn = trim((string) ($payload['question_text_en'] ?? ''));
        $explanation = trim((string) ($model->explanation ?? $payload['explanation'] ?? $payload['explanation_en'] ?? ''));
        $explanationHi = trim((string) ($payload['explanation_hi'] ?? ''));
        $answerHint = trim((string) ($payload['answer'] ?? $payload['correct_answer'] ?? $payload['correct_option'] ?? ''));
        $subject = $model instanceof Question
            ? (string) ($model->subject?->name ?? '')
            : (string) ($model->categoryTopic?->masterTopic?->subject?->name ?? '');
        $topic = $model instanceof Question
            ? (string) ($model->topic?->name ?? '')
            : (string) ($model->categoryTopic?->masterTopic?->name ?? '');
        $exam = $model instanceof Question
            ? (string) ($model->exam?->name ?? '')
            : (string) ($model->categoryTopic?->masterTopic?->subject?->exam?->name ?? '');
        $categorySlug = (string) ($payload['category_slug'] ?? '');
        $options = $this->collectOptions($payload);

        $searchDocument = $this->buildSearchDocumentText([
            $questionText,
            $questionEn,
            $questionHi,
            $explanation,
            $explanationHi,
            $answerHint,
            $subject,
            $topic,
            $exam,
            $categorySlug,
            implode(' ', $options),
        ]);

        $evaluation = $this->evaluateAcceptance($query, $searchDocument, $hit);

        return [
            'model' => $model::class,
            'id' => $model->getKey(),
            'question_text' => $questionText !== '' ? $questionText : ($questionEn !== '' ? $questionEn : $questionHi),
            'question_text_en' => $questionEn,
            'question_text_hi' => $questionHi,
            'explanation' => $explanation,
            'explanation_hi' => $explanationHi,
            'answer_hint' => $answerHint,
            'options' => $options,
            'subject' => $subject,
            'topic' => $topic,
            'exam' => $exam,
            'category_slug' => $categorySlug,
            'text' => $searchDocument,
            'score' => $evaluation['score'],
            'engine_score' => $evaluation['engine_score'],
            'matched_tokens' => $evaluation['matched_tokens'],
            'token_match_count' => $evaluation['token_match_count'],
            'entity_match_count' => $evaluation['entity_match_count'],
            'exact_phrase_match' => $evaluation['exact_phrase_match'],
            'accepted' => $evaluation['accepted'],
            'accepted_reason' => $evaluation['accepted_reason'],
            'confidence' => $evaluation['confidence'],
            'needs_review' => $evaluation['needs_review'],
            'url' => null,
            'is_active' => (bool) ($model->is_active ?? $payload['is_active'] ?? false),
            'created_timestamp' => method_exists($model, 'getAttribute') && $model->getAttribute('created_at')
                ? strtotime((string) $model->getAttribute('created_at')) ?: 0
                : 0,
            'direct_answer' => $explanation !== '' ? $explanation : $answerHint,
            'attempt' => $attemptLabel,
        ];
    }

    protected function parsePayload(Model $model): array
    {
        $payload = $model->payload ?? [];

        if (is_string($payload)) {
            $decoded = json_decode($payload, true);

            return is_array($decoded) ? $decoded : [];
        }

        return is_array($payload) ? $payload : [];
    }

    protected function collectOptions(array $payload): array
    {
        $keys = [
            'option_a', 'option_b', 'option_c', 'option_d',
            'option_a_en', 'option_b_en', 'option_c_en', 'option_d_en',
            'option_a_hi', 'option_b_hi', 'option_c_hi', 'option_d_hi',
        ];

        return collect($keys)
            ->map(fn (string $key) => trim((string) ($payload[$key] ?? '')))
            ->filter()
            ->values()
            ->all();
    }

    protected function buildSearchDocumentText(array $parts): string
    {
        return mb_strtolower(implode(' ', array_filter($parts, fn ($value) => trim((string) $value) !== '')), 'UTF-8');
    }

    protected function evaluateAcceptance(string $query, string $searchDocument, ?array $hit = null): array
    {
        $threshold = (float) config('vini.search.threshold', 0.5);
        $queryTokens = $this->extractImportantTokens($query);
        $matchedTokens = $queryTokens->filter(fn (string $token) => str_contains($searchDocument, $token))->values();
        $strongEntityMatches = $matchedTokens->filter(fn (string $token) => in_array($token, $this->strongEntityTokens, true))->values();
        $normalizedQuery = trim($this->stripWeakStopwords($this->cacheService->normalize($query)));
        $engineScore = $this->normalizeEngineScore($hit ?? []);
        $lexicalScore = $this->score($normalizedQuery !== '' ? $normalizedQuery : $query, $searchDocument);
        $baseScore = max($engineScore, $lexicalScore);
        $exactPhraseMatch = $normalizedQuery !== '' && str_contains($searchDocument, $normalizedQuery);
        $acceptedReason = 'weak_match';
        $accepted = false;
        $confidence = 'low';
        $needsReview = true;
        $score = $baseScore;

        if ($engineScore >= $threshold) {
            $accepted = true;
            $acceptedReason = 'engine_threshold';
            $confidence = $engineScore >= 0.7 ? 'high' : 'medium';
            $needsReview = $engineScore < 0.5;
            $score = max($score, $engineScore);
        } elseif ($exactPhraseMatch) {
            $accepted = true;
            $acceptedReason = 'exact_phrase_match';
            $confidence = 'high';
            $needsReview = false;
            $score = max($score, 0.9);
        } elseif ($strongEntityMatches->isNotEmpty() && $matchedTokens->count() >= 2) {
            $accepted = true;
            $acceptedReason = 'entity_and_token_match';
            $confidence = 'medium';
            $needsReview = false;
            $score = max($score, 0.84);
        } elseif ($matchedTokens->count() >= 2) {
            $accepted = true;
            $acceptedReason = 'token_match';
            $confidence = 'medium';
            $needsReview = false;
            $score = max($score, 0.72);
        } elseif ($strongEntityMatches->isNotEmpty()) {
            $accepted = true;
            $acceptedReason = 'strong_entity_match';
            $confidence = 'medium';
            $needsReview = false;
            $score = max($score, 0.62);
        } elseif ($matchedTokens->count() === 1) {
            $score = max($score, 0.35);
        }

        return [
            'accepted' => $accepted,
            'accepted_reason' => $acceptedReason,
            'confidence' => $confidence,
            'needs_review' => $needsReview,
            'score' => round(max(0, min(1, $score)), 4),
            'engine_score' => round(max(0, min(1, $engineScore)), 4),
            'matched_tokens' => $matchedTokens->all(),
            'token_match_count' => $matchedTokens->count(),
            'entity_match_count' => $strongEntityMatches->count(),
            'exact_phrase_match' => $exactPhraseMatch,
        ];
    }

    protected function extractImportantTokens(string $query): Collection
    {
        $tokens = preg_split('/\s+/u', mb_strtolower(trim($query), 'UTF-8')) ?: [];
        $weakStopwords = [
            'ka', 'ki', 'ke', 'ko', 'me', 'mein', 'hai', 'h', 'hn',
            'kya', 'kise', 'kaun', 'kon', 'btao', 'batao', 'bata',
        ];

        return collect($tokens)
            ->map(fn (string $token) => trim($token))
            ->filter(fn (string $token) => $token !== '' && ! in_array($token, $weakStopwords, true))
            ->values();
    }

    protected function buildContextChunk(array $row): string
    {
        $lines = [
            'Question: '.$row['question_text'],
        ];

        if (($row['question_text_en'] ?? '') !== '' && $row['question_text_en'] !== $row['question_text']) {
            $lines[] = 'Question EN: '.$row['question_text_en'];
        }

        if (($row['question_text_hi'] ?? '') !== '') {
            $lines[] = 'Question HI: '.$row['question_text_hi'];
        }

        if (($row['answer_hint'] ?? '') !== '') {
            $lines[] = 'Correct Answer: '.$row['answer_hint'];
        }

        if (! empty($row['options'] ?? [])) {
            $lines[] = 'Options: '.implode(' | ', $row['options']);
        }

        if (($row['explanation'] ?? '') !== '') {
            $lines[] = 'Explanation: '.$row['explanation'];
        }

        if (($row['explanation_hi'] ?? '') !== '') {
            $lines[] = 'Explanation HI: '.$row['explanation_hi'];
        }

        if (($row['category_slug'] ?? '') !== '') {
            $lines[] = 'Category: '.$row['category_slug'];
        }

        if (($row['subject'] ?? '') !== '') {
            $lines[] = 'Subject: '.$row['subject'];
        }

        if (($row['topic'] ?? '') !== '') {
            $lines[] = 'Topic: '.$row['topic'];
        }

        if (($row['exam'] ?? '') !== '') {
            $lines[] = 'Exam: '.$row['exam'];
        }

        return implode("\n", $lines);
    }

    protected function normalizeEngineScore(array $hit): float
    {
        if (isset($hit['_rankingScore']) && is_numeric($hit['_rankingScore'])) {
            return round(max(0, min(1, (float) $hit['_rankingScore'])), 4);
        }

        $textMatch = $hit['text_match'] ?? data_get($hit, 'text_match_info.score');
        if (is_numeric($textMatch)) {
            $value = (float) $textMatch;

            if ($value > 1) {
                $value = $value / 1000000;
            }

            return round(max(0, min(1, $value)), 4);
        }

        return 0.0;
    }

    protected function score(string $query, string $haystack): float
    {
        if ($haystack === '' || trim($query) === '') {
            return 0.0;
        }

        similar_text($query, $haystack, $similarity);
        $queryTokens = $this->extractImportantTokens($query);
        $matched = $queryTokens->filter(fn (string $token) => str_contains($haystack, $token))->count();
        $overlap = $queryTokens->isEmpty() ? 0.0 : ($matched / $queryTokens->count());

        return round(min(1, (($similarity / 100) * 0.35) + ($overlap * 0.65)), 4);
    }

    protected function trimContext(string $context, int $tokenLimit): string
    {
        $words = preg_split('/\s+/u', trim($context)) ?: [];
        $maxWords = max(1, (int) floor($tokenLimit / 1.3));
        if (count($words) <= $maxWords) {
            return $context;
        }

        return implode(' ', array_slice($words, 0, $maxWords));
    }

    protected function detectEngine(): string
    {
        $driver = (string) config('scout.driver', '');

        return in_array($driver, ['meilisearch', 'typesense'], true) ? $driver : 'unknown';
    }
}
