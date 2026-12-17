<?php

use App\Models\OrganizerVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

it('redirects un-onboarded users from protected routes to onboarding without a redirect loop', function () {
    $user = User::factory()->unonboarded()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('onboarding.preferences'));

    $this->actingAs($user)
        ->get(route('profile.preferences'))
        ->assertRedirect(route('onboarding.preferences'));

    $this->actingAs($user)
        ->get(route('events.index'))
        ->assertRedirect(route('onboarding.preferences'));

    $this->actingAs($user)
        ->get(route('onboarding.preferences'))
        ->assertOk();
});

it('allows un-onboarded users to sign out from the onboarding layout', function () {
    $user = User::factory()->unonboarded()->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect('/');

    $this->assertGuest();
});

it('displays the onboarding form for un-onboarded users and redirects already-onboarded users', function () {
    $unonboarded = User::factory()->unonboarded()->create();

    $response = $this->actingAs($unonboarded)->get(route('onboarding.preferences'));

    $response->assertOk()
        ->assertSee('Save & Continue')
        ->assertSee('Skip for now')
        ->assertSee('Sign out')
        ->assertSee('id="onboarding-skip-form"', false)
        ->assertSee(route('onboarding.preferences.store'), false)
        ->assertSee(route('onboarding.skip'), false)
        ->assertDontSee('Save Preferences');

    $onboarded = User::factory()->create();

    $this->actingAs($onboarded)
        ->get(route('onboarding.preferences'))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($onboarded)
        ->get(route('profile.preferences'))
        ->assertOk()
        ->assertSee('Save Preferences')
        ->assertSee('Cancel')
        ->assertDontSee('Skip for now');
});

it('saves valid onboarding preferences, stamps onboarding_completed_at, and allows dashboard access', function () {
    $user = User::factory()->unonboarded()->create();

    $response = $this->actingAs($user)
        ->post(route('onboarding.preferences.store'), [
            'preferences'      => 'teaching, tree planting',
            'interests'        => 'education',
            'experience_level' => 'beginner',
            'availability'     => 'Sat, Sun | 8:00 AM - 12:00 PM',
            'primary_priority' => 'interests',
        ]);

    $response->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    $fresh = $user->fresh();
    expect($fresh->onboarding_completed_at)->not->toBeNull();
    expect($fresh->preferences)->toBe('teaching, tree planting');
    expect($fresh->interests)->toBe('education');
    expect($fresh->availability)->toBe('Sat, Sun | 8:00 AM - 12:00 PM');
    expect($fresh->needsOnboarding())->toBeFalse();
    expect($fresh->hasPreferenceSignal())->toBeTrue();

    $this->actingAs($fresh)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Get personalized event recommendations');
});

