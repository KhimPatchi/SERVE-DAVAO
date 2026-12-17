<?php

namespace App\Http\Controllers;

use App\Services\ContentBasedFilteringService;
use App\Services\PreferenceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class OnboardingController extends Controller
{
    public function __construct(
        protected PreferenceService $preferenceService,
        protected ContentBasedFilteringService $cbfService
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'preferences'      => ['required', 'string', 'max:500'],
            'latitude'         => ['required', 'numeric', 'between:-90,90'],
            'longitude'        => ['required', 'numeric', 'between:-180,180'],
            'preferred_radius' => ['required', 'numeric', 'min:1', 'max:100'],
            'available_days'   => ['required', 'array', 'min:1'],
            'available_days.*' => ['required', 'string', Rule::in([
                'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday',
            ])],
            'available_from'   => ['required', 'date_format:H:i'],
            'available_to'     => ['required', 'date_format:H:i', 'after:available_from'],
        ], [
            'preferences.required'      => 'Select or type at least one preferred activity.',
            'latitude.required'         => 'Please pin your base location on the map.',
            'longitude.required'        => 'Please pin your base location on the map.',
            'preferred_radius.required' => 'Set how far you are willing to travel.',
            'available_days.required'   => 'Select at least one available day.',
            'available_from.required'   => 'Select a start time.',
            'available_to.required'     => 'Select an end time.',
            'available_to.after'        => 'The end time must be later than the start time.',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput()
                ->with('open_preferences_modal', true);
        }

        $data = $validator->validated();
        $order = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $days = collect($data['available_days'])
            ->unique()
            ->sortBy(fn ($d) => array_search($d, $order, true))
            ->implode(', ');

        $from = Carbon::createFromFormat('H:i', $data['available_from'])->format('g:i A');
        $to   = Carbon::createFromFormat('H:i', $data['available_to'])->format('g:i A');

        $user = $request->user();
        $user->fill([
            'preferences'      => $data['preferences'],
            'latitude'         => $data['latitude'],
            'longitude'        => $data['longitude'],
            'preferred_radius' => $data['preferred_radius'],
            'availability'     => "{$days} | {$from} - {$to}",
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
