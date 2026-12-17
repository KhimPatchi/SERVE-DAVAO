<?php

use App\Models\Event;
use App\Models\User;
use App\Services\ContentBasedFilteringService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config(['match.threshold' => 0.0]);
});

function cbfOrganizer(array $attrs = []): User
{
    return User::factory()->create($attrs);
}

function cbfDefaultEventStart(): Carbon
{
    return Carbon::tomorrow(config('app.timezone'))->setTime(9, 0);
}

function cbfVolunteer(array $attrs = []): User
{
    return User::factory()->create(array_merge([
        'preferences'      => 'teaching, literacy',
        'interests'        => null,
        'availability'     => '8:00AM-5:00PM',
        'available_dates'  => [cbfDefaultEventStart()->toDateString()],
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 2.0,
        'primary_priority' => 'interests',
    ], $attrs));
}

function cbfEvent(User $organizer, array $attrs = []): Event
{
    $start = cbfDefaultEventStart();

    return Event::create(array_merge([
        'title'               => 'Youth Teaching Camp',
        'description'         => 'Teaching basic reading and literacy.',
        'date'                => $start,
        'end_time'            => $start->copy()->setTime(11, 0),
        'location'            => 'Davao City Center',
        'required_volunteers' => 10,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
        'skills_preferred'    => 'teaching',
        'latitude'            => 7.0717, // ~0.16 km from 7.0707, 125.6131 (inside 2 km)
        'longitude'           => 125.6141,
        'target_radius'       => 2.0,
    ], $attrs));
}

// Scenario A — primary_priority = 'interests' (0.50 / 0.25 / 0.15 / 0.10)

it('1. scores 1.000 under interests priority when similarity, location, time, and date all match', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'availability'     => '8:00AM-5:00PM',
    ]);
    cbfEvent($organizer);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(1.000, 0.0001);
});

it('2. scores 0.750 under interests priority when coordinates are outside radius', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'availability'     => '8:00AM-5:00PM',
    ]);
    cbfEvent($organizer, [
        'latitude'  => 7.1707, // ~11 km outside 2 km radius
        'longitude' => 125.6131,
    ]);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(0.750, 0.0001);
});

it('3. scores 0.850 under interests priority when time does not match', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'availability'     => '8:00AM-9:00AM', // event is 09:00-11:00
    ]);
    cbfEvent($organizer);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(0.850, 0.0001);
});

it('4. scores 0.900 under interests priority when date does not match', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'availability'     => '8:00AM-5:00PM',
        'available_dates'  => [cbfDefaultEventStart()->copy()->addDays(4)->toDateString()],
    ]);
    cbfEvent($organizer);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(0.900, 0.0001);
});

it('5. excludes event entirely when TF-IDF cosine similarity is zero', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'preferences'      => 'medical',
        'interests'        => null,
    ]);
    cbfEvent($organizer, [
        'title'            => 'Coastal Cleanup Drive',
        'description'      => 'Beach trash collection along waterfront.',
        'skills_preferred' => 'swimming, logistics',
    ]);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(0);
});

// Scenario B — primary_priority = 'location' (0.25 / 0.50 / 0.15 / 0.10)

it('6. scores 1.000 under location priority when all components match', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'location',
    ]);
    cbfEvent($organizer);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(1.000, 0.0001);
});

it('7. scores 0.500 under location priority when outside radius and date+time match', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'location',
    ]);
    cbfEvent($organizer, [
        'latitude'  => 7.1707,
        'longitude' => 125.6131,
    ]);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(0.500, 0.0001);
});

// Scenario C — primary_priority = 'availability' (0.25 / 0.25 / 0.30 / 0.20)

it('8. scores 1.000 under availability priority when all components match', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'availability',
    ]);
    cbfEvent($organizer);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(1.000, 0.0001);
});

it('9. scores 0.550 under availability priority when only time matches and date+location fail', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'availability',
        'availability'     => '8:00AM-5:00PM',
        'available_dates'  => [cbfDefaultEventStart()->copy()->addDays(4)->toDateString()],
    ]);
    cbfEvent($organizer, [
        'latitude'  => 7.1707,
        'longitude' => 125.6131,
    ]);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(0.550, 0.0001);
});

