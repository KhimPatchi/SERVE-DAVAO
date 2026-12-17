@php
    $coldStartUser = auth()->user();
    $missingFields = $coldStartUser->missingRecommendationProfileFields();

    $profileRequirements = [
        [
            'key'   => 'preferences',
            'label' => 'Preferred activities or interests',
            'hint'  => 'Keywords or tags that describe causes and tasks you enjoy',
            'icon'  => 'bi-heart-fill',
        ],
        [
            'key'   => 'location',
            'label' => 'Base location or map coordinates',
            'hint'  => 'Pin your area so we can find nearby opportunities',
            'icon'  => 'bi-geo-alt-fill',
        ],
        [
            'key'   => 'preferred_radius',
            'label' => 'Maximum travel distance',
            'hint'  => 'Set how far (in km) you are willing to travel',
            'icon'  => 'bi-compass-fill',
        ],
        [
            'key'   => 'available_days',
            'label' => 'Available days',
            'hint'  => 'Days of the week you can volunteer',
            'icon'  => 'bi-calendar-check-fill',
        ],
        [
            'key'   => 'available_time_range',
            'label' => 'Available time range',
            'hint'  => 'Start and end times when you are free',
            'icon'  => 'bi-clock-fill',
        ],
    ];
@endphp

<div id="cold-start-profile-modal"
     x-data="{ open: true }"
     x-show="open"
     x-transition:enter="transition ease-out duration-200"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="transition ease-in duration-150"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     @keydown.escape.window="open = false"
     role="dialog"
     aria-modal="true"
     aria-labelledby="cold-start-modal-title"
     class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-slate-900/60 backdrop-blur-sm overflow-y-auto">

    <div @click.away="open = false"
         class="relative w-full max-w-lg bg-white rounded-2xl sm:rounded-3xl shadow-2xl border border-gray-100 overflow-hidden my-auto max-h-[90vh] flex flex-col">

        <div class="h-1.5 w-full bg-gradient-to-r from-emerald-500 via-teal-500 to-blue-600 shrink-0"></div>

        <div class="p-5 sm:p-7 overflow-y-auto space-y-5">
            <!-- Header -->
            <div class="flex items-start justify-between gap-4">
                <div class="flex items-start gap-3.5">
                    <div class="w-11 h-11 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 border border-emerald-100">
                        <i class="bi bi-stars text-xl"></i>
                    </div>
                    <div>
                        <h2 id="cold-start-modal-title" class="text-lg sm:text-xl font-bold text-gray-900 leading-snug">
                            Complete Your Volunteer Profile
                        </h2>
                        <p class="text-xs sm:text-sm text-gray-600 mt-1 leading-relaxed">
                            Your profile needs to be completed before personalized event recommendations can be generated.
                        </p>
                    </div>
                </div>

                <button type="button"
                        @click="open = false"
                        aria-label="Close"
                        class="text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg p-1.5 transition-colors shrink-0">
                    <i class="bi bi-x-lg text-sm"></i>
                </button>
            </div>

            <p class="text-xs sm:text-sm text-gray-500 bg-gray-50 border border-gray-100 rounded-xl px-4 py-3 leading-relaxed">
                This information helps our recommendation system match you with relevant volunteer opportunities near you that fit your interests and schedule.
            </p>

            <!-- Required Profile Details Checklist -->
            <div class="space-y-2.5">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">
                    Required for Recommendations
                </p>

                <ul class="space-y-2">
                    @foreach($profileRequirements as $item)
                        @php $isMissing = array_key_exists($item['key'], $missingFields); @endphp
                        <li class="flex items-start justify-between gap-3 p-3 rounded-xl border {{ $isMissing ? 'bg-amber-50/40 border-amber-200/80' : 'bg-emerald-50/40 border-emerald-200/80' }}">
                            <div class="flex items-start gap-3 min-w-0">
                                <div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 {{ $isMissing ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' }}">
                                    <i class="bi {{ $item['icon'] }} text-sm"></i>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900 leading-tight">{{ $item['label'] }}</p>
                                    <p class="text-xs text-gray-500 mt-0.5 leading-snug">{{ $item['hint'] }}</p>
                                </div>
                            </div>

                            <span class="shrink-0 inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $isMissing ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">
                                <i class="bi {{ $isMissing ? 'bi-exclamation-circle' : 'bi-check-circle-fill' }}"></i>
                                {{ $isMissing ? 'Needed' : 'Done' }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <!-- Footer Actions -->
        <div class="px-5 py-4 sm:px-7 bg-gray-50 border-t border-gray-100 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 shrink-0">
            <button type="button"
                    @click="open = false"
                    class="w-full sm:w-auto px-5 py-2.5 text-sm font-medium text-gray-600 hover:text-gray-800 bg-white border border-gray-200 rounded-xl hover:bg-gray-100 transition-colors text-center">
                Later
            </button>
            <a href="{{ route('profile.edit') }}"
               class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-xl shadow-sm hover:shadow-md transition-all">
                <i class="bi bi-person-check-fill"></i>
                Complete My Profile
            </a>
        </div>
    </div>
</div>
