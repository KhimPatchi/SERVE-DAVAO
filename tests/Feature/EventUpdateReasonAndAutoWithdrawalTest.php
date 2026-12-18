<?php

use App\Events\MessageSent;
use App\Events\UserNotificationCreated;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\EventUpdate;
use App\Models\EventVolunteer;
use App\Models\Message;
use App\Models\OrganizerVerification;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event as EventFacade;

uses(RefreshDatabase::class);

function euMakeOrganizer(array $attrs = []): User
{
    $user = User::factory()->create($attrs);

    OrganizerVerification::create([
        'user_id'                      => $user->id,
        'applicant_name'               => $user->name,
        'organization_name'            => 'Davao Care Org',
        'organization_type'            => 'NGO',
        'identification_number'        => 'ORG-' . $user->id,
        'identification_document_path' => 'verifications/doc.pdf',
        'phone'                        => '09171234567',
        'address'                      => 'Davao City',
        'status'                       => 'approved',
        'permit_exempt'                => true,
        'approved_at'                  => now(),
    ]);

    return $user;
}

function euMakeEvent(User $organizer, array $attrs = []): Event
{
    $tz    = config('app.timezone');
    $start = Carbon::now($tz)->addDays(5)->setTime(9, 0, 0);
    $end   = $start->copy()->setTime(12, 0, 0);

    return Event::create(array_merge([
        'title'               => 'Coastal Cleanup Drive',
        'description'         => 'Cleaning up the shoreline with local volunteers.',
        'date'                => $start,
        'end_time'            => $end,
        'location'            => 'Times Beach, Davao City',
        'required_volunteers' => 15,
        'current_volunteers'  => 0,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ], $attrs));
}

function euUpdatePayload(Event $event, array $overrides = []): array
{
    $tz = config('app.timezone');
    $start = $event->date->copy()->setTimezone($tz);
    $end   = $event->end_time ? $event->end_time->copy()->setTimezone($tz) : $start->copy()->addHours(3);

    return array_merge([
        'title'               => $event->title,
        'description'         => $event->description,
        'date'                => $start->format('Y-m-d'),
        'time'                => $start->format('H:i'),
        'end_time'            => $end->format('H:i'),
        'location'            => $event->location,
        'required_volunteers' => $event->required_volunteers,
        'reason'              => 'Important event update',
    ], $overrides);
}

it('1. renders required name="reason" field and explanatory text on edit page', function () {
    $organizer = euMakeOrganizer();
    $event     = euMakeEvent($organizer);

    $this->actingAs($organizer)
        ->get(route('events.edit', $event))
        ->assertOk()
        ->assertSee('Reason for Update')
        ->assertSee('name="reason"', false)
        ->assertSee('maxlength="500"', false)
        ->assertSee('automatically withdraw', false);
});

it('2. fails validation without reason or with whitespace-only reason and leaves event and notifications untouched', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $organizer = euMakeOrganizer();
    $volunteer = User::factory()->create();
    $event     = euMakeEvent($organizer, ['current_volunteers' => 1]);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    // Missing reason
    $this->actingAs($organizer)
        ->from(route('events.edit', $event))
        ->put(route('events.update', $event), euUpdatePayload($event, [
            'title'  => 'Changed Without Reason',
            'reason' => null,
        ]))
        ->assertRedirect(route('events.edit', $event))
        ->assertSessionHasErrors('reason');

    // Whitespace-only reason (TrimStrings converts to null)
    $this->actingAs($organizer)
        ->from(route('events.edit', $event))
        ->put(route('events.update', $event), euUpdatePayload($event, [
            'title'  => 'Changed With Spaces Only',
            'reason' => '     ',
        ]))
        ->assertRedirect(route('events.edit', $event))
        ->assertSessionHasErrors('reason');

    expect($event->fresh()->title)->toBe('Coastal Cleanup Drive');
    expect(EventUpdate::count())->toBe(0);
    expect(UserNotification::count())->toBe(0);
});

