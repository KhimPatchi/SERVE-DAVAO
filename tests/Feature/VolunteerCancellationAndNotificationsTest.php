<?php

use App\Events\MessageSent;
use App\Events\UserNotificationCreated;
use App\Events\VolunteerCompletedEvent;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\EventVolunteer;
use App\Models\Message;
use App\Models\OrganizerVerification;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function makeVerifiedOrganizer(array $attrs = []): User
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

function makeFutureEvent(User $organizer, array $attrs = []): Event
{
    $start = Carbon::now()->addDays(5)->setTime(9, 0, 0);
    $end   = $start->copy()->setTime(12, 0, 0);

    return Event::create(array_merge([
        'title'               => 'Coastal Cleanup Drive',
        'description'         => 'Cleaning up the shoreline.',
        'date'                => $start,
        'end_time'            => $end,
        'location'            => 'Times Beach, Davao City',
        'required_volunteers' => 10,
        'current_volunteers'  => 0,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ], $attrs));
}

it('1. requires a valid reason up to 500 chars when leaving an event and keeps registration registered on failure', function () {
    $organizer = makeVerifiedOrganizer();
    $volunteer = User::factory()->create();
    $event     = makeFutureEvent($organizer, ['current_volunteers' => 1]);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    // Missing reason
    $this->actingAs($volunteer)
        ->from(route('events.show', $event))
        ->delete(route('events.leave', $event), [])
        ->assertSessionHasErrors('reason');

    // Too long reason (>500 chars)
    $this->actingAs($volunteer)
        ->from(route('events.show', $event))
        ->delete(route('events.leave', $event), [
            'reason' => str_repeat('a', 501),
        ])
        ->assertSessionHasErrors('reason');

    $this->assertDatabaseHas('event_volunteers', [
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);
    expect($event->fresh()->current_volunteers)->toBe(1);
});

it('2. marks registration cancelled with reason, decrements current_volunteers, keeps row, and removes from event group chat', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $organizer = makeVerifiedOrganizer();
    $volunteer = User::factory()->create();
    $event     = makeFutureEvent($organizer, ['current_volunteers' => 1]);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    $groupChat = Conversation::createEventConversation($event);
    expect($groupChat->isParticipant($volunteer))->toBeTrue();

    $this->actingAs($volunteer)
        ->delete(route('events.leave', $event), [
            'reason' => 'Family emergency out of town',
        ])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('event_volunteers', [
        'event_id'            => $event->id,
        'volunteer_id'        => $volunteer->id,
        'status'              => 'cancelled',
        'cancellation_reason' => 'Family emergency out of town',
    ]);

    expect($event->fresh()->current_volunteers)->toBe(0);
    expect($groupChat->fresh()->isParticipant($volunteer))->toBeFalse();
});

it('3. sends a direct conversation message and bell notification to the organizer when a volunteer cancels', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $organizer = makeVerifiedOrganizer();
    $volunteer = User::factory()->create(['name' => 'Maria Santos']);
    $event     = makeFutureEvent($organizer, ['title' => 'River Cleanup', 'current_volunteers' => 1]);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    $this->actingAs($volunteer)
        ->delete(route('events.leave', $event), [
            'reason' => 'Schedule conflict with exam',
        ])
        ->assertSessionHas('success');

    // Direct conversation message from volunteer to organizer
    $dm = Message::where('user_id', $volunteer->id)->latest('id')->first();
    expect($dm)->not->toBeNull();
    expect($dm->message)->toContain('River Cleanup');
    expect($dm->message)->toContain('Schedule conflict with exam');
    expect($dm->conversation->type)->toBe('direct');
    expect($dm->conversation->isParticipant($organizer))->toBeTrue();
    expect($organizer->fresh()->getTotalUnreadMessagesCount())->toBe(1);

    // Bell notification for organizer
    $notification = UserNotification::where('user_id', $organizer->id)
        ->where('type', 'volunteer_cancelled')
        ->first();

    expect($notification)->not->toBeNull();
    expect($notification->message)->toContain('Maria Santos');
    expect($notification->message)->toContain('River Cleanup');
    expect($notification->message)->toContain('Schedule conflict with exam');
});

