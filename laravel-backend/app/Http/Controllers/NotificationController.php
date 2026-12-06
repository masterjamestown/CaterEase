<?php

namespace App\Http\Controllers;

use App\Notifications\InAppNotice;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    private function format($notification): array
    {
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'kind' => $data['kind'] ?? 'general',
            'title' => $data['title'] ?? 'Notification',
            'message' => $data['message'] ?? '',
            'data' => $data,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }

    /**
     * The user's notifications meant for their current role. Notices sent while
     * the user had another role (for example customer booking updates before
     * being made staff) stay in the database but are not shown.
     */
    private function visible($user)
    {
        $audience = InAppNotice::audienceFor($user->role);

        return $user->notifications()->where(function ($q) use ($audience) {
            $q->where('data->audience', $audience)
                ->orWhere(function ($legacy) use ($audience) {
                    // Older notices have no audience stamp: decide by their kind.
                    $legacy->whereNull('data->audience');
                    if ($audience === InAppNotice::AUDIENCE_CUSTOMER) {
                        $legacy->whereNotIn('data->kind', InAppNotice::TEAM_KINDS);
                    } else {
                        $legacy->whereNotIn('data->kind', InAppNotice::CUSTOMER_KINDS)
                            ->where('data->kind', 'not like', 'violation%');
                    }
                });
        });
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $limit = min(100, max(1, (int) $request->query('limit', 50)));

        $notifications = $this->visible($user)->limit($limit)->get();

        return response()->json([
            'unread_count' => $this->visible($user)->whereNull('read_at')->count(),
            'notifications' => $notifications->map(fn ($n) => $this->format($n)),
        ]);
    }

    public function unreadCount(Request $request)
    {
        return response()->json(['unread_count' => $this->visible($request->user())->whereNull('read_at')->count()]);
    }

    public function markRead(Request $request, string $id)
    {
        $notification = $this->visible($request->user())->where('id', $id)->first();

        if (!$notification) {
            return response()->json(['error' => 'Notification not found.'], 404);
        }

        $notification->markAsRead();

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markAllRead(Request $request)
    {
        $this->visible($request->user())->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }
}
