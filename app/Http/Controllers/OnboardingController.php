<?php

namespace App\Http\Controllers;

use App\Services\ContentBasedFilteringService;
use App\Services\PreferenceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class OnboardingController extends Controller
{
    public function __construct(
        protected PreferenceService $preferenceService,
        protected ContentBasedFilteringService $cbfService
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'preferences'       => ['required', 'string', 'max:1000'],
            'latitude'          => ['required', 'numeric', 'between:-90,90'],
            'longitude'        => ['required', 'numeric', 'between:-180,180'],
            'preferred_radius' => ['required', 'numeric', 'min:1', 'max:100'],
            'available_dates'   => ['required', 'array', 'min:1', 'max:365'],
            'available_dates.*' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'distinct'],
            'available_from'    => ['required', 'date_format:H:i'],
            'available_to'      => ['required', 'date_format:H:i', 'after:available_from'],
        ], [
            'preferences.required'             => 'Select at least one preferred activity or add your own.',
            'latitude.required'                => 'Please pin your base location on the map.',
            'longitude.required'               => 'Please pin your base location on the map.',
            'preferred_radius.required'        => 'Set how far you are willing to travel.',
            'available_dates.required'         => 'Select at least one available date.',
            'available_dates.min'              => 'Select at least one available date.',
            'available_dates.*.date_format'    => 'Each selected date must be in YYYY-MM-DD format.',
            'available_dates.*.after_or_equal' => 'Selected dates cannot be in the past.',
            'available_dates.*.distinct'       => 'Duplicate dates are not allowed.',
            'available_from.required'          => 'Select a start time.',
            'available_to.required'            => 'Select an end time.',
            'available_to.after'               => 'The end time must be later than the start time.',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('open_preferences_modal', true);
        }

        $data = $validator->validated();
        $normalizedPreferences = $this->preferenceService->normalizePreferencesString($data['preferences']);

        if ($normalizedPreferences === null) {
            return back()
                ->withErrors(['preferences' => 'Select at least one preferred activity or add your own.'])
                ->withInput()
                ->with('open_preferences_modal', true);
        }

        $dates = collect($data['available_dates'])
            ->unique()
            ->sort()
            ->values()
            ->all();

        $from = Carbon::createFromFormat('H:i', $data['available_from'])->format('g:i A');
        $to   = Carbon::createFromFormat('H:i', $data['available_to'])->format('g:i A');

        $user = $request->user();
        $user->fill([
            'preferences'      => $normalizedPreferences,
            'latitude'         => $data['latitude'],
            'longitude'        => $data['longitude'],
            'preferred_radius' => $data['preferred_radius'],
            'available_dates'  => $dates,
            'availability'     => "{$from} - {$to}",
        ]);
        if ($user->needsOnboarding()) {
            $user->onboarding_completed_at = now();
        }
        $user->save();

        session()->forget('preferences_modal_dismissed');
        session()->forget('open_preferences_modal');
        $this->cbfService->clearIdfCache();

        return redirect()->route('dashboard')->with('success', 'Your preferences have been saved!');
    }

    public function show(): RedirectResponse
    {
        return redirect()->route('dashboard');
    }

    public function dismiss(Request $request): RedirectResponse
    {
        session(['preferences_modal_dismissed' => true]);

        return back();
    }
}
