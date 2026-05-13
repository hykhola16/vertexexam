<?php

namespace App\Services\Vini;

use App\Models\User;
use App\Models\ViniFaqCache;
use App\Models\ViniReviewQueue;
use App\Services\AnalyticsService;
use App\Services\CoachRecommendationService;
use App\Services\ExamCatalogBridgeService;
use App\Services\PlatformSettingsService;
use App\Services\SubscriptionService;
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
        protected ViniIdentityService $identityService,
        protected ViniSafetyService $safetyService,
        protected ViniAnswerQualityService $answerQualityService,
        protected ViniSignatureService $signatureService,
        protected PlatformSettingsService $platformSettingsService,
        protected AnalyticsService $analyticsService,
        protected CoachRecommendationService $coachRecommendationService,
        protected ExamCatalogBridgeService $examCatalogBridge,
        protected SubscriptionService $subscriptionService,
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
        $memoryContext = $this->memoryService->resolveFollowUpContext($sessionId, $safeMessage);
        $resolvedMessage = trim((string) ($memoryContext['resolved_message'] ?? $safeMessage));
        $memoryNote = (string) ($memoryContext['memory_context'] ?? '');
        $userContext = $this->buildUserContext($user);
        $classification = $this->classifierService->classify($resolvedMessage, $userContext);
        $routingIntent = $this->resolveRoutingIntent($classification);
        $subquestions = $this->queryDecomposerService->decompose($resolvedMessage);

        if ($clarification = $this->detectRuleBasedClarification($resolvedMessage)) {
            $response = $this->baseResponse(
                $clarification['message'],
                'clarification',
                0,
                'rule',
                'high',
                false
            );
            $response['meta']['clarification_rule'] = $clarification['rule'];
        } else {
            $response = match ($routingIntent) {
                'APP_FEATURE' => $this->handleAppFeature($resolvedMessage, $user),
                'AI_IDENTITY' => $this->handleAiIdentity($resolvedMessage),
                'PERSONALIZED_STUDY' => $this->handlePersonalized($resolvedMessage, $user, $userContext),
                'OFF_TOPIC' => $this->handleOffTopic(),
                default => $this->handleKnowledgeOrGemini($resolvedMessage, $subquestions, $classification, $user, $memoryNote),
            };
        }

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
            'grounding_error_code' => $response['meta']['grounding_error_code'] ?? null,
            'grounding_error_message' => $response['meta']['grounding_error_message'] ?? null,
            'processing_time_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'error_code' => $response['type'] === 'error' ? 'orchestrator_error' : null,
        ]);

        return $response;
    }

    public function shouldQueue(string $message, User $user, ?string $sessionId = null): bool
    {
        $classification = $this->classifierService->classify($message, $this->buildUserContext($user));
        $routingIntent = $this->resolveRoutingIntent($classification);
        if (in_array($routingIntent, ['APP_FEATURE', 'AI_IDENTITY', 'PERSONALIZED_STUDY', 'OFF_TOPIC'], true)) {
            return false;
        }

        $cacheKey = $classification['intent'] === 'CURRENT_AFFAIRS' || ($classification['needs_grounding'] ?? false)
            ? $this->cacheService->currentKey($message)
            : $this->cacheService->subjectKey($user->selected_exam_id, $message);

        return $this->cacheService->get($cacheKey) === null;
    }

    protected function handleAppFeature(string $message, User $user): array
    {
        $normalized = $this->cacheService->normalize($message);
        $hash = hash('sha256', $normalized);
        $faq = null;

        if (Schema::hasTable('vini_faq_cache')) {
            $faq = ViniFaqCache::query()->where('normalized_query_hash', $hash)->where('is_active', true)->first();
        }

        if ($faq) {
            $faq->increment('hit_count');

            return $this->baseResponse($faq->answer, 'final', 0, 'app_faq', 'high', false);
        }

        if ($this->containsAny($normalized, ['mera plan active hai kya', 'subscription active hai kya', 'plan active hai kya'])) {
            return $this->planStatusResponse($user);
        }

        if ($this->containsAny($normalized, ['mere vini credits kitne hain', 'mere credits kitne hain', 'vini credits kitne hain'])) {
            return $this->creditStatusResponse($user);
        }

        $messageText = match (true) {
            str_contains($normalized, 'login') => 'Login issue ke liye pehle phone/email aur password dobara check kijiye. Agar OTP ya password reset issue ho, app ke reset option se retry kijiye.',
            str_contains($normalized, 'payment') => 'Payment failed ho to app ko refresh karke order history check kijiye. Agar amount debit hua hai to kuch time wait karke status dobara verify kijiye.',
            str_contains($normalized, 'mock test') => 'Mock test dene ke liye app me Mocks section open kijiye, test select kijiye aur Start par tap kijiye.',
            str_contains($normalized, 'upgrade') || str_contains($normalized, 'plan') => 'Plan upgrade ke liye upgrade/plans section open kijiye aur apna suitable plan select kijiye.',
            default => 'App se related help ke liye aap login, payment, mock test, subscription, plan upgrade, ya PDF/download ke baare me poochh sakte hain.',
        };

        return $this->baseResponse($messageText, 'final', 0, 'app_faq', 'high', false);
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

    protected function handleAiIdentity(string $message): array
    {
        $payload = $this->identityService->answer($message);

        return array_merge($this->baseResponse(
            $payload['message'],
            $payload['type'] ?? 'final',
            0,
            'rule',
            $payload['confidence'] ?? 'high',
            false
        ), [
            'meta' => array_merge($this->defaultMeta(), [
                'confidence' => $payload['confidence'] ?? 'high',
                'answer_basis' => 'rule',
            ]),
        ]);
    }

    protected function handleOffTopic(): array
    {
        return $this->baseResponse(
            'Main sirf exam preparation se jude sawaalon mein help kar sakti hoon. Aap subject doubt, current affairs, mock test ya study plan se related sawaal poochhiye.',
            'off_topic',
            0,
            'rule',
            'high',
            false
        );
    }

    protected function handleKnowledgeOrGemini(string $message, array $subquestions, array $classification, User $user, string $memoryContext = ''): array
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
                ->block(3, function () use ($message, $subquestions, $classification, $user, $cacheKey, $grounding, $memoryContext) {
                    $cached = $this->cacheService->get($cacheKey);
                    if (is_array($cached)) {
                        $cached['meta']['cache_hit'] = true;

                        return $cached;
                    }

                    if (! $grounding) {
                        $search = $this->knowledgeSearchService->search($subquestions[0] ?? $message, $user);

                        if (($search['found'] ?? false) && filled($search['direct_answer'] ?? null) && (float) ($search['score'] ?? 0) >= 0.8) {
                            $response = $this->baseResponse(
                                trim((string) $search['direct_answer']),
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

                        return $this->geminiSubjectAnswer($message, $search, $user, $classification['intent'], $cacheKey, $memoryContext);
                    }

                    return $this->geminiGroundedAnswer($message, $user, $classification['intent'], $cacheKey, $memoryContext);
                });
        } catch (\Throwable) {
            return $this->errorResponse('Abhi Vini AI answer generate nahi kar paayi. Kripya thodi der baad dobara try karein.', null, null);
        }
    }

    protected function geminiSubjectAnswer(string $message, array $search, User $user, string $intent, string $cacheKey, string $memoryContext = ''): array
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
            $prompt = $this->buildSubjectPrompt($message, (string) ($search['context'] ?? 'No strong context found.'), $memoryContext);
            $result = $this->geminiService->ask($prompt, ['grounding' => false]);
            $result = $this->applyAnswerQualityGuard($message, $result, false);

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

    protected function geminiGroundedAnswer(string $message, User $user, string $intent, string $cacheKey, string $memoryContext = ''): array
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
            $prompt = $this->buildGroundedPrompt($message, $memoryContext);
            $result = $this->geminiService->ask($prompt, ['grounding' => true]);
            $result = $this->applyAnswerQualityGuard($message, $result, true);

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
        } catch (\Throwable $thrown) {
            return $this->buildGroundingFallbackResponse(
                $message,
                $user,
                $intent,
                $cacheKey,
                $cost,
                $deducted,
                $gate['allow_only_clarification'],
                $memoryContext,
                $thrown
            );
        }
    }

    protected function buildSubjectPrompt(string $message, string $context, string $memoryContext = ''): string
    {
        $memoryBlock = $memoryContext !== '' ? "\n<memory_context>\n{$memoryContext}\n</memory_context>\n" : '';

        return str_replace(
            ['{retrieved_context}', '{message}', '{memory_context}'],
            [$context, $this->safetyService->sanitizeForPrompt($message), $memoryBlock],
            <<<'PROMPT'
You are Vini Ma'am, an exam-prep teacher for Indian government exams.

Rules:
- Answer in simple Hinglish.
- Prefer the provided context when it is relevant.
- If the question is a normal syllabus/topic doubt, you may answer from standard exam knowledge even if context is thin.
- Only say uncertainty when the answer depends on current facts, missing official data, or unclear question intent.
- Do not invent facts.
- Keep the answer concise but complete.
- For math, include formula and short steps when useful.
- Return valid JSON only.
- Do not return markdown fences.
- Escape LaTeX backslashes as double backslashes.

<context>
<![CDATA[
{retrieved_context}
]]>
</context>
{memory_context}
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
    }

    protected function buildGroundedPrompt(string $message, string $memoryContext = ''): string
    {
        $memoryBlock = $memoryContext !== '' ? "\nConversation context:\n{$memoryContext}\n" : '';

        return str_replace(
            ['{message}', '{memory_context}'],
            [$this->safetyService->sanitizeForPrompt($message), $memoryBlock],
            <<<'PROMPT'
You are Vini Ma'am, an exam-prep teacher.

Student asked:
{message}
{memory_context}
Rules:
- Answer in simple Hinglish.
- Use Google Search grounding.
- Prefer official government/exam-board sources for exam/government facts.
- For current facts, include source metadata if available.
- If sources are weak/missing, say confidence is low.
- Do not predict winners/future outcomes.
- Do not answer entertainment/shopping/vehicle specs unless clearly exam-current-affairs related.
- Keep the answer concise but complete.
- Return valid JSON only.
- Do not return markdown fences.

Return JSON:
{
  "type": "final|clarification|off_topic",
  "message": "...",
  "confidence": "high|medium|low",
  "needs_review": false,
  "sources": [
    {"title":"...", "url":"...", "domain":"...", "published_at":"..."}
  ]
}
PROMPT
        );
    }

    protected function applyAnswerQualityGuard(string $message, array $result, bool $grounding): array
    {
        $quality = $this->answerQualityService->assess($message, (string) ($result['message'] ?? ''));
        if (! ($quality['is_weak'] ?? false)) {
            return $result;
        }

        try {
            $retryPrompt = $this->answerQualityService->buildRetryPrompt($message, (string) ($quality['subject'] ?? 'gk'), (array) ($quality['reasons'] ?? []), $grounding);
            $retry = $this->geminiService->ask($retryPrompt, ['grounding' => $grounding, 'temperature' => 0.2]);
            $retryQuality = $this->answerQualityService->assess($message, (string) ($retry['message'] ?? ''));

            if (! ($retryQuality['is_weak'] ?? false)) {
                $retry['needs_review'] = (bool) ($retry['needs_review'] ?? false);

                return $retry;
            }

            $originalLength = mb_strlen((string) ($result['message'] ?? ''));
            $retryLength = mb_strlen((string) ($retry['message'] ?? ''));
            $chosen = $retryLength > $originalLength ? $retry : $result;
            $chosen['confidence'] = in_array(($chosen['confidence'] ?? 'low'), ['high', 'medium'], true) ? 'medium' : 'low';
            $chosen['needs_review'] = true;

            return $chosen;
        } catch (\Throwable) {
            $result['confidence'] = in_array(($result['confidence'] ?? 'low'), ['high', 'medium'], true) ? 'medium' : 'low';
            $result['needs_review'] = true;

            return $result;
        }
    }

    protected function buildGroundingFallbackResponse(
        string $message,
        User $user,
        string $intent,
        string $cacheKey,
        int $cost,
        bool $deducted,
        bool $allowOnlyClarification,
        string $memoryContext,
        \Throwable $thrown
    ): array {
        try {
            $fallbackPrompt = $this->buildSubjectPrompt(
                $message,
                'No verified live search sources were available. Answer from stable exam knowledge only. If a latest/current fact is uncertain, say that clearly.',
                $memoryContext
            );
            $result = $this->geminiService->ask($fallbackPrompt, ['grounding' => false, 'temperature' => 0.2]);
            $result = $this->applyAnswerQualityGuard($message, $result, false);
            $result['confidence'] = 'low';
            $result['needs_review'] = true;

            $response = $this->finalizeGeminiResponse(
                $result,
                $user,
                $cost,
                $deducted,
                $allowOnlyClarification,
                'gemini_general',
                $intent,
                $cacheKey,
                false,
                false,
                $message
            );

            $response['meta']['grounding_error_code'] = 'grounding_request_failed';
            $response['meta']['grounding_error_message'] = trim($thrown->getMessage()) ?: 'Grounding request failed.';
            $response['meta']['needs_review'] = true;
            $response['meta']['confidence'] = 'low';

            if (! str_contains(mb_strtolower($response['message'], 'UTF-8'), 'latest official source')) {
                $response['message'] = $this->signatureService->append(
                    $this->signatureService->strip($response['message']).' Latest official source abhi fetch nahi ho pa raha tha, isliye is answer ko low confidence ke saath lein.'
                );
            }

            return $response;
        } catch (\Throwable) {
            if ($deducted) {
                $this->creditService->refund($user, $cost);
            }

            return $this->errorResponse('Latest official source abhi fetch nahi ho pa raha. Kripya thodi der baad dobara try karein.', null, null);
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
                'Main sirf exam preparation se jude sawaalon mein help kar sakti hoon. Aap subject doubt, current affairs, mock test ya study plan se related sawaal poochhiye.',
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

        if ($groundingUsed && empty($sources)) {
            $basis = 'gemini_general';
        }

        $message = trim((string) ($result['message'] ?? ''));
        if ($groundingUsed && empty($sources) && ! empty($notes)) {
            $message = trim($message.' '.implode(' ', $notes));
        }

        $response = $this->baseResponse(
            $message,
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

        if (isset($result['debug']) && is_array($result['debug'])) {
            $response['meta']['grounding_error_code'] = $result['debug']['grounding_error_code'] ?? null;
            $response['meta']['grounding_error_message'] = $result['debug']['grounding_error_message'] ?? null;
        }

        $ttl = $groundingUsed
            ? $this->cacheService->currentTtl($messageForChain ?: $message)
            : (int) config('vini.cache.subject_ttl', 604800);

        $this->cacheService->put($cacheKey, $response, $ttl);

        return $response;
    }

    protected function detectRuleBasedClarification(string $message): ?array
    {
        $normalized = $this->cacheService->normalize($message);

        if ($this->containsAny($normalized, ['panipat ki ladai kab hui', 'panipat ki ladai', 'panipat battle']) && preg_match('/\b(1526|1556|1761)\b/u', $normalized) !== 1) {
            return [
                'rule' => 'panipat_battle_year',
                'message' => 'Panipat ki kaunsi ladai poochh rahe hain? 1526, 1556, ya 1761? In tino ki date alag hai.',
            ];
        }

        if ($this->containsAny($normalized, ['interest formula', 'interest ka formula', 'interest formula batao'])
            && ! $this->containsAny($normalized, ['simple interest', 'compound interest'])) {
            return [
                'rule' => 'interest_formula_type',
                'message' => 'Aap Simple Interest poochh rahe hain ya Compound Interest? Dono ka formula alag hota hai.',
            ];
        }

        if (trim($normalized) === 'current kya hota hai') {
            return [
                'rule' => 'current_meaning',
                'message' => 'Aap electric current poochh rahe hain ya current affairs? Dono ka meaning alag hota hai.',
            ];
        }

        return null;
    }

    protected function planStatusResponse(User $user): array
    {
        try {
            $isActive = $this->subscriptionService->hasActivePremium($user);
            $endsAt = $this->latestPremiumEndAt($user);

            if ($isActive) {
                $message = $endsAt
                    ? 'Haan, aapka premium plan active hai. Validity '.optional($endsAt)->toDateString().' tak dikh rahi hai.'
                    : 'Haan, aapka premium plan active dikh raha hai.';

                return $this->baseResponse($message, 'final', 0, 'app_faq', 'high', false);
            }

            return $this->baseResponse('Abhi aapka premium plan active nahi dikh raha.', 'final', 0, 'app_faq', 'high', false);
        } catch (\Throwable) {
            return $this->baseResponse('Exact plan status abhi live check nahi ho pa raha. Aap billing/orders section se bhi verify kar sakte hain.', 'final', 0, 'app_faq', 'medium', false);
        }
    }

    protected function creditStatusResponse(User $user): array
    {
        try {
            $balance = $this->creditService->getBalance($user);

            return $this->baseResponse("Abhi aapke paas {$balance} Vini AI coins available hain.", 'final', 0, 'app_faq', 'high', false);
        } catch (\Throwable) {
            return $this->baseResponse('Exact Vini credit balance abhi live check nahi ho pa raha.', 'final', 0, 'app_faq', 'medium', false);
        }
    }

    protected function latestPremiumEndAt(User $user): ?Carbon
    {
        if ($user->premium_ends_at instanceof Carbon && $user->premium_ends_at->isFuture()) {
            return $user->premium_ends_at->copy();
        }

        try {
            $latestSubscription = $user->subscriptions()
                ->where('status', 'active')
                ->orderByDesc('ends_at')
                ->first();

            return $latestSubscription?->ends_at instanceof Carbon ? $latestSubscription->ends_at->copy() : null;
        } catch (\Throwable) {
            return null;
        }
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

        if (! empty($response['meta']['grounding_error_code'] ?? null)) {
            $reasons[] = 'grounding_error';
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
            'message' => $type === 'error' ? $message : $this->signatureService->append($message),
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
                'grounding_error_code' => null,
                'grounding_error_message' => null,
                'clarification_rule' => null,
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
            'grounding_error_code' => null,
            'grounding_error_message' => null,
            'clarification_rule' => null,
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

    protected function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($text, $needle)) {
                return true;
            }
        }

        return false;
    }
}