it('3. records event_updates with untruncated changes, notifies only registered volunteers, and skips unchanged resubmits', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $organizer   = euMakeOrganizer();
    $registered1 = User::factory()->create();
    $registered2 = User::factory()->create();
    $cancelled   = User::factory()->create();
    $attended    = User::factory()->create();
    $noShow      = User::factory()->create();
    $unrelated   = User::factory()->create();

    $oldDescription = str_repeat('Old shoreline cleanup details. ', 8); // > 200 chars
    $newDescription = str_repeat('New expanded cleanup briefing with safety gear instructions. ', 5); // > 200 chars

    $event = euMakeEvent($organizer, [
        'description'        => $oldDescription,
        'current_volunteers' => 2,
    ]);

    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $registered1->id, 'status' => 'registered']);
    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $registered2->id, 'status' => 'registered']);
    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $cancelled->id, 'status' => 'cancelled', 'cancellation_reason' => 'Sick']);
    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $attended->id, 'status' => 'attended']);
    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $noShow->id, 'status' => 'no-show']);

    $reason = 'Updated meeting venue and expanded safety instructions';

    $this->actingAs($organizer)
        ->put(route('events.update', $event), euUpdatePayload($event, [
            'title'       => 'Davao Bay Coastal Cleanup',
            'description' => $newDescription,
            'location'    => 'Matina Aplaya, Davao City',
            'reason'      => $reason,
        ]))
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('success');

    $event->refresh();
    expect($event->title)->toBe('Davao Bay Coastal Cleanup');
    expect($event->location)->toBe('Matina Aplaya, Davao City');

    $update = EventUpdate::first();
    expect($update)->not->toBeNull();
    expect($update->event_id)->toBe($event->id);
    expect($update->organizer_id)->toBe($organizer->id);
    expect($update->reason)->toBe($reason);
    expect($update->event->id)->toBe($event->id);
    expect($update->organizer->id)->toBe($organizer->id);
    expect($event->updates()->count())->toBe(1);

    // Full untruncated values stored in event_updates.changes
    $changesByField = collect($update->changes)->keyBy('field');
    expect($changesByField->keys()->all())->toBe(['title', 'description', 'location']);
    expect($changesByField['title']['old'])->toBe('Coastal Cleanup Drive');
    expect($changesByField['title']['new'])->toBe('Davao Bay Coastal Cleanup');
    expect($changesByField['description']['old'])->toBe($oldDescription);
    expect($changesByField['description']['new'])->toBe(trim($newDescription));
    expect($changesByField['location']['old'])->toBe('Times Beach, Davao City');
    expect($changesByField['location']['new'])->toBe('Matina Aplaya, Davao City');

    foreach ([$registered1, $registered2] as $vol) {
        $notifs = UserNotification::where('user_id', $vol->id)->get();
        expect($notifs)->toHaveCount(1);

        $notif = $notifs->first();
        expect($notif->type)->toBe('event_updated');
        expect($notif->url)->toBe(route('events.show', $event));
        expect($notif->data['event_id'])->toBe($event->id);
        expect($notif->data['event_update_id'])->toBe($update->id);
        expect($notif->message)
            ->toContain('Davao Bay Coastal Cleanup')
            ->toContain('Event title')
            ->toContain('Coastal Cleanup Drive')
            ->toContain('Description')
            ->toContain('…')
            ->toContain('Location')
            ->toContain('Times Beach, Davao City')
            ->toContain('Matina Aplaya, Davao City')
            ->toContain($reason);
    }

    expect(UserNotification::whereIn('user_id', [
        $organizer->id,
        $cancelled->id,
        $attended->id,
        $noShow->id,
        $unrelated->id,
    ])->count())->toBe(0);

    // Unchanged resubmit with reason creates no new update or notifications
    $this->actingAs($organizer)
        ->put(route('events.update', $event), euUpdatePayload($event, [
            'reason' => 'Re-submitting without changes',
        ]))
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('success');

    expect(EventUpdate::count())->toBe(1);
    expect(UserNotification::count())->toBe(2);
});

