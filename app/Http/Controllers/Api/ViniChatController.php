<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\CoachRecommendationService;
use App\Services\PlanService;
use App\Services\ReadinessService;
use App\Services\Vini\AiGatewayService;
use App\Services\Vini\CacheService;
use App\Services\Vini\ClassifierService;
use App\Services\Vini\CreditService;
use App\Services\Vini\KnowledgeBaseService;
use App\Services\Vini\LogService;
use App\Services\Vini\MemoryService;
use App\Services\Vini\ModerationService;
use App\Services\Vini\NormalizerService;
use App\Services\Vini\RuleEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ViniChatController extends Controller
{
    public function chat(
        Request $request,
        NormalizerService $normalizer,
        ModerationService $moderation,
        ClassifierService $classifier,
        RuleEngineService $rules,
        CacheService $cache,
        KnowledgeBaseService $knowledgeBase,
        AiGatewayService $aiGateway,
        CreditService $credits,
        LogService $logs,
        MemoryService $memoryService
    ): JsonResponse {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        $context = $this->buildUserContext($user);
        $normalized = $normalizer->normalize($data['message']);
        $memory = $memoryService->load($user);
        $simplifyMode = $memoryService->isSimplifyFollowup($normalized);
        $context['memory'] = $memoryService->promptContext($memory);
        $context['simplify_mode'] = $simplifyMode;

        if (! config('vini.enabled') || ! $context['ai_enabled']) {
            $response = $this->formatResponse($rules->lockedResponse(), 'blocked', $credits->balance($user));
            $logs->log($user, $normalized, 'blocked', $response, $this->logMeta($context));

            return response()->json($response);
        }

        $moderationResult = $moderation->inspect($normalized);
        if ($moderationResult['blocked']) {
            $response = $this->formatResponse([
                'answer' => $moderationResult['message'],
                'source' => 'blocked',
                'reason_code' => $moderationResult['reason_code'],
            ], 'blocked', $credits->balance($user));
            $logs->log($user, $normalized, 'blocked', $response, $this->logMeta($context));

            return response()->json($response);
        }

        if ($simplifyMode && ! $memoryService->hasFollowupContext($memory)) {
            $response = $this->formatResponse($rules->simplifyNeedsContextResponse(), 'semi_related', $credits->balance($user));
            $logs->log($user, $normalized, 'semi_related', $response, $this->logMeta($context));

            return response()->json($response);
        }

        $classification = $classifier->classify($normalized);
        if ($simplifyMode && $memoryService->hasFollowupContext($memory) && ! in_array($classification, ['current_affairs', 'exam_related'], true)) {
            $classification = ($memory['last_classification'] ?? null) === 'current_affairs' ? 'current_affairs' : 'exam_related';
        }

        $ruleResponse = $rules->respond($classification, $user, $normalized, $context);
        if ($ruleResponse) {
            $response = $this->formatResponse($ruleResponse, $classification, $credits->balance($user));
            $logs->log($user, $normalized, $classification, $response, $this->logMeta($context));
            if ($this->shouldRemember($classification, $response)) {
                $memoryService->remember($user, $memory, $normalized, $classification, $response, $context);
            }

            return response()->json($response);
        }

        $cacheKey = $cache->key($user, $normalized, $classification, $memoryService->cacheContext($memory, $simplifyMode));
        $cached = $cache->get($cacheKey);
        if ($cached) {
            $response = $this->formatResponse(array_merge($cached, ['source' => 'cache']), $classification, $credits->balance($user), true);
            $logs->log($user, $normalized, $classification, $response, $this->logMeta($context, ['cache_hit' => true]));
            if ($this->shouldRemember($classification, $response)) {
                $memoryService->remember($user, $memory, $normalized, $classification, $response, $context);
            }

            return response()->json($response);
        }

        $kbHit = $knowledgeBase->search($user, $normalized, $classification);
        if ($kbHit) {
            $cache->put($cacheKey, $kbHit);
            $response = $this->formatResponse($kbHit, $classification, $credits->balance($user));
            $logs->log($user, $normalized, $classification, $response, $this->logMeta($context, ['kb_hit' => true]));
            if ($this->shouldRemember($classification, $response)) {
                $memoryService->remember($user, $memory, $normalized, $classification, $response, $context);
            }

            return response()->json($response);
        }

        $provider = $aiGateway->activeProvider();
        $cost = max(0, (int) config('services.ai.live_cost', config('vini.credits.gemini_cost', 1)));
        if ($credits->balance($user) < $cost) {
            $response = $this->formatResponse($rules->noCreditsResponse(), $classification, $credits->balance($user));
            $logs->log($user, $normalized, $classification, $response, $this->logMeta($context));

            return response()->json($response);
        }

        $charge = $credits->chargeLiveAi($user, $cost, $provider);

        try {
            $live = $aiGateway->generate($data['message'], array_merge($context, [
                'grounding' => $classification === 'current_affairs',
            ]), $classification);
            $cacheable = [
                'answer' => $live['answer'],
                'reason_code' => $live['reason_code'] ?? $provider.'_live',
                'model' => $live['model'] ?? null,
                'grounded' => (bool) ($live['grounded'] ?? false),
            ];
            $cache->put($cacheKey, $cacheable);

            $response = $this->formatResponse(array_merge($cacheable, ['source' => $live['source'] ?? $provider]), $classification, $credits->balance($user), false, $cost);
            $logs->log($user, $normalized, $classification, $response, $this->logMeta($context, ['credits_charged' => $cost]));
            if ($this->shouldRemember($classification, $response)) {
                $memoryService->remember($user, $memory, $normalized, $classification, $response, $context);
            }

            return response()->json($response);
        } catch (\Throwable $exception) {
            $credits->refundLiveAi($user, $cost, $charge, 'Vini AI call failed, credits refunded', $provider);

            $fallback = $rules->failureFallback($classification);
            $response = $this->formatResponse($fallback, $classification, $credits->balance($user));
            $logs->log($user, $normalized, $classification, $response, $this->logMeta($context, [
                'credits_charged' => 0,
                'failure' => $exception->getMessage(),
            ]));
            if ($this->shouldRemember($classification, $response)) {
                $memoryService->remember($user, $memory, $normalized, $classification, $response, $context);
            }

            return response()->json($response);
        }
    }

    protected function buildUserContext(User $user): array
    {
        $planService = app(PlanService::class);
        $plan = $planService->syncUserPlan($user);
        $rule = $planService->ruleFor($user);
        $readiness = app(ReadinessService::class)->calculate($user);
        $weakestSubject = collect(app(AnalyticsService::class)->subjectPerformance($user))
            ->filter(fn ($subject) => (int) ($subject['attempts'] ?? 0) > 0)
            ->sortBy('accuracy')
            ->first();
        $coach = app(CoachRecommendationService::class)->build($user, [
            'plan' => $plan,
            'rule' => $rule,
            'readiness' => $readiness,
        ]);

        return [
            'plan_type' => $plan,
            'ai_enabled' => (bool) $rule->ai_enabled,
            'exam_name' => $user->exam?->name,
            'preferred_language' => $user->preferred_language ?: 'english',
            'readiness_band' => $readiness['band'] ?? null,
            'coach_headline' => $coach['headline'] ?? null,
            'weakest_subject' => $weakestSubject['name'] ?? null,
        ];
    }

    protected function formatResponse(array $payload, string $classification, int $creditsBalance, bool $cacheHit = false, int $creditsCharged = 0): array
    {
        return [
            'status' => 'ok',
            'classification' => $classification,
            'source' => (string) ($payload['source'] ?? 'unknown'),
            'answer' => (string) ($payload['answer'] ?? ''),
            'reason_code' => (string) ($payload['reason_code'] ?? 'unknown'),
            'cached' => $cacheHit,
            'credits_charged' => $creditsCharged,
            'credits_balance' => $creditsBalance,
            'model' => $payload['model'] ?? null,
            'meta' => [
                'grounded' => (bool) ($payload['grounded'] ?? false),
                'entry_id' => $payload['entry_id'] ?? null,
                'title' => $payload['title'] ?? null,
                'score' => $payload['score'] ?? null,
            ],
        ];
    }

    protected function logMeta(array $context, array $extra = []): array
    {
        return array_merge([
            'plan_type' => $context['plan_type'] ?? null,
            'preferred_language' => $context['preferred_language'] ?? null,
            'cache_hit' => false,
            'kb_hit' => false,
            'credits_charged' => 0,
        ], $extra);
    }

    protected function shouldRemember(string $classification, array $response): bool
    {
        if (in_array((string) ($response['source'] ?? ''), ['blocked', 'locked', 'credit_gate'], true)) {
            return false;
        }

        return in_array($classification, ['exam_related', 'current_affairs', 'semi_related'], true);
    }
}