it('4. allows rejoining after cancellation by reusing the same row, clearing reason, incrementing count, and notifying organizer', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $organizer = makeVerifiedOrganizer();
    $volunteer = User::factory()->create(['name' => 'Juan Cruz']);
    $event     = makeFutureEvent($organizer, ['current_volunteers' => 0]);

    $row = EventVolunteer::create([
        'event_id'            => $event->id,
        'volunteer_id'        => $volunteer->id,
        'status'              => 'cancelled',
        'cancellation_reason' => 'Earlier conflict',
        'hours_volunteered'   => 2,
    ]);

    $groupChat = Conversation::createEventConversation($event);

    $this->actingAs($volunteer)
        ->post(route('events.join', $event))
        ->assertSessionHas('success');

    expect(EventVolunteer::where('event_id', $event->id)->where('volunteer_id', $volunteer->id)->count())->toBe(1);

    $row->refresh();
    expect($row->status)->toBe('registered');
    expect($row->cancellation_reason)->toBeNull();
    expect((float) $row->hours_volunteered)->toBe(0.0);
    expect($event->fresh()->current_volunteers)->toBe(1);
    expect($groupChat->fresh()->isParticipant($volunteer))->toBeTrue();

    $notification = UserNotification::where('user_id', $organizer->id)
        ->where('type', 'volunteer_joined')
        ->first();
    expect($notification)->not->toBeNull();
    expect($notification->message)->toContain('Juan Cruz');
});

it('5. sends event_rescheduled bell and group chat system message only to registered volunteers on schedule change, and nothing on unchanged edit', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $start    = Carbon::now()->addDays(6)->setTime(9, 0, 0);
    $end      = $start->copy()->setTime(12, 0, 0);
    $newStart = $start->copy()->addDay()->setTime(10, 0, 0);
    $newEnd   = $newStart->copy()->setTime(13, 0, 0);

    $organizer  = makeVerifiedOrganizer();
    $registered = User::factory()->create([
        'available_dates' => [$newStart->copy()->setTimezone(config('app.timezone'))->toDateString()],
    ]);
    $cancelled  = User::factory()->create();
    $noShow     = User::factory()->create();
    $attended   = User::factory()->create();

    $event = makeFutureEvent($organizer, [
        'date'               => $start,
        'end_time'           => $end,
        'current_volunteers' => 1,
    ]);

    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $registered->id, 'status' => 'registered']);
    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $cancelled->id, 'status' => 'cancelled', 'cancellation_reason' => 'Busy']);
    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $noShow->id, 'status' => 'no-show']);
    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $attended->id, 'status' => 'attended']);

    // Unchanged update creates nothing
    $this->actingAs($organizer)
        ->put(route('events.update', $event), [
            'title'               => $event->title,
            'description'         => $event->description,
            'date'                => $start->format('Y-m-d'),
            'time'                => $start->format('H:i'),
            'end_time'            => $end->format('H:i'),
            'location'            => $event->location,
            'required_volunteers' => $event->required_volunteers,
            'reason'              => 'Checking form without changes',
        ])
        ->assertRedirect(route('events.show', $event));

    expect(UserNotification::count())->toBe(0);
    expect(Message::where('is_system_message', true)->count())->toBe(0);

    // Reschedule date/time
    $this->actingAs($organizer)
        ->put(route('events.update', $event), [
            'title'               => $event->title,
            'description'         => $event->description,
            'date'                => $newStart->format('Y-m-d'),
            'time'                => $newStart->format('H:i'),
            'end_time'            => $newEnd->format('H:i'),
            'location'            => $event->location,
            'required_volunteers' => $event->required_volunteers,
            'reason'              => 'Heavy rain forecast',
        ])
        ->assertRedirect(route('events.show', $event));

    $notif = UserNotification::where('user_id', $registered->id)->where('type', 'event_rescheduled')->first();
    expect($notif)->not->toBeNull();
    expect($notif->message)
        ->toContain($event->title)
        ->toContain($start->format('M d, Y'))
        ->toContain($newStart->format('M d, Y'))
        ->toContain('9:00 AM')
        ->toContain('10:00 AM')
        ->toContain('Heavy rain forecast');
    expect(UserNotification::whereIn('user_id', [$organizer->id, $cancelled->id, $noShow->id, $attended->id])->count())->toBe(0);

    $sysMsg = Message::where('is_system_message', true)->first();
    expect($sysMsg)->not->toBeNull();
    expect($sysMsg->message)
        ->toContain('Event schedule changed')
        ->toContain('Heavy rain forecast');
    expect($sysMsg->conversation->getUnreadCount($registered))->toBe(1);
    expect($sysMsg->conversation->getUnreadCount($organizer))->toBe(0);
});

