<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventVolunteer;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class PreferenceService
{
    /**
     * Stop words and generic event/platform filler words removed when shortening
     * preference keywords extracted from event title and description.
     *
     * @var array<int, string>
     */
    private const FILLER_WORDS = [
        'the', 'a', 'an', 'and', 'or', 'but', 'for', 'of', 'in', 'on', 'at', 'to',
        'with', 'by', 'from', 'as', 'into', 'our', 'your', 'their', 'all', 'is', 'are',
        'be', 'program', 'programs', 'event', 'events', 'volunteer', 'volunteers',
        'volunteering', 'activity', 'activities', 'community', 'service', 'services',
        'project', 'projects', 'initiative', 'initiatives', 'outreach', 'drive', 'drives',
        'campaign', 'campaigns', 'session', 'sessions', 'workshop', 'workshops',
        'training', 'assistance', 'support', 'work', 'help', 'helping', 'join',
        'needed', 'preferred', 'skill', 'skills', 'basic', 'general', 'various',
        'local', 'davao', 'city', 'philippines', 'people', 'individuals', 'others',
        'will', 'would', 'can', 'could', 'should', 'may', 'might', 'must',
        'please', 'bring', 'wear', 'need', 'needs', 'participants',
        'participant', 'attendees', 'register', 'registration', 'venue', 'date',
        'time', 'day', 'days', 'today', 'tomorrow', 'welcome', 'come', 'us',
        'you', 'we', 'they', 'this', 'that', 'these', 'those', 'have', 'has',
        'had', 'do', 'does', 'did', 'not', 'no', 'so', 'if', 'then', 'than',
        'also', 'more', 'most', 'some', 'any', 'each', 'every', 'about',
        'over', 'under', 'after', 'before', 'during', 'through', 'between',
        'where', 'when', 'who', 'what', 'why', 'how',
    ];

    /**
     * Get popular preference tags from active volunteer events on the platform.
     *
     * @param int $limit Maximum number of tags to return
     */
    public function getPopularTags($limit = 20): Collection
    {
        $allTags = Cache::remember('popular_preference_tags', 3600, function () {
            $counts = Event::active()
                ->get(['title', 'description'])
                ->flatMap(fn (Event $event) => $this->extractEventKeywords($event))
                ->countBy()
                ->sortBy(fn ($count, $tag) => [-$count, $tag]);

            if ($counts->isEmpty()) {
                return collect();
            }

            $maxCount = max(1, (int) $counts->max());

            return $counts->map(function ($count, $tag) use ($maxCount) {
                return [
                    'name'        => ucwords($tag),
                    'event_count' => $count,
                    'popularity'  => round(($count / $maxCount) * 100, 0),
                ];
            })->values();
        });

        return $allTags->take($limit)->values();
    }

    /**
     * Get all unique categories from active events.
     */
    public function getCategories(): Collection
    {
        return Cache::remember('event_categories', 3600, function () {
            $stopWords = ['the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'event', 'program', 'drive'];

            return Event::active()
                ->get()
                ->flatMap(function ($event) {
                    if (! $event->title) {
                        return [];
                    }

                    return preg_split('/\s+/', strtolower($event->title)) ?: [];
                })
                ->filter(fn ($word) => ! in_array($word, $stopWords, true) && strlen($word) > 3)
                ->countBy()
                ->sortDesc()
                ->take(10)
                ->keys();
        });
    }

    /**
     * Get suggested preferences for a user based on events they have joined.
     *
     * @param int $userId
     */
    public function getSuggestedPreferences($userId): Collection
    {
        $existingKeywords = collect();
        $user = User::find($userId);
        if ($user && filled($user->preferences)) {
            $existingKeywords = $this->extractKeywords((string) $user->preferences);
        }

        $joinedEventIds = EventVolunteer::where('volunteer_id', $userId)
            ->whereIn('status', ['registered', 'attended'])
            ->pluck('event_id');
        $joinedEvents = Event::whereIn('id', $joinedEventIds)->get(['title', 'description']);

        return $joinedEvents
            ->flatMap(fn (Event $event) => $this->extractEventKeywords($event))
            ->reject(fn ($tag) => $existingKeywords->contains($tag))
            ->countBy()
            ->sortBy(fn ($count, $tag) => [-$count, $tag])
            ->take(5)
            ->keys()
            ->map(fn ($tag) => ucwords($tag))
            ->values();
    }

    /**
     * Extract normalized preference keywords from an event's title and description.
     */
    private function extractEventKeywords(Event $event): Collection
    {
        return $this->extractKeywords((string) $event->title)
            ->merge($this->extractKeywords((string) $event->description))
            ->unique()
            ->values();
    }

    /**
     * Split raw comma/conjunction-separated text into short, consistent lowercase keywords.
     */
    public function extractKeywords(string $rawText): Collection
    {
        if (trim($rawText) === '') {
            return collect();
        }

        $segments = preg_split('/\s*(?:,|;|\/|\||&|\.|!|\?|:|\band\b|\r?\n)\s*/i', $rawText) ?: [];

        return collect($segments)
            ->map(fn ($segment) => $this->normalizeKeyword($segment))
            ->filter()
            ->unique()
            ->values();
    }

    /**
     * Normalize and shorten a single preference phrase while preserving meaning.
     */
    public function normalizeKeyword(string $raw): ?string
    {
        $cleaned = strtolower(trim($raw));
        $cleaned = preg_replace('/[^a-z0-9\s-]/', ' ', $cleaned) ?? '';
        $cleaned = str_replace('-', ' ', $cleaned);
        $cleaned = preg_replace('/\s+/', ' ', trim($cleaned)) ?? '';

        if ($cleaned === '') {
            return null;
        }

        $words = array_values(array_filter(
            explode(' ', $cleaned),
            fn ($word) => $word !== '' && strlen($word) > 1 && ! in_array($word, self::FILLER_WORDS, true)
        ));

        if (empty($words)) {
            return null;
        }

        if (count($words) >= 3) {
            $words = str_ends_with($words[0], 'ing')
                ? [$words[0]]
                : array_slice($words, 0, 2);
        }

        $normalized = implode(' ', $words);

        return strlen($normalized) > 1 ? $normalized : null;
    }

    /**
     * Clear preference tags cache.
     * Call this when new events are created or updated.
     */
    public function clearCache(): void
    {
        Cache::forget('popular_preference_tags');
        Cache::forget('event_categories');
    }
}