it('4. keeps volunteer registered and sends event_rescheduled when date changes to a matching available_date', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $tz      = config('app.timezone');
    $oldDate = Carbon::now($tz)->addDays(5)->setTime(9, 0, 0);
    $newDate = Carbon::now($tz)->addDays(8)->setTime(9, 0, 0);

    $organizer = euMakeOrganizer();
    $volunteer = User::factory()->create([
        'available_dates' => [$newDate->toDateString()],
    ]);

    $event = euMakeEvent($organizer, [
        'date'               => $oldDate,
        'end_time'           => $oldDate->copy()->setTime(12, 0, 0),
        'current_volunteers' => 1,
    ]);

    $registration = EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    $this->actingAs($organizer)
        ->put(route('events.update', $event), euUpdatePayload($event, [
            'date'   => $newDate->format('Y-m-d'),
            'reason' => 'Moved to weekend for better turnout',
        ]))
        ->assertRedirect(route('events.show', $event));

    expect($registration->fresh()->status)->toBe('registered');
    expect($event->fresh()->current_volunteers)->toBe(1);

    $notifs = UserNotification::where('user_id', $volunteer->id)->get();
    expect($notifs)->toHaveCount(1);
    expect($notifs->first()->type)->toBe('event_rescheduled');
    expect($notifs->first()->message)
        ->toContain($newDate->format('M d, Y'))
        ->toContain('Moved to weekend for better turnout');

    expect(UserNotification::where('type', 'event_auto_withdrawn')->count())->toBe(0);
});

