<?php

namespace App\Http\Controllers;

use App\Models\UserNotification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $notifications = $user->userNotifications()
            ->latest()
            ->take(20)
            ->get()
            ->map(fn (UserNotification $n) => [
                'id'               => $n->id,
                'type'             => $n->type,
                'title'            => $n->title,
                'message'          => $n->message,
                'url'              => $n->url,
                'read_at'          => $n->read_at?->toISOString(),
                'created_at'       => $n->created_at?->toISOString(),
                'created_at_human' => $n->created_at?->diffForHumans(),
            ]);

        return response()->json([
            'success'       => true,
            'notifications' => $notifications,
            'unread_count'  => $user->userNotifications()->whereNull('read_at')->count(),
        ]);
    }

    public function markAsRead(UserNotification $notification)
    {
        if ($notification->user_id !== auth()->id()) {
            abort(403, 'Unauthorized');
        }

        $notification->markAsRead();

        return response()->json([
            'success'      => true,
            'unread_count' => auth()->user()->userNotifications()->whereNull('read_at')->count(),
        ]);
    }

    public function markAllAsRead()
    {
        auth()->user()->userNotifications()->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json([
            'success'      => true,
            'unread_count' => 0,
        ]);
    }
}
