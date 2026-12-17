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
    ], $overrides));
}

it('shortens and deduplicates automatically suggested preference keywords from active events only', function () {
    $preferenceService = app(PreferenceService::class);

    // No active events -> no unrelated fallback tags introduced.
    expect($preferenceService->getPopularTags(20))->toBeEmpty();

    $organizer = User::factory()->create();

    createActiveEvent($organizer, [
        'title'       => 'Feeding Day 1',
        'description' => 'Feeding program',
    ]);
    createActiveEvent($organizer, [
        'title'       => 'Feeding Day 2',
        'description' => 'Feeding, Feeding Program for People',
    ]);
    createActiveEvent($organizer, [
        'title'       => 'Literacy Drive',
        'description' => 'TEACHING, Teaching Elementary School Students',
    ]);
    createActiveEvent($organizer, [
        'title'       => 'Reforestation',
        'description' => 'Community Tree Planting Activity, Basic First Aid Training and Medical Assistance',
    ]);
    createActiveEvent($organizer, [
        'title'       => 'Pending Cooking Class',
        'description' => 'Cooking for beginners.',
        'status'      => 'pending',
    ]);

    $preferenceService->clearCache();
    $tags = $preferenceService->getPopularTags(20);
    $tagMap = $tags->pluck('event_count', 'name')->all();

    expect($tagMap)->toBe([
        'Feeding'       => 2,
        'First Aid'     => 1,
        'Literacy'      => 1,
        'Medical'       => 1,
        'Reforestation' => 1,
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
        'title'       => 'Feeding Outreach',
        'description' => 'TEACHING, Feeding Program',
    ]);
    $event2 = createActiveEvent($organizer, [
        'title'       => 'Coastal Cleanup',
        'description' => 'Cleaning Coastal Road Area, Feeding',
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

    expect($suggested)->toBe(['Feeding', 'Cleaning', 'Coastal Cleanup']);
});

it('keeps shortened preference keywords compatible with the CBF recommendation algorithm', function () {
    config(['match.threshold' => 0.60]);

    $organizer = User::factory()->create();
    $event = createActiveEvent($organizer, [
        'title'       => 'Community Feeding Outreach',
        'description' => 'Helping serve warm meals.',
        'date'        => now()->addDays(2)->setTime(9, 0),
        'end_time'    => now()->addDays(2)->setTime(11, 0),
        'latitude'    => 7.0707,
        'longitude'   => 125.6131,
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
