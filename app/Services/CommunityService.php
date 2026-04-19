<?php

namespace App\Services;

use App\Models\CommunityUpvote;
use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\User;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CommunityService
{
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
        $paginator = Doubt::query()
            ->with(['user'])
            ->withCount('replies')
            ->where('is_hidden', false)
            ->whereHas('user', fn (Builder $query) => $query->where('status', '!=', 'blocked'))
            ->when($search, function (Builder $query, string $term) {
                $query->where(function (Builder $nested) use ($term) {
                    $nested
                        ->where('title', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhereJsonContains('tags', $term);
                });
            });

        $this->applyFeedFilter($paginator, $filter);

        $paginator = $paginator
            ->orderByRaw("case when pin_slot = 'admin' then 0 when pin_slot = 'doubt' then 1 else 2 end")
            ->orderByDesc('created_at')
            ->simplePaginate($limit, ['*'], 'page', $page);

        $upvotedIds = CommunityUpvote::query()
            ->where('user_id', $user->id)
            ->where('upvoteable_type', Doubt::class)
            ->whereIn('upvoteable_id', $paginator->getCollection()->pluck('id'))
            ->pluck('upvoteable_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return [
            'data' => $paginator->getCollection()->map(fn (Doubt $doubt) => $this->formatDoubt($doubt, $user, $upvotedIds))->values(),
            'pagination' => $this->paginationPayload($paginator),
        ];
    }

    public function createDoubt(User $user, array $data): array
    {
        $this->ensureCommunityAccess($user);

        $doubt = Doubt::query()->create([
            'user_id' => $user->id,
            'title' => trim($data['title']),
            'description' => trim($data['description']),
            'post_type' => 'doubt',
            'is_admin_post' => false,
            'pin_slot' => null,
            'image_url' => isset($data['image']) ? $this->storeImage($data['image'], 'community/doubts') : null,
            'tags' => $this->normalizeTags($data['tags'] ?? []),
        ]);

        return $this->formatDoubt($doubt->load('user'), $user, []);
    }

    public function createAdminPost(User $admin, array $data): Doubt
    {
        abort_unless($admin->isAdmin(), 403, 'Only admins can create community updates.');

        return Doubt::query()->create([
            'user_id' => $admin->id,
            'title' => trim($data['title']),
            'description' => trim($data['description']),
            'post_type' => $data['post_type'],
            'is_admin_post' => true,
            'pin_slot' => null,
            'image_url' => isset($data['image']) ? $this->storeImage($data['image'], 'community/admin') : null,
            'tags' => $this->normalizeTags($data['tags'] ?? [], true),
        ]);
    }

    public function showDoubt(User $user, Doubt $doubt, string $sort = 'top'): array
    {
        abort_if($doubt->is_hidden, 404);

        $doubt->load('user');

        $replies = $doubt->replies()
            ->with('user')
            ->whereHas('user', fn (Builder $query) => $query->where('status', '!=', 'blocked'))
            ->when($sort === 'top', fn (Builder $query) => $query->orderByDesc('upvotes_count')->orderBy('created_at'))
            ->when($sort === 'latest', fn (Builder $query) => $query->latest())
            ->get();

        $replyUpvotes = CommunityUpvote::query()
            ->where('user_id', $user->id)
            ->where('upvoteable_type', DoubtReply::class)
            ->whereIn('upvoteable_id', $replies->pluck('id'))
            ->pluck('upvoteable_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $hasUpvotedDoubt = CommunityUpvote::query()
            ->where('user_id', $user->id)
            ->where('upvoteable_type', Doubt::class)
            ->where('upvoteable_id', $doubt->id)
            ->exists();

        return [
            'doubt' => $this->formatDoubt($doubt, $user, $hasUpvotedDoubt ? [$doubt->id] : []),
            'replies' => $replies->map(fn (DoubtReply $reply) => $this->formatReply($reply, $replyUpvotes, $user))->values(),
            'sort' => $sort,
        ];
    }

    public function createReply(User $user, array $data): array
    {
        $this->ensureCommunityAccess($user);

        $doubt = Doubt::query()
            ->where('is_hidden', false)
            ->findOrFail($data['doubt_id']);

        $reply = DB::transaction(function () use ($user, $data, $doubt) {
            $reply = DoubtReply::query()->create([
                'doubt_id' => $doubt->id,
                'user_id' => $user->id,
                'text' => trim($data['text']),
                'image_url' => isset($data['image']) ? $this->storeImage($data['image'], 'community/replies') : null,
            ]);

            $doubt->increment('replies_count');

            return $reply;
        });

        return $this->formatReply($reply->load('user'), [], $user);
    }

    public function toggleUpvote(User $user, array $data): array
    {
        $this->ensureCommunityAccess($user);

        $target = $this->resolveUpvoteTarget($data);

        $wasCreated = DB::transaction(function () use ($user, $target) {
            $existing = CommunityUpvote::query()
                ->where('user_id', $user->id)
                ->where('upvoteable_type', $target::class)
                ->where('upvoteable_id', $target->getKey())
                ->first();

            if ($existing) {
                $existing->delete();
                $target->decrement('upvotes_count');

                return false;
            }

            CommunityUpvote::query()->create([
                'user_id' => $user->id,
                'upvoteable_type' => $target::class,
                'upvoteable_id' => $target->getKey(),
            ]);

            $target->increment('upvotes_count');

            return true;
        });

        $target->refresh();

        return [
            'targetType' => $target instanceof Doubt ? 'doubt' : 'reply',
            'targetId' => (string) $target->id,
            'upvotesCount' => $target->upvotes_count,
            'hasUpvoted' => $wasCreated,
        ];
    }

    public function markSolved(User $user, int $doubtId): array
    {
        $this->ensureCommunityAccess($user);

        $doubt = Doubt::query()->with('user')->findOrFail($doubtId);

        abort_unless(
            $doubt->post_type === 'doubt' && ! $doubt->is_admin_post && $doubt->user_id === $user->id,
            403,
            'Only the doubt creator can mark it as solved.'
        );

        $doubt->update([
            'is_solved' => ! $doubt->is_solved,
        ]);

        $hasUpvoted = CommunityUpvote::query()
            ->where('user_id', $user->id)
            ->where('upvoteable_type', Doubt::class)
            ->where('upvoteable_id', $doubt->id)
            ->exists();

        return $this->formatDoubt($doubt->fresh('user'), $user, $hasUpvoted ? [$doubt->id] : []);
    }

    public function setPinned(Doubt $doubt, ?string $slot): void
    {
        abort_if($doubt->is_hidden, 404);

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
        $doubt->delete();
    }

    public function deleteReply(DoubtReply $reply): void
    {
        DB::transaction(function () use ($reply) {
            $doubt = $reply->doubt;
            $reply->delete();

            if ($doubt) {
                $doubt->update([
                    'replies_count' => max(0, $doubt->replies()->count()),
                ]);
            }
        });
    }

    public function formatDoubt(Doubt $doubt, User $viewer, array $upvotedIds = []): array
    {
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
            'repliesCount' => (int) $doubt->replies_count,
            'isSolved' => (bool) $doubt->is_solved,
            'createdAt' => optional($doubt->created_at)->toIso8601String(),
            'hasUpvoted' => in_array((int) $doubt->id, $upvotedIds, true),
            'canMarkSolved' => $doubt->post_type === 'doubt'
                && ! $doubt->is_admin_post
                && (int) $doubt->user_id === (int) $viewer->id,
            'user' => $this->formatUser($doubt->user),
        ];
    }

    public function formatReply(DoubtReply $reply, array $upvotedIds = [], ?User $viewer = null): array
    {
        return [
            'id' => (string) $reply->id,
            'doubtId' => (string) $reply->doubt_id,
            'userId' => (string) $reply->user_id,
            'text' => $reply->text,
            'imageUrl' => $this->resolveUrl($reply->image_url),
            'upvotesCount' => (int) $reply->upvotes_count,
            'createdAt' => optional($reply->created_at)->toIso8601String(),
            'hasUpvoted' => in_array((int) $reply->id, $upvotedIds, true),
            'user' => $this->formatUser($reply->user),
            'isOwner' => $viewer ? (int) $reply->user_id === (int) $viewer->id : false,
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

    protected function storeImage(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, 'public');

        return Storage::url($path);
    }

    protected function resolveUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        $baseUrl = request()?->getSchemeAndHttpHost() ?: rtrim((string) config('app.url'), '/');

        return rtrim($baseUrl, '/').'/'.ltrim($path, '/');
    }
}
