<?php

namespace App\Services;

use App\Events\UserNotificationCreated;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\EventVolunteer;
use App\Models\Poll;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public function __construct(private ConversationService $conversationService) {}

    public function create(
        User $user,
        string $type,
        string $title,
        string $message,
        ?string $url = null,
        array $data = []
    ): UserNotification {
        $notification = UserNotification::create([
            'user_id' => $user->id,
            'type'    => $type,
            'title'   => $title,
            'message' => $message,
            'url'     => $url,
            'data'    => $data ?: null,
        ]);

        try {
            broadcast(new UserNotificationCreated($notification));
        } catch (\Throwable $e) {
            Log::warning('Notification broadcast failed: ' . $e->getMessage());
        }

        return $notification;
    }

    public function notifyVolunteerJoined(Event $event, User $volunteer): void
    {
        if (!$event->organizer) {
            return;
        }

        $this->create(
            $event->organizer,
            'volunteer_joined',
            'New Volunteer Joined',
            "{$volunteer->name} joined \"{$event->title}\".",
            route('volunteers.event-volunteers', $event),
            ['event_id' => $event->id, 'volunteer_id' => $volunteer->id]
        );
    }

    public function notifyVolunteerCancelled(Event $event, User $volunteer, string $reason): void
    {
        $organizer = $event->organizer;
        if (!$organizer) {
            return;
        }

        $this->create(
            $organizer,
            'volunteer_cancelled',
            'Volunteer Cancelled',
            "{$volunteer->name} cancelled their registration for \"{$event->title}\". Reason: {$reason}",
            route('events.show', $event),
            ['event_id' => $event->id, 'volunteer_id' => $volunteer->id, 'reason' => $reason]
        );

        $this->conversationService->sendDirectMessage(
            $volunteer,
            $organizer,
            "I cancelled my registration for \"{$event->title}\".\nReason: {$reason}"
        );
    }

    public function notifyEventCreated(Event $event): void
    {
        $recipients = User::where('id', '!=', $event->organizer_id)->get();

        foreach ($recipients as $user) {
            $this->create(
                $user,
                'new_event',
                'New Event Posted',
                "\"{$event->title}\" on {$event->date->format('M d, Y g:i A')} at {$event->location}.",
                route('events.show', $event),
                ['event_id' => $event->id]
            );
        }
    }

    public function notifyEventUpdated(
        Event $event,
        User $organizer,
        ?Carbon $oldDate,
        ?Carbon $oldEndTime,
        array $changedFields
    ): void {
        $volunteers = $event->registeredVolunteers()->get();
        if ($volunteers->isEmpty()) {
            return;
        }

        $startChanged    = $oldDate && !$event->date->equalTo($oldDate);
        $endChanged      = ($oldEndTime?->toDateTimeString()) !== ($event->end_time?->toDateTimeString());
        $scheduleChanged = $startChanged || $endChanged;

        $oldSchedule = $oldDate?->format('M d, Y g:i A');
        $newSchedule = $event->date->format('M d, Y g:i A');
        if ($event->end_time) {
            $newSchedule .= ' - ' . $event->end_time->format('g:i A');
        }

        foreach ($volunteers as $volunteer) {
            if ($scheduleChanged) {
                $this->create(
                    $volunteer,
                    'event_rescheduled',
                    'Event Schedule Changed',
                    "\"{$event->title}\" was rescheduled from {$oldSchedule} to {$newSchedule}.",
                    route('events.show', $event),
                    [
                        'event_id' => $event->id,
                        'old_date' => $oldDate?->toDateTimeString(),
                        'new_date' => $event->date->toDateTimeString(),
                    ]
                );
            } else {
                $fields = implode(', ', $changedFields);
                $this->create(
                    $volunteer,
                    'event_updated',
                    'Event Updated',
                    "The organizer updated \"{$event->title}\"." . ($fields ? " Changed: {$fields}." : ''),
                    route('events.show', $event),
                    ['event_id' => $event->id]
                );
            }
        }

        if ($scheduleChanged) {
            $conversation = Conversation::createEventConversation($event);

            foreach ($volunteers as $volunteer) {
                $conversation->addParticipant($volunteer);
            }

            // Ensure newly added participants see the schedule-change system message as unread
            // even when created within the same second.
            $cutoff = now()->subSecond();
            foreach ($conversation->participants()->whereIn('user_id', $volunteers->pluck('id'))->get() as $participant) {
                if (!$participant->pivot->last_read_at || Carbon::parse($participant->pivot->last_read_at)->gte($cutoff)) {
                    $conversation->participants()->updateExistingPivot($participant->id, [
                        'last_read_at' => $cutoff,
                    ]);
                }
            }

            $this->conversationService->createSystemMessage(
                $conversation,
                "Event schedule changed: \"{$event->title}\" moved from {$oldSchedule} to {$newSchedule}.",
                $organizer->id
            );

            $conversation->markAsReadBy($organizer);
        }
    }

    public function notifyEventCompleted(Event $event): void
    {
        $attended = EventVolunteer::with('volunteer')
            ->where('event_id', $event->id)
            ->attended()
            ->get();

        foreach ($attended as $record) {
            if (!$record->volunteer) {
                continue;
            }

            $this->create(
                $record->volunteer,
                'event_completed',
                'Event Completed',
                "Thank you for volunteering at \"{$event->title}\"! Please share your feedback.",
                route('feedback.create', $event),
                ['event_id' => $event->id]
            );
        }
    }

    public function notifyPollCreated(Poll $poll): void
    {
        $recipients = User::where('id', '!=', $poll->user_id)->get();

        foreach ($recipients as $user) {
            $this->create(
                $user,
                'new_poll',
                'New Poll',
                "\"{$poll->title}\" is now open for voting.",
                route('polls.show', $poll),
                ['poll_id' => $poll->id]
            );
        }
    }
}