it('5. auto-withdraws volunteers whose available_dates do not match or are null/empty when event date changes', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $tz      = config('app.timezone');
    $oldDate = Carbon::now($tz)->addDays(5)->setTime(9, 0, 0);
    $newDate = Carbon::now($tz)->addDays(9)->setTime(9, 0, 0);

    $organizer     = euMakeOrganizer();
    $mismatchVol   = User::factory()->create([
        'name'            => 'Mismatch Volunteer',
        'available_dates' => [$oldDate->toDateString()],
    ]);
    $nullDatesVol  = User::factory()->create([
        'name'            => 'Null Dates Volunteer',
        'available_dates' => null,
    ]);
    $emptyDatesVol = User::factory()->create([
        'name'            => 'Empty Dates Volunteer',
        'available_dates' => [],
    ]);

    $event = euMakeEvent($organizer, [
        'date'               => $oldDate,
        'end_time'           => $oldDate->copy()->setTime(12, 0, 0),
        'current_volunteers' => 3,
    ]);

    $regMismatch = EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $mismatchVol->id, 'status' => 'registered']);
    $regNull     = EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $nullDatesVol->id, 'status' => 'registered']);
    $regEmpty    = EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $emptyDatesVol->id, 'status' => 'registered']);

    $groupChat = Conversation::createEventConversation($event);
    expect($groupChat->isParticipant($mismatchVol))->toBeTrue();
    expect($groupChat->isParticipant($nullDatesVol))->toBeTrue();
    expect($groupChat->isParticipant($emptyDatesVol))->toBeTrue();

    Cache::put('recommendations_' . $mismatchVol->id, ['stale'], 60);
    Cache::put('recommendations_' . $nullDatesVol->id, ['stale'], 60);

    $reason = 'Venue unavailable on original date';

    $this->actingAs($organizer)
        ->put(route('events.update', $event), euUpdatePayload($event, [
            'date'   => $newDate->format('Y-m-d'),
            'reason' => $reason,
        ]))
        ->assertRedirect(route('events.show', $event));

    $update = EventUpdate::first();
    expect($update)->not->toBeNull();
    expect($event->fresh()->current_volunteers)->toBe(0);

    foreach ([$regMismatch, $regNull, $regEmpty] as $reg) {
        $reg->refresh();
        expect($reg->status)->toBe('cancelled');
        expect($reg->withdrawal_cause)->toBe(EventVolunteer::WITHDRAWAL_AVAILABILITY_MISMATCH);
        expect($reg->isAutoWithdrawn())->toBeTrue();
        expect($reg->withdrawn_at)->not->toBeNull();
        expect($reg->withdrawn_by_update_id)->toBe($update->id);
        expect($reg->cancellation_reason)
            ->toContain('Automatically withdrawn')
            ->toContain($newDate->format('M d, Y'))
            ->toContain($reason);
    }

    // Rows still exist in event_volunteers
    expect(EventVolunteer::where('event_id', $event->id)->count())->toBe(3);

    // Removed from group conversation & caches cleared
    $groupChat->refresh();
    expect($groupChat->isParticipant($mismatchVol))->toBeFalse();
    expect($groupChat->isParticipant($nullDatesVol))->toBeFalse();
    expect($groupChat->isParticipant($emptyDatesVol))->toBeFalse();
    expect(Cache::has('recommendations_' . $mismatchVol->id))->toBeFalse();
    expect(Cache::has('recommendations_' . $nullDatesVol->id))->toBeFalse();

    // Exactly one event_auto_withdrawn notification per volunteer, zero duplicate update notifications, zero organizer DMs/alerts
    foreach ([$mismatchVol, $nullDatesVol, $emptyDatesVol] as $vol) {
        $notifs = UserNotification::where('user_id', $vol->id)->get();
        expect($notifs)->toHaveCount(1);

        $notif = $notifs->first();
        expect($notif->type)->toBe('event_auto_withdrawn');
        expect($notif->title)->toBe('Automatically Withdrawn from Event');
        expect($notif->url)->toBe(route('events.show', $event));
        expect($notif->message)
            ->toContain('automatically withdrawn')
            ->toContain($event->title)
            ->toContain($newDate->format('M d, Y'))
            ->toContain($reason);
        expect($notif->data['event_id'])->toBe($event->id);
        expect($notif->data['event_update_id'])->toBe($update->id);
        expect($notif->data['withdrawal_cause'])->toBe(EventVolunteer::WITHDRAWAL_AVAILABILITY_MISMATCH);
        expect($notif->data['new_date'])->toBe($newDate->format('M d, Y'));
        expect($notif->data['old_date'])->toBe($oldDate->format('M d, Y'));
        expect($notif->data['event_name'])->toBe($event->title);
        expect($notif->data['reason'])->toBe($reason);
    }

    expect(UserNotification::where('user_id', $organizer->id)->count())->toBe(0);
    expect(Message::where('is_system_message', false)->count())->toBe(0);

    // Organizer roster displays Auto-withdrawn indicator for auto-withdrawn rows
    $this->actingAs($organizer)
        ->get(route('volunteers.event-volunteers', $event))
        ->assertOk()
        ->assertSee('Auto-withdrawn (availability mismatch)')
        ->assertSee('Mismatch Volunteer');
});

