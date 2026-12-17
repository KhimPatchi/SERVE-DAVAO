@php
    $user = auth()->user();
    $popularTags = app(\App\Services\PreferenceService::class)->getPopularTags(30);
    $radiusValue = (int) round((float) old('preferred_radius', $user->preferred_radius ?? 15));
    $daysOfWeek = [
        'Monday'    => 'Mon',
        'Tuesday'   => 'Tue',
        'Wednesday' => 'Wed',
        'Thursday'  => 'Thu',
        'Friday'    => 'Fri',
        'Saturday'  => 'Sat',
        'Sunday'    => 'Sun',
    ];
    $oldDays = (array) old('available_days', []);
    $initLat = old('latitude', $user->latitude);
    $initLng = old('longitude', $user->longitude);
@endphp

<link href="https://api.mapbox.com/mapbox-gl-js/v3.3.0/mapbox-gl.css" rel="stylesheet">
<link href="https://api.mapbox.com/mapbox-gl-js/plugins/mapbox-gl-geocoder/v5.0.0/mapbox-gl-geocoder.css" rel="stylesheet">
<style>
    #pref-map { width: 100%; height: 220px; border-radius: 0.75rem; }
    #pref-geocoder { position: relative; z-index: 20; }
    #pref-geocoder .mapboxgl-ctrl-geocoder { width:100% !important; max-width:100% !important; min-width:100% !important; float:none !important; margin:0 0 0.5rem 0 !important; box-shadow: none !important; border: 1px solid #e5e7eb !important; border-radius: 0.75rem !important; }
    #pref-geocoder .mapboxgl-ctrl-geocoder--input { padding-left: 36px !important; padding-right: 36px !important; height: 42px !important; font-size: 0.875rem !important; width: 100% !important; box-sizing: border-box !important; border-radius: 0.75rem !important; }
    #pref-geocoder .mapboxgl-ctrl-geocoder--icon-search { top: 11px !important; left: 10px !important; position: absolute !important; }
</style>

