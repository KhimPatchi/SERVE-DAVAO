<?php

use App\Models\Event;
use App\Models\EventVolunteer;
use App\Models\OrganizerVerification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function profileStatsMakeEvent(User $organizer, Carbon $start, array $attrs = []): Event
{
    return Event::create(array_merge([
        'title'               => 'Community Cleanup',
        'description'         => 'Neighborhood cleanup activity.',
        'date'                => $start,
        'end_time'            => $start->copy()->addHours(3),
        'location'            => 'Davao City',
        'required_volunteers' => 20,
        'current_volunteers'  => 0,
        'organizer_id'        => $organizer->id,
        'organizer_name'      => $organizer->name,
        'status'              => 'active',
    ], $attrs));
}

it('displays real volunteer events joined and certified hours in a single left-column Account Status card', function () {
    $organizer = User::factory()->create();
    $volunteer = User::factory()->create([
        'google_id'         => 'google-vol-1',
        'email_verified_at' => now(),
    ]);

    $pastAttendedEvent = profileStatsMakeEvent($organizer, Carbon::now()->subDays(3), ['title' => 'Past Attended Event']);
    $futureRegisteredEvent = profileStatsMakeEvent($organizer, Carbon::now()->addDays(3), ['title' => 'Upcoming Registered Event']);
    $cancelledEvent = profileStatsMakeEvent($organizer, Carbon::now()->subDays(5), ['title' => 'Cancelled Event']);
    $noShowEvent = profileStatsMakeEvent($organizer, Carbon::now()->subDays(7), ['title' => 'No-Show Event']);

    EventVolunteer::create([
        'event_id'          => $pastAttendedEvent->id,
        'volunteer_id'      => $volunteer->id,
        'status'            => 'attended',
        'hours_volunteered' => 4.5,
    ]);

    EventVolunteer::create([
        'event_id'          => $futureRegisteredEvent->id,
        'volunteer_id'      => $volunteer->id,
        'status'            => 'registered',
        'hours_volunteered' => 0,
    ]);

    EventVolunteer::create([
        'event_id'          => $cancelledEvent->id,
        'volunteer_id'      => $volunteer->id,
        'status'            => 'cancelled',
        'hours_volunteered' => 5,
    ]);

    EventVolunteer::create([
        'event_id'          => $noShowEvent->id,
        'volunteer_id'      => $volunteer->id,
        'status'            => 'no-show',
        'hours_volunteered' => 3,
    ]);

    $response = $this->actingAs($volunteer)->get(route('profile.edit'));

    $response->assertOk();
    $html = $response->getContent();

    // Only one visible Account Status card, no Account Stats card, no hardcoded 12 / 48h
    $visibleText = strip_tags($html);
    expect(substr_count($visibleText, 'Account Status'))->toBe(1);
    expect(substr_count($visibleText, 'Member Since'))->toBe(1);
    expect($visibleText)->not->toContain('Account Stats');
    expect($html)->not->toContain('>12<');
    expect($html)->not->toContain('48h');

    // Account Status is inside the left column (before Personal Information in xl:col-span-3)
    $response->assertSeeInOrder([
        'Profile Completion',
        'Account Status',
        'Email Verified',
        'Verified',
        'Member Since',
        $volunteer->created_at->format('M j, Y'),
        'Events Joined',
        '2',
        'Hours Volunteered',
        '4.5h',
        'Personal Information',
    ], false);

    $response->assertDontSee('Organizer Status');
});

it('formats whole-number volunteer hours cleanly without trailing decimals and handles zero stats', function () {
    $organizer = User::factory()->create();
    $volunteer = User::factory()->create([
        'google_id'         => 'google-vol-2',
        'email_verified_at' => null,
    ]);

    // Zero events initially
    $emptyResponse = $this->actingAs($volunteer)->get(route('profile.edit'));
    $emptyResponse->assertOk()
        ->assertSeeInOrder(['Email Verified', 'Pending', 'Events Joined', '0', 'Hours Volunteered', '0h'], false);

    $pastEvent = profileStatsMakeEvent($organizer, Carbon::now()->subDays(2));
    EventVolunteer::create([
        'event_id'          => $pastEvent->id,
        'volunteer_id'      => $volunteer->id,
        'status'            => 'attended',
        'hours_volunteered' => 6.0,
    ]);

    $this->actingAs($volunteer)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSeeInOrder(['Events Joined', '1', 'Hours Volunteered', '6h'], false);
});

it('displays organized events count, 0h, and Organizer Status badge for verified organizers', function () {
    $organizer = User::factory()->create([
        'google_id'         => 'google-org-1',
        'email_verified_at' => now(),
    ]);

    OrganizerVerification::create([
        'user_id'                      => $organizer->id,
        'applicant_name'               => $organizer->name,
        'organization_name'            => 'Davao Helpers',
        'organization_type'            => 'non_profit',
        'identification_number'        => 'ORG-' . $organizer->id,
        'identification_document_path' => 'verifications/doc.jpg',
        'phone'                        => '09171234567',
        'address'                      => 'Davao City',
        'status'                       => 'approved',
        'approved_at'                  => now(),
    ]);

    profileStatsMakeEvent($organizer, Carbon::now()->addDays(2), ['title' => 'Org Event 1']);
    profileStatsMakeEvent($organizer, Carbon::now()->addDays(5), ['title' => 'Org Event 2']);
    profileStatsMakeEvent($organizer, Carbon::now()->subDays(4), ['title' => 'Org Event 3']);

    $response = $this->actingAs($organizer)->get(route('profile.edit'));

    $response->assertOk();
    $html = $response->getContent();
    $visibleText = strip_tags($html);

    expect(substr_count($visibleText, 'Account Status'))->toBe(1);
    expect(substr_count($visibleText, 'Member Since'))->toBe(1);

    $response->assertSeeInOrder([
        'Profile Completion',
        'Account Status',
        'Email Verified',
        'Member Since',
        'Organizer Status',
        'Verified',
        'Events Joined',
        '3',
        'Hours Volunteered',
        '0h',
        'Personal Information',
    ], false);
});