it('6. sends event_updated bell only with no group chat system message when non-schedule fields change', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $organizer  = makeVerifiedOrganizer();
    $registered = User::factory()->create();
    $cancelled  = User::factory()->create();

    $start = Carbon::now()->addDays(7)->setTime(9, 0, 0);
    $end   = $start->copy()->setTime(12, 0, 0);

    $event = makeFutureEvent($organizer, [
        'date'     => $start,
        'end_time' => $end,
    ]);

    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $registered->id, 'status' => 'registered']);
    EventVolunteer::create(['event_id' => $event->id, 'volunteer_id' => $cancelled->id, 'status' => 'cancelled', 'cancellation_reason' => 'Illness']);

    $this->actingAs($organizer)
        ->put(route('events.update', $event), [
            'title'               => 'Updated Coastal Cleanup',
            'description'         => $event->description,
            'date'                => $start->format('Y-m-d'),
            'time'                => $start->format('H:i'),
            'end_time'            => $end->format('H:i'),
            'location'            => $event->location,
            'required_volunteers' => $event->required_volunteers,
            'reason'              => 'Clarified event name for volunteers',
        ])
        ->assertRedirect(route('events.show', $event));

    $notif = UserNotification::where('user_id', $registered->id)->where('type', 'event_updated')->first();
    expect($notif)->not->toBeNull();
    expect($notif->message)
        ->toContain('title')
        ->toContain('Coastal Cleanup Drive')
        ->toContain('Updated Coastal Cleanup')
        ->toContain('Clarified event name for volunteers');
    expect(UserNotification::whereIn('user_id', [$organizer->id, $cancelled->id])->count())->toBe(0);
    expect(Message::where('is_system_message', true)->count())->toBe(0);
});

it('7. creates new_event notifications for all users except organizer and new_poll notifications for all users except creator', function () {
    EventFacade::fake([UserNotificationCreated::class]);
    Storage::fake('local');

    $organizer = makeVerifiedOrganizer();
    $userA     = User::factory()->create();
    $userB     = User::factory()->create();

    $tz     = config('app.timezone');
    $date   = Carbon::now()->addDays(4)->format('Y-m-d');
    $issue  = Carbon::today($tz)->subDays(5);
    $expiry = Carbon::today($tz)->addMonths(6);

    $this->actingAs($organizer)->post(route('events.store'), [
        'title'                  => 'Tree Planting Day',
        'description'            => 'Planting native trees in Davao.',
        'date'                   => $date,
        'time'                   => '08:00',
        'end_time'               => '11:00',
        'location'               => 'Eden Nature Park',
        'required_volunteers'    => 20,
        'organization_name'      => 'Davao Care Org',
        'permit_number'          => 'BP-2026-555',
        'issuing_authority'      => 'Office of the City Mayor - Davao City',
        'permit_issue_date'      => $issue->toDateString(),
        'permit_expiration_date' => $expiry->toDateString(),
        'permit_document'        => UploadedFile::fake()->image('permit.png'),
        'ocr_text'               => "Office of the City Mayor - Davao City\nMAYOR'S PERMIT\nPermit No: BP-2026-555\nIssued to: Davao Care Org\nEvent Title: Tree Planting Day\nDate Issued: {$issue->toDateString()}\nValid Until: {$expiry->toDateString()}",
        'qr_payload'             => 'https://davaocity.gov.ph/verify/BP-2026-555',
    ])->assertRedirect();

    expect(UserNotification::where('type', 'new_event')->where('user_id', $organizer->id)->count())->toBe(0);
    expect(UserNotification::where('type', 'new_event')->where('user_id', $userA->id)->count())->toBe(1);
    expect(UserNotification::where('type', 'new_event')->where('user_id', $userB->id)->count())->toBe(1);

    $this->actingAs($organizer)->post(route('polls.store'), [
        'title'            => 'Next Cleanup Site?',
        'options'          => ['Matina Aplaya', 'Bucana Beach'],
        'submission_token' => (string) Str::uuid(),
    ])->assertRedirect(route('polls.index'));

    expect(UserNotification::where('type', 'new_poll')->where('user_id', $organizer->id)->count())->toBe(0);
    expect(UserNotification::where('type', 'new_poll')->where('user_id', $userA->id)->count())->toBe(1);
    expect(UserNotification::where('type', 'new_poll')->where('user_id', $userB->id)->count())->toBe(1);
});

