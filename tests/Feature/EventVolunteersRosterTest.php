<?php

use App\Models\Event;
use App\Models\EventVolunteer;
use App\Models\User;
use Carbon\Carbon;

function rosterCreateEvent(User $organizer, array $attrs = []): Event
{
    $start = Carbon::now()->addDays(4)->setTime(9, 0, 0);

    return Event::create(array_merge([
        'title'               => 'Davao River Cleanup',
        'description'         => 'Community riverbanks cleanup.',
        'date'                => $start,
        'end_time'            => $start->copy()->addHours(3),
        'location'            => 'Davao Riverfront',
        'required_volunteers' => 15,
        'current_volunteers'  => 1,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ], $attrs));
}

it('allows the organizer to open the volunteer roster and see registered volunteers', function () {
    $organizer = User::factory()->create();
    $volunteer = User::factory()->create([
        'name'  => 'Elena Reyes',
        'email' => 'elena@example.com',
        'phone' => '09175551234',
    ]);
    $event = rosterCreateEvent($organizer);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    $this->actingAs($organizer)
        ->get(route('volunteers.event-volunteers', $event))
        ->assertOk()
        ->assertSee('Elena Reyes')
        ->assertSee('elena@example.com')
        ->assertSee('09175551234')
        ->assertSee('Registered');
});

it('displays cancelled volunteers along with their stored cancellation_reason', function () {
    $organizer          = User::factory()->create();
    $registeredVolunteer = User::factory()->create(['name' => 'Marco Diaz']);
    $cancelledVolunteer  = User::factory()->create(['name' => 'Carla Bautista']);
    $event               = rosterCreateEvent($organizer);

    EventVolunteer::create([
        'event_id'            => $event->id,
        'volunteer_id'        => $cancelledVolunteer->id,
        'status'              => 'cancelled',
        'cancellation_reason' => 'Unexpected work shift change',
    ]);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $registeredVolunteer->id,
        'status'       => 'registered',
    ]);

    $this->actingAs($organizer)
        ->get(route('volunteers.event-volunteers', $event))
        ->assertOk()
        ->assertSeeInOrder(['Marco Diaz', 'Carla Bautista'])
        ->assertSee('Cancellation reason')
        ->assertSee('Unexpected work shift change');
});

it('returns 403 when a non-organizer tries to view the volunteer roster', function () {
    $organizer    = User::factory()->create();
    $otherUser    = User::factory()->create();
    $event        = rosterCreateEvent($organizer);

    $this->actingAs($otherUser)
        ->get(route('volunteers.event-volunteers', $event))
        ->assertForbidden();
});
