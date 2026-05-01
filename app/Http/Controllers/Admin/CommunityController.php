<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\User;
use App\Services\CommunityService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CommunityController extends Controller
{
    public function index(): View
    {
        return view('admin.community.index', [
            'stats' => [
                'total_posts' => Doubt::query()->count(),
                'held_posts' => Doubt::query()->where('moderation_status', 'hold')->count(),
                'blocked_posts' => Doubt::query()->where('moderation_status', 'blocked')->count(),
                'announcements' => Doubt::query()->where('post_type', 'announcement')->count(),
                'pinned_cards' => Doubt::query()->whereNotNull('pin_slot')->count(),
                'replies' => DoubtReply::query()->count(),
                'held_replies' => DoubtReply::query()->where('moderation_status', 'hold')->count(),
                'solved_posts' => Doubt::query()->where('is_solved', true)->count(),
                'blocked_users' => User::query()->where('status', 'blocked')->where('role', 'student')->count(),
            ],
            'posts' => Doubt::query()
                ->with('user')
                ->withCount('replies')
                ->orderByRaw("case when pin_slot = 'admin' then 0 when pin_slot = 'doubt' then 1 else 2 end")
                ->latest()
                ->take(16)
                ->get(),
            'reviewPosts' => Doubt::query()
                ->with('user')
                ->whereIn('moderation_status', ['hold', 'blocked', 'hidden'])
                ->latest()
                ->take(16)
                ->get(),
            'replies' => DoubtReply::query()
                ->with(['user', 'doubt'])
                ->latest()
                ->take(14)
                ->get(),
            'reviewReplies' => DoubtReply::query()
                ->with(['user', 'doubt'])
                ->whereIn('moderation_status', ['hold', 'blocked', 'hidden'])
                ->latest()
                ->take(14)
                ->get(),
            'reports' => \App\Models\ModerationReport::query()
                ->with(['reporter', 'targetUser'])
                ->latest()
                ->take(18)
                ->get(),
            'subjectTags' => CommunityService::SUBJECT_TAGS,
            'typeTags' => array_merge(CommunityService::TYPE_TAGS, ['Announcement']),
        ]);
    }

    public function store(Request $request, CommunityService $communityService): RedirectResponse
    {
        $allowedTags = array_merge(CommunityService::SUBJECT_TAGS, CommunityService::TYPE_TAGS, ['Announcement']);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:4000'],
            'post_type' => ['required', 'in:doubt,announcement'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'in:'.implode(',', $allowedTags)],
            'pin_slot' => ['nullable', 'in:none,admin'],
            'image' => ['nullable', 'image', 'max:12288'],
        ]);

        $post = $communityService->createAdminPost($request->user(), $data);

        if (($data['pin_slot'] ?? 'none') === 'admin') {
            $communityService->setPinned($post, 'admin');
        }

        return back()->with('status', 'Community card published.');
    }

    public function pin(Request $request, Doubt $doubt, CommunityService $communityService): RedirectResponse
    {
        $data = $request->validate([
            'slot' => ['required', 'in:none,admin,doubt'],
        ]);

        $communityService->setPinned($doubt, $data['slot'] === 'none' ? null : $data['slot']);

        return back()->with('status', 'Pinned placement updated.');
    }

    public function destroy(Doubt $doubt, CommunityService $communityService): RedirectResponse
    {
        $communityService->deleteDoubt($doubt);

        return back()->with('status', 'Community post removed.');
    }

    public function destroyReply(DoubtReply $doubtReply, CommunityService $communityService): RedirectResponse
    {
        $communityService->deleteReply($doubtReply);

        return back()->with('status', 'Comment removed.');
    }

    public function reviewPost(Request $request, Doubt $doubt, CommunityService $communityService): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,hold,block,hide'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $communityService->reviewDoubt($request->user(), $doubt, $data['decision'], $data['reason'] ?? null);

        return back()->with('status', 'Post moderation updated.');
    }

    public function reviewReply(Request $request, DoubtReply $doubtReply, CommunityService $communityService): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,hold,block,hide'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $communityService->reviewReply($request->user(), $doubtReply, $data['decision'], $data['reason'] ?? null);

        return back()->with('status', 'Reply moderation updated.');
    }

    public function toggleUser(User $user): RedirectResponse
    {
        abort_if($user->isAdmin(), 422, 'Admin users cannot be blocked here.');

        $user->update([
            'status' => $user->status === 'blocked' ? 'active' : 'blocked',
        ]);

        return back()->with('status', $user->status === 'blocked' ? 'User blocked from community.' : 'User restored.');
    }
}
