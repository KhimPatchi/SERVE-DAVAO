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
     * Canonical fixed volunteer activities in display/storage order (label => emoji).
     *
     * @var array<string, string>
     */
    public const FIXED_ACTIVITIES = [
        'Tree Planting'              => '🌳',
        'Community Clean-Up'         => '🧹',
        'Animal Welfare'             => '🐾',
        'Education & Tutoring'       => '📚',
        'Food Distribution'          => '🍱',
        'Coastal Clean-Up'           => '🌊',
        'Environmental Conservation' => '♻️',
        'Charity & Donation Drives'  => '❤️',
        'Health Outreach'            => '🩺',
        'Community Development'      => '🏘️',
        'Disaster Relief'            => '🚨',
        'Community Gardening'        => '🌱',
    ];

    /**
     * Matching & synonym keywords for each canonical activity.
     * Used for both lazy legacy auto-mapping and CBF recommendation expansion.
     *
     * @var array<string, array<int, string>>
     */
    public const ACTIVITY_KEYWORDS = [
        'Tree Planting' => [
            'tree', 'trees', 'planting', 'plant', 'reforestation', 'seedling', 'seedlings',
        ],
        'Community Clean-Up' => [
            'clean', 'cleanup', 'clean-up', 'cleaning', 'litter', 'sanitation',
        ],
        'Animal Welfare' => [
            'animal', 'animals', 'pet', 'pets', 'stray', 'rescue', 'shelter', 'wildlife',
        ],
        'Education & Tutoring' => [
            'education', 'educational', 'teaching', 'teach', 'teacher', 'tutoring',
            'tutor', 'tutorial', 'literacy', 'mentoring', 'school', 'student',
            'students', 'learning',
        ],
        'Food Distribution' => [
            'food', 'feeding', 'feed', 'meal', 'meals', 'nutrition', 'hunger',
            'distribute', 'distribution', 'grocery', 'groceries',
        ],
        'Coastal Clean-Up' => [
            'coastal', 'coast', 'beach', 'shoreline', 'shore', 'ocean', 'sea',
            'marine', 'river', 'cleanup', 'clean',
        ],
        'Environmental Conservation' => [
            'environment', 'environmental', 'conservation', 'recycling', 'recycle',
            'climate', 'sustainability', 'nature', 'ecology', 'waste',
        ],
        'Charity & Donation Drives' => [
            'charity', 'donation', 'donations', 'donate', 'fundraising', 'drive', 'drives',
        ],
        'Health Outreach' => [
            'health', 'medical', 'medicine', 'clinic', 'wellness', 'vaccination',
            'vaccine', 'nursing', 'doctor', 'first aid', 'first', 'aid',
        ],
        'Community Development' => [
            'community', 'development', 'livelihood', 'leadership', 'civic',
            'neighborhood', 'barangay',
        ],
        'Disaster Relief' => [
            'disaster', 'relief', 'emergency', 'calamity', 'evacuation',
            'typhoon', 'flood', 'crisis',
        ],
        'Community Gardening' => [
            'gardening', 'garden', 'urban gardening', 'composting', 'seed',
            'seeds', 'vegetable', 'vegetables',
        ],
    ];

    /**
     * Ordered legacy-mapping rules (most specific first) so coastal/beach maps
     * before generic cleanup, and specific community-* activities map before
     * bare "community".
     *
     * @var array<int, array{activity: string, terms: array<int, string>}>
     */
    private const LEGACY_MATCH_RULES = [
        [
            'activity' => 'Coastal Clean-Up',
            'terms'    => ['coastal', 'coast', 'beach', 'shoreline', 'shore', 'ocean', 'sea', 'marine', 'river'],
        ],
        [
            'activity' => 'Community Gardening',
            'terms'    => ['urban gardening', 'community gardening', 'gardening', 'garden', 'composting', 'vegetable', 'vegetables'],
        ],
        [
            'activity' => 'Tree Planting',
            'terms'    => ['tree planting', 'reforestation', 'seedling', 'seedlings', 'tree', 'trees', 'planting', 'plant'],
        ],
        [
            'activity' => 'Community Clean-Up',
            'terms'    => ['community clean-up', 'community cleanup', 'clean up', 'clean-up', 'cleanup', 'cleaning', 'clean', 'litter', 'sanitation'],
        ],
        [
            'activity' => 'Animal Welfare',
            'terms'    => ['animal', 'animals', 'pet', 'pets', 'stray', 'rescue', 'shelter', 'wildlife'],
        ],
        [
            'activity' => 'Education & Tutoring',
            'terms'    => ['education', 'educational', 'teaching', 'teach', 'teacher', 'tutoring', 'tutor', 'tutorial', 'literacy', 'mentoring', 'school', 'student', 'students', 'learning'],
        ],
        [
            'activity' => 'Food Distribution',
            'terms'    => ['food', 'feeding', 'feed', 'meal', 'meals', 'nutrition', 'hunger', 'distribute', 'distribution', 'grocery', 'groceries'],
        ],
        [
            'activity' => 'Environmental Conservation',
            'terms'    => ['environment', 'environmental', 'conservation', 'recycling', 'recycle', 'climate', 'sustainability', 'nature', 'ecology', 'waste'],
        ],
        [
            'activity' => 'Charity & Donation Drives',
            'terms'    => ['charity', 'donation', 'donations', 'donate', 'fundraising', 'drive', 'drives'],
        ],
        [
            'activity' => 'Health Outreach',
            'terms'    => ['first aid', 'health', 'medical', 'medicine', 'clinic', 'wellness', 'vaccination', 'vaccine', 'nursing', 'doctor'],
        ],
        [
            'activity' => 'Disaster Relief',
            'terms'    => ['disaster', 'relief', 'emergency', 'calamity', 'evacuation', 'typhoon', 'flood', 'crisis'],
        ],
        [
            'activity' => 'Community Development',
            'terms'    => ['community', 'development', 'livelihood', 'leadership', 'civic', 'neighborhood', 'barangay'],
        ],
    ];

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

    /**
     * Return the fixed activity list for UI rendering.
     *
     * @return array<int, array{label: string, emoji: string}>
     */
    public function fixedActivities(): array
    {
        $list = [];
        foreach (self::FIXED_ACTIVITIES as $label => $emoji) {
            $list[] = [
                'label' => $label,
                'emoji' => $emoji,
            ];
        }

        return $list;
    }

    /**
     * Parse raw saved/old preferences lazily for the picker UI.
     * Canonical labels and legacy keywords map to selected fixed chips;
     * unrecognized entries remain in custom text.
     *
     * @return array{selected: array<int, string>, custom: array<int, string>}
     */
    public function parsePreferencesForPicker(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return ['selected' => [], 'custom' => []];
        }

        $selectedMap = [];
        $customMap = [];

        foreach (explode(',', $raw) as $part) {
            $cleaned = $this->stripEmojis($part);
            if ($cleaned === '') {
                continue;
            }

            $canonical = $this->matchCanonicalActivity($cleaned) ?? $this->mapLegacyActivity($cleaned);
            if ($canonical !== null) {
                $selectedMap[$canonical] = $canonical;
                continue;
            }

            $lower = strtolower($cleaned);
            if (! isset($customMap[$lower])) {
                $customMap[$lower] = $cleaned;
            }
        }

        return [
            'selected' => $this->sortCanonicalActivities(array_values($selectedMap)),
            'custom'   => array_values($customMap),
        ];
    }

    /**
     * Normalize a submitted preferences string for storage:
     * strips emojis, maps canonical fixed labels (including emoji variants)
     * to plain names in canonical order, keeps custom entries after,
     * dedupes case-insensitively, and joins with ", ".
     */
    public function normalizePreferencesString(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $fixedMap = [];
        $customMap = [];

        foreach (explode(',', $raw) as $part) {
            $cleaned = $this->stripEmojis($part);
            if ($cleaned === '') {
                continue;
            }

            $canonical = $this->matchCanonicalActivity($cleaned);
            if ($canonical !== null) {
                $fixedMap[$canonical] = $canonical;
                continue;
            }

            $lower = strtolower($cleaned);
            if (! isset($customMap[$lower])) {
                $customMap[$lower] = $cleaned;
            }
        }

        $ordered = array_merge(
            $this->sortCanonicalActivities(array_values($fixedMap)),
            array_values($customMap)
        );

        return empty($ordered) ? null : implode(', ', $ordered);
    }

    /**
     * Expand canonical activities present in a user's saved preferences string
     * into their matching synonym keywords for recommendation scoring.
     */
    public function expandCanonicalKeywords(?string $raw): string
    {
        if ($raw === null || trim($raw) === '') {
            return '';
        }

        $keywords = [];

        foreach (explode(',', $raw) as $part) {
            $cleaned = $this->stripEmojis($part);
            if ($cleaned === '') {
                continue;
            }

            $canonical = $this->matchCanonicalActivity($cleaned);
            if ($canonical !== null && isset(self::ACTIVITY_KEYWORDS[$canonical])) {
                foreach (self::ACTIVITY_KEYWORDS[$canonical] as $kw) {
                    $keywords[$kw] = $kw;
                }
            }
        }

        return implode(' ', array_values($keywords));
    }

    private function stripEmojis(string $value): string
    {
        $stripped = preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE00}-\x{FE0F}\x{200D}]+/u', '', $value) ?? $value;

        return preg_replace('/\s+/', ' ', trim($stripped)) ?? trim($stripped);
    }

    private function matchCanonicalActivity(string $cleaned): ?string
    {
        $lower = strtolower($cleaned);

        foreach (array_keys(self::FIXED_ACTIVITIES) as $canonical) {
            if (strtolower($canonical) === $lower) {
                return $canonical;
            }
        }

        return null;
    }

    private function mapLegacyActivity(string $cleaned): ?string
    {
        $lower = strtolower($cleaned);

        foreach (self::LEGACY_MATCH_RULES as $rule) {
            foreach ($rule['terms'] as $term) {
                $pattern = '/\b' . preg_quote($term, '/') . '\b/i';
                if (preg_match($pattern, $lower) === 1) {
                    return $rule['activity'];
                }
            }
        }

        return null;
    }

    /**
     * @param array<int, string> $activities
     * @return array<int, string>
     */
    private function sortCanonicalActivities(array $activities): array
    {
        $order = array_keys(self::FIXED_ACTIVITIES);

        usort($activities, fn (string $a, string $b) => array_search($a, $order, true) <=> array_search($b, $order, true));

        return $activities;
    }
}
