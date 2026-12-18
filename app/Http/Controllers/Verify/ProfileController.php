<?php

namespace App\Http\Controllers\Verify;

use App\Http\Controllers\Controller;
use App\Rules\ValidAvailabilityWindow;
use App\Services\ContentBasedFilteringService;
use App\Services\PreferenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    protected $preferenceService;
    protected ContentBasedFilteringService $cbfService;

    public function __construct(PreferenceService $preferenceService, ContentBasedFilteringService $cbfService)
    {
        $this->preferenceService = $preferenceService;
        $this->cbfService = $cbfService;
    }

    /**
     * Display the user's profile form.
     */
    public function edit()
    {
        $user = Auth::user();
        $popularTags = $this->preferenceService->getPopularTags(20);
        $suggestedPreferences = $this->preferenceService->getSuggestedPreferences($user->id);

        if ($user->isVerifiedOrganizer()) {
            $eventsCount = $user->organizedEvents()->count();
            $hoursVolunteered = 0.0;
        } else {
            $volunteerStats = $user->getVolunteerStats();
            $eventsCount = (int) ($volunteerStats['total_volunteers'] ?? 0);
            $hoursVolunteered = (float) ($volunteerStats['total_hours'] ?? 0);
        }

        $formattedHours = rtrim(rtrim(number_format($hoursVolunteered, 2, '.', ''), '0'), '.') . 'h';

        return view('profile.edit', [
            'user'                 => $user,
            'popularTags'          => $popularTags,
            'suggestedPreferences' => $suggestedPreferences,
            'eventsCount'          => $eventsCount,
            'hoursVolunteered'     => $hoursVolunteered,
            'formattedHours'       => $formattedHours,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(Request $request)
    {
        \Illuminate\Support\Facades\Log::info('Profile Update Request:', $request->all());
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            // Add missing fields
            'phone' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:255',
            'bio' => 'nullable|string|max:1000',
            // Volunteer preferences (optional)
            'preferences' => 'nullable|string|max:1000',
            'interests' => 'nullable|string|max:500',
            'experience_level' => 'nullable|in:beginner,intermediate,advanced',
            'availability' => ['nullable', 'string', 'max:255', new ValidAvailabilityWindow],
            'available_dates' => ['nullable', 'array', 'max:365'],
            'available_dates.*' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'distinct'],
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'preferred_radius' => 'nullable|numeric|min:1|max:100',
            'primary_priority' => 'nullable|in:availability,interests,location'
        ], $this->availableDatesMessages());

        $this->applyAvailableDatesInput($request, $validated);
        $this->applyNormalizedPreferencesInput($request, $validated);

        $user->update($validated);

        return redirect()->route('profile.edit')->with('success', 'Profile updated successfully!');
    }

    /**
     * Show preferences edit form
     */
    public function editPreferences()
    {
        $popularTags = $this->preferenceService->getPopularTags(30);
        $suggestedPreferences = $this->preferenceService->getSuggestedPreferences(auth()->id());

        return view('profile.preferences', [
            'user' => auth()->user(),
            'popularTags' => $popularTags,
            'suggestedPreferences' => $suggestedPreferences
        ]);
    }

    /**
     * Update volunteer preferences
     */
    public function updatePreferences(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:255',
            'bio' => 'nullable|string|max:1000',
            'preferences' => 'nullable|string|max:1000',
            'interests' => 'nullable|string|max:500',
            'experience_level' => 'nullable|in:beginner,intermediate,advanced',
            'availability' => ['nullable', 'string', 'max:255', new ValidAvailabilityWindow],
            'available_dates' => ['nullable', 'array', 'max:365'],
            'available_dates.*' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'distinct'],
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'preferred_radius' => 'nullable|numeric|min:1|max:100',
            'primary_priority' => 'nullable|in:availability,interests,location'
        ], $this->availableDatesMessages());

        $this->applyAvailableDatesInput($request, $validated);
        $this->applyNormalizedPreferencesInput($request, $validated);

        auth()->user()->update($validated);

        // Clear the cached IDF dictionary so the next recommendation run
        // immediately reflects the newly saved preferences.
        $this->cbfService->clearIdfCache();

        return redirect()->back()->with('success', 'Your preferences have been updated! 🎯');
    }

    /**
     * Get popular preference tags (API endpoint)
     */
    public function getPopularTags()
    {
        $tags = $this->preferenceService->getPopularTags(20);

        return response()->json([
            'success' => true,
            'tags' => $tags
        ]);
    }

    /**
     * Normalize available_dates when submitted, or preserve existing DB dates when omitted.
     */
    private function applyAvailableDatesInput(Request $request, array &$validated): void
    {
        if ($request->has('available_dates')) {
            $validated['available_dates'] = collect($validated['available_dates'] ?? [])
                ->unique()
                ->sort()
                ->values()
                ->all();
        } else {
            unset($validated['available_dates']);
        }
    }

    /**
     * Normalize submitted preferences when present, or leave existing DB value untouched when omitted.
     */
    private function applyNormalizedPreferencesInput(Request $request, array &$validated): void
    {
        if ($request->has('preferences')) {
            $validated['preferences'] = $this->preferenceService->normalizePreferencesString($validated['preferences'] ?? null);
        } else {
            unset($validated['preferences']);
        }
    }

    /**
     * @return array<string, string>
     */
    private function availableDatesMessages(): array
    {
        return [
            'available_dates.*.date_format'    => 'Each selected date must be in YYYY-MM-DD format.',
            'available_dates.*.after_or_equal' => 'Selected dates cannot be in the past.',
            'available_dates.*.distinct'       => 'Duplicate dates are not allowed.',
        ];
    }
}