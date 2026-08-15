<?php

namespace App\Services;

use App\Jobs\ModerateCommentJob;
use App\Jobs\ModerateImageJob;
use App\Jobs\ModeratePostJob;
use App\Models\CommunityUpvote;
use App\Models\CommunityUserBlock;
use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\ModerationReport;
use App\Models\PostEditHistory;
use App\Models\User;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CommunityService
{
    protected const COMMUNITY_WRITE_LOCK_MESSAGE = 'Manage your Plan to use this feature.';

    protected array $blockedUserIdsCache = [];

    public function __construct(
        protected CommunityImageService $communityImageService,
        protected ModerationDecisionService $moderationDecisionService,
        protected UserReputationService $userReputationService,
    ) {}

    public const SUBJECT_FILTER_MAP = [
        'english' => 'English',
        'physics' => 'Physics',
        'chemistry' => 'Chemistry',
        'history' => 'History',
        'polity' => 'Polity',
        'geography' => 'Geography',
        'haryana gk' => 'Haryana GK',
        'mathematics' => 'Mathematics',
        'reasoning' => 'Reasoning',
        'computer' => 'Computer',
        'hindi' => 'Hindi',
        'biology' => 'Biology',
    ];

    public const SUBJECT_TAGS = [
        'English',
        'Physics',
        'Chemistry',
        'History',
        'Polity',
        'Geography',
        'Haryana GK',
        'Mathematics',
        'Reasoning',
        'Computer',
        'Hindi',
        'Biology',
    ];

    public const TYPE_TAGS = [
        'PYQ',
        'Concept',
        'Doubt',
    ];

    public function feed(User $user, int $page = 1, int $limit = 10, ?string $search = null, string $filter = 'all'): array
    {
        $blockedUserIds = $this->blockedUserIds($user);
        $paginator = Doubt::query()
            ->with(['user'])
            ->withCount('replies')
            ->whereHas('user', fn (Builder $query) => $query->where('status', '!=', 'blocked'))
            ->when(! empty($blockedUserIds), fn (Builder $query) => $query->whereNotIn('user_id', $blockedUserIds))
            ->when($search, function (Builder $query, string $term) {
                $query->where(function (Builder $nested) use ($term) {
                    $nested
                        ->where('title', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhereJsonContains('tags', $term);
                });
            });

        $this->applyVisibleDoubtScope($paginator, $user);
        $this->applyFeedFilter($paginator, $filter);

        $paginator = $paginator
            ->orderByRaw("case when pin_slot = 'admin' then 0 when pin_slot = 'doubt' then 1 else 2 end")
            ->orderByDesc('created_at')
            ->simplePaginate($limit, ['*'], 'page', $page);

        $votes = CommunityUpvote::query()
            ->where('user_id', $user->id)
            ->where('upvoteable_type', Doubt::class)
            ->whereIn('upvoteable_id', $paginator->getCollection()->pluck('id'))
            ->get(['upvoteable_id', 'vote_type']);

        $upvotedIds = $votes->where('vote_type', 'upvote')->pluck('upvoteable_id')->map(fn ($id) => (int) $id)->all();
        $downvotedIds = $votes->where('vote_type', 'downvote')->pluck('upvoteable_id')->map(fn ($id) => (int) $id)->all();

        return [
            'data' => $paginator->getCollection()->map(fn (Doubt $doubt) => $this->formatDoubt($doubt, $user, $upvotedIds, $downvotedIds))->values(),
            'pagination' => $this->paginationPayload($paginator),
            'community_terms' => [
                'version' => (string) config('community.terms_version'),
                'accepted' => $user->community_terms_accepted_at !== null
                    && hash_equals((string) config('community.terms_version'), (string) $user->community_terms_version),
                'accepted_at' => $user->community_terms_accepted_at?->toIso8601String(),
            ],
        ];
    }

    public function createDoubt(User $user, array $data): array
    {
        $this->ensureCommunityWriteAccess($user);

        $moderation = $this->moderationDecisionService->moderateCreate($user, 'doubt', $data);
        $imagePath = isset($data['image']) ? $this->storeImage($data['image'], 'community/doubts') : null;

        $doubt = Doubt::query()->create([
            'user_id' => $user->id,
            'title' => trim($data['title']),
            'description' => trim($data['description']),
            'post_type' => 'doubt',
            'is_admin_post' => false,
            'pin_slot' => null,
            'image_url' => $imagePath,
            'tags' => $this->normalizeTags($data['tags'] ?? []),
            'moderation_status' => $moderation['moderation_status'],
            'visibility_status' => $moderation['visibility_status'],
            'moderation_score' => $moderation['moderation_score'],
            'moderation_reason' => $moderation['moderation_reason'],
            'moderation_meta' => $moderation['moderation_meta'],
            'moderated_at' => now(),
            'content_fingerprint' => $moderation['fingerprint'],
            'is_hidden' => $moderation['visibility_status'] !== 'public',
        ]);

        $this->moderationDecisionService->log($doubt, $user, 'create_doubt', $moderation['action'], [
            'risk_score' => $moderation['moderation_score'],
            'reason' => $moderation['moderation_reason'],
            'matched_terms' => data_get($moderation, 'moderation_meta.matched_terms'),
            'meta' => $moderation['moderation_meta'],
        ]);

        if ($moderation['moderation_status'] === 'hold') {
            ModeratePostJob::dispatch($doubt->id)->onQueue('moderation');
            if ($imagePath) {
                ModerateImageJob::dispatch('doubt', $doubt->id)->onQueue('moderation');
            }
        }

        return [
            'doubt' => $this->canViewDoubt($user, $doubt) ? $this->formatDoubt($doubt->load('user'), $user, []) : null,
            'published' => $moderation['moderation_status'] === 'approved',
            'message' => $moderation['message'],
            'moderation' => $this->formatModerationResult($moderation),
        ];
    }

    public function createAdminPost(User $admin, array $data): Doubt
    {
        abort_unless($admin->isAdmin(), 403, 'Only admins can create community updates.');

        $post = Doubt::query()->create([
            'user_id' => $admin->id,
            'title' => trim($data['title']),
            'description' => trim($data['description']),
            'post_type' => $data['post_type'],
            'is_admin_post' => true,
            'pin_slot' => null,
            'image_url' => isset($data['image']) ? $this->storeImage($data['image'], 'community/admin') : null,
            'tags' => $this->normalizeTags($data['tags'] ?? [], true),
            'moderation_status' => 'approved',
            'visibility_status' => 'public',
            'moderation_score' => 5,
            'moderation_reason' => 'admin_post',
            'moderated_at' => now(),
            'is_hidden' => false,
        ]);

        $this->moderationDecisionService->log($post, $admin, 'admin_create_post', 'approve', [
            'risk_score' => 5,
            'reason' => 'admin_post',
        ]);

        return $post;
    }

    public function showDoubt(User $user, Doubt $doubt, string $sort = 'top'): array
    {
        abort_if($this->isBlockedByViewer($user, (int) $doubt->user_id), 404);
        abort_unless($this->canViewDoubt($user, $doubt), 404);

        $doubt->load('user');
        $blockedUserIds = $this->blockedUserIds($user);

        $replies = $doubt->replies()
            ->with('user')
            ->whereHas('user', fn (Builder $query) => $query->where('status', '!=', 'blocked'))
            ->when(! empty($blockedUserIds), fn (Builder $query) => $query->whereNotIn('user_id', $blockedUserIds))
            ->where(function (Builder $query) use ($user) {
                $query
                    ->where(function (Builder $visible) {
                        $visible
                            ->where('moderation_status', 'approved')
                            ->where('visibility_status', 'public');
                    })
                    ->orWhere(function (Builder $shadow) use ($user) {
                        $shadow
                            ->where('user_id', $user->id)
                            ->where('moderation_status', 'approved')
                            ->where('visibility_status', 'shadow_hidden');
                    });
            })
            ->when($sort === 'top', fn (Builder $query) => $query->orderByDesc('upvotes_count')->orderBy('created_at'))
            ->when($sort === 'latest', fn (Builder $query) => $query->latest())
            ->get();

        $replyVotes = CommunityUpvote::query()
            ->where('user_id', $user->id)
            ->where('upvoteable_type', DoubtReply::class)
            ->whereIn('upvoteable_id', $replies->pluck('id'))
            ->get(['upvoteable_id', 'vote_type']);

        $replyUpvotes = $replyVotes->where('vote_type', 'upvote')->pluck('upvoteable_id')->map(fn ($id) => (int) $id)->all();
        $replyDownvotes = $replyVotes->where('vote_type', 'downvote')->pluck('upvoteable_id')->map(fn ($id) => (int) $id)->all();

        $doubtVote = CommunityUpvote::query()
            ->where('user_id', $user->id)
            ->where('upvoteable_type', Doubt::class)
            ->where('upvoteable_id', $doubt->id)
            ->first();

        return [
            'doubt' => $this->formatDoubt(
                $doubt,
                $user,
                $doubtVote?->vote_type === 'upvote' ? [$doubt->id] : [],
                $doubtVote?->vote_type === 'downvote' ? [$doubt->id] : [],
            ),
            'replies' => $replies->map(fn (DoubtReply $reply) => $this->formatReply($reply, $replyUpvotes, $replyDownvotes, $user))->values(),
            'sort' => $sort,
        ];
    }

    public function createReply(User $user, array $data): array
    {
        $this->ensureCommunityWriteAccess($user);

        $doubt = Doubt::query()->findOrFail($data['doubt_id']);
        abort_unless($this->canViewDoubt($user, $doubt), 404);

        $moderation = $this->moderationDecisionService->moderateCreate($user, 'reply', $data);
        $imagePath = isset($data['image']) ? $this->storeImage($data['image'], 'community/replies') : null;

        $reply = DB::transaction(function () use ($user, $data, $doubt, $moderation, $imagePath) {
            $reply = DoubtReply::query()->create([
                'doubt_id' => $doubt->id,
                'user_id' => $user->id,
                'text' => trim($data['text']),
                'image_url' => $imagePath,
                'moderation_status' => $moderation['moderation_status'],
                'visibility_status' => $moderation['visibility_status'],
                'moderation_score' => $moderation['moderation_score'],
                'moderation_reason' => $moderation['moderation_reason'],
                'moderation_meta' => $moderation['moderation_meta'],
                'moderated_at' => now(),
                'content_fingerprint' => $moderation['fingerprint'],
            ]);

            if ($moderation['moderation_status'] === 'approved') {
                $doubt->increment('replies_count');
            }

            return $reply;
        });

        $this->moderationDecisionService->log($reply, $user, 'create_reply', $moderation['action'], [
            'risk_score' => $moderation['moderation_score'],
            'reason' => $moderation['moderation_reason'],
            'matched_terms' => data_get($moderation, 'moderation_meta.matched_terms'),
            'meta' => $moderation['moderation_meta'],
        ]);

        if ($moderation['moderation_status'] === 'hold') {
            ModerateCommentJob::dispatch($reply->id)->onQueue('moderation');
            if ($imagePath) {
                ModerateImageJob::dispatch('reply', $reply->id)->onQueue('moderation');
            }
        }

        return [
            'reply' => $moderation['moderation_status'] === 'approved'
                ? $this->formatReply($reply->load('user'), [], [], $user)
                : null,
            'published' => $moderation['moderation_status'] === 'approved',
            'message' => $moderation['message'],
            'moderation' => $this->formatModerationResult($moderation),
        ];
    }

    public function updateDoubt(User $user, Doubt $doubt, array $data): array
    {
        $this->ensureCommunityWriteAccess($user);
        abort_unless($this->canManageDoubt($user, $doubt), 403, 'You cannot edit this post.');

        $moderation = $this->moderationDecisionService->moderateEdit($user, 'doubt', $data);
        $currentImage = $doubt->image_url;
        $candidateImage = $currentImage;

        if (($data['image'] ?? null) instanceof UploadedFile) {
            $candidateImage = $this->storeImage($data['image'], 'community/doubts');
        } elseif ((bool) ($data['remove_image'] ?? false)) {
            $candidateImage = null;
        }

        if ($moderation['moderation_status'] === 'approved') {
            $doubt->update([
                'title' => trim($data['title']),
                'description' => trim($data['description']),
                'tags' => $this->normalizeTags($data['tags'] ?? []),
                'image_url' => $candidateImage,
                'moderation_status' => $moderation['moderation_status'],
                'visibility_status' => $moderation['visibility_status'],
                'moderation_score' => $moderation['moderation_score'],
                'moderation_reason' => $moderation['moderation_reason'],
                'moderation_meta' => $moderation['moderation_meta'],
                'moderated_at' => now(),
                'is_edited' => true,
                'content_fingerprint' => $moderation['fingerprint'],
                'is_hidden' => $moderation['visibility_status'] !== 'public',
            ]);

            if ($candidateImage !== $currentImage) {
                $this->communityImageService->deleteStoredImage($currentImage);
            }
        } elseif ($candidateImage !== $currentImage) {
            $this->communityImageService->deleteStoredImage($candidateImage);
        }

        $this->moderationDecisionService->captureEditHistory($doubt, $user, [
            'title' => trim($data['title']),
            'description' => trim($data['description']),
            'tags' => $this->normalizeTags($data['tags'] ?? []),
            'image_url' => $moderation['moderation_status'] === 'approved' ? $candidateImage : $currentImage,
        ], $moderation);

        $this->moderationDecisionService->log($doubt, $user, 'edit_doubt', $moderation['action'], [
            'risk_score' => $moderation['moderation_score'],
            'reason' => $moderation['moderation_reason'],
            'meta' => $moderation['moderation_meta'],
        ]);

        if ($moderation['moderation_status'] === 'hold') {
            ModeratePostJob::dispatch($doubt->id)->onQueue('moderation');
        }

        $doubtVote = CommunityUpvote::query()
            ->where('user_id', $user->id)
            ->where('upvoteable_type', Doubt::class)
            ->where('upvoteable_id', $doubt->id)
            ->first();

        return [
            'doubt' => $this->formatDoubt(
                $doubt->fresh('user'),
                $user,
                $doubtVote?->vote_type === 'upvote' ? [$doubt->id] : [],
                $doubtVote?->vote_type === 'downvote' ? [$doubt->id] : [],
            ),
            'published' => $moderation['moderation_status'] === 'approved',
            'message' => $moderation['message'],
            'moderation' => $this->formatModerationResult($moderation),
        ];
    }

    public function updateReply(User $user, DoubtReply $reply, array $data): array
    {
        $this->ensureCommunityWriteAccess($user);
        abort_unless($this->canManageReply($user, $reply), 403, 'You cannot edit this reply.');

        $moderation = $this->moderationDecisionService->moderateEdit($user, 'reply', $data);
        $currentImage = $reply->image_url;
        $candidateImage = $currentImage;

        if (($data['image'] ?? null) instanceof UploadedFile) {
            $candidateImage = $this->storeImage($data['image'], 'community/replies');
        } elseif ((bool) ($data['remove_image'] ?? false)) {
            $candidateImage = null;
        }

        if ($moderation['moderation_status'] === 'approved') {
            $reply->update([
                'text' => trim($data['text']),
                'image_url' => $candidateImage,
                'moderation_status' => $moderation['moderation_status'],
                'visibility_status' => $moderation['visibility_status'],
                'moderation_score' => $moderation['moderation_score'],
                'moderation_reason' => $moderation['moderation_reason'],
                'moderation_meta' => $moderation['moderation_meta'],
                'moderated_at' => now(),
                'is_edited' => true,
                'content_fingerprint' => $moderation['fingerprint'],
            ]);

            if ($candidateImage !== $currentImage) {
                $this->communityImageService->deleteStoredImage($currentImage);
            }
        } elseif ($candidateImage !== $currentImage) {
            $this->communityImageService->deleteStoredImage($candidateImage);
        }

        $this->moderationDecisionService->captureEditHistory($reply, $user, [
            'text' => trim($data['text']),
            'image_url' => $moderation['moderation_status'] === 'approved' ? $candidateImage : $currentImage,
        ], $moderation);

        $this->moderationDecisionService->log($reply, $user, 'edit_reply', $moderation['action'], [
            'risk_score' => $moderation['moderation_score'],
            'reason' => $moderation['moderation_reason'],
            'meta' => $moderation['moderation_meta'],
        ]);

        if ($moderation['moderation_status'] === 'hold') {
            ModerateCommentJob::dispatch($reply->id)->onQueue('moderation');
        }

        $replyVote = CommunityUpvote::query()
            ->where('user_id', $user->id)
            ->where('upvoteable_type', DoubtReply::class)
            ->where('upvoteable_id', $reply->id)
            ->first();

        return [
            'reply' => $this->formatReply(
                $reply->fresh('user'),
                $replyVote?->vote_type === 'upvote' ? [$reply->id] : [],
                $replyVote?->vote_type === 'downvote' ? [$reply->id] : [],
                $user,
            ),
            'published' => $moderation['moderation_status'] === 'approved',
            'message' => $moderation['message'],
            'moderation' => $this->formatModerationResult($moderation),
        ];
    }

    public function reviewDoubt(User $admin, Doubt $doubt, string $decision, ?string $reason = null): Doubt
    {
        abort_unless($admin->isAdmin(), 403);
        $this->moderationDecisionService->applyAdminDecision($doubt, $admin, $decision, $reason);

        return $doubt->fresh('user');
    }

    public function reviewReply(User $admin, DoubtReply $reply, string $decision, ?string $reason = null): DoubtReply
    {
        abort_unless($admin->isAdmin(), 403);
        $this->moderationDecisionService->applyAdminDecision($reply, $admin, $decision, $reason);

        $reply->doubt?->update([
            'replies_count' => $reply->doubt->replies()
                ->where('moderation_status', 'approved')
                ->whereIn('visibility_status', ['public', 'shadow_hidden'])
                ->count(),
        ]);

        return $reply->fresh(['user', 'doubt']);
    }

    public function reModerateDoubt(Doubt $doubt): Doubt
    {
        $decision = $this->moderationDecisionService->reModerateExistingDoubt($doubt->loadMissing('user'));
        $doubt->update([
            'moderation_status' => $decision['moderation_status'],
            'visibility_status' => $decision['visibility_status'],
            'moderation_score' => $decision['moderation_score'],
            'moderation_reason' => $decision['moderation_reason'],
            'moderation_meta' => $decision['moderation_meta'],
            'moderated_at' => now(),
            'content_fingerprint' => $decision['fingerprint'],
            'is_hidden' => $decision['visibility_status'] !== 'public',
        ]);

        $this->moderationDecisionService->log($doubt, $doubt->user, 'retry_doubt', $decision['action'], [
            'risk_score' => $decision['moderation_score'],
            'reason' => $decision['moderation_reason'],
            'meta' => $decision['moderation_meta'],
        ]);

        return $doubt->fresh('user');
    }

    public function reModerateReply(DoubtReply $reply): DoubtReply
    {
        $decision = $this->moderationDecisionService->reModerateExistingReply($reply->loadMissing('user', 'doubt'));
        $reply->update([
            'moderation_status' => $decision['moderation_status'],
            'visibility_status' => $decision['visibility_status'],
            'moderation_score' => $decision['moderation_score'],
            'moderation_reason' => $decision['moderation_reason'],
            'moderation_meta' => $decision['moderation_meta'],
            'moderated_at' => now(),
            'content_fingerprint' => $decision['fingerprint'],
        ]);

        if ($reply->doubt) {
            $reply->doubt->update([
                'replies_count' => $reply->doubt->replies()
                    ->where('moderation_status', 'approved')
                    ->whereIn('visibility_status', ['public', 'shadow_hidden'])
                    ->count(),
            ]);
        }

        $this->moderationDecisionService->log($reply, $reply->user, 'retry_reply', $decision['action'], [
            'risk_score' => $decision['moderation_score'],
            'reason' => $decision['moderation_reason'],
            'meta' => $decision['moderation_meta'],
        ]);

        return $reply->fresh(['user', 'doubt']);
    }

    public function reportDoubt(User $reporter, Doubt $doubt, array $data): array
    {
        return $this->moderationDecisionService->reportContent($reporter, $doubt, $data);
    }

    public function reportReply(User $reporter, DoubtReply $reply, array $data): array
    {
        return $this->moderationDecisionService->reportContent($reporter, $reply, $data);
    }

    public function blockedUsers(User $user): array
    {
        if (! $this->communityBlocksAvailable()) {
            return [];
        }

        return CommunityUserBlock::query()
            ->with('blockedUser')
            ->where('blocker_user_id', $user->id)
            ->latest('id')
            ->get()
            ->map(fn (CommunityUserBlock $block) => [
                'id' => (string) $block->blocked_user_id,
                'name' => $block->blockedUser?->name ?: 'Blocked user',
            ])
            ->values()
            ->all();
    }

    public function blockUser(User $user, User $target): array
    {
        $this->ensureCommunityAccess($user);
        abort_if((int) $user->id === (int) $target->id, 422, 'You cannot block yourself.');

        if (! $this->communityBlocksAvailable()) {
            return [
                'user_id' => (string) $target->id,
                'name' => $target->name,
                'message' => 'Block list will be available after the latest app update migration is applied.',
            ];
        }

        CommunityUserBlock::query()->firstOrCreate([
            'blocker_user_id' => $user->id,
            'blocked_user_id' => $target->id,
        ]);

        unset($this->blockedUserIdsCache[$user->id]);

        return [
            'user_id' => (string) $target->id,
            'name' => $target->name,
            'message' => 'User blocked. Their community posts and replies will stay hidden.',
        ];
    }

    public function unblockUser(User $user, User $target): array
    {
        $this->ensureCommunityAccess($user);

        if (! $this->communityBlocksAvailable()) {
            return [
                'user_id' => (string) $target->id,
                'name' => $target->name,
                'message' => 'Block list is not available yet.',
            ];
        }

        CommunityUserBlock::query()
            ->where('blocker_user_id', $user->id)
            ->where('blocked_user_id', $target->id)
            ->delete();

        unset($this->blockedUserIdsCache[$user->id]);

        return [
            'user_id' => (string) $target->id,
            'name' => $target->name,
            'message' => 'User unblocked.',
        ];
    }

    public function toggleUpvote(User $user, array $data): array
    {
        return $this->toggleVote($user, $data, 'upvote');
    }

    public function toggleDownvote(User $user, array $data): array
    {
        return $this->toggleVote($user, $data, 'downvote');
    }

    public function markSolved(User $user, int $doubtId): array
    {
        $this->ensureCommunityWriteAccess($user);

        $doubt = Doubt::query()->with('user')->findOrFail($doubtId);

        abort_unless(
            $this->canToggleSolved($user, $doubt),
            403,
            'Only the doubt creator or an admin can update solved status.'
        );

        $doubt->update([
            'is_solved' => ! $doubt->is_solved,
        ]);

        $doubtVote = CommunityUpvote::query()
            ->where('user_id', $user->id)
            ->where('upvoteable_type', Doubt::class)
            ->where('upvoteable_id', $doubt->id)
            ->first();

        return $this->formatDoubt(
            $doubt->fresh('user'),
            $user,
            $doubtVote?->vote_type === 'upvote' ? [$doubt->id] : [],
            $doubtVote?->vote_type === 'downvote' ? [$doubt->id] : [],
        );
    }

    public function setPinned(Doubt $doubt, ?string $slot): void
    {
        abort_if($doubt->moderation_status !== 'approved', 422, 'Only approved posts can be pinned.');

        if ($slot === 'admin') {
            abort_unless($doubt->is_admin_post, 422, 'Only admin posts can use the admin pin slot.');
        }

        if ($slot === 'doubt') {
            abort_if($doubt->is_admin_post, 422, 'The learner doubt pin slot is reserved for student doubts.');
        }

        DB::transaction(function () use ($doubt, $slot) {
            if ($slot) {
                Doubt::query()
                    ->where('pin_slot', $slot)
                    ->whereKeyNot($doubt->id)
                    ->update(['pin_slot' => null]);
            }

            $doubt->update([
                'pin_slot' => $slot,
            ]);
        });
    }

    public function deleteDoubt(Doubt $doubt): void
    {
        $doubt->loadMissing('replies', 'editHistories');

        foreach ($doubt->replies as $reply) {
            $this->communityImageService->deleteStoredImage($reply->image_url);
        }

        foreach ($doubt->editHistories as $history) {
            $this->communityImageService->deleteStoredImage($history->image_url);
        }

        ModerationReport::query()
            ->where('reportable_type', Doubt::class)
            ->where('reportable_id', $doubt->id)
            ->delete();

        PostEditHistory::query()
            ->where('editable_type', Doubt::class)
            ->where('editable_id', $doubt->id)
            ->delete();

        $this->communityImageService->deleteStoredImage($doubt->image_url);
        $doubt->delete();
    }

    public function deleteDoubtForUser(User $user, Doubt $doubt): void
    {
        $this->ensureCommunityWriteAccess($user);
        abort_unless($this->canManageDoubt($user, $doubt), 403, 'You cannot delete this post.');

        $this->deleteDoubt($doubt);
    }

    public function deleteReply(DoubtReply $reply): void
    {
        DB::transaction(function () use ($reply) {
            $reply->loadMissing('editHistories');
            $doubt = $reply->doubt;
            $this->communityImageService->deleteStoredImage($reply->image_url);
            foreach ($reply->editHistories as $history) {
                $this->communityImageService->deleteStoredImage($history->image_url);
            }

            ModerationReport::query()
                ->where('reportable_type', DoubtReply::class)
                ->where('reportable_id', $reply->id)
                ->delete();

            PostEditHistory::query()
                ->where('editable_type', DoubtReply::class)
                ->where('editable_id', $reply->id)
                ->delete();

            $reply->delete();

            if ($doubt) {
                $doubt->update([
                    'replies_count' => $doubt->replies()
                        ->where('moderation_status', 'approved')
                        ->whereIn('visibility_status', ['public', 'shadow_hidden'])
                        ->count(),
                ]);
            }
        });
    }

    public function deleteReplyForUser(User $user, DoubtReply $reply): void
    {
        $this->ensureCommunityWriteAccess($user);
        abort_unless($this->canManageReply($user, $reply), 403, 'You cannot delete this reply.');

        $this->deleteReply($reply);
    }

    public function formatDoubt(Doubt $doubt, User $viewer, array $upvotedIds = [], array $downvotedIds = []): array
    {
        $canWrite = $this->canWriteCommunity($viewer);

        return [
            'id' => (string) $doubt->id,
            'userId' => (string) $doubt->user_id,
            'title' => $doubt->title,
            'description' => $doubt->description,
            'postType' => $doubt->post_type,
            'isAdminPost' => (bool) $doubt->is_admin_post,
            'pinSlot' => $doubt->pin_slot,
            'isPinned' => ! empty($doubt->pin_slot),
            'imageUrl' => $this->resolveUrl($doubt->image_url),
            'tags' => array_values($doubt->tags ?? []),
            'upvotesCount' => (int) $doubt->upvotes_count,
            'downvotesCount' => (int) $doubt->downvotes_count,
            'repliesCount' => (int) $doubt->replies_count,
            'isSolved' => (bool) $doubt->is_solved,
            'createdAt' => optional($doubt->created_at)->toIso8601String(),
            'hasUpvoted' => in_array((int) $doubt->id, $upvotedIds, true),
            'hasDownvoted' => in_array((int) $doubt->id, $downvotedIds, true),
            'isOwner' => (int) $doubt->user_id === (int) $viewer->id,
            'canEdit' => $canWrite && $this->canManageDoubt($viewer, $doubt),
            'canDelete' => $canWrite && $this->canManageDoubt($viewer, $doubt),
            'canManage' => $canWrite && $this->canManageDoubt($viewer, $doubt),
            'canMarkSolved' => $canWrite && $this->canToggleSolved($viewer, $doubt),
            'canReport' => (int) $doubt->user_id !== (int) $viewer->id,
            'isBlockedByViewer' => $this->isBlockedByViewer($viewer, (int) $doubt->user_id),
            'moderationStatus' => $doubt->moderation_status,
            'visibilityStatus' => $doubt->visibility_status,
            'user' => $this->formatUser($doubt->user),
        ];
    }

    public function formatReply(DoubtReply $reply, array $upvotedIds = [], array $downvotedIds = [], ?User $viewer = null): array
    {
        $canWrite = $viewer ? $this->canWriteCommunity($viewer) : false;

        return [
            'id' => (string) $reply->id,
            'doubtId' => (string) $reply->doubt_id,
            'userId' => (string) $reply->user_id,
            'text' => $reply->text,
            'imageUrl' => $this->resolveUrl($reply->image_url),
            'upvotesCount' => (int) $reply->upvotes_count,
            'downvotesCount' => (int) $reply->downvotes_count,
            'createdAt' => optional($reply->created_at)->toIso8601String(),
            'hasUpvoted' => in_array((int) $reply->id, $upvotedIds, true),
            'hasDownvoted' => in_array((int) $reply->id, $downvotedIds, true),
            'user' => $this->formatUser($reply->user),
            'isOwner' => $viewer ? (int) $reply->user_id === (int) $viewer->id : false,
            'canEdit' => $viewer ? ($canWrite && $this->canManageReply($viewer, $reply)) : false,
            'canDelete' => $viewer ? ($canWrite && $this->canManageReply($viewer, $reply)) : false,
            'canManage' => $viewer ? ($canWrite && $this->canManageReply($viewer, $reply)) : false,
            'canReport' => $viewer ? (int) $reply->user_id !== (int) $viewer->id : false,
            'isBlockedByViewer' => $viewer ? $this->isBlockedByViewer($viewer, (int) $reply->user_id) : false,
            'moderationStatus' => $reply->moderation_status,
            'visibilityStatus' => $reply->visibility_status,
        ];
    }

    protected function toggleVote(User $user, array $data, string $voteType): array
    {
        $this->ensureCommunityAccess($user);

        $target = $this->resolveUpvoteTarget($data);

        $state = DB::transaction(function () use ($user, $target, $voteType) {
            $existing = CommunityUpvote::query()
                ->where('user_id', $user->id)
                ->where('upvoteable_type', $target::class)
                ->where('upvoteable_id', $target->getKey())
                ->first();

            if ($existing && $existing->vote_type === $voteType) {
                $existing->delete();
                $target->decrement($voteType === 'upvote' ? 'upvotes_count' : 'downvotes_count');

                return [
                    'hasUpvoted' => false,
                    'hasDownvoted' => false,
                ];
            }

            if ($existing) {
                if ($existing->vote_type === 'upvote') {
                    $target->decrement('upvotes_count');
                } elseif ($existing->vote_type === 'downvote') {
                    $target->decrement('downvotes_count');
                }

                $existing->update([
                    'vote_type' => $voteType,
                ]);
            } else {
                CommunityUpvote::query()->create([
                    'user_id' => $user->id,
                    'upvoteable_type' => $target::class,
                    'upvoteable_id' => $target->getKey(),
                    'vote_type' => $voteType,
                ]);
            }

            $target->increment($voteType === 'upvote' ? 'upvotes_count' : 'downvotes_count');

            return [
                'hasUpvoted' => $voteType === 'upvote',
                'hasDownvoted' => $voteType === 'downvote',
            ];
        });

        $target->refresh();

        return [
            'targetType' => $target instanceof Doubt ? 'doubt' : 'reply',
            'targetId' => (string) $target->id,
            'upvotesCount' => (int) $target->upvotes_count,
            'downvotesCount' => (int) $target->downvotes_count,
            'hasUpvoted' => $state['hasUpvoted'],
            'hasDownvoted' => $state['hasDownvoted'],
        ];
    }

    protected function formatUser(?User $user): array
    {
        return [
            'id' => (string) $user?->id,
            'name' => $user?->name,
            'avatar' => $this->resolveUrl($user?->avatar_url),
        ];
    }

    protected function blockedUserIds(User $user): array
    {
        if (! $this->communityBlocksAvailable()) {
            return [];
        }

        if (array_key_exists($user->id, $this->blockedUserIdsCache)) {
            return $this->blockedUserIdsCache[$user->id];
        }

        return $this->blockedUserIdsCache[$user->id] = CommunityUserBlock::query()
            ->where('blocker_user_id', $user->id)
            ->pluck('blocked_user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    protected function isBlockedByViewer(User $viewer, int $targetUserId): bool
    {
        if ((int) $viewer->id === $targetUserId) {
            return false;
        }

        return in_array($targetUserId, $this->blockedUserIds($viewer), true);
    }

    protected function communityBlocksAvailable(): bool
    {
        static $available;

        if ($available !== null) {
            return $available;
        }

        try {
            $available = Schema::hasTable('community_user_blocks');
        } catch (\Throwable) {
            $available = false;
        }

        return $available;
    }

    protected function paginationPayload(Paginator $paginator): array
    {
        return [
            'currentPage' => $paginator->currentPage(),
            'nextPage' => $paginator->hasMorePages() ? $paginator->currentPage() + 1 : null,
            'hasMore' => $paginator->hasMorePages(),
            'limit' => $paginator->perPage(),
        ];
    }

    protected function applyFeedFilter(Builder $query, string $filter): void
    {
        if ($filter === 'solved') {
            $query->where('is_solved', true);

            return;
        }

        if ($filter === 'unsolved') {
            $query->where('is_solved', false);

            return;
        }

        $subjectTag = self::SUBJECT_FILTER_MAP[$filter] ?? null;
        if ($subjectTag) {
            $query->whereJsonContains('tags', $subjectTag);
        }
    }

    protected function applyVisibleDoubtScope(Builder $query, User $user): void
    {
        $query->where(function (Builder $visibility) use ($user) {
            $visibility
                ->where(function (Builder $public) {
                    $public
                        ->where('moderation_status', 'approved')
                        ->where('visibility_status', 'public');
                })
                ->orWhere(function (Builder $shadow) use ($user) {
                    $shadow
                        ->where('user_id', $user->id)
                        ->where('moderation_status', 'approved')
                        ->where('visibility_status', 'shadow_hidden');
                });
        });
    }

    protected function resolveUpvoteTarget(array $data): Model
    {
        if (! empty($data['reply_id'])) {
            return DoubtReply::query()->findOrFail($data['reply_id']);
        }

        return Doubt::query()->findOrFail($data['doubt_id']);
    }

    protected function normalizeTags(array $tags, bool $allowAnnouncement = false): array
    {
        $allowedTags = collect(array_merge(
            self::SUBJECT_TAGS,
            self::TYPE_TAGS,
            $allowAnnouncement ? ['Announcement'] : [],
        ))->mapWithKeys(fn (string $tag) => [Str::lower($tag) => $tag]);

        return collect($tags)
            ->filter(fn ($tag) => is_string($tag) && trim($tag) !== '')
            ->map(fn (string $tag) => $allowedTags[Str::lower(trim($tag))] ?? null)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    protected function ensureCommunityAccess(User $user): void
    {
        abort_if($user->status === 'blocked', 403, 'Your account is blocked from community actions.');
    }

    protected function ensureCommunityWriteAccess(User $user): void
    {
        $this->ensureCommunityAccess($user);
        abort_unless($this->canWriteCommunity($user), 403, self::COMMUNITY_WRITE_LOCK_MESSAGE);
    }

    protected function canWriteCommunity(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return Str::lower((string) $user->plan_type) === 'premium';
    }

    protected function storeImage(UploadedFile $file, string $directory): string
    {
        return $this->communityImageService->storeUploadedImage($file, $directory);
    }

    protected function canManageDoubt(User $user, Doubt $doubt): bool
    {
        return $user->isAdmin() || (int) $doubt->user_id === (int) $user->id;
    }

    protected function canManageReply(User $user, DoubtReply $reply): bool
    {
        return $user->isAdmin() || (int) $reply->user_id === (int) $user->id;
    }

    protected function canToggleSolved(User $user, Doubt $doubt): bool
    {
        return $doubt->post_type === 'doubt'
            && ! $doubt->is_admin_post
            && $this->canManageDoubt($user, $doubt);
    }

    protected function canViewDoubt(User $user, Doubt $doubt): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($doubt->relationLoaded('user')) {
            if ($doubt->user && $doubt->user->status === 'blocked') {
                return false;
            }
        } elseif (
            User::query()
                ->whereKey($doubt->user_id)
                ->where('status', 'blocked')
                ->exists()
        ) {
            return false;
        }

        if ($doubt->moderation_status === 'approved' && $doubt->visibility_status === 'public') {
            return true;
        }

        return $doubt->moderation_status === 'approved'
            && $doubt->visibility_status === 'shadow_hidden'
            && (int) $doubt->user_id === (int) $user->id;
    }

    protected function formatModerationResult(array $decision): array
    {
        return [
            'status' => $decision['moderation_status'],
            'visibility' => $decision['visibility_status'],
            'score' => $decision['moderation_score'],
            'message' => $decision['message'],
        ];
    }

    protected function resolveUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        $request = request();
        $baseUrl = null;

        if ($request) {
            $requestRoot = trim((string) $request->root());
            if ($requestRoot !== '') {
                $baseUrl = rtrim($requestRoot, '/');
            }
        }

        if (! $baseUrl) {
            $configuredAppUrl = trim((string) config('app.url'));
            if ($configuredAppUrl !== '') {
                $baseUrl = rtrim($configuredAppUrl, '/');
            }
        }

        if (! $baseUrl) {
            return '/'.ltrim($path, '/');
        }

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }
}
