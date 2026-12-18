<?php

namespace App\Services;

use App\Events\UserNotificationCreated;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\EventUpdate;
use App\Models\EventVolunteer;
use App\Models\OrganizerPermit;
use App\Models\Poll;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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
        array $changes,
        EventUpdate $eventUpdate
    ): void {
        $registrations = EventVolunteer::with('volunteer')
            ->where('event_id', $event->id)
            ->where('status', 'registered')
            ->get();

        if ($registrations->isEmpty()) {
            return;
        }

        $tz         = config('app.timezone');
        $oldStartTz = $oldDate?->copy()->setTimezone($tz);
        $newStartTz = $event->date->copy()->setTimezone($tz);
        $oldEndTz   = $oldEndTime?->copy()->setTimezone($tz);
        $newEndTz   = $event->end_time?->copy()->setTimezone($tz);

        $changedFieldNames = array_column($changes, 'field');
        $dateChanged       = in_array('date', $changedFieldNames, true);
        $scheduleChanged   = $dateChanged
            || in_array('start_time', $changedFieldNames, true)
            || in_array('end_time', $changedFieldNames, true);

        $newDateYmd       = $newStartTz->toDateString();
        $oldDateDisplay   = $oldStartTz?->format('M d, Y') ?? '';
        $newDateDisplay   = $newStartTz->format('M d, Y');
        $startTimeDisplay = $newStartTz->format('g:i A');
        $reason           = $eventUpdate->reason;

        $eventConversation   = $dateChanged ? $event->conversation()->first() : null;
        $remainingVolunteers = collect();
        $processedUserIds    = [];

        foreach ($registrations as $registration) {
            $volunteer = $registration->volunteer;
            if (!$volunteer || $volunteer->id === $organizer->id) {
                continue;
            }

            if (in_array($volunteer->id, $processedUserIds, true)) {
                continue;
            }
            $processedUserIds[] = $volunteer->id;

            if ($dateChanged && !in_array($newDateYmd, $volunteer->normalizedAvailableDates(), true)) {
                $this->autoWithdrawVolunteer(
                    $event,
                    $registration,
                    $volunteer,
                    $eventUpdate,
                    $eventConversation,
                    $oldDateDisplay,
                    $newDateDisplay,
                    $startTimeDisplay,
                    $oldStartTz?->toDateString() ?? '',
                    $newDateYmd,
                    $reason
                );
                continue;
            }

            $remainingVolunteers->push($volunteer);
        }

        if ($remainingVolunteers->isEmpty()) {
            return;
        }

        $changesSummary    = $this->formatChangesSummary($changes);
        $updateMessage     = "The organizer updated \"{$event->title}\". Changes: {$changesSummary}. Reason: {$reason}";
        $notificationType  = $scheduleChanged ? 'event_rescheduled' : 'event_updated';
        $notificationTitle = $scheduleChanged ? 'Event Schedule Changed' : 'Event Updated';

        $notificationData = [
            'event_id'        => $event->id,
            'event_update_id' => $eventUpdate->id,
            'reason'          => $reason,
            'changes'         => $changes,
        ];

        if ($scheduleChanged) {
            $notificationData['old_date']     = $oldStartTz?->toDateTimeString();
            $notificationData['new_date']     = $newStartTz->toDateTimeString();
            $notificationData['old_end_time'] = $oldEndTz?->toDateTimeString();
            $notificationData['new_end_time'] = $newEndTz?->toDateTimeString();
        }

        foreach ($remainingVolunteers as $volunteer) {
            if ($this->hasUpdateNotification($volunteer, $eventUpdate->id)) {
                continue;
            }

            $this->create(
                $volunteer,
                $notificationType,
                $notificationTitle,
                $updateMessage,
                route('events.show', $event),
                $notificationData
            );
        }

        if ($scheduleChanged) {
            $oldSchedule = $oldStartTz?->format('M d, Y g:i A');
            $newSchedule = $newStartTz->format('M d, Y g:i A');
            if ($newEndTz) {
                $newSchedule .= ' - ' . $newEndTz->format('g:i A');
            }

            $conversation = Conversation::createEventConversation($event);

            foreach ($remainingVolunteers as $volunteer) {
                $conversation->addParticipant($volunteer);
            }

            // Ensure newly added participants see the schedule-change system message as unread
            // even when created within the same second.
            $cutoff = now()->subSecond();
            foreach ($conversation->participants()->whereIn('user_id', $remainingVolunteers->pluck('id'))->get() as $participant) {
                if (!$participant->pivot->last_read_at || Carbon::parse($participant->pivot->last_read_at)->gte($cutoff)) {
                    $conversation->participants()->updateExistingPivot($participant->id, [
                        'last_read_at' => $cutoff,
                    ]);
                }
            }

            $this->conversationService->createSystemMessage(
                $conversation,
                "Event schedule changed: \"{$event->title}\" moved from {$oldSchedule} to {$newSchedule}. Reason: {$reason}",
                $organizer->id
            );

            $conversation->markAsReadBy($organizer);
        }
    }

    private function autoWithdrawVolunteer(
        Event $event,
        EventVolunteer $registration,
        User $volunteer,
        EventUpdate $eventUpdate,
        ?Conversation $eventConversation,
        string $oldDateDisplay,
        string $newDateDisplay,
        string $startTimeDisplay,
        string $oldDateYmd,
        string $newDateYmd,
        string $reason
    ): void {
        $cancellationReason = Str::limit(
            "Automatically withdrawn: the organizer changed the event date to {$newDateDisplay} ({$startTimeDisplay}), which does not match your selected availability dates. Organizer's reason: {$reason}",
            500,
            '…'
        );

        $registration->update([
            'status'                 => 'cancelled',
            'cancellation_reason'    => $cancellationReason,
            'withdrawal_cause'       => EventVolunteer::WITHDRAWAL_AVAILABILITY_MISMATCH,
            'withdrawn_at'           => now(),
            'withdrawn_by_update_id' => $eventUpdate->id,
        ]);

        $affected = Event::where('id', $event->id)
            ->where('current_volunteers', '>', 0)
            ->decrement('current_volunteers');
        if ($affected > 0) {
            $event->current_volunteers = max(0, (int) $event->current_volunteers - 1);
        }

        if ($eventConversation && $eventConversation->isParticipant($volunteer)) {
            $eventConversation->removeParticipant($volunteer);
        }

        Cache::forget('recommendations_' . $volunteer->id);

        if (!$this->hasUpdateNotification($volunteer, $eventUpdate->id)) {
            $this->create(
                $volunteer,
                'event_auto_withdrawn',
                'Automatically Withdrawn from Event',
                "You have been automatically withdrawn from \"{$event->title}\" because the organizer changed the event date to {$newDateDisplay}. The new date does not match your selected availability dates. Organizer's reason: {$reason}",
                route('events.show', $event),
                [
                    'event_id'         => $event->id,
                    'event_update_id'  => $eventUpdate->id,
                    'event_name'       => $event->title,
                    'old_date'         => $oldDateDisplay,
                    'new_date'         => $newDateDisplay,
                    'old_date_ymd'     => $oldDateYmd,
                    'new_date_ymd'     => $newDateYmd,
                    'reason'           => $reason,
                    'withdrawal_cause' => EventVolunteer::WITHDRAWAL_AVAILABILITY_MISMATCH,
                ]
            );
        }
    }

    private function hasUpdateNotification(User $user, int $eventUpdateId): bool
    {
        return UserNotification::where('user_id', $user->id)
            ->whereJsonContains('data->event_update_id', $eventUpdateId)
            ->exists();
    }

    private function formatChangesSummary(array $changes): string
    {
        $parts = [];

        foreach ($changes as $change) {
            $field = $change['field'] ?? '';
            $label = $change['label'] ?? ucfirst($field);
            $old   = (string) ($change['old'] ?? '');
            $new   = (string) ($change['new'] ?? '');

            if ($field === 'image') {
                $parts[] = "{$label}: {$new}";
                continue;
            }

            if ($field === 'description') {
                $old = Str::limit($old, 120, '…');
                $new = Str::limit($new, 120, '…');
            }

            if (in_array($field, ['title', 'description', 'location'], true)) {
                $parts[] = "{$label}: \"{$old}\" → \"{$new}\"";
            } else {
                $parts[] = "{$label}: {$old} → {$new}";
            }
        }

        return implode('; ', $parts);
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

    public function notifyOrganizerPermitStatus(OrganizerPermit $permit): void
    {
        $statusMap = [
            OrganizerPermit::STATUS_VERIFIED => [
                'type'  => 'permit_verified',
                'title' => 'Permit Verified',
                'label' => 'verified',
            ],
            OrganizerPermit::STATUS_REJECTED => [
                'type'  => 'permit_rejected',
                'title' => 'Permit Rejected',
                'label' => 'rejected',
            ],
            OrganizerPermit::STATUS_RESUBMISSION_REQUIRED => [
                'type'  => 'permit_resubmission_required',
                'title' => 'Permit Needs Resubmission',
                'label' => 'needs resubmission',
            ],
            OrganizerPermit::STATUS_EXPIRED => [
                'type'  => 'permit_expired',
                'title' => 'Permit Expired',
                'label' => 'expired',
            ],
        ];

        if (!isset($statusMap[$permit->status])) {
            return;
        }

        $organizer = $permit->user;
        if (!$organizer) {
            return;
        }

        $meta = $statusMap[$permit->status];

        $alreadySent = UserNotification::where('user_id', $organizer->id)
            ->where('type', $meta['type'])
            ->whereJsonContains('data->permit_id', $permit->id)
            ->whereJsonContains('data->status', $permit->status)
            ->exists();

        if ($alreadySent) {
            return;
        }

        $expiryText = $permit->permit_expiration_date
            ? $permit->permit_expiration_date->format('M d, Y')
            : 'N/A';

        $reasonText = $permit->status_reason ? " Reason: {$permit->status_reason}" : '';

        $message = "Your Davao City LGU permit ({$permit->permit_number}) status is {$meta['label']} (expires {$expiryText}).{$reasonText}";

        $this->create(
            $organizer,
            $meta['type'],
            $meta['title'],
            $message,
            route('organizer.permit.status'),
            [
                'permit_id'       => $permit->id,
                'status'          => $permit->status,
                'expiration_date' => $permit->permit_expiration_date?->toDateString(),
            ]
        );
    }
}