it('6. handles mixed volunteers in one date update: keeps matching and auto-withdraws non-matching', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $tz      = config('app.timezone');
    $oldDate = Carbon::now($tz)->addDays(5)->setTime(9, 0, 0);
    $newDate = Carbon::now($tz)->addDays(10)->setTime(9, 0, 0);

    $organizer    = euMakeOrganizer();
    $matchingVol  = User::factory()->create(['available_dates' => [$newDate->toDateString()]]);
    $mismatchVol  = User::factory()->create(['available_dates' => [$oldDate->toDateString()]]);

    $event = euMakeEvent($organizer, [
        'date'               => $oldDate,
        'end_time'           => $oldDate->copy()->setTime(12, 0, 0),
        'current_volunteers' => 2,
    ]);

    $regMatching = EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $matchingVol->id, 'status' => 'registered']);
    $regMismatch = EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $mismatchVol->id, 'status' => 'registered']);

    $groupChat = Conversation::createEventConversation($event);

    $this->actingAs($organizer)
        ->put(route('events.update', $event), euUpdatePayload($event, [
            'date'   => $newDate->format('Y-m-d'),
            'reason' => 'Rescheduled due to typhoon warning',
        ]))
        ->assertRedirect(route('events.show', $event));

    expect($event->fresh()->current_volunteers)->toBe(1);
    expect($regMatching->fresh()->status)->toBe('registered');
    expect($regMismatch->fresh()->status)->toBe('cancelled');
    expect($regMismatch->fresh()->withdrawal_cause)->toBe(EventVolunteer::WITHDRAWAL_AVAILABILITY_MISMATCH);

    expect($groupChat->fresh()->isParticipant($matchingVol))->toBeTrue();
    expect($groupChat->fresh()->isParticipant($mismatchVol))->toBeFalse();

    $matchNotifs = UserNotification::where('user_id', $matchingVol->id)->get();
    expect($matchNotifs)->toHaveCount(1);
    expect($matchNotifs->first()->type)->toBe('event_rescheduled');

    $mismatchNotifs = UserNotification::where('user_id', $mismatchVol->id)->get();
    expect($mismatchNotifs)->toHaveCount(1);
    expect($mismatchNotifs->first()->type)->toBe('event_auto_withdrawn');

    $sysMsg = Message::where('is_system_message', true)->first();
    expect($sysMsg)->not->toBeNull();
    expect($sysMsg->message)->toContain('Rescheduled due to typhoon warning');
    expect($sysMsg->conversation->getUnreadCount($matchingVol))->toBe(1);
});

it('7. never withdraws volunteers on a time-only change even when available_dates has no matching date', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $tz   = config('app.timezone');
    $date = Carbon::now($tz)->addDays(5)->setTime(9, 0, 0);

    $organizer = euMakeOrganizer();
    $volunteer = User::factory()->create([
        'available_dates' => null,
    ]);

    $event = euMakeEvent($organizer, [
        'date'               => $date,
        'end_time'           => $date->copy()->setTime(12, 0, 0),
        'current_volunteers' => 1,
    ]);

    $registration = EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    $this->actingAs($organizer)
        ->put(route('events.update', $event), euUpdatePayload($event, [
            'time'     => '10:00',
            'end_time' => '13:00',
            'reason'   => 'Starting one hour later',
        ]))
        ->assertRedirect(route('events.show', $event));

    expect($registration->fresh()->status)->toBe('registered');
    expect($registration->fresh()->withdrawal_cause)->toBeNull();
    expect($event->fresh()->current_volunteers)->toBe(1);

    $notifs = UserNotification::where('user_id', $volunteer->id)->get();
    expect($notifs)->toHaveCount(1);
    expect($notifs->first()->type)->toBe('event_rescheduled');
    expect($notifs->first()->message)
        ->toContain('9:00 AM')
        ->toContain('10:00 AM')
        ->toContain('Starting one hour later');
    expect(UserNotification::where('type', 'event_auto_withdrawn')->count())->toBe(0);
});

it('8. never withdraws volunteers on non-date field changes even when available_dates has no matching date', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $organizer = euMakeOrganizer();
    $volunteer = User::factory()->create([
        'available_dates' => [],
    ]);

    $event = euMakeEvent($organizer, [
        'current_volunteers' => 1,
    ]);

    $registration = EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    $this->actingAs($organizer)
        ->put(route('events.update', $event), euUpdatePayload($event, [
            'location'            => 'Sta. Ana Wharf, Davao City',
            'required_volunteers' => 25,
            'reason'              => 'Moved meeting spot to wharf entrance',
        ]))
        ->assertRedirect(route('events.show', $event));

    expect($registration->fresh()->status)->toBe('registered');
    expect($registration->fresh()->withdrawal_cause)->toBeNull();
    expect($event->fresh()->current_volunteers)->toBe(1);

    $notifs = UserNotification::where('user_id', $volunteer->id)->get();
    expect($notifs)->toHaveCount(1);
    expect($notifs->first()->type)->toBe('event_updated');
    expect($notifs->first()->message)
        ->toContain('Sta. Ana Wharf, Davao City')
        ->toContain('Moved meeting spot to wharf entrance');
    expect(UserNotification::where('type', 'event_auto_withdrawn')->count())->toBe(0);
});

