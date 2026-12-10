<?php

use App\Events\MessageDeleted;
use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Event as VolunteerEvent;
use App\Models\Message;
use App\Models\User;
use App\Services\CloudinaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function createDirectConversation(): array
{
    $sender = User::factory()->create();
    $recipient = User::factory()->create();
    $conversation = Conversation::createDirectConversation($sender, $recipient);

    return [$sender, $recipient, $conversation];
}

it('1. sends a location in a direct chat and broadcasts live payload to recipient', function () {
    Event::fake([MessageSent::class]);

    [$sender, $recipient, $conversation] = createDirectConversation();

    $response = $this->actingAs($sender)->postJson(route('messages.send', $conversation), [
        'latitude' => 7.0731456,
        'longitude' => 125.6127891,
        'location_label' => 'My location',
        'location_accuracy' => 14.8,
    ]);

    $response->assertOk()
        ->assertJson([
            'success' => true,
            'message' => [
                'message' => '📍 Shared location',
                'latitude' => 7.0731,
                'longitude' => 125.6128,
                'location_label' => 'My location',
                'location_accuracy' => 14.8,
                'map_url' => 'https://www.google.com/maps?q=7.0731,125.6128',
            ],
        ]);

    Event::assertDispatched(MessageSent::class, function (MessageSent $event) use ($conversation, $recipient) {
        $payload = $event->broadcastWith();
        $channels = array_map(fn ($ch) => $ch->name, $event->broadcastOn());

        return $payload['latitude'] === 7.0731
            && $payload['longitude'] === 125.6128
            && $payload['location_label'] === 'My location'
            && (float) $payload['location_accuracy'] === 14.8
            && $payload['map_url'] === 'https://www.google.com/maps?q=7.0731,125.6128'
            && in_array('private-conversation.' . $conversation->id, $channels, true)
            && in_array('private-App.Models.User.' . $recipient->id, $channels, true);
    });

    // Recipient view contains live Echo handlers, location card renderer, and sidebar toast text
    $recipientPage = $this->actingAs($recipient)->get(route('messages.show', $conversation));
    $recipientPage->assertOk()
        ->assertSee('Open in Maps', false)
        ->assertSee('Shared a location', false)
        ->assertSee('normalizeEvent(e)', false);
});

it('2. persists location pin with rounded coordinates across reloads', function () {
    Event::fake([MessageSent::class]);

    [$sender, $recipient, $conversation] = createDirectConversation();

    $this->actingAs($sender)->postJson(route('messages.send', $conversation), [
        'latitude' => 7.0644123,
        'longitude' => 125.6089876,
        'location_label' => 'Event venue',
        'location_accuracy' => 15,
    ])->assertOk();

    $this->assertDatabaseHas('messages', [
        'conversation_id' => $conversation->id,
        'user_id' => $sender->id,
        'message' => '📍 Shared location',
        'latitude' => 7.0644,
        'longitude' => 125.609,
        'location_label' => 'Event venue',
        'location_accuracy' => 15.0,
    ]);

    // Simulate reload for both sender and recipient
    foreach ([$sender, $recipient] as $viewer) {
        $page = $this->actingAs($viewer)->get(route('messages.show', $conversation));
        $page->assertOk()
            ->assertSee('7.0644', false)
            ->assertSee('125.609', false)
            ->assertSee('Event venue', false)
            ->assertSee('https:\/\/www.google.com\/maps?q=7.0644,125.609', false);
    }
});

