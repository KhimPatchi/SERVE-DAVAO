<?php

namespace App\Events;

use App\Models\UserNotification;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UserNotificationCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public UserNotification $notification) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.' . $this->notification->user_id)];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    public function broadcastWith(): array
    {
        $n = $this->notification;

        return [
            'id'               => $n->id,
            'type'             => $n->type,
            'title'            => $n->title,
            'message'          => $n->message,
            'url'              => $n->url,
            'read_at'          => $n->read_at?->toISOString(),
            'created_at'       => $n->created_at?->toISOString(),
            'created_at_human' => $n->created_at?->diffForHumans(),
            'unread_count'     => $n->user->userNotifications()->whereNull('read_at')->count(),
        ];
    }
}
