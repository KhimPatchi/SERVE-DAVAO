<?php

use App\Models\Event;
use App\Models\User;
use App\Services\ContentBasedFilteringService;
use App\Services\PreferenceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

it('renders all 12 fixed activity labels with emojis and removes old tag clouds across all three screens', function () {
    $user = User::factory()->unonboarded()->create([
        'google_id'       => 'google-picker-1',
        'preferences'     => null,
        'latitude'        => null,
        'longitude'       => null,
        'availability'    => null,
        'available_dates' => null,
    ]);

    $activities = app(PreferenceService::class)->fixedActivities();
    expect($activities)->toHaveCount(12);

    // 1. Onboarding modal on dashboard
    $dashboard = $this->actingAs($user)->get(route('dashboard'))->assertOk();
    $dashboard->assertSee('data-activities-picker', false)
        ->assertSee('data-activities-custom', false)
        ->assertDontSee('id="pref-tag-cloud"', false);

    foreach ($activities as $activity) {
        $dashboard->assertSee($activity['emoji'])
            ->assertSee($activity['label']);
    }

    // 2. Edit Profile page
    $edit = $this->actingAs($user)->get(route('profile.edit'))->assertOk();
    $edit->assertSee('data-activities-picker', false)
        ->assertSee('data-activities-custom', false);

    foreach ($activities as $activity) {
        $edit->assertSee($activity['emoji'])
            ->assertSee($activity['label']);
    }

    // 3. Preferences page
    $prefs = $this->actingAs($user)->get(route('profile.preferences'))->assertOk();
    $prefs->assertSee('data-activities-picker', false)
        ->assertSee('data-activities-custom', false)
        ->assertDontSee('id="tag-cloud"', false);

    foreach ($activities as $activity) {
        $prefs->assertSee($activity['emoji'])
            ->assertSee($activity['label']);
    }
});

