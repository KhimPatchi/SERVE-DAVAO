<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function availUser(array $attrs = []): User
{
    return User::factory()->create($attrs);
}

function availPayload(array $overrides = []): array
{
    return array_merge([
        'preferences'      => 'teaching',
        'experience_level' => 'beginner',
        'availability'     => 'Fri, Sat | 6:00 AM - 5:00 PM',
        'primary_priority' => 'interests',
    ], $overrides);
}

it('1. rejects inverted availability window on preferences update and keeps previous value', function () {
    $user = availUser(['availability' => 'Mon, Wed | 9:00 AM - 5:00 PM']);

    $response = $this->actingAs($user)
        ->from(route('profile.preferences'))
        ->post(route('profile.preferences.update'), availPayload([
            'availability' => 'Fri, Sat, Sun | 6:00 AM - 5:10 AM',
        ]));

    $response
        ->assertRedirect(route('profile.preferences'))
        ->assertSessionHasErrors([
            'availability' => 'The "To" time must be later than the "From" time.',
        ]);

    expect($user->fresh()->availability)->toBe('Mon, Wed | 9:00 AM - 5:00 PM');
});

it('2. accepts valid availability window on preferences update and updates DB', function () {
    $user = availUser(['availability' => 'Mon, Wed | 9:00 AM - 5:00 PM']);

    $response = $this->actingAs($user)
        ->from(route('profile.preferences'))
        ->post(route('profile.preferences.update'), availPayload([
            'availability' => 'Fri, Sat | 6:00 AM - 5:00 PM',
        ]));

    $response
        ->assertRedirect(route('profile.preferences'))
        ->assertSessionHasNoErrors();

    expect($user->fresh()->availability)->toBe('Fri, Sat | 6:00 AM - 5:00 PM');
});

it('3. accepts day-only availability string on preferences update', function () {
    $user = availUser();

    $response = $this->actingAs($user)
        ->from(route('profile.preferences'))
        ->post(route('profile.preferences.update'), availPayload([
            'availability' => 'Mon, Wed',
        ]));

    $response->assertSessionHasNoErrors();
    expect($user->fresh()->availability)->toBe('Mon, Wed');
});

it('4. rejects equal From and To times on preferences update', function () {
    $user = availUser(['availability' => 'Mon, Wed | 9:00 AM - 5:00 PM']);

    $response = $this->actingAs($user)
        ->from(route('profile.preferences'))
        ->post(route('profile.preferences.update'), availPayload([
            'availability' => 'Mon | 8:00 AM - 8:00 AM',
        ]));

    $response->assertSessionHasErrors([
        'availability' => 'The "To" time must be later than the "From" time.',
    ]);
    expect($user->fresh()->availability)->toBe('Mon, Wed | 9:00 AM - 5:00 PM');
});

it('5. accepts legacy availability string without a dash', function () {
    $user = availUser();

    $response = $this->actingAs($user)
        ->from(route('profile.preferences'))
        ->post(route('profile.preferences.update'), availPayload([
            'availability' => '5:00AM 10:00AM',
        ]));

    $response->assertSessionHasNoErrors();
    expect($user->fresh()->availability)->toBe('5:00AM 10:00AM');
});

it('6. accepts partial availability range server-side', function () {
    $user = availUser();

    $response = $this->actingAs($user)
        ->from(route('profile.preferences'))
        ->post(route('profile.preferences.update'), availPayload([
            'availability' => 'Mon | 8:00 AM',
        ]));

    $response->assertSessionHasNoErrors();
    expect($user->fresh()->availability)->toBe('Mon | 8:00 AM');
});

it('7. rejects inverted availability window on PUT profile.update', function () {
    $user = availUser(['availability' => 'Mon, Wed | 9:00 AM - 5:00 PM']);

    $response = $this->actingAs($user)
        ->from('/profile')
        ->put(route('profile.update'), availPayload([
            'name'         => $user->name,
            'email'        => $user->email,
            'availability' => 'Fri, Sat, Sun | 6:00 AM - 5:10 AM',
        ]));

    $response
        ->assertRedirect('/profile')
        ->assertSessionHasErrors('availability');

    expect($user->fresh()->availability)->toBe('Mon, Wed | 9:00 AM - 5:00 PM');
});

it('8. accepts valid availability window on PUT profile.update', function () {
    $user = availUser(['availability' => 'Mon, Wed | 9:00 AM - 5:00 PM']);

    $response = $this->actingAs($user)
        ->from('/profile')
        ->put(route('profile.update'), availPayload([
            'name'         => $user->name,
            'email'        => $user->email,
            'availability' => 'Fri, Sat | 6:00 AM - 5:00 PM',
        ]));

    $response
        ->assertRedirect('/profile')
        ->assertSessionHasNoErrors();

    expect($user->fresh()->availability)->toBe('Fri, Sat | 6:00 AM - 5:00 PM');
});

it('9. handles midnight boundaries correctly', function () {
    $user = availUser();

    $valid = $this->actingAs($user)
        ->from(route('profile.preferences'))
        ->post(route('profile.preferences.update'), availPayload([
            'availability' => '12:00 AM - 12:30 AM',
        ]));

    $valid->assertSessionHasNoErrors();
    expect($user->fresh()->availability)->toBe('12:00 AM - 12:30 AM');

    $invalid = $this->actingAs($user)
        ->from(route('profile.preferences'))
        ->post(route('profile.preferences.update'), availPayload([
            'availability' => '12:30 AM - 12:00 AM',
        ]));

    $invalid->assertSessionHasErrors('availability');
    expect($user->fresh()->availability)->toBe('12:00 AM - 12:30 AM');
});