it('3. soft deletes a location message so the pin disappears for both users', function () {
    Event::fake([MessageSent::class, MessageDeleted::class]);

    [$sender, $recipient, $conversation] = createDirectConversation();

    $sendResponse = $this->actingAs($sender)->postJson(route('messages.send', $conversation), [
        'latitude' => 7.0731,
        'longitude' => 125.6128,
        'location_label' => 'My location',
        'location_accuracy' => 12,
    ])->assertOk();

    $messageId = $sendResponse->json('message.id');

    $this->actingAs($sender)
        ->deleteJson(route('messages.delete', $messageId))
        ->assertOk()
        ->assertJson(['success' => true]);

    $this->assertSoftDeleted('messages', ['id' => $messageId]);

    Event::assertDispatched(MessageDeleted::class, function (MessageDeleted $event) use ($messageId, $conversation) {
        return $event->messageId === $messageId
            && $event->conversationId === $conversation->id
            && $event->broadcastWith()['id'] === $messageId;
    });

    // Pin does not appear on reload or all-messages endpoint for either user
    foreach ([$sender, $recipient] as $viewer) {
        $this->actingAs($viewer)
            ->getJson(route('messages.all-messages', $conversation))
            ->assertOk()
            ->assertJsonCount(0, 'messages');

        $this->actingAs($viewer)
            ->get(route('messages.show', $conversation))
            ->assertOk()
            ->assertDontSee('7.0731', false);
    }
});

it('4. rejects invalid coordinates and lone latitude or longitude with 422 and persists nothing', function () {
    [$sender, , $conversation] = createDirectConversation();

    $invalidPayloads = [
        ['latitude' => 200, 'longitude' => 125.6128],
        ['latitude' => -95, 'longitude' => 125.6128],
        ['latitude' => 7.0731, 'longitude' => 185],
        ['longitude' => 125.6128],
        ['latitude' => 7.0731],
        ['location_accuracy' => -5, 'latitude' => 7.0731, 'longitude' => 125.6128],
        [],
    ];

    foreach ($invalidPayloads as $payload) {
        $this->actingAs($sender)
            ->postJson(route('messages.send', $conversation), $payload)
            ->assertStatus(422);
    }

    expect(Message::count())->toBe(0);
});

it('5. forbids non-participants from posting a location message', function () {
    [, , $conversation] = createDirectConversation();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->postJson(route('messages.send', $conversation), [
            'latitude' => 7.0731,
            'longitude' => 125.6128,
            'location_label' => 'My location',
        ])
        ->assertStatus(403);

    expect(Message::count())->toBe(0);
});

it('6. handles geolocation denial visibly in UI and never creates an empty message', function () {
    [$sender, , $conversation] = createDirectConversation();

    $page = $this->actingAs($sender)->get(route('messages.show', $conversation));
    $page->assertOk()
        ->assertSee('Share my current location with this conversation', false)
        ->assertSee('Location permission was denied', false)
        ->assertSee('x-show="locationError"', false);

    // Also verify backend refuses an empty submission if triggered without coordinates/text/file
    $this->actingAs($sender)
        ->postJson(route('messages.send', $conversation), ['message' => ''])
        ->assertStatus(422);

    expect(Message::count())->toBe(0);
});

it('7. supports mobile HTTPS and event conversation shortcut', function () {
    $organizer = User::factory()->create();
    $event = VolunteerEvent::create([
        'title' => 'Davao Coastal Cleanup',
        'description' => 'Beach cleanup',
        'location' => 'Times Beach, Davao City',
        'latitude' => 7.0491234,
        'longitude' => 125.5912345,
        'required_volunteers' => 20,
        'current_volunteers' => 1,
        'organizer_id' => $organizer->id,
        'organizer_name' => $organizer->name,
        'status' => 'active',
        'date' => now()->addDay(),
        'end_time' => now()->addDay()->addHours(3),
    ]);

    $conversation = Conversation::createEventConversation($event);

    $httpsUrl = str_replace('http://', 'https://', route('messages.show', $conversation));
    $page = $this->actingAs($organizer)->get($httpsUrl);

    $page->assertOk()
        ->assertSee("forceTLS: window.location.protocol === 'https:'", false)
        ->assertSee('window.isSecureContext === false', false)
        ->assertSee('Share event location', false)
        ->assertSee('Times Beach, Davao City', false)
        ->assertSee('7.0491', false)
        ->assertSee('125.5912', false);

    // Sending at (0, 0) coordinates also succeeds (falsy-zero guard)
    $this->actingAs($organizer)
        ->postJson(route('messages.send', $conversation), [
            'latitude' => 0,
            'longitude' => 0,
            'location_label' => 'Origin',
        ])
        ->assertOk()
        ->assertJson([
            'success' => true,
            'message' => [
                'latitude' => 0,
                'longitude' => 0,
            ],
        ]);
});

