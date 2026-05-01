<?php

namespace App\Services;

use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\ModerationLog;
use App\Models\ModerationReport;
use App\Models\PostEditHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ModerationDecisionService
{
    public function __construct(
        protected TextNormalizationService $textNormalizationService,
        protected LocalRuleModerationService $localRuleModerationService,
        protected GeminiModerationService $geminiModerationService,
        protected ImageModerationService $imageModerationService,
        protected UserReputationService $userReputationService,
    ) {
    }

    public function moderateCreate(User $user, string $kind, array $payload): array
    {
        $this->userReputationService->ensureCanSubmit($user);

        $textFields = $kind === 'doubt'
            ? [$payload['title'] ?? '', $payload['description'] ?? '', implode(' ', Arr::wrap($payload['tags'] ?? []))]
            : [$payload['text'] ?? ''];

        $normalized = $this->textNormalizationService->normalizeFields($textFields);
        $local = $this->localRuleModerationService->moderateText($normalized['original'], ['kind' => $kind]);
        $guards = $this->userReputationService->submissionGuards($user);
        $duplicate = $this->duplicateSignal($kind, $user, $normalized['fingerprint']);
        $gemini = null;
        $image = null;

        $action = $local['action'];
        $riskScore = (int) $local['risk_score'];
        $reason = $local['reason'];
        $categories = $local['categories'] ?? [];
        $matchedTerms = $local['matched_terms'] ?? [];

        if ($duplicate) {
            $action = $this->strictestAction($action, 'hold');
            $riskScore = max($riskScore, 68);
            $reason = 'Duplicate or repeated content requires review.';
            $categories[] = 'duplicate';
        }

        if ($action !== 'block') {
            $gemini = $this->geminiModerationService->moderate($normalized['normalized'], (int) $user->id, ['kind' => $kind]);
            $action = $this->strictestAction($action, $gemini['action']);
            $riskScore = max($riskScore, (int) ($gemini['risk_score'] ?? 0));
            if ($gemini['action'] !== 'approve') {
                $reason = $gemini['reason'];
            }
            $categories = array_values(array_unique(array_merge($categories, $gemini['categories'] ?? [])));
        }

        if (($payload['image'] ?? null) instanceof UploadedFile) {
            $image = $this->imageModerationService->inspectUploadedImage($payload['image'], $user);
            $action = $this->strictestAction($action, $image['action']);
            $riskScore = max($riskScore, (int) ($image['risk_score'] ?? 0));
            if ($image['action'] !== 'approve') {
                $reason = $image['reason'];
            }
            $categories = array_values(array_unique(array_merge($categories, $image['categories'] ?? [])));
        }

        if ($action === 'approve' && ($guards['force_hold'] || $guards['new_user'])) {
            $action = 'hold';
            $riskScore = max($riskScore, 60);
            $reason = 'This submission needs review before publishing.';
            $categories[] = 'reputation_review';
        }

        $visibility = $action === 'approve'
            ? ($guards['shadow_ban_active'] ? 'shadow_hidden' : 'public')
            : 'hidden';

        $result = [
            'action' => $action,
            'moderation_status' => $action === 'approve' ? 'approved' : ($action === 'block' ? 'blocked' : 'hold'),
            'visibility_status' => $visibility,
            'moderation_score' => min(100, max(0, $riskScore)),
            'moderation_reason' => Str::limit($reason, 255, ''),
            'moderation_meta' => [
                'local' => $local,
                'gemini' => $gemini,
                'image' => $image,
                'duplicate' => $duplicate,
                'categories' => array_values(array_unique($categories)),
                'matched_terms' => array_values(array_unique($matchedTerms)),
                'fingerprint' => $normalized['fingerprint'],
                'guards' => [
                    'force_hold' => $guards['force_hold'],
                    'new_user' => $guards['new_user'],
                    'shadow_ban_active' => $guards['shadow_ban_active'],
                ],
            ],
            'fingerprint' => $normalized['fingerprint'],
            'message' => $this->messageFor($kind, $action, false),
        ];

        $this->userReputationService->recordOutcome($user, $action);

        return $result;
    }

    public function moderateEdit(User $user, string $kind, array $payload): array
    {
        $result = $this->moderateCreate($user, $kind, $payload);
        $result['message'] = $this->messageFor($kind, $result['action'], true);

        return $result;
    }

    public function reModerateExistingDoubt(Doubt $doubt): array
    {
        return $this->reModerateExisting(
            $doubt->user,
            'doubt',
            [$doubt->title, $doubt->description, implode(' ', Arr::wrap($doubt->tags ?? []))],
            $doubt->image_url
        );
    }

    public function reModerateExistingReply(DoubtReply $reply): array
    {
        return $this->reModerateExisting(
            $reply->user,
            'reply',
            [$reply->text],
            $reply->image_url
        );
    }

    public function applyAdminDecision(Model $model, User $admin, string $decision, ?string $reason = null): void
    {
        $moderationStatus = match ($decision) {
            'approve' => 'approved',
            'hold' => 'hold',
            'block' => 'blocked',
            'hide' => 'hidden',
            default => 'hold',
        };
        $visibilityStatus = $decision === 'approve' ? 'public' : 'hidden';

        $attributes = [
            'moderation_status' => $moderationStatus,
            'visibility_status' => $visibilityStatus,
            'moderation_reason' => $reason ?: 'admin_review',
            'moderated_at' => now(),
        ];

        if (array_key_exists('is_hidden', $model->getAttributes())) {
            $attributes['is_hidden'] = $visibilityStatus !== 'public';
        }

        $model->update($attributes);

        $this->log($model, $admin, 'admin_review', $decision, [
            'reason' => $reason ?: 'admin_review',
        ]);
    }

    public function reportContent(User $reporter, Model $target, array $data): array
    {
        $weight = $this->userReputationService->reportWeight($reporter);

        $report = ModerationReport::query()->updateOrCreate(
            [
                'reportable_type' => $target::class,
                'reportable_id' => $target->getKey(),
                'reporter_user_id' => $reporter->id,
            ],
            [
                'target_user_id' => (int) ($target->user_id ?? 0) ?: null,
                'reason' => $data['reason'],
                'details' => trim((string) ($data['details'] ?? '')) ?: null,
                'status' => 'pending',
                'weight' => $weight,
                'meta' => ['source' => 'user_report'],
            ],
        );

        $totalWeight = ModerationReport::query()
            ->where('reportable_type', $target::class)
            ->where('reportable_id', $target->getKey())
            ->sum('weight');

        if ($totalWeight >= (int) config('moderation.limits.report_auto_hide_weight', 3)) {
            $target->update([
                'visibility_status' => 'hidden',
                'moderation_status' => 'hidden',
                'moderation_reason' => 'auto_hidden_by_reports',
                'moderated_at' => now(),
            ]);
            $report->forceFill(['auto_hidden_at' => now()])->save();
        }

        $this->log($target, $reporter, 'report', $totalWeight >= (int) config('moderation.limits.report_auto_hide_weight', 3) ? 'hold' : 'approve', [
            'reason' => $data['reason'],
            'weighted_reports' => $totalWeight,
        ]);

        return [
            'report' => $report,
            'weighted_reports' => (int) $totalWeight,
            'auto_hidden' => $totalWeight >= (int) config('moderation.limits.report_auto_hide_weight', 3),
        ];
    }

    public function captureEditHistory(Model $model, User $user, array $payload, array $moderation): PostEditHistory
    {
        $currentVersion = (int) PostEditHistory::query()
            ->where('editable_type', $model::class)
            ->where('editable_id', $model->getKey())
            ->max('version_no');

        return PostEditHistory::query()->create([
            'editable_type' => $model::class,
            'editable_id' => $model->getKey(),
            'user_id' => $user->id,
            'version_no' => $currentVersion + 1,
            'title' => $payload['title'] ?? null,
            'description' => $payload['description'] ?? null,
            'text' => $payload['text'] ?? null,
            'image_url' => $payload['image_url'] ?? ($model->image_url ?? null),
            'tags' => $payload['tags'] ?? null,
            'moderation_status' => $moderation['moderation_status'],
            'moderation_reason' => $moderation['moderation_reason'],
            'moderation_score' => $moderation['moderation_score'],
            'moderation_meta' => $moderation['moderation_meta'],
            'is_applied' => $moderation['action'] === 'approve',
            'submitted_at' => now(),
            'applied_at' => $moderation['action'] === 'approve' ? now() : null,
        ]);
    }

    public function log(?Model $model, ?User $user, string $stage, string $action, array $payload = []): void
    {
        ModerationLog::query()->create([
            'moderatable_type' => $model?->getMorphClass(),
            'moderatable_id' => $model?->getKey(),
            'user_id' => $user?->id,
            'stage' => $stage,
            'provider' => $payload['provider'] ?? null,
            'action' => $action,
            'risk_score' => $payload['risk_score'] ?? null,
            'reason' => $payload['reason'] ?? null,
            'matched_terms' => $payload['matched_terms'] ?? null,
            'meta' => $payload['meta'] ?? null,
            'created_at' => now(),
        ]);
    }

    protected function duplicateSignal(string $kind, User $user, string $fingerprint): bool
    {
        $windowStart = now()->subHours((int) config('moderation.limits.duplicate_window_hours', 24));

        if ($kind === 'doubt') {
            return Doubt::query()
                ->where('user_id', $user->id)
                ->where('content_fingerprint', $fingerprint)
                ->where('created_at', '>=', $windowStart)
                ->exists();
        }

        return DoubtReply::query()
            ->where('user_id', $user->id)
            ->where('content_fingerprint', $fingerprint)
            ->where('created_at', '>=', $windowStart)
            ->exists();
    }

    protected function strictestAction(string $left, string $right): string
    {
        $rank = ['approve' => 0, 'hold' => 1, 'block' => 2];

        return ($rank[$right] ?? 0) > ($rank[$left] ?? 0) ? $right : $left;
    }

    protected function reModerateExisting(User $user, string $kind, array $textFields, ?string $storedImagePath): array
    {
        $normalized = $this->textNormalizationService->normalizeFields($textFields);
        $local = $this->localRuleModerationService->moderateText($normalized['original'], ['kind' => $kind]);
        $guards = $this->userReputationService->submissionGuards($user);
        $gemini = $local['action'] === 'block'
            ? null
            : $this->geminiModerationService->moderate($normalized['normalized'], (int) $user->id, ['kind' => $kind]);
        $image = $storedImagePath
            ? $this->imageModerationService->inspectStoredPublicImage($storedImagePath, $user)
            : null;

        $action = $local['action'];
        $riskScore = (int) $local['risk_score'];
        $reason = $local['reason'];
        $categories = $local['categories'] ?? [];

        if ($gemini) {
            $action = $this->strictestAction($action, $gemini['action']);
            $riskScore = max($riskScore, (int) ($gemini['risk_score'] ?? 0));
            if ($gemini['action'] !== 'approve') {
                $reason = $gemini['reason'];
            }
            $categories = array_values(array_unique(array_merge($categories, $gemini['categories'] ?? [])));
        }

        if ($image) {
            $action = $this->strictestAction($action, $image['action']);
            $riskScore = max($riskScore, (int) ($image['risk_score'] ?? 0));
            if ($image['action'] !== 'approve') {
                $reason = $image['reason'];
            }
            $categories = array_values(array_unique(array_merge($categories, $image['categories'] ?? [])));
        }

        if ($action === 'approve' && ($guards['force_hold'] || $guards['new_user'])) {
            $action = 'hold';
            $riskScore = max($riskScore, 60);
            $reason = 'This submission needs review before publishing.';
            $categories[] = 'reputation_review';
        }

        $visibility = $action === 'approve'
            ? ($guards['shadow_ban_active'] ? 'shadow_hidden' : 'public')
            : 'hidden';

        return [
            'action' => $action,
            'moderation_status' => $action === 'approve' ? 'approved' : ($action === 'block' ? 'blocked' : 'hold'),
            'visibility_status' => $visibility,
            'moderation_score' => min(100, max(0, $riskScore)),
            'moderation_reason' => Str::limit($reason, 255, ''),
            'moderation_meta' => [
                'local' => $local,
                'gemini' => $gemini,
                'image' => $image,
                'categories' => array_values(array_unique($categories)),
                'fingerprint' => $normalized['fingerprint'],
            ],
            'fingerprint' => $normalized['fingerprint'],
            'message' => $this->messageFor($kind, $action, false),
        ];
    }

    protected function messageFor(string $kind, string $action, bool $editing): string
    {
        if ($action === 'approve') {
            return $kind === 'reply'
                ? (string) config('moderation.safe_messages.approve_reply', 'Reply published')
                : (string) config('moderation.safe_messages.approve_post', 'Post published');
        }

        if ($action === 'block') {
            return (string) config('moderation.safe_messages.'.($editing ? 'edit_block' : 'block'), 'Contains restricted content');
        }

        return (string) config('moderation.safe_messages.'.($editing ? 'edit_hold' : 'hold'), 'Under review');
    }
}
