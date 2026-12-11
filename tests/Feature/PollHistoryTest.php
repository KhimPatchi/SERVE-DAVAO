<?php

use App\Models\OrganizerVerification;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeOrganizer(array $userAttrs = []): User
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
        'approved_at' => now(),
    ]);

    return $user;
}

function makePoll(User $organizer, array $attrs = [], array $optionLabels = ['Option A', 'Option B']): Poll
{
    $poll = Poll::create(array_merge([
        'user_id' => $organizer->id,
        'title' => 'Test poll',
        'description' => null,
        'status' => 'active',
        'closes_at' => null,
    ], $attrs));

    foreach ($optionLabels as $label) {
        $poll->options()->create(['label' => $label]);
    }

    return $poll->load('options');
}

it('1. shows active poll on GET /polls and excludes it from ?tab=history', function () {
    $organizer = makeOrganizer();
    $viewer = User::factory()->create();
    makePoll($organizer, ['title' => 'Active Cleanup Poll']);

    $this->actingAs($viewer)
        ->get(route('polls.index'))
        ->assertOk()
        ->assertSee('Active Cleanup Poll');

    $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertDontSee('Active Cleanup Poll')
        ->assertSee('No ended polls yet.');
});

it('2. shows status=closed poll on ?tab=history and excludes it from default tab', function () {
    $organizer = makeOrganizer();
    $viewer = User::factory()->create();
    makePoll($organizer, [
        'title' => 'Manually Closed Poll',
        'status' => 'closed',
    ]);

    $this->actingAs($viewer)
        ->get(route('polls.index'))
        ->assertOk()
        ->assertDontSee('Manually Closed Poll')
        ->assertSee('No active polls right now.');

    $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('Manually Closed Poll');
});

it('3. shows active poll with past closes_at on ?tab=history and excludes it from default tab', function () {
    $organizer = makeOrganizer();
    $viewer = User::factory()->create();
    makePoll($organizer, [
        'title' => 'Deadline Expired Poll',
        'status' => 'active',
        'closes_at' => now()->subMinute(),
    ]);

    $this->actingAs($viewer)
        ->get(route('polls.index'))
        ->assertOk()
        ->assertDontSee('Deadline Expired Poll');

    $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('Deadline Expired Poll');
});

it('4. displays organizer name, avatar_url, and posted text on ?tab=history', function () {
    $organizer = makeOrganizer([
        'name' => 'Davao Care Lead',
        'avatar' => 'avatars/organizer-lead.png',
    ]);
    $viewer = User::factory()->create();
    makePoll($organizer, [
        'title' => 'Ended Food Drive Poll',
        'status' => 'closed',
    ]);

    $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('Davao Care Lead')
        ->assertSee($organizer->avatar_url, false)
        ->assertSee('posted');
});

it('5. displays accurate Active and History counts in tab labels', function () {
    $organizer = makeOrganizer();
    $viewer = User::factory()->create();

    makePoll($organizer, ['title' => 'Active 1']);
    makePoll($organizer, ['title' => 'Active 2', 'closes_at' => now()->addHour()]);
    makePoll($organizer, ['title' => 'Closed 1', 'status' => 'closed']);
    makePoll($organizer, ['title' => 'Expired 1', 'status' => 'active', 'closes_at' => now()->subMinutes(5)]);
    makePoll($organizer, ['title' => 'Closed 2', 'status' => 'closed']);

    $this->actingAs($viewer)
        ->get(route('polls.index'))
        ->assertOk()
        ->assertSee('Active (2)')
        ->assertSee('History (3)');

    $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('Active (2)')
        ->assertSee('History (3)');
});

it('6. shows voter their own previous choice after organizer closes the poll', function () {
    $organizer = makeOrganizer();
    $voter = User::factory()->create();
    $poll = makePoll($organizer, ['title' => 'Tree Planting Site'], ['Mt. Apo', 'Talomo']);
    $chosen = $poll->options->firstWhere('label', 'Talomo');

    $this->actingAs($voter)
        ->postJson(route('polls.vote', $poll), ['option_id' => $chosen->id])
        ->assertOk()
        ->assertJson(['success' => true]);

    $this->actingAs($organizer)
        ->putJson(route('polls.status', $poll), ['status' => 'closed'])
        ->assertOk()
        ->assertJson(['success' => true, 'status' => 'closed']);

    $this->actingAs($voter)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('Your vote: Talomo');
});

