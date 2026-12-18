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
        'permit_exempt' => true,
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
    $poll = makePoll($organizer, ['title' => 'Active Cleanup Poll']);

    // Even if the viewer voted on it, an active poll stays out of History
    $this->actingAs($viewer)
        ->postJson(route('polls.vote', $poll), ['option_id' => $poll->options->first()->id])
        ->assertOk();

    $this->actingAs($viewer)
        ->get(route('polls.index'))
        ->assertOk()
        ->assertSee('Active Cleanup Poll');

    $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertDontSee('Active Cleanup Poll')
        ->assertSee("You haven't voted on any polls yet.", false);
});

it('2. shows status=closed poll the viewer voted on in ?tab=history and excludes it from default tab', function () {
    $organizer = makeOrganizer();
    $viewer = User::factory()->create();
    $poll = makePoll($organizer, ['title' => 'Manually Closed Poll']);

    $this->actingAs($viewer)
        ->postJson(route('polls.vote', $poll), ['option_id' => $poll->options->first()->id])
        ->assertOk();

    $poll->update(['status' => 'closed']);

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

it('3. shows active poll with past closes_at the viewer voted on in ?tab=history and excludes it from default tab', function () {
    $organizer = makeOrganizer();
    $viewer = User::factory()->create();
    $poll = makePoll($organizer, ['title' => 'Deadline Expired Poll']);

    $this->actingAs($viewer)
        ->postJson(route('polls.vote', $poll), ['option_id' => $poll->options->first()->id])
        ->assertOk();

    $poll->update(['closes_at' => now()->subMinute()]);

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
    $poll = makePoll($organizer, ['title' => 'Ended Food Drive Poll']);

    $this->actingAs($viewer)
        ->postJson(route('polls.vote', $poll), ['option_id' => $poll->options->first()->id])
        ->assertOk();

    $poll->update(['status' => 'closed']);

    $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('Davao Care Lead')
        ->assertSee($organizer->avatar_url, false)
        ->assertSee('posted');
});

it('5. displays accurate Active and personal History counts in tab labels', function () {
    $organizer = makeOrganizer();
    $viewer = User::factory()->create();

    $active1 = makePoll($organizer, ['title' => 'Active 1']);
    makePoll($organizer, ['title' => 'Active 2', 'closes_at' => now()->addHour()]);
    $closed1 = makePoll($organizer, ['title' => 'Closed 1']);
    $expired1 = makePoll($organizer, ['title' => 'Expired 1']);
    makePoll($organizer, ['title' => 'Closed Unvoted', 'status' => 'closed']);

    // Viewer votes on active1 (should NOT count in History), closed1, and expired1
    $this->actingAs($viewer)->postJson(route('polls.vote', $active1), ['option_id' => $active1->options->first()->id])->assertOk();
    $this->actingAs($viewer)->postJson(route('polls.vote', $closed1), ['option_id' => $closed1->options->first()->id])->assertOk();
    $this->actingAs($viewer)->postJson(route('polls.vote', $expired1), ['option_id' => $expired1->options->first()->id])->assertOk();

    $closed1->update(['status' => 'closed']);
    $expired1->update(['closes_at' => now()->subMinutes(5)]);

    $this->actingAs($viewer)
        ->get(route('polls.index'))
        ->assertOk()
        ->assertSee('Active (2)')
        ->assertSee('History (2)');

    $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('Active (2)')
        ->assertSee('History (2)');
});

it('6. highlights voter choice in History results without duplicate standalone Your vote line', function () {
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
        ->assertSee('Talomo')
        ->assertSee('bi-check-circle-fill', false)
        ->assertSee('border-emerald-300', false)
        ->assertDontSee('Your vote:');
});

it('7. excludes ended polls the user did not vote on and shows personal empty state', function () {
    $organizer = makeOrganizer();
    $voter = User::factory()->create(['name' => 'Secret Voter Name']);
    $nonVoter = User::factory()->create();
    $poll = makePoll($organizer, ['title' => 'Cleanup Day'], ['Saturday', 'Sunday']);
    $chosen = $poll->options->firstWhere('label', 'Saturday');

    $this->actingAs($voter)
        ->postJson(route('polls.vote', $poll), ['option_id' => $chosen->id])
        ->assertOk();

    $poll->update(['status' => 'closed']);

    // a & b) Non-voter does not see the ended poll and sees the personal empty state
    $this->actingAs($nonVoter)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertDontSee('Cleanup Day')
        ->assertSee("You haven't voted on any polls yet.", false)
        ->assertSee('Polls you vote on will appear here after they end.')
        ->assertDontSee('Your vote:')
        ->assertDontSee('Secret Voter Name');

    // c) Voter does see the ended poll in their History
    $this->actingAs($voter)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('Cleanup Day')
        ->assertSee('Saturday')
        ->assertSee('bi-check-circle-fill', false)
        ->assertSee('border-emerald-300', false)
        ->assertDontSee('Your vote:');
});

it('8. shows and highlights user vote in History even when option is outside the top 3 without duplicate line', function () {
    $organizer = makeOrganizer();
    $voters = User::factory()->count(9)->create();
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

    $this->actingAs($tailVoter)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('Fifth Choice')
        ->assertSee('Fourth Choice')
        ->assertSee('bi-check-circle-fill', false)
        ->assertSee('border-emerald-300', false)
        ->assertDontSee('Your vote:');
});

it('9. reopening a deadline-expired poll clears closes_at and returns it to Active tab', function () {
    $organizer = makeOrganizer();
    $viewer = User::factory()->create();
    $poll = makePoll($organizer, ['title' => 'Reopenable Expired Poll']);

    $this->actingAs($viewer)
        ->postJson(route('polls.vote', $poll), ['option_id' => $poll->options->first()->id])
        ->assertOk();

    $poll->update(['closes_at' => now()->subMinutes(10)]);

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
        $poll = makePoll($organizer, ['title' => "Ended Poll {$i}"]);
        $this->actingAs($viewer)
            ->postJson(route('polls.vote', $poll), ['option_id' => $poll->options->first()->id])
            ->assertOk();
        $poll->update(['status' => 'closed']);
    }

    $response = $this->actingAs($viewer)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk();

    $response->assertSee('tab=history&amp;page=2', false);
});

it('13. isolates personal History per user so A sees only A voted polls and B sees only B voted polls', function () {
    $organizer = makeOrganizer();
    $userA = User::factory()->create(['name' => 'Voter Alpha']);
    $userB = User::factory()->create(['name' => 'Voter Bravo']);

    $pollA = makePoll($organizer, ['title' => 'Poll Alpha Only'], ['Alpha Option 1', 'Alpha Option 2']);
    $pollB = makePoll($organizer, ['title' => 'Poll Bravo Only'], ['Bravo Option 1', 'Bravo Option 2']);

    $this->actingAs($userA)
        ->postJson(route('polls.vote', $pollA), ['option_id' => $pollA->options->first()->id])
        ->assertOk();
    $this->actingAs($userB)
        ->postJson(route('polls.vote', $pollB), ['option_id' => $pollB->options->last()->id])
        ->assertOk();

    $pollA->update(['status' => 'closed']);
    $pollB->update(['status' => 'closed']);

    $this->actingAs($userA)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('History (1)')
        ->assertSee('Poll Alpha Only')
        ->assertSee('Alpha Option 1')
        ->assertDontSee('Poll Bravo Only')
        ->assertDontSee('Voter Bravo');

    $this->actingAs($userB)
        ->get(route('polls.index', ['tab' => 'history']))
        ->assertOk()
        ->assertSee('History (1)')
        ->assertSee('Poll Bravo Only')
        ->assertSee('Bravo Option 2')
        ->assertDontSee('Poll Alpha Only')
        ->assertDontSee('Voter Alpha');
});
