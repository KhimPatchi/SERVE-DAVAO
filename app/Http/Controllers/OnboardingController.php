<?php

namespace App\Http\Controllers;

use App\Rules\ValidAvailabilityWindow;
use App\Services\ContentBasedFilteringService;
use App\Services\PreferenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function __construct(
        protected PreferenceService $preferenceService,
        protected ContentBasedFilteringService $cbfService
    ) {}

    /**
     * Display the first-login preference onboarding form.
     */
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user->needsOnboarding()) {
            return redirect()->route('dashboard');
        }

        $popularTags = $this->preferenceService->getPopularTags(30);
        $suggestedPreferences = $this->preferenceService->getSuggestedPreferences($user->id);

        return view('profile.preferences', [
            'user' => $user,
            'popularTags' => $popularTags,
            'suggestedPreferences' => $suggestedPreferences,
            'onboarding' => true,
        ]);
    }

    /**
     * Save initial volunteer preferences and mark onboarding complete.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'preferences'      => 'nullable|string|max:500|required_without:interests',
            'interests'        => 'nullable|string|max:500',
            'experience_level' => 'nullable|in:beginner,intermediate,advanced',
            'availability'     => ['nullable', 'string', 'max:255', new ValidAvailabilityWindow],
            'latitude'         => 'nullable|numeric|between:-90,90',
            'longitude'        => 'nullable|numeric|between:-180,180',
            'preferred_radius' => 'nullable|numeric|min:1|max:100',
            'primary_priority' => 'nullable|in:availability,interests,location',
        ], [
            'preferences.required_without' => 'Please select at least one preferred activity or share your interests.',
        ]);

        $user->fill($validated);
        if ($user->needsOnboarding()) {
            $user->onboarding_completed_at = now();
        }
        $user->save();

        $this->cbfService->clearIdfCache();

        return redirect()->route('dashboard')->with('success', 'Your preferences have been saved! Welcome to ServeDavao.');
    }

    /**
     * Skip onboarding for now without requiring preferences.
     */
    public function skip(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->needsOnboarding()) {
            $user->onboarding_completed_at = now();
            $user->save();
        }

        return redirect()->route('dashboard');
    }
}
