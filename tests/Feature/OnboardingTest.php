<?php

use App\Models\Event;
use App\Models\OrganizerVerification;
use App\Models\User;
use App\Services\ContentBasedFilteringService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

uses(RefreshDatabase::class);

function makeSocialiteUser(string $id, string $email, string $name): SocialiteUser
{
    $socialiteUser = new SocialiteUser();
    $socialiteUser->map([
        'id'     => $id,
        'email'  => $email,
        'name'   => $name,
        'avatar' => null,
    ]);

    return $socialiteUser;
}

function validModalPayload(array $overrides = []): array
{
    $tz = config('app.timezone');

    return array_merge([
        'preferences'      => 'Teaching, Feeding',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 10,
        'available_dates'  => [
            Carbon::now($tz)->addDays(3)->toDateString(),
            Carbon::now($tz)->addDay()->toDateString(),
        ],
        'available_from'   => '08:00',
        'available_to'     => '17:00',
    ], $overrides);
}

it('redirects new Google callback to dashboard with onboarding_completed_at null and modal rendered', function () {
    $newGoogleUser = makeSocialiteUser('google-new-123', 'new.google@example.com', 'New Google User');

    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('stateless')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($newGoogleUser);

    $this->get(route('google.callback'))
        ->assertRedirect('/dashboard');

    $createdUser = User::where('email', 'new.google@example.com')->first();
    expect($createdUser)->not->toBeNull();
    expect($createdUser->onboarding_completed_at)->toBeNull();
    $this->assertAuthenticatedAs($createdUser);

    $this->actingAs($createdUser)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="preference-setup-modal"', false)
        ->assertSee('Complete Your Volunteer Profile')
        ->assertSee('data-activities-picker', false)
        ->assertSee('name="preferences"', false)
        ->assertDontSee('id="pref-tag-cloud"', false)
        ->assertSee('id="pref-map"', false)
        ->assertSee('id="pref-geocoder"', false)
        ->assertSee('name="preferred_radius"', false)
        ->assertSee('name="available_dates[]"', false)
        ->assertDontSee('name="available_days[]"', false)
        ->assertSee('name="available_from"', false)
        ->assertSee('name="available_to"', false)
        ->assertSee('id="preference-dismiss-form"', false);
});

