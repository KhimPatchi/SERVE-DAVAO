<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use App\Models\EventVolunteer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use App\Services\CloudinaryService;

class EventService
{
  public function createEvent(array $data, User $organizer): Event
{
    // Verify user can create events (verified organizers only)
    if (!$organizer->canCreateEvents()) {
        throw new \Exception('You are not authorized to create events. Please become a verified organizer first.');
    }

    // Handle image upload if present
    $imagePath = null;
    if (isset($data['event_image']) && $data['event_image']) {
        // Upload to Cloudinary for persistent cloud storage
        $cloudinary = app(CloudinaryService::class);
        $imagePath  = $cloudinary->upload($data['event_image'], 'events');
    }

    // Date and time are now already combined from the Request
    // $data['date'] now contains the full datetime string

    // All events from verified organizers are active immediately
    $status = 'active';

    // FIX: Get fresh user data to ensure we have the correct name
    $freshOrganizer = User::find($organizer->id);

    $event = Event::create([
        'title'               => $data['title'],
        'description'         => $data['description'],
        'image'               => $imagePath,
        'date'                => $data['date'],
        'end_time'            => $data['end_time'] ?? null,
        'location'            => $data['location'],
        'latitude'            => $data['latitude'] ?? null,
        'longitude'           => $data['longitude'] ?? null,
        'target_radius'       => $data['target_radius'] ?? null,
        'required_volunteers' => $data['required_volunteers'],
        'organizer_id'        => $freshOrganizer->id,
        'organizer_name'      => $freshOrganizer->name,
        'current_volunteers'  => 0,
        'status'              => $status,
    ]);

    // Invalidate the TF-IDF corpus cache and preference tag cache so new event keywords are indexed
    Cache::forget('tfidf_idf_dictionary');
    app(PreferenceService::class)->clearCache();

    return $event;
}

public function updateEvent(Event $event, array $data): bool
{
    // Handle image upload if a new one is provided
    if (isset($data['event_image']) && $data['event_image']) {
        // Delete old image from Cloudinary if it exists
        if ($event->image) {
            $cloudinary = app(CloudinaryService::class);
            $cloudinary->delete($event->image);
        }
        // Upload the new image to Cloudinary
        $cloudinary      = app(CloudinaryService::class);
        $data['image']   = $cloudinary->upload($data['event_image'], 'events');
    }

    // Filter out the event_image from the data array as it's not a column
    unset($data['event_image']);

    $updated = $event->update($data);

    Cache::forget('tfidf_idf_dictionary');
    app(PreferenceService::class)->clearCache();

    return $updated;
}

/**
 * Capture raw and display values of trackable event fields in the app timezone.
 */
public function captureUpdateSnapshot(Event $event): array
{
    $tz      = config('app.timezone');
    $date    = $event->date ? $event->date->copy()->setTimezone($tz) : null;
    $endTime = $event->end_time ? $event->end_time->copy()->setTimezone($tz) : null;

    return [
        'title'               => (string) $event->title,
        'description'         => (string) $event->description,
        'calendar_date'       => $date?->format('Y-m-d'),
        'date_display'        => $date?->format('M d, Y') ?? 'Not set',
        'start_time'          => $date?->format('H:i'),
        'start_time_display'  => $date?->format('g:i A') ?? 'Not set',
        'end_time'            => $endTime?->format('H:i'),
        'end_time_display'    => $endTime?->format('g:i A') ?? 'Not set',
        'location'            => (string) $event->location,
        'latitude'            => $event->latitude !== null ? round((float) $event->latitude, 7) : null,
        'longitude'           => $event->longitude !== null ? round((float) $event->longitude, 7) : null,
        'target_radius'       => $event->target_radius !== null ? round((float) $event->target_radius, 2) : null,
        'required_volunteers' => (int) $event->required_volunteers,
        'image'               => $event->image,
    ];
}

/**
 * Compare two event snapshots and return labeled change entries.
 *
 * @return array<int, array{field: string, label: string, old: string, new: string}>
 */
public function detectUpdateChanges(array $old, array $new, bool $imageUploaded = false): array
{
    $changes = [];

    if ($old['title'] !== $new['title']) {
        $changes[] = [
            'field' => 'title',
            'label' => 'Event title',
            'old'   => $old['title'],
            'new'   => $new['title'],
        ];
    }

    if ($old['description'] !== $new['description']) {
        $changes[] = [
            'field' => 'description',
            'label' => 'Description',
            'old'   => $old['description'],
            'new'   => $new['description'],
        ];
    }

    if ($old['calendar_date'] !== $new['calendar_date']) {
        $changes[] = [
            'field' => 'date',
            'label' => 'Event date',
            'old'   => $old['date_display'],
            'new'   => $new['date_display'],
        ];
    }

    if ($old['start_time'] !== $new['start_time']) {
        $changes[] = [
            'field' => 'start_time',
            'label' => 'Start time',
            'old'   => $old['start_time_display'],
            'new'   => $new['start_time_display'],
        ];
    }

    if ($old['end_time'] !== $new['end_time']) {
        $changes[] = [
            'field' => 'end_time',
            'label' => 'End time',
            'old'   => $old['end_time_display'],
            'new'   => $new['end_time_display'],
        ];
    }

    if ($old['location'] !== $new['location']) {
        $changes[] = [
            'field' => 'location',
            'label' => 'Location',
            'old'   => $old['location'],
            'new'   => $new['location'],
        ];
    }

    if ($old['latitude'] !== $new['latitude'] || $old['longitude'] !== $new['longitude']) {
        $formatCoords = fn (?float $lat, ?float $lng): string => ($lat !== null && $lng !== null)
            ? "{$lat}, {$lng}"
            : 'Not set';

        $changes[] = [
            'field' => 'coordinates',
            'label' => 'Location coordinates',
            'old'   => $formatCoords($old['latitude'], $old['longitude']),
            'new'   => $formatCoords($new['latitude'], $new['longitude']),
        ];
    }

    if ($old['target_radius'] !== $new['target_radius']) {
        $formatRadius = function (?float $radius): string {
            if ($radius === null) {
                return 'Not set';
            }

            $formatted = fmod($radius, 1.0) === 0.0 ? (string) (int) $radius : (string) $radius;

            return $formatted . ' km';
        };

        $changes[] = [
            'field' => 'target_radius',
            'label' => 'Target radius',
            'old'   => $formatRadius($old['target_radius']),
            'new'   => $formatRadius($new['target_radius']),
        ];
    }

    if ($old['required_volunteers'] !== $new['required_volunteers']) {
        $changes[] = [
            'field' => 'required_volunteers',
            'label' => 'Required volunteers',
            'old'   => (string) $old['required_volunteers'],
            'new'   => (string) $new['required_volunteers'],
        ];
    }

    if ($imageUploaded) {
        $changes[] = [
            'field' => 'image',
            'label' => 'Event image',
            'old'   => $old['image'] ? 'Previous image' : 'None',
            'new'   => 'Updated',
        ];
    }

    return $changes;
}
    public function getUserVolunteerStats(User $user): array
    {
        // Use the User model's existing stats methods
        if ($user->isVerifiedOrganizer()) {
            return $user->getOrganizerStats();
        } else {
            return $user->getVolunteerStats();
        }
    }
    public function getAvailableEvents()
    {
        return Event::with('organizer')
            ->active() // Use the new scope
            ->whereColumn('current_volunteers', '<', 'required_volunteers')
            ->orderBy('date', 'asc')
            ->paginate(10);
    }

    public function getAllAvailableEventsCollection()
    {
        return Event::with('organizer')
            ->active() // Use the new scope
            ->whereColumn('current_volunteers', '<', 'required_volunteers')
            ->orderBy('date', 'asc')
            ->get();
    }

    public function getAllEventsForPublic()
    {
        return Event::with('organizer')
            ->active() // Use the new scope - only shows future active events
            ->orderBy('date', 'asc')
            ->paginate(10);
    }

    public function getAllEventsForAdmin()
    {
        return Event::with('organizer')
            ->latest()
            ->paginate(15);
    }

    public function getCompletedEvents()
    {
        return Event::with('organizer')
            ->completed() // Use the new completed scope
            ->latest()
            ->paginate(10);
    }

    // ... rest of your existing methods remain the same ...

    public function getEventStatistics(): array
    {
        return [
            'total_events' => Event::count(),
            'active_events' => Event::active()->count(),
            'pending_events' => Event::pending()->count(),
            'completed_events' => Event::completed()->count(),
            'cancelled_events' => Event::where('status', 'rejected')->count(),
        ];
    }   

    // NEW: Manual status update method
    public function updateEventStatus(Event $event): bool
    {
        return $event->updateStatusBasedOnDates();
    }
}