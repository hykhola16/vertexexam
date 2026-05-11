<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $notifications = $this->baseQuery($user->id)
            ->take(40)
            ->get();

        return response()->json([
            'notifications' => $notifications->map(fn (AppNotification $notification) => $this->serialize($notification))->values(),
            'meta' => [
                'unread_count' => $this->baseQuery($user->id)->where('is_read', false)->count(),
            ],
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->baseQuery($user->id)
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json([
            'status' => 'ok',
            'meta' => ['unread_count' => 0],
        ]);
    }

    public function markRead(Request $request, AppNotification $appNotification): JsonResponse
    {
        abort_unless((int) $appNotification->user_id === (int) $request->user()->id, 404);

        if (! $appNotification->is_read) {
            $appNotification->forceFill(['is_read' => true])->save();
        }

        return response()->json([
            'status' => 'ok',
            'notification' => $this->serialize($appNotification->fresh()),
            'meta' => [
                'unread_count' => $this->baseQuery($request->user()->id)->where('is_read', false)->count(),
            ],
        ]);
    }

    public function destroy(Request $request, AppNotification $appNotification): JsonResponse
    {
        abort_unless((int) $appNotification->user_id === (int) $request->user()->id, 404);

        $appNotification->delete();

        return response()->json([
            'status' => 'deleted',
            'meta' => [
                'unread_count' => $this->baseQuery($request->user()->id)->where('is_read', false)->count(),
            ],
        ]);
    }

    public function clear(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->baseQuery($user->id)->delete();

        return response()->json([
            'status' => 'cleared',
            'meta' => ['unread_count' => 0],
        ]);
    }

    protected function baseQuery(int $userId)
    {
        return AppNotification::query()
            ->where('user_id', $userId)
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    protected function serialize(AppNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'title' => $notification->title,
            'body' => $notification->body,
            'type' => $notification->type,
            'action_url' => $notification->action_url,
            'is_read' => (bool) $notification->is_read,
            'published_at' => optional($notification->published_at)->toIso8601String(),
        ];
    }
}
