<?php

use App\Models\Event;
use App\Models\User;
use App\Services\ContentBasedFilteringService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config(['match.threshold' => 0.0]);
});

it('saves and updates available_dates via profile preferences and profile edit, and preserves existing dates when omitted', function () {
    $tz = config('app.timezone');
    $d1 = Carbon::now($tz)->addDays(2)->toDateString();
    $d2 = Carbon::now($tz)->addDays(5)->toDateString();
    $d3 = Carbon::now($tz)->addDays(7)->toDateString();

    $user = User::factory()->create([
        'preferences'      => 'teaching',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 10,
        'availability'     => '8:00 AM - 5:00 PM',
    ]);

    // 1. Save unsorted dates via profile.preferences.update -> normalized ascending
    $this->actingAs($user)
        ->post(route('profile.preferences.update'), [
            'preferences'     => 'teaching',
            'availability'    => '8:00 AM - 5:00 PM',
            'available_dates' => [$d2, $d1],
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->available_dates)->toBe([$d1, $d2]);

    // 2. Omitting available_dates leaves DB column untouched
    $this->actingAs($user)
        ->put(route('profile.update'), [
            'name'         => $user->name,
            'email'        => $user->email,
            'availability' => '9:00 AM - 4:00 PM',
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->available_dates)->toBe([$d1, $d2]);

    // 3. Updating via profile.update replaces dates
    $this->actingAs($user)
        ->put(route('profile.update'), [
            'name'            => $user->name,
            'email'           => $user->email,
            'availability'    => '9:00 AM - 4:00 PM',
            'available_dates' => [$d3],
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->available_dates)->toBe([$d3]);

    // 4. Empty array clears selection
    $this->actingAs($user)
        ->post(route('profile.preferences.update'), [
            'preferences'     => 'teaching',
            'availability'    => '9:00 AM - 4:00 PM',
            'available_dates' => [],
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->available_dates)->toBe([]);
    expect($user->fresh()->hasValidFutureAvailableDates())->toBeFalse();
});

it('rejects past, malformed, and duplicate available_dates on profile update and preferences update', function () {
    $tz = config('app.timezone');
    $yesterday = Carbon::yesterday($tz)->toDateString();
    $future = Carbon::now($tz)->addDays(3)->toDateString();

    $user = User::factory()->create([
        'available_dates' => [$future],
    ]);

    foreach (['profile.preferences.update', 'profile.update'] as $routeName) {
        $method = $routeName === 'profile.update' ? 'put' : 'post';

        // Past date
        $this->actingAs($user)
            ->$method(route($routeName), [
                'name'            => $user->name,
                'email'           => $user->email,
                'available_dates' => [$yesterday],
            ])
            ->assertSessionHasErrors('available_dates.0');

        // Malformed date
        $this->actingAs($user)
            ->$method(route($routeName), [
                'name'            => $user->name,
                'email'           => $user->email,
                'available_dates' => ['2026-02-30'],
            ])
            ->assertSessionHasErrors('available_dates.0');

        // Duplicate date
        $this->actingAs($user)
            ->$method(route($routeName), [
                'name'            => $user->name,
                'email'           => $user->email,
                'available_dates' => [$future, $future],
            ])
            ->assertSessionHasErrors('available_dates.1');
    }

    expect($user->fresh()->available_dates)->toBe([$future]);
});

it('validates User date normalization and future date helpers accurately', function () {
    $tz = config('app.timezone');
    $today = Carbon::now($tz)->toDateString();
    $yesterday = Carbon::yesterday($tz)->toDateString();
    $tomorrow = Carbon::tomorrow($tz)->toDateString();

    $withToday = User::factory()->make([
        'available_dates' => [$yesterday, $today],
    ]);
    expect($withToday->normalizedAvailableDates())->toBe([$yesterday, $today]);
    expect($withToday->futureAvailableDates())->toBe([$today]);
    expect($withToday->hasValidFutureAvailableDates())->toBeTrue();

    $withFutureAndMalformed = User::factory()->make([
        'available_dates' => [$tomorrow, 'not-a-date', '2026-02-30', 12345, $tomorrow],
    ]);
    expect($withFutureAndMalformed->normalizedAvailableDates())->toBe([$tomorrow]);
    expect($withFutureAndMalformed->hasValidFutureAvailableDates())->toBeTrue();

    $yesterdayOnly = User::factory()->make([
        'available_dates' => [$yesterday],
    ]);
    expect($yesterdayOnly->futureAvailableDates())->toBe([]);
    expect($yesterdayOnly->hasValidFutureAvailableDates())->toBeFalse();

    $nullOrEmpty = User::factory()->make(['available_dates' => null]);
    expect($nullOrEmpty->normalizedAvailableDates())->toBe([]);
    expect($nullOrEmpty->hasValidFutureAvailableDates())->toBeFalse();
});

it('matches event start date in Asia/Manila across UTC day boundaries and ignores end_time rollover', function () {
    $organizer = User::factory()->create();

    // Event starts 2026-12-21 02:00 Asia/Manila (== 2026-12-20 18:00 UTC) and ends next day at 02:00
    $manilaStart = Carbon::now('Asia/Manila')->addDays(4)->setTime(2, 0, 0);
    $manilaEnd   = $manilaStart->copy()->addDay()->setTime(2, 0, 0);

    $event = Event::create([
        'title'               => 'Early Morning Feeding',
        'description'         => 'Feeding outreach program.',
        'date'                => $manilaStart,
        'end_time'            => $manilaEnd,
        'location'            => 'Davao City',
        'required_volunteers' => 10,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
        'skills_preferred'    => 'feeding',
        'latitude'            => 7.0707,
        'longitude'           => 125.6131,
    ]);

    // User selected the Manila start date -> date matches (1.0 * 0.20 = 0.20)
    $matchingVolunteer = User::factory()->create([
        'preferences'      => 'feeding',
        'availability'     => null, // neutral time (0.5 * 0.30 = 0.15)
        'available_dates'  => [$manilaStart->toDateString()],
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 5.0,
        'primary_priority' => 'availability',
    ]);

    // User selected only the rollover end_time date -> date does NOT match (0.0 * 0.20 = 0.00)
    $rolloverVolunteer = User::factory()->create([
        'preferences'      => 'feeding',
        'availability'     => null,
        'available_dates'  => [$manilaEnd->toDateString()],
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 5.0,
        'primary_priority' => 'availability',
    ]);

    $cbf = app(ContentBasedFilteringService::class);

    $matchResults = $cbf->recommendEventsForVolunteer($matchingVolunteer->id);
    expect($matchResults)->toHaveCount(1);
    // 0.25 (sim) + 0.25 (loc) + 0.15 (missing time) + 0.20 (date match) = 0.85
    expect($matchResults->first()['match_score'])->toEqualWithDelta(0.850, 0.0001);

    $rolloverResults = $cbf->recommendEventsForVolunteer($rolloverVolunteer->id);
    expect($rolloverResults)->toHaveCount(1);
    // 0.25 (sim) + 0.25 (loc) + 0.15 (missing time) + 0.00 (date mismatch) = 0.65
    expect($rolloverResults->first()['match_score'])->toEqualWithDelta(0.650, 0.0001);

    // Also verify dateMatches() directly when Event::$date is held in UTC (18:00 UTC == next day 02:00 Asia/Manila)
    $utcEvent = new class extends Event {
        public function getAttribute($key)
        {
            if ($key === 'date') {
                return Carbon::create(2026, 12, 20, 18, 0, 0, 'UTC');
            }

            return parent::getAttribute($key);
        }
    };
    $manilaDec21User = User::factory()->make(['available_dates' => ['2026-12-21']]);
    $utcDec20User    = User::factory()->make(['available_dates' => ['2026-12-20']]);

    $dateMatches = new ReflectionMethod(ContentBasedFilteringService::class, 'dateMatches');
    $dateMatches->setAccessible(true);

    expect($dateMatches->invoke($cbf, $manilaDec21User, $utcEvent))->toBeTrue();
    expect($dateMatches->invoke($cbf, $utcDec20User, $utcEvent))->toBeFalse();
});

it('scores date match=1, mismatch=0, and missing=0.5 independently of time in both recommendation directions', function () {
    $organizer = User::factory()->create();
    $start     = Carbon::now(config('app.timezone'))->addDays(3)->setTime(9, 0);

    $event = Event::create([
        'title'               => 'Teaching Literacy',
        'description'         => 'Teaching literacy.',
        'date'                => $start,
        'end_time'            => $start->copy()->setTime(11, 0),
        'location'            => 'Davao City',
        'required_volunteers' => 10,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
        'skills_preferred'    => 'teaching',
        'latitude'            => 7.0707,
        'longitude'           => 125.6131,
    ]);

    // Legacy weekday prefix still works for timeMatches()
    $matchedUser = User::factory()->create([
        'preferences'      => 'teaching, literacy',
        'availability'     => 'Monday | 8:00 AM - 5:00 PM',
        'available_dates'  => [$start->toDateString()],
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 5.0,
        'primary_priority' => 'availability',
    ]);

    $mismatchedDateUser = User::factory()->create([
        'preferences'      => 'teaching, literacy',
        'availability'     => '8:00 AM - 5:00 PM',
        'available_dates'  => [$start->copy()->addDay()->toDateString()],
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 5.0,
        'primary_priority' => 'availability',
    ]);

    $missingDatesUser = User::factory()->create([
        'preferences'      => 'teaching, literacy',
        'availability'     => '8:00 AM - 5:00 PM',
        'available_dates'  => null,
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 5.0,
        'primary_priority' => 'availability',
    ]);

    $cbf = app(ContentBasedFilteringService::class);

    // 1. Volunteer-side recommendations
    expect($cbf->recommendEventsForVolunteer($matchedUser->id)->first()['match_score'])
        ->toEqualWithDelta(1.000, 0.0001);
    expect($cbf->recommendEventsForVolunteer($mismatchedDateUser->id)->first()['match_score'])
        ->toEqualWithDelta(0.800, 0.0001); // 0.25 + 0.25 + 0.30 + 0.00
    expect($cbf->recommendEventsForVolunteer($missingDatesUser->id)->first()['match_score'])
        ->toEqualWithDelta(0.900, 0.0001); // 0.25 + 0.25 + 0.30 + 0.10

    // 2. Organizer-side recommendVolunteersForEvent & calculateAvailabilityScore
    $organizerResults = collect($cbf->recommendVolunteersForEvent($event->id, 10, 0.0));
    $scoreFor = fn (User $u) => $organizerResults->firstWhere('user.id', $u->id)['score'];

    expect($scoreFor($matchedUser))->toBeGreaterThan($scoreFor($missingDatesUser));
    expect($scoreFor($missingDatesUser))->toBeGreaterThan($scoreFor($mismatchedDateUser));

    $calcAvail = new ReflectionMethod(ContentBasedFilteringService::class, 'calculateAvailabilityScore');
    $calcAvail->setAccessible(true);

    expect($calcAvail->invoke($cbf, $matchedUser, $event, 0.40))->toEqualWithDelta(0.40, 0.0001);
    expect($calcAvail->invoke($cbf, $missingDatesUser, $event, 0.40))->toEqualWithDelta(0.30, 0.0001);
    expect($calcAvail->invoke($cbf, $mismatchedDateUser, $event, 0.40))->toEqualWithDelta(0.20, 0.0001);
});

it('renders the date calendar markup on onboarding modal and profile pages with no available_days inputs', function () {
    $incomplete = User::factory()->unonboarded()->create([
        'google_id'       => 'google-calendar-test',
        'preferences'     => null,
        'latitude'        => null,
        'longitude'       => null,
        'availability'    => null,
        'available_dates' => null,
    ]);

    $this->actingAs($incomplete)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-availability-calendar', false)
        ->assertSee('name="available_dates[]"', false)
        ->assertDontSee('name="available_days[]"', false);

    $this->actingAs($incomplete)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('data-availability-calendar', false)
        ->assertSee('name="available_dates[]"', false)
        ->assertDontSee('name="available_days[]"', false);

    $this->actingAs($incomplete)
        ->get(route('profile.preferences'))
        ->assertOk()
        ->assertSee('data-availability-calendar', false)
        ->assertSee('name="available_dates[]"', false)
        ->assertDontSee('name="available_days[]"', false);
});

it('shows the onboarding modal when dates are missing or expired and hides it when today or future dates exist', function () {
    $tz = config('app.timezone');

    $missingDates = User::factory()->create([
        'preferences'      => 'teaching',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 10,
        'availability'     => '8:00 AM - 5:00 PM',
        'available_dates'  => null,
    ]);

    $this->actingAs($missingDates)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="preference-setup-modal"', false);

    $pastOnly = User::factory()->create([
        'preferences'      => 'teaching',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 10,
        'availability'     => '8:00 AM - 5:00 PM',
        'available_dates'  => [Carbon::yesterday($tz)->toDateString()],
    ]);

    $this->actingAs($pastOnly)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="preference-setup-modal"', false);

    $todayValid = User::factory()->create([
        'preferences'      => 'teaching',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 10,
        'availability'     => '8:00 AM - 5:00 PM',
        'available_dates'  => [Carbon::now($tz)->toDateString()],
    ]);

    $this->actingAs($todayValid)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="preference-setup-modal"', false);
});
