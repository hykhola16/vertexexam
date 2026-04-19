<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Doubt;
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
        $allowedTags = array_merge(CommunityService::SUBJECT_TAGS, CommunityService::TYPE_TAGS);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:4000'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', Rule::in($allowedTags)],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        return response()->json([
            'doubt' => $communityService->createDoubt($request->user(), $data),
        ], 201);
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
        $data = $request->validate([
            'doubt_id' => ['required', 'exists:doubts,id'],
            'text' => ['required', 'string', 'max:3000'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        return response()->json([
            'reply' => $communityService->createReply($request->user(), $data),
        ], 201);
    }

    public function upvote(Request $request, CommunityService $communityService): JsonResponse
    {
        $data = $request->validate([
            'doubt_id' => ['nullable', 'required_without:reply_id', 'exists:doubts,id'],
            'reply_id' => ['nullable', 'required_without:doubt_id', 'exists:doubt_replies,id'],
        ]);

        return response()->json($communityService->toggleUpvote($request->user(), $data));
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
}
