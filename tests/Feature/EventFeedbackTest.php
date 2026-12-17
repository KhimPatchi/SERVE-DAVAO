<?php

use App\Models\Event;
use App\Models\EventFeedback;
use App\Models\EventVolunteer;
use App\Models\User;
use Carbon\Carbon;

function feedbackCreateCompletedEvent(User $organizer, array $attrs = []): Event
{
    $start = Carbon::now()->subDays(2)->setTime(8, 0, 0);

    return Event::create(array_merge([
        'title'               => 'Matina Tree Planting',
        'description'         => 'Planting native seedlings.',
        'date'                => $start,
        'end_time'            => $start->copy()->addHours(4),
        'location'            => 'Matina Ridge, Davao City',
        'required_volunteers' => 20,
        'current_volunteers'  => 2,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'completed',
    ], $attrs));
}

it('allows an attended volunteer to open feedback.create', function () {
    $organizer = User::factory()->create();
    $volunteer = User::factory()->create();
    $event     = feedbackCreateCompletedEvent($organizer);

    EventVolunteer::create([
        'event_id'          => $event->id,
        'volunteer_id'      => $volunteer->id,
        'status'            => 'attended',
        'hours_volunteered' => 4,
    ]);

    $this->actingAs($volunteer)
        ->get(route('feedback.create', $event))
        ->assertOk()
        ->assertSee($event->title)
        ->assertSee('overall_rating', false)
        ->assertSee('would_recommend', false);
});

it('allows an attended volunteer to submit valid feedback and redirects to events.show', function () {
    $organizer = User::factory()->create();
    $volunteer = User::factory()->create();
    $event     = feedbackCreateCompletedEvent($organizer);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'attended',
    ]);

    $this->actingAs($volunteer)
        ->post(route('feedback.store', $event), [
            'overall_rating'      => 5,
            'organization_rating' => 4,
            'impact_rating'       => 5,
            'comment'             => 'Well coordinated and impactful!',
            'would_recommend'     => 1,
        ])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('event_feedback', [
        'event_id'            => $event->id,
        'volunteer_id'        => $volunteer->id,
        'overall_rating'      => 5,
        'organization_rating' => 4,
        'impact_rating'       => 5,
        'comment'             => 'Well coordinated and impactful!',
        'would_recommend'     => 1,
    ]);
});

it('redirects a non-participant away from feedback.create', function () {
    $organizer      = User::factory()->create();
    $nonParticipant = User::factory()->create();
    $event          = feedbackCreateCompletedEvent($organizer);

    $this->actingAs($nonParticipant)
        ->get(route('feedback.create', $event))
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('error');
});

it('redirects duplicate feedback submission with an info message', function () {
    $organizer = User::factory()->create();
    $volunteer = User::factory()->create();
    $event     = feedbackCreateCompletedEvent($organizer);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'attended',
    ]);

    EventFeedback::create([
        'event_id'        => $event->id,
        'volunteer_id'    => $volunteer->id,
        'overall_rating'  => 5,
        'would_recommend' => true,
        'comment'         => 'Initial review',
    ]);

    $this->actingAs($volunteer)
        ->get(route('feedback.create', $event))
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('info');

    $this->actingAs($volunteer)
        ->post(route('feedback.store', $event), [
            'overall_rating'  => 4,
            'would_recommend' => 1,
            'comment'         => 'Duplicate attempt',
        ])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('info');

    expect(EventFeedback::where('event_id', $event->id)->where('volunteer_id', $volunteer->id)->count())->toBe(1);
});

it('fails validation when overall_rating or would_recommend is missing', function () {
    $organizer = User::factory()->create();
    $volunteer = User::factory()->create();
    $event     = feedbackCreateCompletedEvent($organizer);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'attended',
    ]);

    $this->actingAs($volunteer)
        ->from(route('feedback.create', $event))
        ->post(route('feedback.store', $event), [
            'comment' => 'Missing required ratings',
        ])
        ->assertRedirect(route('feedback.create', $event))
        ->assertSessionHasErrors(['overall_rating', 'would_recommend']);
});

it('allows the organizer to open feedback.index and see stats and comments', function () {
    $organizer  = User::factory()->create();
    $volunteer1 = User::factory()->create(['name' => 'Ana Lim']);
    $volunteer2 = User::factory()->create(['name' => 'Ben Cruz']);
    $event      = feedbackCreateCompletedEvent($organizer);

    EventFeedback::create([
        'event_id'            => $event->id,
        'volunteer_id'        => $volunteer1->id,
        'overall_rating'      => 5,
        'organization_rating' => 5,
        'impact_rating'       => 4,
        'comment'             => 'Great logistics and friendly team!',
        'would_recommend'     => true,
    ]);

    EventFeedback::create([
        'event_id'            => $event->id,
        'volunteer_id'        => $volunteer2->id,
        'overall_rating'      => 3,
        'organization_rating' => 3,
        'impact_rating'       => 4,
        'comment'             => 'Could use more water stations.',
        'would_recommend'     => false,
    ]);

    $this->actingAs($organizer)
        ->get(route('feedback.index', $event))
        ->assertOk()
        ->assertSee('4.0')
        ->assertSee('50%')
        ->assertSee('Ana Lim')
        ->assertSee('Great logistics and friendly team!')
        ->assertSee('Ben Cruz')
        ->assertSee('Could use more water stations.');
});