it('7. shows non-voter message without exposing other voters or Your vote', function () {
    $organizer = makeOrganizer();
    $voter = User::factory()->create(['name' => 'Secret Voter Name']);
    $nonVoter = User::factory()->create();
    $poll = makePoll($organizer, ['title' => 'Cleanup Day'], ['Saturday', 'Sunday']);
    $chosen = $poll->options->firstWhere('label', 'Saturday');

    $this->actingAs($voter)
        ->postJson(route('polls.vote', $poll), ['option_id' => $chosen->id])
        ->assertOk();

    $poll->update(['status' => 'closed']);

    $this->actingAs($nonVoter)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('You did not vote on this poll.')
        ->assertDontSee('Your vote')
        ->assertDontSee('Secret Voter Name');
});

it('8. shows and highlights user vote in History even when option is outside the top 3', function () {
    $organizer = makeOrganizer();
    $voters = User::factory()->count(10)->create();
    $tailVoter = User::factory()->create();

    $poll = makePoll(
        $organizer,
        ['title' => 'Five Option Poll'],
        ['First Choice', 'Second Choice', 'Third Choice', 'Fourth Choice', 'Fifth Choice']
    );

    $options = $poll->options->keyBy('label');

    // Give top 3 options multiple votes so Fifth Choice stays in 5th place
    foreach ($voters->slice(0, 4) as $u) {
        $this->actingAs($u)->postJson(route('polls.vote', $poll), ['option_id' => $options['First Choice']->id])->assertOk();
    }
    foreach ($voters->slice(4, 3) as $u) {
        $this->actingAs($u)->postJson(route('polls.vote', $poll), ['option_id' => $options['Second Choice']->id])->assertOk();
    }
    foreach ($voters->slice(7, 2) as $u) {
        $this->actingAs($u)->postJson(route('polls.vote', $poll), ['option_id' => $options['Third Choice']->id])->assertOk();
    }

    // Tail voter chooses Fifth Choice (1 vote, outside top 3)
    $this->actingAs($tailVoter)
        ->postJson(route('polls.vote', $poll), ['option_id' => $options['Fifth Choice']->id])
        ->assertOk();

    $poll->update(['status' => 'closed']);

    $response = $this->actingAs($tailVoter)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk();

    $response->assertSee('Your vote: Fifth Choice')
        ->assertSee('Fifth Choice')
        ->assertSee('Fourth Choice')
        ->assertSee('bi-check-circle-fill', false);
});

it('9. reopening a deadline-expired poll clears closes_at and returns it to Active tab', function () {
    $organizer = makeOrganizer();
    $viewer = User::factory()->create();
    $poll = makePoll($organizer, [
        'title' => 'Reopenable Expired Poll',
        'status' => 'active',
        'closes_at' => now()->subMinutes(10),
    ]);

    $this->actingAs($organizer)
        ->putJson(route('polls.status', $poll), ['status' => 'active'])
        ->assertOk()
        ->assertJson([
            'success' => true,
            'status' => 'active',
            'closes_at' => null,
        ]);

    $poll->refresh();
    expect($poll->closes_at)->toBeNull();
    expect($poll->isActive())->toBeTrue();

    $this->actingAs($viewer)
        ->get(route('polls.index'))
        ->assertOk()
        ->assertSee('Reopenable Expired Poll');

    $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertDontSee('Reopenable Expired Poll');
});

it('10. voting on an ended poll returns 403', function () {
    $organizer = makeOrganizer();
    $voter = User::factory()->create();

    $closedPoll = makePoll($organizer, ['title' => 'Closed Poll', 'status' => 'closed']);
    $expiredPoll = makePoll($organizer, ['title' => 'Expired Poll', 'status' => 'active', 'closes_at' => now()->subMinute()]);

    $this->actingAs($voter)
        ->postJson(route('polls.vote', $closedPoll), ['option_id' => $closedPoll->options->first()->id])
        ->assertForbidden();

    $this->actingAs($voter)
        ->postJson(route('polls.vote', $expiredPoll), ['option_id' => $expiredPoll->options->first()->id])
        ->assertForbidden();
});

it('11. non-owner organizer gets 403 from updateStatus', function () {
    $owner = makeOrganizer();
    $otherOrganizer = makeOrganizer();
    $poll = makePoll($owner, ['title' => 'Owner Poll']);

    $this->actingAs($otherOrganizer)
        ->putJson(route('polls.status', $poll), ['status' => 'closed'])
        ->assertForbidden();
});

it('12. preserves ?tab=history query string in pagination links', function () {
    $organizer = makeOrganizer();
    $viewer = User::factory()->create();

    for ($i = 1; $i <= 11; $i++) {
        makePoll($organizer, [
            'title' => "Ended Poll {$i}",
            'status' => 'closed',
        ]);
    }

    $response = $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk();

    $response->assertSee('tab=history&amp;page=2', false);
});