it('8. creates event_completed notifications for attended volunteers only on endEvent and CloseAttendance', function () {
    EventFacade::fake([UserNotificationCreated::class, VolunteerCompletedEvent::class]);

    $organizer   = makeVerifiedOrganizer();
    $attended1   = User::factory()->create();
    $registered1 = User::factory()->create();
    $cancelled1  = User::factory()->create();

    $event1 = makeFutureEvent($organizer, ['title' => 'Manual End Event']);
    EventVolunteer::create(['event_id' => $event1->id, 'volunteer_id' => $attended1->id, 'status' => 'attended']);
    EventVolunteer::create(['event_id' => $event1->id, 'volunteer_id' => $registered1->id, 'status' => 'registered']);
    EventVolunteer::create(['event_id' => $event1->id, 'volunteer_id' => $cancelled1->id, 'status' => 'cancelled', 'cancellation_reason' => 'Sick']);

    $this->actingAs($organizer)
        ->postJson(route('organizer.attendance.end', $event1))
        ->assertOk();

    expect(UserNotification::where('type', 'event_completed')->where('user_id', $attended1->id)->count())->toBe(1);
    expect(UserNotification::where('type', 'event_completed')->whereIn('user_id', [$registered1->id, $cancelled1->id, $organizer->id])->count())->toBe(0);

    // CloseAttendance command
    $attended2 = User::factory()->create();
    $noShow2   = User::factory()->create();
    $pastEvent = makeFutureEvent($organizer, [
        'title'    => 'Auto Closed Event',
        'date'     => Carbon::now()->subHours(10),
        'end_time' => Carbon::now()->subHours(7),
    ]);
    EventVolunteer::create(['event_id' => $pastEvent->id, 'volunteer_id' => $attended2->id, 'status' => 'attended']);
    EventVolunteer::create(['event_id' => $pastEvent->id, 'volunteer_id' => $noShow2->id, 'status' => 'registered']);

    $this->artisan('events:close-attendance')->assertExitCode(0);

    expect($pastEvent->fresh()->status)->toBe('completed');
    expect(UserNotification::where('type', 'event_completed')->where('user_id', $attended2->id)->count())->toBe(1);
    expect(UserNotification::where('type', 'event_completed')->where('user_id', $noShow2->id)->count())->toBe(0);
});

it('9. serves notification endpoints securely with proper ownership checks and unread counts', function () {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    $n1 = UserNotification::create([
        'user_id' => $userA->id,
        'type'    => 'new_event',
        'title'   => 'Event A1',
        'message' => 'First',
    ]);
    $n2 = UserNotification::create([
        'user_id' => $userA->id,
        'type'    => 'new_poll',
        'title'   => 'Poll A2',
        'message' => 'Second',
    ]);
    $nB = UserNotification::create([
        'user_id' => $userB->id,
        'type'    => 'new_event',
        'title'   => 'Event B1',
        'message' => 'Other user',
    ]);

    $this->actingAs($userA)
        ->getJson(route('notifications.index'))
        ->assertOk()
        ->assertJson([
            'success'      => true,
            'unread_count' => 2,
        ])
        ->assertJsonCount(2, 'notifications')
        ->assertJsonMissing(['title' => 'Event B1']);

    // Forbidden to mark another user's notification
    $this->actingAs($userA)
        ->postJson(route('notifications.read', $nB))
        ->assertStatus(403);

    expect($nB->fresh()->read_at)->toBeNull();

    // Mark own notification read
    $this->actingAs($userA)
        ->postJson(route('notifications.read', $n1))
        ->assertOk()
        ->assertJson([
            'success'      => true,
            'unread_count' => 1,
        ]);
    expect($n1->fresh()->read_at)->not->toBeNull();

    // Mark all read
    $this->actingAs($userA)
        ->postJson(route('notifications.read-all'))
        ->assertOk()
        ->assertJson([
            'success'      => true,
            'unread_count' => 0,
        ]);

    expect($n2->fresh()->read_at)->not->toBeNull();
    expect($nB->fresh()->read_at)->toBeNull();
});

it('10. renders required reason textarea on events/show and volunteers/my-events and submits cancellation reason', function () {
    EventFacade::fake([MessageSent::class, UserNotificationCreated::class]);

    $organizer = makeVerifiedOrganizer();
    $volunteer = User::factory()->create(['onboarding_completed_at' => now()]);
    $event     = makeFutureEvent($organizer, ['current_volunteers' => 1]);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    $this->actingAs($volunteer)
        ->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('name="reason"', false)
        ->assertSee('id="leave-reason"', false)
        ->assertSee('id="notification-bell"', false);

    $this->actingAs($volunteer)
        ->get(route('volunteers.my-events'))
        ->assertOk()
        ->assertSee('name="reason"', false)
        ->assertSee('id="my-events-leave-reason"', false)
        ->assertSee('id="notification-bell"', false);

    $this->actingAs($volunteer)
        ->from(route('volunteers.my-events'))
        ->delete(route('events.leave', $event), [
            'reason' => 'Submitting from my-events view',
        ])
        ->assertRedirect(route('volunteers.my-events'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('event_volunteers', [
        'event_id'            => $event->id,
        'volunteer_id'        => $volunteer->id,
        'status'              => 'cancelled',
        'cancellation_reason' => 'Submitting from my-events view',
    ]);
});
