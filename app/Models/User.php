<?php
namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'google_id', 'avatar', 'role', 'google_avatar',
        'phone', 'location', 'bio',
        'preferences', 'interests', 'experience_level', 'availability', 'available_dates',
        'latitude', 'longitude', 'preferred_radius', 'primary_priority',
        'onboarding_completed_at'
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected $appends = ['avatar_url'];

    protected $casts = [
        'email_verified_at'       => 'datetime',
        'onboarding_completed_at' => 'datetime',
        'password'                => 'hashed',
        'latitude'          => 'float',
        'longitude'         => 'float',
        'preferred_radius'        => 'float',
        'available_dates'         => 'array',
    ];

    // RELATIONSHIPS
    public function organizedEvents()
    {
        return $this->hasMany(Event::class, 'organizer_id');
    }

    public function volunteeringEvents()
    {
        return $this->belongsToMany(Event::class, 'event_volunteers', 'volunteer_id', 'event_id')
                    ->wherePivot('status', 'registered')
                    ->withPivot('status', 'hours_volunteered')
                    ->withTimestamps();
    }

    // NEW: Unfiltered relationship for history
    public function allVolunteeringEvents()
    {
        return $this->belongsToMany(Event::class, 'event_volunteers', 'volunteer_id', 'event_id')
                    ->withPivot('status', 'hours_volunteered')
                    ->withTimestamps();
    }

    public function volunteerRegistrations()
    {
        return $this->hasMany(EventVolunteer::class, 'volunteer_id');
    }

    public function audits()
    {
        return $this->hasMany(Audit::class);
    }

    // MESSAGING RELATIONSHIPS
    public function conversations()
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
            ->withPivot('last_read_at', 'is_admin')
            ->withTimestamps()
            ->orderByDesc('updated_at');
    }

    public function sentMessages()
    {
        return $this->hasMany(Message::class);
    }

    public function userNotifications()
    {
        return $this->hasMany(UserNotification::class);
    }

    // NEW: Organizer Verification Relationship
    public function organizerVerification()
    {
        return $this->hasOne(OrganizerVerification::class);
    }

    public function organizerPermits()
    {
        return $this->hasMany(OrganizerPermit::class);
    }

    public function latestPermit()
    {
        return $this->hasOne(OrganizerPermit::class)->latestOfMany();
    }

    // CLEAN ROLE SYSTEM - ONLY 2 ROLES: Organizer (verified) and Volunteer
    // No admin role needed - verification is automated
    public function isAdmin(): bool
    {
        return false;
    }

    // UPDATED: Organizer status based on verification system
    public function isOrganizer(): bool
    {
        return $this->isVerifiedOrganizer() || $this->hasPendingVerification();
    }

    public function isVerifiedOrganizer(): bool
    {
        return $this->organizerVerification()->where('status', 'approved')->exists();
    }

    public function hasPendingVerification(): bool
    {
        return $this->organizerVerification()->where('status', 'pending')->exists();
    }

    public function hasRejectedVerification(): bool
    {
        return $this->organizerVerification()->where('status', 'rejected')->exists();
    }

    public function hasPermitExemption(): bool
    {
        return $this->organizerVerification()
            ->where('status', 'approved')
            ->where('permit_exempt', true)
            ->exists();
    }

    public function hasValidVerifiedPermit(): bool
    {
        $today = Carbon::today(config('app.timezone'))->toDateString();

        return $this->organizerPermits()
            ->where('status', OrganizerPermit::STATUS_VERIFIED)
            ->whereDate('permit_expiration_date', '>=', $today)
            ->exists();
    }

    public function hasPendingPermit(): bool
    {
        return $this->organizerPermits()
            ->whereIn('status', [
                OrganizerPermit::STATUS_PENDING,
                OrganizerPermit::STATUS_UNDER_REVIEW,
            ])
            ->exists();
    }

    public function canCreateEvents(): bool
    {
        return $this->isVerifiedOrganizer()
            && ($this->hasPermitExemption() || $this->hasValidVerifiedPermit());
    }

    public function needsOnboarding(): bool
    {
        return is_null($this->onboarding_completed_at);
    }

    public function hasPreferenceSignal(): bool
    {
        return filled($this->preferences) || filled($this->interests);
    }

    /**
     * Return valid, unique, ascending Y-m-d date strings from available_dates.
     *
     * @return array<int, string>
     */
    public function normalizedAvailableDates(): array
    {
        $raw = $this->available_dates;

        if (! is_array($raw)) {
            return [];
        }

        $tz = config('app.timezone');
        $valid = [];

        foreach ($raw as $entry) {
            if (! is_string($entry)) {
                continue;
            }

            $trimmed = trim($entry);
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
                continue;
            }

            $parsed = Carbon::createFromFormat('Y-m-d', $trimmed, $tz);
            if (! $parsed || $parsed->format('Y-m-d') !== $trimmed) {
                continue;
            }

            $valid[$trimmed] = $trimmed;
        }

        $dates = array_values($valid);
        sort($dates);

        return $dates;
    }

    /**
     * Return normalized available dates that are today or in the future (app timezone).
     *
     * @return array<int, string>
     */
    public function futureAvailableDates(): array
    {
        $today = Carbon::now(config('app.timezone'))->toDateString();

        return array_values(array_filter(
            $this->normalizedAvailableDates(),
            fn (string $date): bool => $date >= $today
        ));
    }

    public function hasValidFutureAvailableDates(): bool
    {
        return count($this->futureAvailableDates()) > 0;
    }

    /**
     * Return the recommendation-required profile fields that are still incomplete.
     *
     * Matches the inputs consumed by ContentBasedFilteringService:
     * preferences/interests, coordinates, preferred_radius, available dates, and time range.
     *
     * @return array<string, string>
     */
    public function missingRecommendationProfileFields(): array
    {
        $missing = [];

        if (! $this->hasPreferenceSignal()) {
            $missing['preferences'] = 'Preferred activities or interests';
        }

        if ($this->latitude === null || $this->longitude === null) {
            $missing['location'] = 'Location on the map';
        }

        if ($this->preferred_radius === null || (float) $this->preferred_radius <= 0) {
            $missing['preferred_radius'] = 'Maximum travel distance';
        }

        if (! $this->hasValidFutureAvailableDates()) {
            $missing['available_dates'] = 'Available dates';
        }

        $availability = (string) ($this->availability ?? '');
        $hasTimeRange = preg_match(
            '/\d{1,2}(?::\d{2})?\s*(?:am|pm)\s*(?:to|-|–)\s*\d{1,2}(?::\d{2})?\s*(?:am|pm)/i',
            $availability
        ) === 1;

        if (! $hasTimeRange) {
            $missing['available_time_range'] = 'Available time range';
        }

        return $missing;
    }

    public function hasCompletedRecommendationProfile(): bool
    {
        return empty($this->missingRecommendationProfileFields());
    }

    // CLEAN STATS METHODS
    public function getVolunteerStats(): array
    {
        // Count ALL events this volunteer has joined (registered OR already attended)
        $joinedEventIds = $this->volunteerRegistrations()
            ->whereIn('status', ['registered', 'attended'])
            ->pluck('event_id');

        // Count upcoming events (still registered, active, in the future)
        $upcomingEventsCount = Event::whereIn('id',
                $this->volunteerRegistrations()
                    ->where('status', 'registered')
                    ->pluck('event_id')
            )
            ->where('status', 'active')
            ->where('date', '>=', now())
            ->count();

        // Count hours for all attended events whose date has already passed.
        // This works even if the organizer forgot to officially "end" the event,
        // so the event status may still be "active" instead of "completed".
        $certifiedHours = $this->volunteerRegistrations()
            ->where('status', 'attended')
            ->whereHas('event', fn($q) => $q->where('date', '<', now()))
            ->sum('hours_volunteered');

        return [
            'total_volunteers' => $joinedEventIds->count(),
            'upcoming_events'  => $upcomingEventsCount,
            'total_hours'      => $certifiedHours,
        ];
    }

   public function getOrganizerStats(): array
        {
            $totalVolunteers = EventVolunteer::whereIn('event_id', $this->organizedEvents()->pluck('id'))
                ->where('status', 'registered')
                ->count();

            $upcomingEvents = $this->organizedEvents()
                ->where('status', 'active')
                ->where('date', '>=', now())
                ->count();

            return [
                'total_volunteers' => $totalVolunteers,
                'upcoming_events' => $upcomingEvents,
                'total_hours' => 0, // Organizers don't track personal hours
             ];
         }

    // MESSAGING HELPER METHODS
    public function getTotalUnreadMessagesCount(): int
    {
        $count = 0;
        foreach ($this->conversations as $conversation) {
            $count += $conversation->getUnreadCount($this);
        }
        return $count;
    }

    public function getDirectConversationWith(User $otherUser): ?Conversation
    {
        return $this->conversations()
            ->where('type', 'direct')
            ->whereHas('participants', function ($query) use ($otherUser) {
                $query->where('user_id', $otherUser->id);
            })
            ->first();
    }

    /**
     * Get the user's avatar URL (Accessor: $user->avatar_url)
     */
    public function getAvatarUrlAttribute(): string
    {
        $avatar = $this->avatar ?? $this->google_avatar;

        if (!$avatar || str_starts_with($avatar, 'php') || str_contains($avatar, 'tmp')) {
            return asset('images/default-avatar.svg');
        }

        if (str_starts_with($avatar, 'http://') || str_starts_with($avatar, 'https://')) {
            return $avatar;
        }

        $path = str_starts_with($avatar, 'storage/') ? $avatar : 'storage/' . $avatar;
        return asset($path);
    }
}