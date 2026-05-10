<?php

namespace App\Services\Vini;

use App\Models\User;
use App\Models\ViniFaqCache;
use App\Models\ViniReviewQueue;
use App\Services\AnalyticsService;
use App\Services\CoachRecommendationService;
use App\Services\ExamCatalogBridgeService;
use App\Services\PlatformSettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ViniOrchestratorService
{
    public function __construct(
        protected ViniClassifierService $classifierService,
        protected ViniGeminiService $geminiService,
        protected ViniKnowledgeSearchService $knowledgeSearchService,
        protected ViniCreditService $creditService,
        protected ViniCacheService $cacheService,
        protected ViniLogService $logService,
        protected ViniMemoryService $memoryService,
        protected ViniQueryDecomposerService $queryDecomposerService,
        protected ViniPersonalizedStudyService $personalizedStudyService,
        protected ViniSafetyService $safetyService,
        protected PlatformSettingsService $platformSettingsService,
        protected AnalyticsService $analyticsService,
        protected CoachRecommendationService $coachRecommendationService,
        protected ExamCatalogBridgeService $examCatalogBridge,
    ) {
    }

    public function handle(string $message, User $user, ?string $sessionId = null): array
    {
        return $this->handleWithRequestId($message, $user, $sessionId, null);
    }

    public function handleWithRequestId(string $message, User $user, ?string $sessionId = null, ?string $requestId = null, array $options = []): array
    {
        $startedAt = microtime(true);
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }

        $message = trim($message);
        $requestId = $requestId ?: (string) Str::uuid();
        $sessionId = $sessionId ?: (string) Str::uuid();

        if ($message === '' || mb_strlen($message) < 1 || mb_strlen($message) > 2000) {
            return $this->errorResponse('Message invalid hai. 1 se 2000 characters ke beech message bhejiye.', $requestId, $sessionId);
        }

        if (! $this->isFeatureEnabled($user)) {
            return $this->errorResponse('Abhi Vini AI available nahi hai. Kripya thodi der baad dobara try karein.', $requestId, $sessionId);
        }

        $safeMessage = $this->safetyService->redactPII($message);
        $userContext = $this->buildUserContext($user);
        $classification = $this->classifierService->classify($safeMessage, $userContext);
        $routingIntent = $this->resolveRoutingIntent($classification);
        $subquestions = $this->queryDecomposerService->decompose($safeMessage);

        $response = match ($routingIntent) {
            'APP_FEATURE' => $this->handleAppFeature($safeMessage),
            'PERSONALIZED_STUDY' => $this->handlePersonalized($safeMessage, $user, $userContext),
            'OFF_TOPIC' => $this->handleOffTopic(),
            default => $this->handleKnowledgeOrGemini($safeMessage, $subquestions, $classification, $user),
        };

        $response['meta']['cache_hit'] = (bool) ($response['meta']['cache_hit'] ?? false);
        $response['meta']['intent'] = $classification['intent'];
        $response['session_id'] = $sessionId;
        $response['request_id'] = $requestId;
        $response['message'] = $this->safetyService->sanitizeResponse((string) ($response['message'] ?? ''));

        if (($response['type'] ?? 'final') !== 'error') {
            $this->memoryService->addTurn($sessionId, $safeMessage, $response['message'], [
                'intent' => $classification['intent'],
                'request_id' => $requestId,
            ]);
            $this->cacheService->storeLastResponse($user->id, $sessionId, $response);
        }

        if (($response['meta']['needs_review'] ?? false) && (bool) config('vini.review.enabled', true)) {
            $this->enqueueReview($user, $safeMessage, $response);
        }

        $this->logService->dispatch($user, [
            'session_id' => $sessionId,
            'request_id' => $requestId,
            'raw_query_hash' => hash('sha256', $safeMessage),
            'message_preview' => config('vini.logging.debug_preview') ? mb_substr($safeMessage, 0, 80) : null,
            'classified_intent' => $classification['intent'],
            'grounding_used' => (bool) ($response['meta']['grounding_used'] ?? false),
            'cache_hit' => (bool) ($response['meta']['cache_hit'] ?? false),
            'credits_used' => (int) ($response['credits_used'] ?? 0),
            'confidence' => $response['meta']['confidence'] ?? 'low',
            'answer_basis' => $response['meta']['answer_basis'] ?? 'rule',
            'classifier_miss' => (bool) ($response['meta']['classifier_miss'] ?? false),
            'free_clarification_used' => (bool) ($response['meta']['free_clarification_used'] ?? false),
            'needs_review' => (bool) ($response['meta']['needs_review'] ?? false),
            'processing_time_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'error_code' => $response['type'] === 'error' ? 'orchestrator_error' : null,
        ]);

        return $response;
    }

    public function shouldQueue(string $message, User $user, ?string $sessionId = null): bool
    {
        $classification = $this->classifierService->classify($message, $this->buildUserContext($user));
        $routingIntent = $this->resolveRoutingIntent($classification);
        if (in_array($routingIntent, ['APP_FEATURE', 'PERSONALIZED_STUDY', 'OFF_TOPIC'], true)) {
            return false;
        }

        $cacheKey = $classification['intent'] === 'CURRENT_AFFAIRS' || ($classification['needs_grounding'] ?? false)
            ? $this->cacheService->currentKey($message)
            : $this->cacheService->subjectKey($user->selected_exam_id, $message);

        return $this->cacheService->get($cacheKey) === null;
    }

    protected function handleAppFeature(string $message): array
    {
        $normalized = $this->cacheService->normalize($message);
        $hash = hash('sha256', $normalized);
        $faq = null;

        if (Schema::hasTable('vini_faq_cache')) {
            $faq = ViniFaqCache::query()->where('normalized_query_hash', $hash)->where('is_active', true)->first();
        }

        if ($faq) {
            $faq->increment('hit_count');

            return $this->baseResponse($faq->answer.' – Vini Ma’am 😊', 'final', 0, 'app_faq', 'high', false);
        }

        $messageText = match (true) {
            str_contains($normalized, 'login') => 'Login issue ke liye pehle phone/email aur password dobara check kijiye. Agar OTP ya password reset issue ho, app ke reset option se retry kijiye.',
            str_contains($normalized, 'payment') => 'Payment failed ho to app ko refresh karke order history check kijiye. Agar amount debit hua hai to kuch time wait karke status dobara verify kijiye.',
            str_contains($normalized, 'mock test') => 'Mock test dene ke liye app me Mocks section open kijiye, test select kijiye aur Start par tap kijiye.',
            str_contains($normalized, 'upgrade') || str_contains($normalized, 'plan') => 'Plan upgrade ke liye upgrade/plans section open kijiye aur apna suitable plan select kijiye.',
            default => 'App se related help ke liye aap login, payment, mock test, subscription, plan upgrade, ya PDF/download ke baare me poochh sakte hain.',
        };

        return $this->baseResponse($messageText.' – Vini Ma’am 😊', 'final', 0, 'app_faq', 'high', false);
    }

    protected function handlePersonalized(string $message, User $user, array $userContext): array
    {
        $payload = $this->personalizedStudyService->answer($message, $user, $userContext);

        return array_merge($this->baseResponse(
            $payload['message'],
            $payload['type'] ?? 'final',
            0,
            'app_intelligence',
            $payload['meta']['confidence'] ?? 'medium',
            false
        ), [
            'meta' => array_merge($this->defaultMeta(), $payload['meta'] ?? []),
        ]);
    }

    protected function handleOffTopic(): array
    {
        return $this->baseResponse(
            'Main sirf exam preparation se jude sawaalon mein help kar sakti hoon 😊 Aap subject doubt, current affairs, mock test ya study plan se related sawaal poochhiye.',
            'off_topic',
            0,
            'rule',
            'high',
            false
        );
    }

    protected function handleKnowledgeOrGemini(string $message, array $subquestions, array $classification, User $user): array
    {
        $grounding = $classification['intent'] === 'CURRENT_AFFAIRS' || (bool) ($classification['needs_grounding'] ?? false);
        $cacheKey = $grounding
            ? $this->cacheService->currentKey($message)
            : $this->cacheService->subjectKey($user->selected_exam_id, $message);

        $cached = $this->cacheService->get($cacheKey);
        if (is_array($cached)) {
            $cached['meta']['cache_hit'] = true;

            return $cached;
        }

        try {
            return $this->cacheService->lock($cacheKey, (int) config('vini.cache.lock_seconds', 10))
                ->block(3, function () use ($message, $subquestions, $classification, $user, $cacheKey, $grounding) {
                    $cached = $this->cacheService->get($cacheKey);
                    if (is_array($cached)) {
                        $cached['meta']['cache_hit'] = true;

                        return $cached;
                    }

                    if (! $grounding) {
                        $search = $this->knowledgeSearchService->search($subquestions[0] ?? $message, $user);

                        if (($search['found'] ?? false) && filled($search['direct_answer'] ?? null) && (float) ($search['score'] ?? 0) >= 0.8) {
                            $response = $this->baseResponse(
                                trim((string) $search['direct_answer']).' – Vini Ma’am 😊',
                                'final',
                                0,
                                'retrieved_context',
                                'high',
                                false,
                                $search['sources'] ?? []
                            );

                            $this->cacheService->put($cacheKey, $response, (int) config('vini.cache.subject_ttl', 604800));

                            return $response;
                        }

                        return $this->geminiSubjectAnswer($message, $search, $user, $classification['intent'], $cacheKey);
                    }

                    return $this->geminiGroundedAnswer($message, $user, $classification['intent'], $cacheKey);
                });
        } catch (\Throwable) {
            return $this->errorResponse('Abhi Vini AI answer generate nahi kar paayi. Kripya thodi der baad dobara try karein.', null, null);
        }
    }

    protected function geminiSubjectAnswer(string $message, array $search, User $user, string $intent, string $cacheKey): array
    {
        $gate = $this->canCallGemini($user);
        if (! $gate['allowed']) {
            return $this->noGeminiBudgetResponse($gate['reason'] ?? 'credits');
        }

        $cost = (int) config('vini.credits.cost_per_gemini_call', 1);
        $deducted = false;

        if (! $gate['allow_only_clarification']) {
            $this->creditService->deduct($user, $cost);
            $deducted = true;
        }

        try {
            $prompt = str_replace(
                ['{retrieved_context}', '{message}'],
                [$search['context'] ?? 'No strong context found.', $this->safetyService->sanitizeForPrompt($message)],
                <<<'PROMPT'
You are Vini Ma’am, an exam-prep teacher for Indian government exams.

Rules:
- Answer in simple Hinglish.
- Use only the provided context when it is relevant.
- If context is insufficient, say uncertainty clearly.
- Do not invent facts.
- For math, use Markdown/LaTeX.
- Return valid JSON only.
- Escape LaTeX backslashes as double backslashes.

<context>
<![CDATA[
{retrieved_context}
]]>
</context>

<student_question>
{message}
</student_question>

Return JSON:
{
  "type": "final|clarification|off_topic",
  "message": "...",
  "confidence": "high|medium|low",
  "needs_review": false,
  "sources": []
}
PROMPT
            );

            $result = $this->geminiService->ask($prompt, ['grounding' => false]);

            return $this->finalizeGeminiResponse(
                $result,
                $user,
                $cost,
                $deducted,
                $gate['allow_only_clarification'],
                'gemini_general',
                $intent,
                $cacheKey,
                ! ($search['found'] ?? false),
                false,
                $message
            );
        } catch (\Throwable) {
            if ($deducted) {
                $this->creditService->refund($user, $cost);
            }

            return $this->errorResponse('Abhi Vini AI answer generate nahi kar paayi. Kripya thodi der baad dobara try karein.', null, null);
        }
    }

    protected function geminiGroundedAnswer(string $message, User $user, string $intent, string $cacheKey): array
    {
        $gate = $this->canCallGemini($user);
        if (! $gate['allowed']) {
            return $this->noGeminiBudgetResponse($gate['reason'] ?? 'credits');
        }

        $cost = (int) config('vini.credits.cost_per_gemini_call', 1);
        $deducted = false;

        if (! $gate['allow_only_clarification']) {
            $this->creditService->deduct($user, $cost);
            $deducted = true;
        }

        try {
            $prompt = str_replace('{message}', $this->safetyService->sanitizeForPrompt($message), <<<'PROMPT'
You are Vini Ma’am, an exam-prep teacher.

Student asked:
{message}

Rules:
- Answer in simple Hinglish.
- Use Google Search grounding.
- Prefer official government/exam-board sources for exam/government facts.
- For current facts, include source metadata if available.
- If sources are weak/missing, say confidence is low.
- Do not predict winners/future outcomes.
- Do not answer entertainment/shopping/vehicle specs unless clearly exam-current-affairs related.
- Return a fenced JSON block if possible:

```json
{
  "type": "final|clarification|off_topic",
  "message": "...",
  "confidence": "high|medium|low",
  "needs_review": false,
  "sources": [
    {"title":"...", "url":"...", "domain":"...", "published_at":"..."}
  ]
}
```
PROMPT
            );

            $result = $this->geminiService->ask($prompt, ['grounding' => true]);

            return $this->finalizeGeminiResponse(
                $result,
                $user,
                $cost,
                $deducted,
                $gate['allow_only_clarification'],
                'grounded_search',
                $intent,
                $cacheKey,
                false,
                true,
                $message
            );
        } catch (\Throwable) {
            if ($deducted) {
                $this->creditService->refund($user, $cost);
            }

            return $this->errorResponse('Abhi Vini AI answer generate nahi kar paayi. Kripya thodi der baad dobara try karein.', null, null);
        }
    }

    protected function finalizeGeminiResponse(
        array $result,
        User $user,
        int $cost,
        bool $deducted,
        bool $allowOnlyClarification,
        string $basis,
        string $intent,
        string $cacheKey,
        bool $weakContext = false,
        bool $groundingUsed = false,
        string $messageForChain = ''
    ): array {
        $type = (string) ($result['type'] ?? 'final');
        $freeClarificationUsed = false;
        $classifierMiss = false;

        if ($type === 'off_topic') {
            if ($deducted) {
                $this->creditService->refund($user, $cost);
            }

            return $this->baseResponse(
                'Main sirf exam preparation se jude sawaalon mein help kar sakti hoon 😊 Aap subject doubt, current affairs, mock test ya study plan se related sawaal poochhiye.',
                'off_topic',
                0,
                'rule',
                'high',
                false,
                [],
                false,
                false,
                true
            );
        }

        if ($allowOnlyClarification && $type !== 'clarification') {
            return $this->baseResponse(
                'Abhi aapke paas AI coins nahi hain. Premium plan upgrade karein ya coins add kijiye.',
                'clarification',
                0,
                'rule',
                'medium',
                false
            );
        }

        $chainStatus = $this->registerClarificationStep($user, $messageForChain, $type);
        if (($chainStatus['blocked'] ?? false) === true) {
            if ($deducted) {
                $this->creditService->refund($user, $cost);
            }

            return $this->baseResponse(
                'Clarification limit abhi is question ke liye complete ho chuki hai. Agla jawab credit ke saath hi continue hoga.',
                'clarification',
                0,
                'rule',
                'medium',
                false
            );
        }

        if ($type === 'clarification' && $this->hasFreeClarificationRemaining($user)) {
            $freeClarificationUsed = true;
            $this->incrementFreeClarificationCounter($user);
            if ($deducted) {
                $this->creditService->refund($user, $cost);
            }
            $deducted = false;
        }

        $sources = $this->prioritizeSources((array) ($result['sources'] ?? []));
        [$confidence, $notes] = $this->applyGroundedSourcePolicy(
            (string) ($result['confidence'] ?? 'low'),
            $sources,
            $intent,
            $groundingUsed,
            $weakContext
        );

        $needsReview = (bool) ($result['needs_review'] ?? false)
            || $weakContext
            || ($groundingUsed && empty($sources))
            || $confidence === 'low';

        $message = trim((string) ($result['message'] ?? ''));
        foreach ($notes as $note) {
            if (! str_contains($message, $note)) {
                $message .= "\n\n".$note;
            }
        }

        if ($confidence === 'low' && ! str_contains($message, 'low confidence mark')) {
            $message .= "\n\nIs answer ko low confidence mark kar rahi hoon kyunki verified context/source strong nahi mila.";
        }

        $response = $this->baseResponse(
            trim($message).' – Vini Ma’am 😊',
            $type,
            $deducted ? $cost : 0,
            $basis,
            $confidence,
            $groundingUsed,
            $sources,
            false,
            $needsReview,
            $classifierMiss,
            $freeClarificationUsed
        );

        $ttl = $groundingUsed
            ? $this->cacheService->currentTtl($messageForChain ?: $message)
            : (int) config('vini.cache.subject_ttl', 604800);

        $this->cacheService->put($cacheKey, $response, $ttl);

        return $response;
    }

    protected function enqueueReview(User $user, string $message, array $response): void
    {
        ViniReviewQueue::query()->create([
            'user_id' => $user->id,
            'request_id' => $response['request_id'],
            'session_id' => $response['session_id'],
            'query_hash' => hash('sha256', $message),
            'message_preview' => mb_substr($message, 0, 100),
            'generated_answer' => $response['message'],
            'intent' => $response['meta']['intent'] ?? 'unknown',
            'confidence' => $response['meta']['confidence'] ?? 'low',
            'answer_basis' => $response['meta']['answer_basis'] ?? 'unknown',
            'sources' => $response['meta']['sources'] ?? [],
            'reason' => $this->reviewReason($response),
            'status' => 'pending',
        ]);
    }

    protected function noGeminiBudgetResponse(string $reason): array
    {
        if ($reason === 'limit') {
            return $this->baseResponse(
                'Aap aaj ki limit ke saare sawaal poochh chuke hain. Kal naye quota ke saath aaiye.',
                'error',
                0,
                'rule',
                'medium',
                false
            );
        }

        return $this->baseResponse(
            'Apke paas AI coins nahi hain aur free clarification bhi use ho chuki hai.',
            'error',
            0,
            'rule',
            'medium',
            false
        );
    }

    protected function canCallGemini(User $user): array
    {
        $limitKey = sprintf('vini:daily_calls:%d:%s', $user->id, now()->toDateString());
        $limit = (int) $this->platformSettingsService->get('vini.daily_api_limit', config('vini.limits.daily_api_limit', 5));
        $lockKey = sprintf('vini:daily_calls:lock:%d:%s', $user->id, now()->toDateString());

        return Cache::lock($lockKey, 3)->block(1, function () use ($limitKey, $limit, $user) {
            $count = $this->counterValue($limitKey);
            if ($count >= $limit) {
                return ['allowed' => false, 'allow_only_clarification' => false, 'reason' => 'limit'];
            }

            if ($this->creditService->hasEnough($user, (int) config('vini.credits.cost_per_gemini_call', 1))) {
                $this->incrementCounterUntilEndOfDay($limitKey);

                return ['allowed' => true, 'allow_only_clarification' => false, 'reason' => 'ok'];
            }

            if ($this->hasFreeClarificationRemaining($user)) {
                $this->incrementCounterUntilEndOfDay($limitKey);

                return ['allowed' => true, 'allow_only_clarification' => true, 'reason' => 'clarification_only'];
            }

            return ['allowed' => false, 'allow_only_clarification' => false, 'reason' => 'credits'];
        });
    }

    protected function hasFreeClarificationRemaining(User $user): bool
    {
        $key = sprintf('clarif_free:%d:%s', $user->id, now()->toDateString());
        $limit = (int) $this->platformSettingsService->get('vini.daily_free_clarifications', config('vini.limits.daily_free_clarifications', 1));

        return (int) Cache::get($key, 0) < $limit;
    }

    protected function incrementFreeClarificationCounter(User $user): void
    {
        $key = sprintf('clarif_free:%d:%s', $user->id, now()->toDateString());
        $this->incrementCounterUntilEndOfDay($key);
    }

    protected function registerClarificationStep(User $user, string $message, string $type): array
    {
        if ($message === '' || $type !== 'clarification') {
            return ['blocked' => false];
        }

        $rootKey = sprintf('vini:clarif_root:%d', $user->id);
        $rootHash = (string) Cache::get($rootKey, hash('sha256', $message));
        Cache::put($rootKey, $rootHash, now()->addHour());

        $chainKey = sprintf('vini:clarif_chain:%d:%s:%s', $user->id, now()->toDateString(), $rootHash);
        $count = (int) Cache::get($chainKey, 0) + 1;
        Cache::put($chainKey, $count, now()->endOfDay());

        return [
            'blocked' => $count > (int) config('vini.limits.max_clarification_chain', 3),
            'count' => $count,
        ];
    }

    protected function buildUserContext(User $user): array
    {
        $scope = $this->resolveOptionalContext(\App\Services\StudentExamScopeService::class, $user);

        try {
            $overview = $this->analyticsService->overview($user);
            $coach = $this->coachRecommendationService->build($user);
            $examName = $this->examCatalogBridge->resolveDisplayName($user->selected_exam_id);

            return array_merge([
                'exam_id' => $user->selected_exam_id,
                'exam_name' => $examName,
                'target_exam' => $examName,
                'weak_subjects' => collect($this->analyticsService->subjectPerformance($user))->sortBy('accuracy')->take(3)->pluck('name')->values()->all(),
                'recent_topics' => array_values(array_filter([$coach['target_topic_name'] ?? null])),
                'language_preference' => $user->preferred_language,
                'overview' => $overview,
            ], $scope);
        } catch (\Throwable) {
            $examName = $this->examCatalogBridge->resolveDisplayName($user->selected_exam_id);

            return array_merge([
                'exam_id' => $user->selected_exam_id,
                'exam_name' => $examName,
                'target_exam' => $examName,
                'weak_subjects' => [],
                'recent_topics' => [],
                'language_preference' => $user->preferred_language,
            ], $scope);
        }
    }

    protected function resolveOptionalContext(string $class, User $user): array
    {
        if (! class_exists($class) || ! app()->bound($class)) {
            return [];
        }

        try {
            $service = app($class);
            foreach (['forUser', 'getScope', 'scopeForUser', 'resolve'] as $method) {
                if (method_exists($service, $method)) {
                    $result = $service->{$method}($user);

                    return is_array($result) ? $result : [];
                }
            }
        } catch (\Throwable) {
        }

        return [];
    }

    protected function isFeatureEnabled(User $user): bool
    {
        if (! config('vini.enabled', true)) {
            return false;
        }

        if (class_exists(\App\Services\FeatureFlagService::class)) {
            try {
                $service = app(\App\Services\FeatureFlagService::class);
                if (method_exists($service, 'isEnabled')) {
                    return (bool) $service->isEnabled('vini_ai', $user);
                }
                if (method_exists($service, 'enabled')) {
                    return (bool) $service->enabled('vini_ai', $user);
                }
            } catch (\Throwable) {
                return (bool) config('vini.enabled', true);
            }
        }

        return (bool) config('vini.enabled', true);
    }

    protected function prioritizeSources(array $sources): array
    {
        return collect($sources)
            ->filter(fn (array $source) => ! empty($source['title']) || ! empty($source['url']))
            ->sortByDesc(function (array $source) {
                $domain = (string) ($source['domain'] ?? parse_url((string) ($source['url'] ?? ''), PHP_URL_HOST));

                return preg_match('/\.gov\.in$|\.nic\.in$|\.org$/i', $domain) ? 2 : 1;
            })
            ->take(5)
            ->values()
            ->all();
    }

    protected function normalizeConfidence(string $confidence, array $sources, bool $groundingUsed, bool $weakContext): string
    {
        $confidence = in_array($confidence, ['high', 'medium', 'low'], true) ? $confidence : 'low';

        if ($weakContext) {
            return 'low';
        }

        if ($groundingUsed && empty($sources)) {
            return 'low';
        }

        if ($groundingUsed && collect($sources)->contains(fn (array $source) => empty($source['published_at'] ?? null))) {
            return $confidence === 'high' ? 'medium' : $confidence;
        }

        return $confidence;
    }

    protected function applyGroundedSourcePolicy(string $confidence, array $sources, string $intent, bool $groundingUsed, bool $weakContext): array
    {
        $confidence = $this->normalizeConfidence($confidence, $sources, $groundingUsed, $weakContext);
        $notes = [];

        if (! $groundingUsed) {
            return [$confidence, $notes];
        }

        if (empty($sources)) {
            return ['low', ['Is current fact ke liye reliable source nahi mila, isliye isse confirm kar lena.']];
        }

        $needsOfficialSource = in_array($intent, ['CURRENT_AFFAIRS', 'EXAM_SUBJECT'], true);
        $hasOfficialSource = collect($sources)->contains(function (array $source) {
            $domain = (string) ($source['domain'] ?? parse_url((string) ($source['url'] ?? ''), PHP_URL_HOST));

            return $domain !== '' && preg_match('/(\.gov\.in|\.nic\.in)$/i', $domain);
        });

        if ($needsOfficialSource && ! $hasOfficialSource && $confidence === 'high') {
            $confidence = 'medium';
            $notes[] = 'Official source directly nahi mila, isliye is answer ko medium confidence ke saath de rahi hoon.';
        }

        $hasStaleSource = collect($sources)->contains(function (array $source) {
            try {
                return ! empty($source['published_at'] ?? null) && Carbon::parse((string) $source['published_at'])->lt(now()->subMonths(6));
            } catch (\Throwable) {
                return false;
            }
        });

        if ($hasStaleSource) {
            $confidence = $confidence === 'high' ? 'medium' : 'low';
            $notes[] = 'Is current answer ke kuch sources purane lag rahe hain, isliye latest official update se confirm kar lena.';
        }

        return [$confidence, array_values(array_unique($notes))];
    }

    protected function reviewReason(array $response): string
    {
        $reasons = [];

        if (($response['meta']['confidence'] ?? 'low') === 'low') {
            $reasons[] = 'low_confidence';
        }

        if (empty($response['meta']['sources'] ?? [])) {
            $reasons[] = 'no_source';
        }

        if (($response['meta']['classifier_miss'] ?? false) === true) {
            $reasons[] = 'classifier_miss';
        }

        if (($response['meta']['answer_basis'] ?? null) === 'gemini_general' && ($response['meta']['confidence'] ?? null) !== 'high') {
            $reasons[] = 'no_search_result';
        }

        return implode(',', $reasons ?: ['auto_review_flag']);
    }

    protected function baseResponse(
        string $message,
        string $type,
        int $creditsUsed,
        string $basis,
        string $confidence,
        bool $groundingUsed,
        array $sources = [],
        bool $cacheHit = false,
        bool $needsReview = false,
        bool $classifierMiss = false,
        bool $freeClarificationUsed = false
    ): array {
        return [
            'success' => true,
            'message' => $message,
            'type' => $type,
            'credits_used' => $creditsUsed,
            'session_id' => null,
            'request_id' => '',
            'meta' => [
                'confidence' => $confidence,
                'answer_basis' => $basis,
                'sources' => $sources,
                'needs_review' => $needsReview,
                'intent' => null,
                'grounding_used' => $groundingUsed,
                'cache_hit' => $cacheHit,
                'classifier_miss' => $classifierMiss,
                'free_clarification_used' => $freeClarificationUsed,
            ],
        ];
    }

    protected function errorResponse(string $message, ?string $requestId, ?string $sessionId): array
    {
        return [
            'success' => false,
            'message' => $message,
            'type' => 'error',
            'credits_used' => 0,
            'session_id' => $sessionId,
            'request_id' => $requestId ?: (string) Str::uuid(),
            'meta' => $this->defaultMeta(),
        ];
    }

    protected function defaultMeta(): array
    {
        return [
            'confidence' => 'low',
            'answer_basis' => 'rule',
            'sources' => [],
            'needs_review' => false,
            'intent' => null,
            'grounding_used' => false,
            'cache_hit' => false,
            'classifier_miss' => false,
            'free_clarification_used' => false,
        ];
    }

    protected function resolveRoutingIntent(array $classification): string
    {
        return (string) ($classification['internal_intent'] ?? $classification['intent'] ?? 'OFF_TOPIC');
    }

    protected function counterValue(string $key): int
    {
        return (int) Cache::get($key, 0);
    }

    protected function incrementCounterUntilEndOfDay(string $key): void
    {
        Cache::add($key, 0, now()->endOfDay());
        Cache::increment($key);
        Cache::put($key, (int) Cache::get($key, 0), now()->endOfDay());
    }
}
