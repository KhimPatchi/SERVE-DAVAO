<?php

use App\Models\OrganizerVerification;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function creationOrganizer(array $userAttrs = []): User
{
    $user = User::factory()->create($userAttrs);
    OrganizerVerification::create([
        'user_id' => $user->id,
        'organization_name' => 'Test Org',
        'organization_type' => 'NGO',
        'identification_number' => 'ID-123',
        'identification_document_path' => 'test/id.pdf',
        'phone' => '09170000000',
        'address' => 'Davao City',
        'status' => 'approved',
        'permit_exempt' => true,
        'approved_at' => now(),
    ]);

    return $user;
}

it('creates only one poll when the same submission token is posted twice', function () {
    $organizer = creationOrganizer();
    $payload = [
        'title' => 'Double Click Poll',
        'options' => ['Option A', 'Option B'],
        'submission_token' => (string) Str::uuid(),
    ];

    $this->actingAs($organizer)->post(route('polls.store'), $payload)
        ->assertRedirect(route('polls.index'))
        ->assertSessionHas('success', 'Poll created! Volunteers can now vote.');

    $this->actingAs($organizer)->post(route('polls.store'), $payload)
        ->assertRedirect(route('polls.index'))
        ->assertSessionHas('error', 'This poll was already submitted.');

    expect(Poll::where('title', 'Double Click Poll')->count())->toBe(1);
});

it('allows creating two polls with the same title when submission tokens differ', function () {
    $organizer = creationOrganizer();

    $this->actingAs($organizer)->post(route('polls.store'), [
        'title' => 'Same Title Poll',
        'options' => ['Yes', 'No'],
        'submission_token' => (string) Str::uuid(),
    ])->assertRedirect(route('polls.index'));

    $this->actingAs($organizer)->post(route('polls.store'), [
        'title' => 'Same Title Poll',
        'options' => ['Yes', 'No'],
        'submission_token' => (string) Str::uuid(),
    ])->assertRedirect(route('polls.index'));

    expect(Poll::where('title', 'Same Title Poll')->count())->toBe(2);
});

it('requires a submission token and persists nothing when missing', function () {
    $organizer = creationOrganizer();

    $this->actingAs($organizer)->post(route('polls.store'), [
        'title' => 'Missing Token Poll',
        'options' => ['Option A', 'Option B'],
    ])->assertSessionHasErrors('submission_token');

    expect(Poll::count())->toBe(0);
});

it('does not consume the submission token when validation fails', function () {
    $organizer = creationOrganizer();
    $token = (string) Str::uuid();

    // First attempt fails validation (options empty)
    $this->actingAs($organizer)->from(route('polls.create'))->post(route('polls.store'), [
        'title' => 'Retry After Validation Poll',
        'options' => [],
        'submission_token' => $token,
    ])->assertSessionHasErrors('options');

    expect(Poll::count())->toBe(0);

    // Retry with the exact same token and valid options succeeds
    $this->actingAs($organizer)->post(route('polls.store'), [
        'title' => 'Retry After Validation Poll',
        'options' => ['First Choice', 'Second Choice'],
        'submission_token' => $token,
    ])
        ->assertRedirect(route('polls.index'))
        ->assertSessionHas('success', 'Poll created! Volunteers can now vote.');

    expect(Poll::where('title', 'Retry After Validation Poll')->count())->toBe(1);
});

it('renders the submission token, submit button lock id, and submit lock script on GET /polls/create', function () {
    $organizer = creationOrganizer();

    $response = $this->actingAs($organizer)->get(route('polls.create'));

    $response->assertOk()
        ->assertSee('name="submission_token"', false)
        ->assertSee('id="poll-submit-btn"', false)
        ->assertSee('id="poll-submit-label"', false)
        ->assertSee("form.dataset.submitting === '1'", false)
        ->assertSee("form.addEventListener('submit'", false);
});

it('allows only verified organizers to store polls and persists nothing on invalid input', function () {
    $volunteer = User::factory()->create();

    $this->actingAs($volunteer)->post(route('polls.store'), [
        'title' => 'Unauthorized Poll',
        'options' => ['Option A', 'Option B'],
        'submission_token' => (string) Str::uuid(),
    ])
        ->assertRedirect(route('polls.index'))
        ->assertSessionHas('error', 'Only verified organizers can create polls.');

    expect(Poll::count())->toBe(0);

    $organizer = creationOrganizer();

    $this->actingAs($organizer)->post(route('polls.store'), [
        'title' => '',
        'options' => ['Only One Option'],
        'submission_token' => (string) Str::uuid(),
    ])->assertSessionHasErrors(['title', 'options']);

    expect(Poll::count())->toBe(0);
});