it('9. clears withdrawal fields on rejoin and manual leave and hides auto-withdrawn badge on roster', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $tz      = config('app.timezone');
    $oldDate = Carbon::now($tz)->addDays(5)->setTime(9, 0, 0);
    $newDate = Carbon::now($tz)->addDays(8)->setTime(9, 0, 0);

    $organizer = euMakeOrganizer();
    $volunteer = User::factory()->create([
        'name'            => 'Rejoin Tester',
        'available_dates' => [$oldDate->toDateString()],
    ]);

    $event = euMakeEvent($organizer, [
        'date'               => $oldDate,
        'end_time'           => $oldDate->copy()->setTime(12, 0, 0),
        'current_volunteers' => 1,
    ]);

    $registration = EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    // Step 1: Date change triggers auto-withdrawal
    $this->actingAs($organizer)
        ->put(route('events.update', $event), euUpdatePayload($event, [
            'date'   => $newDate->format('Y-m-d'),
            'reason' => 'Venue maintenance',
        ]))
        ->assertRedirect(route('events.show', $event));

    $registration->refresh();
    expect($registration->status)->toBe('cancelled');
    expect($registration->withdrawal_cause)->toBe(EventVolunteer::WITHDRAWAL_AVAILABILITY_MISMATCH);
    expect($registration->withdrawn_at)->not->toBeNull();
    expect($registration->withdrawn_by_update_id)->not->toBeNull();
    expect($registration->isAutoWithdrawn())->toBeTrue();

    // Step 2: Volunteer updates availability and rejoins -> stale withdrawal fields cleared
    $volunteer->update(['available_dates' => [$newDate->toDateString()]]);

    $this->actingAs($volunteer)
        ->post(route('events.join', $event))
        ->assertSessionHas('success');

    $registration->refresh();
    expect($registration->status)->toBe('registered');
    expect($registration->cancellation_reason)->toBeNull();
    expect($registration->withdrawal_cause)->toBeNull();
    expect($registration->withdrawn_at)->toBeNull();
    expect($registration->withdrawn_by_update_id)->toBeNull();
    expect($registration->isAutoWithdrawn())->toBeFalse();

    // Even if withdrawal_cause were still populated on a non-cancelled row, isAutoWithdrawn() must be false
    $registration->withdrawal_cause = EventVolunteer::WITHDRAWAL_AVAILABILITY_MISMATCH;
    expect($registration->isAutoWithdrawn())->toBeFalse();
    $registration->withdrawal_cause = null;

    // Step 3: Volunteer manually leaves -> manual reason shown and NO auto-withdrawn badge on roster
    $this->actingAs($volunteer)
        ->delete(route('events.leave', $event), [
            'reason' => 'Personal family commitment',
        ])
        ->assertSessionHas('success');

    $registration->refresh();
    expect($registration->status)->toBe('cancelled');
    expect($registration->cancellation_reason)->toBe('Personal family commitment');
    expect($registration->withdrawal_cause)->toBeNull();
    expect($registration->withdrawn_at)->toBeNull();
    expect($registration->withdrawn_by_update_id)->toBeNull();
    expect($registration->isAutoWithdrawn())->toBeFalse();

    $this->actingAs($organizer)
        ->get(route('volunteers.event-volunteers', $event))
        ->assertOk()
        ->assertSee('Rejoin Tester')
        ->assertSee('Personal family commitment')
        ->assertDontSee('Auto-withdrawn (availability mismatch)');
});
