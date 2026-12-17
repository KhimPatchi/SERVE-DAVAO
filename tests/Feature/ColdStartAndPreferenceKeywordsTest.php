<?php

use App\Models\Event;
use App\Models\EventVolunteer;
use App\Models\OrganizerVerification;
use App\Models\User;
use App\Services\ContentBasedFilteringService;
use App\Services\PreferenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

function createActiveEvent(User $organizer, array $overrides = []): Event
{
    return Event::create(array_merge([
        'title'               => 'Community Outreach',
        'description'         => 'Volunteer event in Davao City.',
        'date'                => now()->addDays(3)->setTime(9, 0),
        'end_time'            => now()->addDays(3)->setTime(12, 0),
        'location'            => 'Davao City',
        'latitude'            => 7.0707,
        'longitude'           => 125.6131,
        'target_radius'       => 10.0,
        'required_volunteers' => 20,
        'current_volunteers'  => 0,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
        'skills_preferred'    => 'Teaching',
    ], $overrides));
}

it('shows the cold-start pop-up card on the dashboard when a volunteer profile is incomplete', function () {
    $volunteer = User::factory()->create([
        'preferences'      => null,
        'interests'        => null,
        'latitude'         => null,
        'longitude'        => null,
        'preferred_radius' => null,
        'availability'     => null,
    ]);

    $response = $this->actingAs($volunteer)->get(route('dashboard'));

    $response->assertOk()
        ->assertSee('id="cold-start-profile-modal"', false)
        ->assertSee('Complete Your Volunteer Profile')
        ->assertSee('Complete My Profile')
        ->assertSee(route('profile.edit'), false)
        ->assertSee('Preferred activities or interests')
        ->assertSee('Base location or map coordinates')
        ->assertSee('Maximum travel distance')
        ->assertSee('Available days')
        ->assertSee('Available time range');
});

it('keeps showing the cold-start pop-up card when only partial recommendation fields are filled', function () {
    $volunteer = User::factory()->create([
        'preferences'      => 'Teaching',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 10,
        'availability'     => 'Sat, Sun', // missing time range
    ]);

    expect($volunteer->missingRecommendationProfileFields())->toHaveKey('available_time_range');
    expect($volunteer->hasCompletedRecommendationProfile())->toBeFalse();

    $this->actingAs($volunteer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="cold-start-profile-modal"', false);
});

it('does not display the cold-start pop-up card on the Profile page itself', function () {
    $volunteer = User::factory()->create([
        'google_id'    => 'google-profile-test',
        'preferences'  => null,
        'latitude'     => null,
        'longitude'    => null,
        'availability' => null,
    ]);

    $this->actingAs($volunteer)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertDontSee('id="cold-start-profile-modal"', false);

    $this->actingAs($volunteer)
        ->get(route('profile.preferences'))
        ->assertOk()
        ->assertDontSee('id="cold-start-profile-modal"', false);
});

it('hides the cold-start pop-up card once the volunteer completes all required profile information', function () {
    $volunteer = User::factory()->create([
        'preferences'      => null,
        'latitude'         => null,
        'longitude'        => null,
        'preferred_radius' => 15,
        'availability'     => null,
    ]);

    $this->actingAs($volunteer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="cold-start-profile-modal"', false);

    $this->actingAs($volunteer)
        ->put(route('profile.update'), [
            'name'             => $volunteer->name,
            'email'            => $volunteer->email,
            'preferences'      => 'Teaching, Feeding',
            'latitude'         => 7.0707,
            'longitude'        => 125.6131,
            'preferred_radius' => 10,
            'availability'     => 'Sat, Sun | 8:00 AM - 12:00 PM',
        ])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasNoErrors();

    expect($volunteer->fresh()->hasCompletedRecommendationProfile())->toBeTrue();

    $this->actingAs($volunteer->fresh())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="cold-start-profile-modal"', false);
});

it('never shows the cold-start pop-up card to verified organizers', function () {
    $organizer = User::factory()->create([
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
        'identification_number'        => 'ID-98765',
        'identification_document_path' => 'verifications/id.jpg',
        'phone'                        => '09171234567',
        'address'                      => 'Davao City',
        'status'                       => 'approved',
        'approved_at'                  => now(),
    ]);

    $this->actingAs($organizer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="cold-start-profile-modal"', false);
});

it('shortens and deduplicates automatically suggested preference keywords from active events only', function () {
    $preferenceService = app(PreferenceService::class);

    // No active events -> no unrelated fallback tags introduced.
    expect($preferenceService->getPopularTags(20))->toBeEmpty();

    $organizer = User::factory()->create();

    createActiveEvent($organizer, [
        'title'            => 'Feeding Day 1',
        'skills_preferred' => 'Feeding program',
    ]);
    createActiveEvent($organizer, [
        'title'            => 'Feeding Day 2',
        'skills_preferred' => 'Feeding, Feeding Program for People',
    ]);
    createActiveEvent($organizer, [
        'title'            => 'Literacy Drive',
        'skills_preferred' => 'TEACHING, Teaching Elementary School Students',
    ]);
    createActiveEvent($organizer, [
        'title'            => 'Reforestation',
        'skills_preferred' => 'Community Tree Planting Activity, Basic First Aid Training and Medical Assistance',
    ]);

    $preferenceService->clearCache();
    $tags = $preferenceService->getPopularTags(20);
    $tagMap = $tags->pluck('event_count', 'name')->all();

    expect($tagMap)->toBe([
        'Feeding'       => 2,
        'First Aid'     => 1,
        'Medical'       => 1,
        'Teaching'      => 1,
        'Tree Planting' => 1,
    ]);
});

it('uses short consistent keywords in activity-based suggestions and skips already selected tags', function () {
    $organizer = User::factory()->create();
    $volunteer = User::factory()->create([
        'preferences' => 'Teaching',
    ]);

    $event1 = createActiveEvent($organizer, [
        'title'            => 'Feeding Outreach',
        'skills_preferred' => 'TEACHING, Feeding Program',
    ]);
    $event2 = createActiveEvent($organizer, [
        'title'            => 'Coastal Cleanup',
        'skills_preferred' => 'Cleaning Coastal Road Area, Feeding',
    ]);

    EventVolunteer::create([
        'event_id'     => $event1->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);
    EventVolunteer::create([
        'event_id'     => $event2->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'attended',
    ]);

    $suggested = app(PreferenceService::class)->getSuggestedPreferences($volunteer->id)->all();

    expect($suggested)->toBe(['Feeding', 'Cleaning']);
});

it('keeps shortened preference keywords compatible with the CBF recommendation algorithm', function () {
    config(['match.threshold' => 0.60]);

    $organizer = User::factory()->create();
    $event = createActiveEvent($organizer, [
        'title'            => 'Community Feeding Outreach',
        'description'      => 'Helping serve warm meals.',
        'date'             => now()->addDays(2)->setTime(9, 0),
        'end_time'         => now()->addDays(2)->setTime(11, 0),
        'skills_preferred' => 'Feeding Program',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
    ]);

    $tags = app(PreferenceService::class)->getPopularTags(10);
    expect($tags->pluck('name')->all())->toContain('Feeding');

    $volunteer = User::factory()->create([
        'preferences'      => $tags->first()['name'],
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 5.0,
        'availability'     => 'Any day, 8:00 AM - 5:00 PM',
        'primary_priority' => 'interests',
    ]);

    $recommendations = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id, 5);

    expect($recommendations)->toHaveCount(1);
    expect($recommendations->first()['event']->id)->toBe($event->id);
});