it('accepts onboarding when only interests are provided', function () {
    $user = User::factory()->unonboarded()->create();

    $this->actingAs($user)
        ->post(route('onboarding.preferences.store'), [
            'preferences' => '',
            'interests'   => 'community health',
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    $fresh = $user->fresh();
    expect($fresh->onboarding_completed_at)->not->toBeNull();
    expect($fresh->interests)->toBe('community health');
    expect($fresh->hasPreferenceSignal())->toBeTrue();
});

it('requires at least one preferred activity or interest during onboarding', function () {
    $user = User::factory()->unonboarded()->create();

    $response = $this->actingAs($user)
        ->from(route('onboarding.preferences'))
        ->post(route('onboarding.preferences.store'), [
            'preferences'      => '',
            'interests'        => '',
            'experience_level' => 'beginner',
        ]);

    $response->assertRedirect(route('onboarding.preferences'))
        ->assertSessionHasErrors('preferences');

    expect($user->fresh()->onboarding_completed_at)->toBeNull();
});

it('rejects an invalid availability window during onboarding and keeps onboarding incomplete', function () {
    $user = User::factory()->unonboarded()->create();

    $response = $this->actingAs($user)
        ->from(route('onboarding.preferences'))
        ->post(route('onboarding.preferences.store'), [
            'preferences'  => 'teaching',
            'availability' => 'Fri, Sat | 5:00 PM - 8:00 AM',
        ]);

    $response->assertRedirect(route('onboarding.preferences'))
        ->assertSessionHasErrors('availability');

    expect($user->fresh()->onboarding_completed_at)->toBeNull();
});

it('allows skipping onboarding and does not loop back', function () {
    $user = User::factory()->unonboarded()->create([
        'preferences' => null,
        'interests'   => null,
    ]);

    $this->actingAs($user)
        ->post(route('onboarding.skip'))
        ->assertRedirect(route('dashboard'));

    $fresh = $user->fresh();
    expect($fresh->onboarding_completed_at)->not->toBeNull();
    expect($fresh->preferences)->toBeNull();
    expect($fresh->interests)->toBeNull();

    $this->actingAs($fresh)
        ->get(route('profile.preferences'))
        ->assertOk();
});

it('ignores skip requests from already-onboarded users without changing their timestamp', function () {
    $originalTimestamp = Carbon::parse('2026-01-15 10:00:00');
    $user = User::factory()->create([
        'onboarding_completed_at' => $originalTimestamp,
    ]);

    $this->actingAs($user)
        ->post(route('onboarding.skip'))
        ->assertRedirect(route('dashboard'));

    expect($user->fresh()->onboarding_completed_at->toDateTimeString())
        ->toBe($originalTimestamp->toDateTimeString());
});

it('shows the preferences reminder banner on the dashboard when a volunteer has no preference signal', function () {
    $user = User::factory()->create([
        'preferences' => null,
        'interests'   => null,
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Get personalized event recommendations')
        ->assertSee(route('profile.preferences'), false);
});

it('hides the preferences reminder banner once a preference signal exists', function () {
    $userWithPrefs = User::factory()->create([
        'preferences' => 'teaching',
        'interests'   => null,
    ]);

    $this->actingAs($userWithPrefs)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Get personalized event recommendations');

    $userWithInterests = User::factory()->create([
        'preferences' => null,
        'interests'   => 'disaster relief',
    ]);

    $this->actingAs($userWithInterests)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Get personalized event recommendations');
});

it('hides the preferences reminder banner for verified organizers even with no preferences', function () {
    $organizer = User::factory()->create([
        'preferences' => null,
        'interests'   => null,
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
        'approved_at'                  => now(),
    ]);

    $this->actingAs($organizer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Get personalized event recommendations');
});

it('redirects new Google users to onboarding.preferences', function () {
    $newGoogleUser = makeSocialiteUser('google-new-123', 'new.google@example.com', 'New Google User');

    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('stateless')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($newGoogleUser);

    $this->get(route('google.callback'))
        ->assertRedirect(route('onboarding.preferences'));

    $createdUser = User::where('email', 'new.google@example.com')->first();
    expect($createdUser)->not->toBeNull();
    expect($createdUser->onboarding_completed_at)->toBeNull();
    $this->assertAuthenticatedAs($createdUser);
});

it('redirects existing onboarded Google users to dashboard', function () {
    $onboardedUser = User::factory()->create([
        'email'                   => 'existing.google@example.com',
        'google_id'               => 'google-existing-456',
        'onboarding_completed_at' => now()->subDay(),
    ]);
    $existingGoogleUser = makeSocialiteUser('google-existing-456', 'existing.google@example.com', 'Existing User');

    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('stateless')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($existingGoogleUser);

    $this->get(route('google.callback'))
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($onboardedUser);
});

it('redirects existing un-onboarded Google users to onboarding.preferences', function () {
    $incompleteUser = User::factory()->unonboarded()->create([
        'email'     => 'incomplete.google@example.com',
        'google_id' => 'google-incomplete-789',
    ]);
    $incompleteGoogleUser = makeSocialiteUser('google-incomplete-789', 'incomplete.google@example.com', 'Incomplete User');

    Socialite::shouldReceive('driver')->with('google')->once()->andReturnSelf();
    Socialite::shouldReceive('stateless')->once()->andReturnSelf();
    Socialite::shouldReceive('user')->once()->andReturn($incompleteGoogleUser);

    $this->get(route('google.callback'))
        ->assertRedirect(route('onboarding.preferences'));

    $this->assertAuthenticatedAs($incompleteUser);
});