it('normalizes fixed labels, strips emojis, orders canonically, dedupes, and preserves custom text on save', function () {
    $tz = config('app.timezone');
    $user = User::factory()->unonboarded()->create([
        'preferences'     => null,
        'latitude'        => null,
        'longitude'       => null,
        'availability'    => null,
        'available_dates' => null,
    ]);

    // Onboarding save with out-of-order fixed labels, emoji variants, duplicates, and custom extras
    $this->actingAs($user)
        ->post(route('onboarding.preferences.store'), [
            'preferences'      => '🚨 Disaster Relief, Photography, 🌳 Tree Planting, tree planting, photography, Sign Language',
            'latitude'         => 7.0707,
            'longitude'        => 125.6131,
            'preferred_radius' => 10,
            'available_dates'  => [Carbon::tomorrow($tz)->toDateString()],
            'available_from'   => '08:00',
            'available_to'     => '17:00',
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    expect($user->fresh()->preferences)
        ->toBe('Tree Planting, Disaster Relief, Photography, Sign Language');

    // Profile preferences update accepts nullable/empty or normalized values
    $this->actingAs($user)
        ->post(route('profile.preferences.update'), [
            'preferences' => '🩺 Health Outreach, 🧹 Community Clean-Up, Mural Painting',
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->preferences)
        ->toBe('Community Clean-Up, Health Outreach, Mural Painting');

    // Edit profile update also normalizes and leaves untouched when omitted
    $this->actingAs($user)
        ->put(route('profile.update'), [
            'name'        => $user->name,
            'email'       => $user->email,
            'preferences' => '🍱 Food Distribution, food distribution, 🌳 Tree Planting',
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->preferences)
        ->toBe('Tree Planting, Food Distribution');

    $this->actingAs($user)
        ->put(route('profile.update'), [
            'name'  => $user->name,
            'email' => $user->email,
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->preferences)
        ->toBe('Tree Planting, Food Distribution');
});

it('requires at least one activity or custom entry on onboarding and shows the updated validation message', function () {
    $tz = config('app.timezone');
    $user = User::factory()->unonboarded()->create([
        'preferences'     => null,
        'latitude'        => null,
        'longitude'       => null,
        'availability'    => null,
        'available_dates' => null,
    ]);

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('onboarding.preferences.store'), [
            'preferences'      => '',
            'latitude'         => 7.0707,
            'longitude'        => 125.6131,
            'preferred_radius' => 10,
            'available_dates'  => [Carbon::tomorrow($tz)->toDateString()],
            'available_from'   => '08:00',
            'available_to'     => '17:00',
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors([
            'preferences' => 'Select at least one preferred activity or add your own.',
        ])
        ->assertSessionHas('open_preferences_modal', true);

    // Emoji-only submission also fails after stripping emojis
    $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('onboarding.preferences.store'), [
            'preferences'      => '🌳, 🧹',
            'latitude'         => 7.0707,
            'longitude'        => 125.6131,
            'preferred_radius' => 10,
            'available_dates'  => [Carbon::tomorrow($tz)->toDateString()],
            'available_from'   => '08:00',
            'available_to'     => '17:00',
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors([
            'preferences' => 'Select at least one preferred activity or add your own.',
        ]);
});

it('lazily auto-maps legacy preferences to fixed chips while preserving unrecognized values as custom text', function () {
    $service = app(PreferenceService::class);

    $parsed = $service->parsePreferencesForPicker(
        'Teaching, Feeding, Coastal Cleanup, first aid, Urban Gardening, Photography, Sign Language'
    );

    expect($parsed['selected'])->toBe([
        'Education & Tutoring',
        'Food Distribution',
        'Coastal Clean-Up',
        'Health Outreach',
        'Community Gardening',
    ]);

    expect($parsed['custom'])->toBe([
        'Photography',
        'Sign Language',
    ]);

    // Verify rendering on preferences page marks mapped chips aria-pressed="true" and preserves custom input
    $user = User::factory()->create([
        'preferences' => 'Teaching, Coastal Cleanup, Photography',
    ]);

    $response = $this->actingAs($user)->get(route('profile.preferences'))->assertOk();
    $html = $response->getContent();

    expect($html)->toMatch('/data-label="Education &amp; Tutoring"\s+aria-pressed="true"/');
    expect($html)->toMatch('/data-label="Coastal Clean-Up"\s+aria-pressed="true"/');
    expect($html)->toMatch('/data-label="Community Clean-Up"\s+aria-pressed="false"/');
    $response->assertSee('value="Photography"', false);
});

it('matches volunteers with canonical activity labels to events worded with legacy keywords under existing weights and threshold', function () {
    config(['match.threshold' => 0.60]);

    $tz = config('app.timezone');
    $organizer = User::factory()->create();
    $eventStart = Carbon::now($tz)->addDays(3)->setTime(9, 0);

    $teachingEvent = Event::create([
        'title'               => 'Weekend Teaching Session',
        'description'         => 'Teaching basic literacy to youth.',
        'date'                => $eventStart,
        'end_time'            => $eventStart->copy()->setTime(11, 0),
        'location'            => 'Davao City',
        'latitude'            => 7.0707,
        'longitude'           => 125.6131,
        'required_volunteers' => 15,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ]);

    $feedingEvent = Event::create([
        'title'               => 'Barangay Feeding Program',
        'description'         => 'Serving hot meals to families.',
        'date'                => $eventStart,
        'end_time'            => $eventStart->copy()->setTime(11, 0),
        'location'            => 'Davao City',
        'latitude'            => 7.0707,
        'longitude'           => 125.6131,
        'required_volunteers' => 15,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ]);

    $cleanupEvent = Event::create([
        'title'               => 'Clean Up Drive',
        'description'         => 'Removing street litter together.',
        'date'                => $eventStart,
        'end_time'            => $eventStart->copy()->setTime(11, 0),
        'location'            => 'Davao City',
        'latitude'            => 7.0707,
        'longitude'           => 125.6131,
        'required_volunteers' => 15,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ]);

    $unrelatedEvent = Event::create([
        'title'               => 'Stray Pet Rescue',
        'description'         => 'Caring for rescued stray animals.',
        'date'                => $eventStart,
        'end_time'            => $eventStart->copy()->setTime(11, 0),
        'location'            => 'Davao City',
        'latitude'            => 7.0707,
        'longitude'           => 125.6131,
        'required_volunteers' => 15,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ]);

    $volunteer = User::factory()->create([
        'preferences'      => 'Community Clean-Up, Education & Tutoring, Food Distribution',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 5.0,
        'available_dates'  => [$eventStart->toDateString()],
        'availability'     => '8:00 AM - 5:00 PM',
        'primary_priority' => 'interests',
    ]);

    $results = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id, 10);
    $matchedIds = $results->pluck('event.id')->all();

    expect($matchedIds)->toContain($teachingEvent->id)
        ->toContain($feedingEvent->id)
        ->toContain($cleanupEvent->id)
        ->not->toContain($unrelatedEvent->id);

    foreach ($results as $rec) {
        expect($rec['match_score'])->toEqualWithDelta(1.000, 0.0001);
    }
});