// Missing data (D2)

it('10. scores 0.875 when availability is null and location+similarity match under interests priority', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'availability'     => null,
        'available_dates'  => null,
    ]);
    cbfEvent($organizer);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(0.875, 0.0001);
});

it('11. scores 0.875 when coordinates are null and availability+similarity match under interests priority', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'latitude'         => null,
        'longitude'        => null,
    ]);
    cbfEvent($organizer);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(0.875, 0.0001);
});

it('12. scores 0.750 when both availability and coordinates are null under interests priority', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'availability'     => null,
        'available_dates'  => null,
        'latitude'         => null,
        'longitude'        => null,
    ]);
    cbfEvent($organizer);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(0.750, 0.0001);
});

// Boundaries

it('13. filters out score 0.55 and includes score 0.75 when match.threshold is 0.60', function () {
    config(['match.threshold' => 0.60]);

    $organizer = cbfOrganizer();
    $passingStart = cbfDefaultEventStart()->copy()->addDays(3)->setTime(9, 0);

    $volunteer = cbfVolunteer([
        'primary_priority' => 'availability',
        'availability'     => '8:00AM-5:00PM',
        'available_dates'  => [$passingStart->toDateString()],
    ]);

    // Score 0.55: availability priority, time true, date false, coords outside
    cbfEvent($organizer, [
        'title'     => 'Low Score Teaching',
        'latitude'  => 7.1707,
        'longitude' => 125.6131,
    ]);

    // Score 0.75: availability priority, time true, date true, coords outside
    cbfEvent($organizer, [
        'title'     => 'Passing Score Teaching',
        'date'      => $passingStart,
        'end_time'  => $passingStart->copy()->setTime(11, 0),
        'latitude'  => 7.1707,
        'longitude' => 125.6131,
    ]);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['event']->title)->toBe('Passing Score Teaching');
    expect($results->first()['match_score'])->toEqualWithDelta(0.750, 0.0001);
});

it('14. includes event scoring exactly 0.60 when match.threshold is 0.60', function () {
    config(['match.threshold' => 0.60]);

    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'availability'     => '8:00AM-9:00AM', // date true (0.10), time false (0.00)
    ]);

    // coords outside (0.00) + similarity (0.50) + date (0.10) = 0.600
    cbfEvent($organizer, [
        'latitude'  => 7.1707,
        'longitude' => 125.6131,
    ]);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(0.600, 0.0001);
});

// Experience modifier removal

it('15. does not apply the 0.8 beginner penalty on recommendEventsForVolunteer', function () {
    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'experience_level' => 'beginner',
    ]);
    cbfEvent($organizer, [
        'skills_preferred' => 'teaching, advanced',
    ]);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(1.000, 0.0001);
});

it('logs binary component flags and ignores event target_radius in volunteer scoring', function () {
    $logs = [];
    Log::listen(function (MessageLogged $event) use (&$logs) {
        if (str_starts_with($event->message, '[CBF] Event score for volunteer #')) {
            $logs[] = $event->context;
        }
    });

    $organizer = cbfOrganizer();
    $volunteer = cbfVolunteer([
        'primary_priority' => 'interests',
        'preferred_radius' => 2.0,
    ]);
    cbfEvent($organizer, [
        'target_radius' => 0.05, // smaller than ~0.16 km distance; must be ignored
    ]);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id);

    expect($results)->toHaveCount(1);
    expect($results->first()['match_score'])->toEqualWithDelta(1.000, 0.0001);

    expect($logs)->toHaveCount(1);
    expect($logs[0])->toMatchArray([
        'priority'     => 'interests',
        's_similarity' => 1.0,
        's_location'   => 1.0,
        's_time'       => 1.0,
        's_date'       => 1.0,
        'final_score'  => 1.0,
        'weights'      => [
            'wSim'  => 0.50,
            'wLoc'  => 0.25,
            'wTime' => 0.15,
            'wDate' => 0.10,
        ],
    ]);
});
