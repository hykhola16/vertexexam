<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\User;
use App\Services\CommunityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommunityController extends Controller
{
    public function index(Request $request, CommunityService $communityService): JsonResponse
    {
        $filters = array_merge(['all', 'solved', 'unsolved'], array_keys(CommunityService::SUBJECT_FILTER_MAP));

        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
            'q' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', Rule::in($filters)],
        ]);

        return response()->json($communityService->feed(
            $request->user(),
            $data['page'] ?? 1,
            $data['limit'] ?? 10,
            $data['q'] ?? null,
            $data['filter'] ?? 'all',
        ));
    }

    public function store(Request $request, CommunityService $communityService): JsonResponse
    {
        $this->ensureCurrentTermsAccepted($request);

        $allowedTags = array_merge(CommunityService::SUBJECT_TAGS, CommunityService::TYPE_TAGS);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:4000'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', Rule::in($allowedTags)],
            'image' => ['nullable', 'image', 'max:12288'],
        ]);

        return response()->json($communityService->createDoubt($request->user(), $data), 201);
    }

    public function show(Request $request, Doubt $doubt, CommunityService $communityService): JsonResponse
    {
        $data = $request->validate([
            'sort' => ['nullable', Rule::in(['top', 'latest'])],
        ]);

        return response()->json($communityService->showDoubt($request->user(), $doubt, $data['sort'] ?? 'top'));
    }

    public function reply(Request $request, CommunityService $communityService): JsonResponse
    {
        $this->ensureCurrentTermsAccepted($request);

        $data = $request->validate([
            'doubt_id' => ['required', 'exists:doubts,id'],
            'text' => ['required', 'string', 'max:3000'],
            'image' => ['nullable', 'image', 'max:12288'],
        ]);

        return response()->json($communityService->createReply($request->user(), $data), 201);
    }

    public function updateDoubt(Request $request, Doubt $doubt, CommunityService $communityService): JsonResponse
    {
        $allowedTags = array_merge(CommunityService::SUBJECT_TAGS, CommunityService::TYPE_TAGS);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:4000'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', Rule::in($allowedTags)],
            'image' => ['nullable', 'image', 'max:12288'],
            'remove_image' => ['nullable', 'boolean'],
        ]);

        return response()->json($communityService->updateDoubt($request->user(), $doubt, $data));
    }

    public function destroyDoubt(Request $request, Doubt $doubt, CommunityService $communityService): JsonResponse
    {
        $communityService->deleteDoubtForUser($request->user(), $doubt);

        return response()->json([
            'deleted' => true,
            'doubt_id' => (string) $doubt->id,
        ]);
    }

    public function updateReply(Request $request, DoubtReply $doubtReply, CommunityService $communityService): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:3000'],
            'image' => ['nullable', 'image', 'max:12288'],
            'remove_image' => ['nullable', 'boolean'],
        ]);

        return response()->json($communityService->updateReply($request->user(), $doubtReply, $data));
    }

    public function destroyReply(Request $request, DoubtReply $doubtReply, CommunityService $communityService): JsonResponse
    {
        $communityService->deleteReplyForUser($request->user(), $doubtReply);

        return response()->json([
            'deleted' => true,
            'reply_id' => (string) $doubtReply->id,
        ]);
    }

    public function upvote(Request $request, CommunityService $communityService): JsonResponse
    {
        $data = $request->validate([
            'doubt_id' => ['nullable', 'required_without:reply_id', 'exists:doubts,id'],
            'reply_id' => ['nullable', 'required_without:doubt_id', 'exists:doubt_replies,id'],
        ]);

        return response()->json($communityService->toggleUpvote($request->user(), $data));
    }

    public function downvote(Request $request, CommunityService $communityService): JsonResponse
    {
        $data = $request->validate([
            'doubt_id' => ['nullable', 'required_without:reply_id', 'exists:doubts,id'],
            'reply_id' => ['nullable', 'required_without:doubt_id', 'exists:doubt_replies,id'],
        ]);

        return response()->json($communityService->toggleDownvote($request->user(), $data));
    }

    public function markSolved(Request $request, CommunityService $communityService): JsonResponse
    {
        $data = $request->validate([
            'doubt_id' => ['required', 'exists:doubts,id'],
        ]);

        return response()->json([
            'doubt' => $communityService->markSolved($request->user(), (int) $data['doubt_id']),
        ]);
    }

    public function report(Request $request, CommunityService $communityService): JsonResponse
    {
        $data = $request->validate([
            'doubt_id' => ['nullable', 'required_without:reply_id', 'exists:doubts,id'],
            'reply_id' => ['nullable', 'required_without:doubt_id', 'exists:doubt_replies,id'],
            'reason' => ['required', Rule::in(['abuse', 'sexual', 'hate', 'spam', 'threat', 'other'])],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! empty($data['reply_id'])) {
            $reply = DoubtReply::query()->findOrFail($data['reply_id']);

            return response()->json([
                'reported' => true,
                'result' => $communityService->reportReply($request->user(), $reply, $data),
            ]);
        }

        $doubt = Doubt::query()->findOrFail($data['doubt_id']);

        return response()->json([
            'reported' => true,
            'result' => $communityService->reportDoubt($request->user(), $doubt, $data),
        ]);
    }

    public function blockedUsers(Request $request, CommunityService $communityService): JsonResponse
    {
        return response()->json([
            'data' => $communityService->blockedUsers($request->user()),
        ]);
    }

    public function blockUser(Request $request, User $user, CommunityService $communityService): JsonResponse
    {
        return response()->json([
            'blocked' => true,
            'result' => $communityService->blockUser($request->user(), $user),
        ]);
    }

    public function unblockUser(Request $request, User $user, CommunityService $communityService): JsonResponse
    {
        return response()->json([
            'blocked' => false,
            'result' => $communityService->unblockUser($request->user(), $user),
        ]);
    }

    public function acceptTerms(Request $request): JsonResponse
    {
        $data = $request->validate([
            'accepted' => ['required', 'accepted'],
            'version' => ['required', 'string', Rule::in([(string) config('community.terms_version')])],
        ]);

        $request->user()->forceFill([
            'community_terms_version' => $data['version'],
            'community_terms_accepted_at' => now(),
        ])->save();

        return response()->json([
            'accepted' => true,
            'version' => $data['version'],
            'accepted_at' => $request->user()->community_terms_accepted_at?->toIso8601String(),
        ]);
    }

    protected function ensureCurrentTermsAccepted(Request $request): void
    {
        $user = $request->user();
        $currentVersion = (string) config('community.terms_version');

        abort_unless(
            $user->community_terms_accepted_at && hash_equals($currentVersion, (string) $user->community_terms_version),
            428,
            'Accept the current Community Guidelines before posting.'
        );
    }
}