it('8. keeps existing text messages and file attachments working unchanged', function () {
    Event::fake([MessageSent::class]);

    [$sender, , $conversation] = createDirectConversation();

    // Plain text message
    $this->actingAs($sender)
        ->postJson(route('messages.send', $conversation), [
            'message' => 'Hello volunteer team!',
        ])
        ->assertOk()
        ->assertJson([
            'success' => true,
            'message' => [
                'message' => 'Hello volunteer team!',
                'latitude' => null,
                'longitude' => null,
                'map_url' => null,
            ],
        ]);

    // Image attachment
    $mockCloudinary = Mockery::mock(CloudinaryService::class);
    $mockCloudinary->shouldReceive('upload')
        ->once()
        ->andReturn('https://res.cloudinary.com/demo/image/upload/sample.jpg');
    $this->app->instance(CloudinaryService::class, $mockCloudinary);

    $file = UploadedFile::fake()->image('poster.jpg');

    $this->actingAs($sender)
        ->postJson(route('messages.send', $conversation), [
            'message' => 'See poster',
            'attachment' => $file,
        ])
        ->assertOk()
        ->assertJson([
            'success' => true,
            'message' => [
                'message' => 'See poster',
                'attachment_url' => 'https://res.cloudinary.com/demo/image/upload/sample.jpg',
                'latitude' => null,
                'longitude' => null,
            ],
        ]);

    expect(Message::count())->toBe(2);
});

it('9. persists and renders a manually entered location pin payload', function () {
    Event::fake([MessageSent::class]);

    [$sender, $recipient, $conversation] = createDirectConversation();

    $response = $this->actingAs($sender)->postJson(route('messages.send', $conversation), [
        'latitude' => 7.07314,
        'longitude' => 125.60886,
        'location_label' => 'Pinned location',
    ]);

    $response->assertOk()
        ->assertJson([
            'success' => true,
            'message' => [
                'message' => '📍 Shared location',
                'latitude' => 7.0731,
                'longitude' => 125.6089,
                'location_label' => 'Pinned location',
                'location_accuracy' => null,
                'map_url' => 'https://www.google.com/maps?q=7.0731,125.6089',
            ],
        ]);

    $this->assertDatabaseHas('messages', [
        'conversation_id' => $conversation->id,
        'user_id' => $sender->id,
        'message' => '📍 Shared location',
        'latitude' => 7.0731,
        'longitude' => 125.6089,
        'location_label' => 'Pinned location',
        'location_accuracy' => null,
    ]);

    $page = $this->actingAs($recipient)->get(route('messages.show', $conversation));
    $page->assertOk()
        ->assertSee('7.0731', false)
        ->assertSee('125.6089', false)
        ->assertSee('Pinned location', false)
        ->assertSee('Open in Maps', false);
});

it('10. renders the manual-entry fallback UI and diagnostics hooks in messages view', function () {
    [$sender, , $conversation] = createDirectConversation();

    $page = $this->actingAs($sender)->get(route('messages.show', $conversation));
    $page->assertOk()
        ->assertSee('Enter location manually', false)
        ->assertSee('showManualLocation', false)
        ->assertSee('manualLat', false)
        ->assertSee('manualLng', false)
        ->assertSee('manualLabel', false)
        ->assertSee('Pinned location', false)
        ->assertSee('submitManualLocation', false)
        ->assertSee('offerManualFallback', false)
        ->assertSee("console.warn('[Location]'", false);
});