it('lets an incomplete volunteer access dashboard and other protected pages without redirect while showing modal', function () {
    $user = User::factory()->unonboarded()->create([
        'preferences'  => null,
        'latitude'     => null,
        'longitude'    => null,
        'availability' => null,
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="preference-setup-modal"', false)
        ->assertDontSee('id="preferences-prompt-banner"', false);

    $this->actingAs($user)
        ->get(route('events.index'))
        ->assertOk()
        ->assertSee('id="preference-setup-modal"', false);

    $this->actingAs($user)
        ->get(route('volunteers'))
        ->assertOk()
        ->assertSee('id="preference-setup-modal"', false);
});

it('hides the preference modal on profile pages, for verified organizers, and for completed profiles', function () {
    $incomplete = User::factory()->unonboarded()->create([
        'google_id'    => 'google-incomplete-1',
        'preferences'  => null,
        'latitude'     => null,
        'longitude'    => null,
        'availability' => null,
    ]);

    $this->actingAs($incomplete)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertDontSee('id="preference-setup-modal"', false);

    $this->actingAs($incomplete)
        ->get(route('profile.preferences'))
        ->assertOk()
        ->assertDontSee('id="preference-setup-modal"', false)
        ->assertSee('Save Preferences')
        ->assertSee('Cancel')
        ->assertDontSee('Skip for now');

    $organizer = User::factory()->unonboarded()->create([
        'preferences'  => null,
        'latitude'     => null,
        'longitude'    => null,
        'availability' => null,
    ]);

    OrganizerVerification::create([
        'user_id'                      => $organizer->id,
        'applicant_name'               => $organizer->name,
        'organization_name'            => 'Davao Care Org',
        'organization_type'            => 'NGO',
        'identification_number'        => 'ID-12345',
        'identification_document_path' => 'verifications/doc.jpg',
        'phone'                        => '09171234567',
        'address'                      => 'Davao City',
        'status'                       => 'approved',
        'permit_exempt'                => true,
        'approved_at'                  => now(),
    ]);

    $this->actingAs($organizer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="preference-setup-modal"', false);

    $complete = User::factory()->create([
        'preferences'      => 'Teaching',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 15,
        'available_dates'  => [Carbon::now(config('app.timezone'))->addDays(2)->toDateString()],
        'availability'     => '8:00 AM - 5:00 PM',
    ]);

    $this->actingAs($complete)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="preference-setup-modal"', false);

    $expiredOnly = User::factory()->create([
        'preferences'      => 'Teaching',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 15,
        'available_dates'  => [Carbon::yesterday(config('app.timezone'))->toDateString()],
        'availability'     => '8:00 AM - 5:00 PM',
    ]);

    expect($expiredOnly->hasCompletedRecommendationProfile())->toBeFalse();

    $this->actingAs($expiredOnly)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="preference-setup-modal"', false);
});

it('validates each required modal field, does not save on failure, and reopens modal on redirect', function (string $field, array $overrides) {
    $user = User::factory()->unonboarded()->create([
        'preferences'  => null,
        'latitude'     => null,
        'longitude'    => null,
        'availability' => null,
    ]);

    $response = $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('onboarding.preferences.store'), validModalPayload($overrides));

    $response->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors($field)
        ->assertSessionHas('open_preferences_modal', true);

    $fresh = $user->fresh();
    expect($fresh->onboarding_completed_at)->toBeNull();
    expect($fresh->preferences)->toBeNull();
    expect($fresh->availability)->toBeNull();
})->with([
    'missing preferences'      => ['preferences', ['preferences' => '']],
    'missing latitude'         => ['latitude', ['latitude' => null]],
    'missing longitude'        => ['longitude', ['longitude' => null]],
    'missing preferred_radius' => ['preferred_radius', ['preferred_radius' => null]],
    'missing available_dates'  => ['available_dates', ['available_dates' => []]],
    'past available_date'      => fn () => ['available_dates.0', ['available_dates' => [Carbon::yesterday(config('app.timezone'))->toDateString()]]],
    'malformed available_date' => ['available_dates.0', ['available_dates' => ['12/25/2026']]],
    'duplicate available_date' => fn () => [
        'available_dates.1',
        [
            'available_dates' => [
                Carbon::tomorrow(config('app.timezone'))->toDateString(),
                Carbon::tomorrow(config('app.timezone'))->toDateString(),
            ],
        ],
    ],
    'missing available_from'   => ['available_from', ['available_from' => '']],
    'missing available_to'     => ['available_to', ['available_to' => '']],
]);

it('rejects available_to earlier than or equal to available_from', function () {
    $user = User::factory()->unonboarded()->create([
        'preferences'  => null,
        'latitude'     => null,
        'longitude'    => null,
        'availability' => null,
    ]);

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('onboarding.preferences.store'), validModalPayload([
            'available_from' => '17:00',
            'available_to'   => '08:00',
        ]))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('available_to')
        ->assertSessionHas('open_preferences_modal', true);

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('onboarding.preferences.store'), validModalPayload([
            'available_from' => '09:00',
            'available_to'   => '09:00',
        ]))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('available_to');

    expect($user->fresh()->onboarding_completed_at)->toBeNull();
});

