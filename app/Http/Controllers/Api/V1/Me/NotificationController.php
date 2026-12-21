<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Resources\Me\NotificationResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The bell in the top bar: the signed-in user's own in-app notifications
 * (daily alert digests today). Every query goes through the user's
 * notifications relation, so nobody reads or marks another user's rows.
 */
final class NotificationController extends Controller
{
    /** GET me/notifications?unread=1&per_page=20: newest first, unread count in meta. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'unread' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $user = $this->user($request);

        $page = $user->notifications()
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->paginate((int) ($validated['per_page'] ?? 20));

        return NotificationResource::collection($page)
            ->additional(['meta' => ['unread_count' => $user->unreadNotifications()->count()]]);
    }

    /** GET me/notifications/unread-count: cheap, for the badge on the bell. */
    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread_count' => $this->user($request)->unreadNotifications()->count()]]);
    }

    /** POST me/notifications/{id}/read */
    public function markRead(Request $request, string $notification): NotificationResource
    {
        /** @var DatabaseNotification $row */
        $row = $this->user($request)->notifications()->whereKey($notification)->firstOrFail();
        $row->markAsRead();

        return new NotificationResource($row);
    }

    /** POST me/notifications/read-all */
    public function markAllRead(Request $request): JsonResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['data' => ['unread_count' => 0]]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
