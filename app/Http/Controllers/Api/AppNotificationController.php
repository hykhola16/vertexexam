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
        $data = $request->validate([
            'cursor' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:40'],
        ]);
        $limit = (int) ($data['limit'] ?? 20);
        $offset = $this->decodeCursorOffset($data['cursor'] ?? null);
        $collection = $this->baseQuery($user->id)
            ->skip($offset)
            ->take($limit + 1)
            ->get();
        $hasMore = $collection->count() > $limit;
        $notifications = $collection->take($limit)->values();
        $nextOffset = $offset + $notifications->count();

        return response()->json([
            'notifications' => $notifications->map(fn (AppNotification $notification) => $this->serialize($notification))->values(),
            'meta' => [
                'unread_count' => $this->baseQuery($user->id)->where('is_read', false)->count(),
                'limit' => $limit,
                'has_more' => $hasMore,
                'next_cursor' => $hasMore ? $this->encodeCursorOffset($nextOffset) : null,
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

    protected function encodeCursorOffset(int $offset): string
    {
        return base64_encode(json_encode([
            'offset' => max(0, $offset),
        ], JSON_THROW_ON_ERROR));
    }

    protected function decodeCursorOffset(?string $cursor): int
    {
        if (! is_string($cursor) || trim($cursor) === '') {
            return 0;
        }

        try {
            $decoded = json_decode(base64_decode($cursor, true) ?: '', true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return 0;
        }

        return max(0, (int) ($decoded['offset'] ?? 0));
    }
}