<div id="preference-setup-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="preference-setup-modal-title"
     class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm overflow-y-auto">

    <div class="max-w-2xl w-full bg-white rounded-3xl shadow-2xl max-h-[90vh] flex flex-col overflow-hidden border border-gray-100 my-auto">
        <div class="h-1.5 w-full bg-gradient-to-r from-purple-500 via-fuchsia-500 to-emerald-500 shrink-0"></div>

        <!-- Modal Header -->
        <div class="px-6 py-5 border-b border-gray-100 flex items-start justify-between gap-4 shrink-0">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-2xl bg-purple-50 text-purple-600 flex items-center justify-center shrink-0">
                    <i class="bi bi-stars text-lg"></i>
                </div>
                <div>
                    <h2 id="preference-setup-modal-title" class="text-lg sm:text-xl font-bold text-gray-900 leading-snug">
                        Complete Your Volunteer Profile
                    </h2>
                    <p class="text-xs sm:text-sm text-gray-500 mt-0.5">
                        Tell us your activities, location, travel distance, and schedule so we can recommend matching events.
                    </p>
                </div>
            </div>
            <button type="submit"
                    form="preference-dismiss-form"
                    aria-label="Close"
                    class="text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg p-1.5 transition-colors shrink-0">
                <i class="bi bi-x-lg text-sm"></i>
            </button>
        </div>

        <!-- Scrollable Body -->
        <div class="p-6 overflow-y-auto space-y-6">
            @if($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm" role="alert">
                    <p class="font-semibold flex items-center gap-2">
                        <i class="bi bi-exclamation-triangle-fill text-red-600"></i>
                        Please fix the following before saving:
                    </p>
                    <ul class="mt-1.5 space-y-1 text-xs list-disc list-inside">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form id="preference-setup-form" method="POST" action="{{ route('onboarding.preferences.store') }}" class="space-y-6">
                @csrf

                <!-- 1. Preferred Activities -->
                <div>
                    <label for="pref-activities-input" class="block text-sm font-bold text-gray-900 mb-1">
                        Preferred Activities <span class="text-red-500">*</span>
                    </label>
                    <p class="text-xs text-gray-500 mb-2">Type comma-separated activities or click tags below.</p>
                    <input type="text"
                           name="preferences"
                           id="pref-activities-input"
                           required
                           value="{{ old('preferences', $user->preferences) }}"
                           placeholder="e.g. Teaching, Feeding, Cleaning..."
                           class="w-full h-11 px-4 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-purple-200 focus:border-purple-500">

                    @if($popularTags->isNotEmpty())
                        <div id="pref-tag-cloud" class="flex flex-wrap gap-2 mt-3">
                            @foreach($popularTags as $tag)
                                <button type="button"
                                        data-tag="{{ $tag['name'] }}"
                                        class="pref-tag-chip px-3 py-1.5 rounded-full border border-gray-200 bg-white hover:border-purple-500 hover:bg-purple-50 text-xs font-medium text-gray-700 transition-all">
                                    {{ $tag['name'] }}
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                <!-- 2. Base Location -->
                <div>
                    <label class="block text-sm font-bold text-gray-900 mb-1">
                        Base Location <span class="text-red-500">*</span>
                    </label>
                    <p class="text-xs text-gray-500 mb-2">Search your barangay/area or click/drag the pin on the map.</p>

                    <input type="hidden" name="latitude" id="pref-latitude" value="{{ $initLat }}">
                    <input type="hidden" name="longitude" id="pref-longitude" value="{{ $initLng }}">

                    <div id="pref-geocoder" class="mb-2"></div>
                    <div id="pref-map" class="border border-gray-200 shadow-sm mb-2"></div>

                    <div id="pref-coord-badge" class="{{ ($initLat && $initLng) ? '' : 'hidden' }} flex items-center gap-1.5 text-xs text-purple-700 font-medium">
                        <i class="bi bi-geo-alt-fill text-purple-500"></i>
                        <span id="pref-coord-text">
                            @if($initLat && $initLng)
                                Location: {{ number_format((float) $initLat, 5) }}, {{ number_format((float) $initLng, 5) }}
                            @endif
                        </span>
                    </div>
                </div>

                <!-- 3. Maximum Travel Distance -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="pref-radius-input" class="text-sm font-bold text-gray-900">
                            Maximum Travel Distance <span class="text-red-500">*</span>
                        </label>
                        <span id="pref-radius-label" class="text-xs font-bold text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-full">
                            {{ $radiusValue }} km
                        </span>
                    </div>
                    <input type="range"
                           id="pref-radius-input"
                           name="preferred_radius"
                           min="1"
                           max="100"
                           step="1"
                           value="{{ $radiusValue }}"
                           class="w-full h-2 bg-emerald-100 rounded-lg appearance-none cursor-pointer accent-emerald-600">
                    <div class="flex justify-between text-[11px] text-gray-400 mt-1">
                        <span>1 km</span>
                        <span>100 km</span>
                    </div>
                </div>

                <!-- 4. Available Days -->
                <div>
                    <span class="block text-sm font-bold text-gray-900 mb-2">
                        Available Days <span class="text-red-500">*</span>
                    </span>
                    <div class="flex flex-wrap gap-2">
                        @foreach($daysOfWeek as $fullDay => $shortLabel)
                            <label class="cursor-pointer">
                                <input type="checkbox"
                                       name="available_days[]"
                                       value="{{ $fullDay }}"
                                       {{ in_array($fullDay, $oldDays, true) ? 'checked' : '' }}
                                       class="peer sr-only">
                                <span class="inline-flex items-center px-3.5 py-1.5 rounded-full border border-gray-200 bg-white text-xs font-semibold text-gray-700 transition-all peer-checked:bg-emerald-600 peer-checked:border-emerald-600 peer-checked:text-white hover:border-emerald-400">
                                    {{ $shortLabel }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <!-- 5. Available Time -->
                <div>
                    <span class="block text-sm font-bold text-gray-900 mb-2">
                        Available Time <span class="text-red-500">*</span>
                    </span>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="pref-available-from" class="block text-xs font-semibold text-gray-600 mb-1">From</label>
                            <input type="time"
                                   id="pref-available-from"
                                   name="available_from"
                                   value="{{ old('available_from') }}"
                                   required
                                   class="w-full h-11 px-3 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-200 focus:border-emerald-500">
                        </div>
                        <div>
                            <label for="pref-available-to" class="block text-xs font-semibold text-gray-600 mb-1">To</label>
                            <input type="time"
                                   id="pref-available-to"
                                   name="available_to"
                                   value="{{ old('available_to') }}"
                                   required
                                   class="w-full h-11 px-3 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-200 focus:border-emerald-500">
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Footer -->
        <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 shrink-0">
            <button type="submit"
                    form="preference-dismiss-form"
                    class="w-full sm:w-auto px-5 py-2.5 text-sm font-medium text-gray-600 hover:text-gray-900 bg-white border border-gray-200 rounded-xl hover:bg-gray-100 transition-colors">
                Later
            </button>
            <button type="submit"
                    form="preference-setup-form"
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-6 py-2.5 bg-gradient-to-r from-purple-600 via-fuchsia-500 to-blue-600 hover:from-purple-700 hover:via-fuchsia-600 hover:to-blue-700 text-white text-sm font-bold rounded-xl shadow-md transition-all">
                <i class="bi bi-check-circle"></i>
                Save Preferences
            </button>
        </div>
    </div>
</div>

<form id="preference-dismiss-form" method="POST" action="{{ route('onboarding.dismiss') }}">
    @csrf
</form>

<script src="https://api.mapbox.com/mapbox-gl-js/v3.3.0/mapbox-gl.js"></script>
<script src="https://api.mapbox.com/mapbox-gl-js/plugins/mapbox-gl-geocoder/v5.0.0/mapbox-gl-geocoder.min.js"></script>
<script>
(function () {
    const modal = document.getElementById('preference-setup-modal');
    if (!modal) return;

    const dismissForm = document.getElementById('preference-dismiss-form');
    const submitDismiss = () => {
        if (dismissForm) dismissForm.submit();
    };

    modal.addEventListener('click', (e) => {
        if (e.target === modal) submitDismiss();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') submitDismiss();
    });

    // Radius live label
    const radiusInput = modal.querySelector('#pref-radius-input');
    const radiusLabel = modal.querySelector('#pref-radius-label');
    if (radiusInput && radiusLabel) {
        radiusInput.addEventListener('input', () => {
            radiusLabel.textContent = radiusInput.value + ' km';
        });
    }

    // Tag chips <-> activities text input
    const activitiesInput = modal.querySelector('#pref-activities-input');
    const tagChips = modal.querySelectorAll('.pref-tag-chip');

    const parseTags = (val) => val
        .split(',')
        .map(t => t.trim())
        .filter(Boolean);

    const syncChipHighlights = () => {
        if (!activitiesInput) return;
        const active = new Set(parseTags(activitiesInput.value).map(t => t.toLowerCase()));
        tagChips.forEach(chip => {
            const isSelected = active.has(chip.dataset.tag.toLowerCase());
            chip.classList.toggle('border-purple-500', isSelected);
            chip.classList.toggle('bg-purple-100', isSelected);
            chip.classList.toggle('text-purple-700', isSelected);
            chip.classList.toggle('border-gray-200', !isSelected);
            chip.classList.toggle('bg-white', !isSelected);
            chip.classList.toggle('text-gray-700', !isSelected);
        });
    };

    if (activitiesInput) {
        activitiesInput.addEventListener('input', syncChipHighlights);
        tagChips.forEach(chip => {
            chip.addEventListener('click', () => {
                const tag = chip.dataset.tag;
                const current = parseTags(activitiesInput.value);
                const idx = current.findIndex(t => t.toLowerCase() === tag.toLowerCase());
                if (idx >= 0) {
                    current.splice(idx, 1);
                } else {
                    current.push(tag);
                }
                activitiesInput.value = current.join(', ');
                syncChipHighlights();
            });
        });
        syncChipHighlights();
    }

    // Mapbox pin + geocoder
    const TOKEN = '{{ config("services.mapbox.token") }}';
    const mapContainer = modal.querySelector('#pref-map');
    const geocoderContainer = modal.querySelector('#pref-geocoder');
    const latInput = modal.querySelector('#pref-latitude');
    const lngInput = modal.querySelector('#pref-longitude');
    const coordBadge = modal.querySelector('#pref-coord-badge');
    const coordText = modal.querySelector('#pref-coord-text');

    if (!mapContainer) return;

    if (!TOKEN || TOKEN === 'pk.your_mapbox_public_token_here' || typeof mapboxgl === 'undefined') {
        mapContainer.innerHTML =
            '<div style="display:flex;align-items:center;justify-content:center;height:100%;padding:1rem;color:#9ca3af;font-size:.85rem;">⚠️ Set MAPBOX_PUBLIC_TOKEN in .env for nearby detection.</div>';
        return;
    }

    mapboxgl.accessToken = TOKEN;

    const defaultCenter = [125.6131, 7.0707];
    const initLat = latInput ? latInput.value : '';
    const initLng = lngInput ? lngInput.value : '';
    const startCenter = (initLat && initLng) ? [parseFloat(initLng), parseFloat(initLat)] : defaultCenter;

    const map = new mapboxgl.Map({
        container: mapContainer,
        style: 'mapbox://styles/mapbox/light-v11',
        center: startCenter,
        zoom: (initLat && initLng) ? 14 : 11
    });

    const marker = new mapboxgl.Marker({ color: '#8b5cf6', draggable: true })
        .setLngLat(startCenter)
        .addTo(map);

    if (typeof MapboxGeocoder !== 'undefined' && geocoderContainer) {
        const geocoder = new MapboxGeocoder({
            accessToken: TOKEN,
            mapboxgl: mapboxgl,
            marker: false,
            placeholder: 'Search your area/barangay...',
            bbox: [125.0, 6.5, 126.2, 7.6],
            proximity: { longitude: 125.6131, latitude: 7.0707 }
        });
        geocoderContainer.appendChild(geocoder.onAdd(map));

        const typeahead = geocoder._typeahead;
        let arrowNavigated = false;

        geocoder._inputEl.addEventListener('input', () => { arrowNavigated = false; });

        typeahead.handleKeyDown = function (e) {
            if (e.keyCode === 13) {
                e.preventDefault();
                if (arrowNavigated && !this.list.isEmpty() && this.list.isVisible()) {
                    this.value(this.list.items[this.list.active].original);
                    this.list.hide();
                    arrowNavigated = false;
                }
                return;
            }
            if (e.keyCode === 9) return;

            switch (e.keyCode) {
                case 27: if (!this.list.isEmpty()) this.list.hide(); break;
                case 38: arrowNavigated = true; this.list.previous(); break;
                case 40: arrowNavigated = true; this.list.next(); break;
            }
        };

        geocoder.on('result', (e) => {
            const [lng, lat] = e.result.geometry.coordinates;
            marker.setLngLat([lng, lat]);
            pin({ lat, lng });
        });
    }

    async function reverseGeocode(lngLat) {
        try {
            const url = `https://api.mapbox.com/geocoding/v5/mapbox.places/${lngLat.lng},${lngLat.lat}.json?access_token=${TOKEN}&limit=1`;
            const response = await fetch(url);
            const data = await response.json();
            if (data.features && data.features.length > 0) {
                return data.features[0].place_name;
            }
        } catch (error) {
            console.error('Reverse geocoding error:', error);
        }
        return null;
    }

    async function pin(lngLat) {
        if (latInput) latInput.value = lngLat.lat.toFixed(7);
        if (lngInput) lngInput.value = lngLat.lng.toFixed(7);

        const address = await reverseGeocode(lngLat);
        const displayLabel = address ? address : (lngLat.lat.toFixed(5) + ', ' + lngLat.lng.toFixed(5));

        if (coordText) coordText.textContent = 'Location: ' + displayLabel;
        if (coordBadge) coordBadge.classList.remove('hidden');
    }

    map.on('click', async (e) => {
        marker.setLngLat(e.lngLat);
        await pin(e.lngLat);
    });

    marker.on('dragend', async () => {
        await pin(marker.getLngLat());
    });

    if (initLat && initLng) {
        pin({ lat: parseFloat(initLat), lng: parseFloat(initLng) });
    }
})();
</script>