it('saves valid modal preferences with sorted specific dates, clears IDF cache, marks complete, and works with CBF', function () {
    config(['match.threshold' => 0.60]);
    Cache::put('tfidf_idf_dictionary', ['idf' => ['stale' => 1.0], 'total_docs' => 1], 3600);

    $tz = config('app.timezone');
    $organizer = User::factory()->create();
    $eventStart = Carbon::now($tz)->addDays(2)->setTime(9, 0);
    $laterDate  = Carbon::now($tz)->addDays(5)->toDateString();
    $event = Event::create([
        'title'               => 'Teaching Outreach',
        'description'         => 'Teaching basic literacy.',
        'date'                => $eventStart,
        'end_time'            => $eventStart->copy()->setTime(11, 0),
        'location'            => 'Davao City Center',
        'latitude'            => 7.0710,
        'longitude'           => 125.6135,
        'target_radius'       => 10.0,
        'required_volunteers' => 15,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ]);

    $user = User::factory()->unonboarded()->create([
        'preferences' => null,
        'interests'   => 'education',
        'latitude'    => null,
        'longitude'   => null,
        'availability'=> null,
    ]);

    $this->actingAs($user)
        ->post(route('onboarding.preferences.store'), validModalPayload([
            'preferences'      => 'Teaching',
            'latitude'         => 7.0707,
            'longitude'        => 125.6131,
            'preferred_radius' => 10,
            'available_dates'  => [$laterDate, $eventStart->toDateString()],
            'available_from'   => '08:00',
            'available_to'     => '17:00',
        ]))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    expect(Cache::has('tfidf_idf_dictionary'))->toBeFalse();

    $fresh = $user->fresh();
    expect($fresh->onboarding_completed_at)->not->toBeNull();
    expect($fresh->preferences)->toBe('Teaching');
    expect($fresh->interests)->toBe('education');
    expect($fresh->latitude)->toBe(7.0707);
    expect($fresh->longitude)->toBe(125.6131);
    expect($fresh->preferred_radius)->toBe(10.0);
    expect($fresh->available_dates)->toBe([$eventStart->toDateString(), $laterDate]);
    expect($fresh->availability)->toBe('8:00 AM - 5:00 PM');
    expect($fresh->hasCompletedRecommendationProfile())->toBeTrue();

    $this->actingAs($fresh)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="preference-setup-modal"', false);

    $recommendations = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($fresh->id, 5);
    expect($recommendations)->toHaveCount(1);
    expect($recommendations->first()['event']->id)->toBe($event->id);
    expect($recommendations->first()['match_score'])->toEqualWithDelta(1.0, 0.0001);
});

it('hides modal on dismiss for current session only, re-shows on re-login if incomplete, and hides permanently after save', function () {
    $user = User::factory()->unonboarded()->create([
        'email'        => 'dismiss.user@example.com',
        'google_id'    => 'google-dismiss-1',
        'preferences'  => null,
        'latitude'     => null,
        'longitude'    => null,
        'availability' => null,
    ]);

    // 1. Dismiss sets session flag and hides modal during current login
    $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('onboarding.dismiss'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('preferences_modal_dismissed', true);

    expect($user->fresh()->onboarding_completed_at)->toBeNull();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="preference-setup-modal"', false);

    // 2. Re-login via Google clears dismissal flag and re-shows modal
    $googleUser = makeSocialiteUser('google-dismiss-1', 'dismiss.user@example.com', $user->name);
    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('stateless')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($googleUser);

    $this->get(route('google.callback'))
        ->assertRedirect('/dashboard')
        ->assertSessionMissing('preferences_modal_dismissed');

    $this->actingAs($user->fresh())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="preference-setup-modal"', false);

    // 3. Valid save hides modal permanently even on future logins
    $this->actingAs($user->fresh())
        ->post(route('onboarding.preferences.store'), validModalPayload())
        ->assertRedirect(route('dashboard'));

    $googleUserAgain = makeSocialiteUser('google-dismiss-1', 'dismiss.user@example.com', $user->name);
    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('stateless')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($googleUserAgain);

    $this->get(route('google.callback'))
        ->assertRedirect('/dashboard');

    $this->actingAs($user->fresh())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="preference-setup-modal"', false);
});

it('shows modal for existing incomplete accounts and never shows it on completed user login', function () {
    $existingIncomplete = User::factory()->create([
        'onboarding_completed_at' => now()->subDays(5),
        'preferences'             => null,
        'interests'               => null,
        'latitude'                => null,
        'longitude'               => null,
        'availability'            => null,
    ]);

    $this->actingAs($existingIncomplete)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="preference-setup-modal"', false);

    $existingComplete = User::factory()->create([
        'email'                   => 'complete.existing@example.com',
        'google_id'               => 'google-complete-999',
        'onboarding_completed_at' => now()->subDays(5),
        'preferences'             => 'Teaching',
        'latitude'                => 7.0707,
        'longitude'               => 125.6131,
        'preferred_radius'        => 15,
        'available_dates'         => [Carbon::tomorrow(config('app.timezone'))->toDateString()],
        'availability'            => '8:00 AM - 5:00 PM',
    ]);

    $googleUser = makeSocialiteUser('google-complete-999', 'complete.existing@example.com', $existingComplete->name);
    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('stateless')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($googleUser);

    $this->get(route('google.callback'))
        ->assertRedirect('/dashboard');

    $this->actingAs($existingComplete)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="preference-setup-modal"', false);
});
