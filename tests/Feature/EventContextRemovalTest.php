<?php

use App\Models\Event;
use App\Models\EventVolunteer;
use App\Models\OrganizerVerification;
use App\Models\User;
use App\Services\ContentBasedFilteringService;
use App\Services\PreferenceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

function createVerifiedOrganizer(): User
{
    $organizer = User::factory()->create();

    OrganizerVerification::create([
        'user_id'                      => $organizer->id,
        'applicant_name'               => $organizer->name,
        'organization_name'            => 'Davao Helpers',
        'organization_type'            => 'NGO',
        'identification_number'        => 'ORG-9988',
        'identification_document_path' => 'verifications/doc.jpg',
        'phone'                        => '09171234567',
        'address'                      => 'Davao City',
        'status'                       => 'approved',
        'permit_exempt'                => true,
        'approved_at'                  => now(),
    ]);

    return $organizer;
}

it('omits Event Context and skills_preferred from create and edit event forms', function () {
    $organizer = createVerifiedOrganizer();

    $event = Event::create([
        'title'               => 'Coastal Cleanup Drive',
        'description'         => 'Beach cleanup along Davao Gulf.',
        'date'                => now()->addDays(5)->setTime(9, 0),
        'end_time'            => now()->addDays(5)->setTime(12, 0),
        'location'            => 'Davao Gulf',
        'required_volunteers' => 25,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
        'skills_preferred'    => 'Legacy Skill',
    ]);

    $this->actingAs($organizer)
        ->get(route('events.create'))
        ->assertOk()
        ->assertDontSee('Event Context')
        ->assertDontSee('name="skills_preferred"', false)
        ->assertDontSee('id="skills_preferred"', false)
        ->assertSee('Use specific activity words in your title and description for better matching.');

    $this->actingAs($organizer)
        ->get(route('events.edit', $event))
        ->assertOk()
        ->assertDontSee('Event Context')
        ->assertDontSee('name="skills_preferred"', false)
        ->assertDontSee('id="skills_preferred"', false);
});

it('stores a new event without skills_preferred and saves skills_preferred as null', function () {
    Storage::fake('local');

    $organizer = createVerifiedOrganizer();
    $tz = config('app.timezone');
    $date = now()->addDays(4)->format('Y-m-d');
    $issue = Carbon::today($tz)->subDays(5);
    $expiry = Carbon::today($tz)->addMonths(6);

    $response = $this->actingAs($organizer)->post(route('events.store'), [
        'title'                  => 'Urban Gardening Workshop',
        'description'            => 'Planting vegetables and composting for neighborhood families.',
        'date'                   => $date,
        'time'                   => '09:00',
        'end_time'               => '12:00',
        'location'               => 'Matina Town Square, Davao City',
        'latitude'               => 7.0644,
        'longitude'              => 125.5960,
        'target_radius'          => 5,
        'required_volunteers'    => 15,
        'organization_name'      => 'Davao Helpers',
        'permit_number'          => 'BP-2026-888',
        'issuing_authority'      => 'Office of the City Mayor - Davao City',
        'permit_issue_date'      => $issue->toDateString(),
        'permit_expiration_date' => $expiry->toDateString(),
        'permit_document'        => UploadedFile::fake()->image('permit.png'),
        'ocr_text'               => "Office of the City Mayor - Davao City\nMAYOR'S PERMIT\nPermit No: BP-2026-888\nIssued to: Davao Helpers\nEvent Title: Urban Gardening Workshop\nDate Issued: {$issue->toDateString()}\nValid Until: {$expiry->toDateString()}",
        'qr_payload'             => 'https://davaocity.gov.ph/verify/BP-2026-888',
    ]);

    $event = Event::where('title', 'Urban Gardening Workshop')->first();

    expect($event)->not->toBeNull();
    $response->assertRedirect(route('events.show', $event));
    expect($event->skills_preferred)->toBeNull();
});

it('extracts popular tags and suggested preferences from title and description when skills_preferred is null', function () {
    $organizer = createVerifiedOrganizer();
    $volunteer = User::factory()->create([
        'preferences' => 'First Aid',
    ]);

    $event = Event::create([
        'title'               => 'Coastal Cleanup Drive',
        'description'         => 'Volunteers will clean shoreline trash. Please bring gloves! First Aid and Tree Planting.',
        'date'                => now()->addDays(3)->setTime(8, 0),
        'end_time'            => now()->addDays(3)->setTime(11, 0),
        'location'            => 'Davao City',
        'required_volunteers' => 30,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
        'skills_preferred'    => null,
    ]);

    EventVolunteer::create([
        'event_id'     => $event->id,
        'volunteer_id' => $volunteer->id,
        'status'       => 'registered',
    ]);

    $preferenceService = app(PreferenceService::class);
    $popularTags = $preferenceService->getPopularTags(20)->pluck('name')->all();
    $suggested = $preferenceService->getSuggestedPreferences($volunteer->id)->all();

    expect($popularTags)->toContain('Coastal Cleanup', 'First Aid', 'Tree Planting');
    expect($suggested)->toContain('Coastal Cleanup', 'Tree Planting');
    expect($suggested)->not->toContain('First Aid');
});

it('matches and scores recommendations using title and description only', function () {
    config(['match.threshold' => 0.60]);

    $organizer = createVerifiedOrganizer();
    $start = Carbon::tomorrow(config('app.timezone'))->setTime(9, 0);

    $matchingEvent = Event::create([
        'title'               => 'Community Feeding Mission',
        'description'         => 'Serving warm meals and nutrition support.',
        'date'                => $start,
        'end_time'            => $start->copy()->setTime(11, 0),
        'location'            => 'Davao City Center',
        'latitude'            => 7.0710,
        'longitude'           => 125.6135,
        'target_radius'       => 5.0,
        'required_volunteers' => 20,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
        'skills_preferred'    => null,
    ]);

    // Legacy skills_preferred alone should not produce a match when title/description do not overlap
    Event::create([
        'title'               => 'Coastal Cleanup',
        'description'         => 'Beach trash collection along waterfront.',
        'date'                => $start,
        'end_time'            => $start->copy()->setTime(11, 0),
        'location'            => 'Davao City Center',
        'latitude'            => 7.0710,
        'longitude'           => 125.6135,
        'target_radius'       => 5.0,
        'required_volunteers' => 20,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
        'skills_preferred'    => 'feeding',
    ]);

    $volunteer = User::factory()->create([
        'preferences'      => 'Feeding',
        'latitude'         => 7.0707,
        'longitude'        => 125.6131,
        'preferred_radius' => 5.0,
        'availability'     => 'Any day, 8:00 AM - 5:00 PM',
        'primary_priority' => 'interests',
    ]);

    $recommendations = app(ContentBasedFilteringService::class)->recommendEventsForVolunteer($volunteer->id, 10);

    expect($recommendations)->toHaveCount(1);
    expect($recommendations->first()['event']->id)->toBe($matchingEvent->id);
    expect($recommendations->first()['match_score'])->toEqualWithDelta(1.000, 0.0001);
});
