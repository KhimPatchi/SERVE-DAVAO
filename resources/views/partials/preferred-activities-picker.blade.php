@php
    $preferenceService = app(\App\Services\PreferenceService::class);
    $pickerUser = $pickerUser ?? auth()->user();
    $pickerId = $pickerId ?? ('preferred-activities-picker-' . uniqid());
    $hiddenId = $hiddenId ?? ($pickerId . '-hidden');
    $customInputId = $pickerId . '-custom';
    $rawPreferences = (string) old('preferences', $pickerUser?->preferences ?? '');

    $fixedActivities = $preferenceService->fixedActivities();
    $parsed = $preferenceService->parsePreferencesForPicker($rawPreferences);
    $selectedLabels = $parsed['selected'];
    $customValue = implode(', ', $parsed['custom']);

    $initialComposed = implode(', ', array_merge($selectedLabels, $parsed['custom']));
    $canonicalLabels = array_column($fixedActivities, 'label');
@endphp

<div id="{{ $pickerId }}"
     data-activities-picker
     data-canonical-order='@json($canonicalLabels)'
     class="space-y-4">

    {{-- Hidden input submitted as comma-separated plain labels + custom entries --}}
    <input type="hidden"
           id="{{ $hiddenId }}"
           name="preferences"
           value="{{ $initialComposed }}"
           data-activities-hidden>

    {{-- Fixed 12-Activity Multi-Select Grid --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5"
         role="group"
         aria-label="Preferred volunteer activities">
        @foreach($fixedActivities as $activity)
            @php
                $isSelected = in_array($activity['label'], $selectedLabels, true);
            @endphp
            <button type="button"
                    data-activity-chip
                    data-label="{{ $activity['label'] }}"
                    aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                    class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl border text-left text-xs sm:text-sm font-semibold transition-all focus:outline-none focus:ring-2 focus:ring-emerald-300 {{ $isSelected ? 'bg-emerald-50 border-emerald-500 text-emerald-800 shadow-sm' : 'bg-white border-gray-200 text-gray-700 hover:border-emerald-300 hover:bg-emerald-50/40' }}">
                <span class="flex items-center gap-2 min-w-0">
                    <span class="text-base leading-none shrink-0" aria-hidden="true">{{ $activity['emoji'] }}</span>
                    <span class="truncate">{{ $activity['label'] }}</span>
                </span>
                <span data-chip-check
                      class="w-4 h-4 rounded-full flex items-center justify-center shrink-0 transition-colors {{ $isSelected ? 'bg-emerald-600 text-white' : 'bg-gray-100 text-transparent' }}">
                    <i class="bi bi-check text-xs leading-none"></i>
                </span>
            </button>
        @endforeach
    </div>

    {{-- Optional Custom Extras --}}
    <div>
        <label for="{{ $customInputId }}" class="block text-xs font-semibold text-gray-600 mb-1.5">
            Other activities <span class="font-normal text-gray-400">(optional, comma-separated)</span>
        </label>
        <input type="text"
               id="{{ $customInputId }}"
               data-activities-custom
               value="{{ $customValue }}"
               placeholder="e.g., Sign Language, Photography, Logistics..."
               class="w-full h-11 px-4 text-sm border border-gray-200 rounded-xl bg-white text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-emerald-200 focus:border-emerald-500 transition-all">
    </div>
</div>

@once
<script>
(function () {
    const EMOJI_RE = /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE00}-\u{FE0F}\u{200D}]+/gu;

    function stripEmojis(value) {
        return String(value || '')
            .replace(EMOJI_RE, '')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function initPicker(root) {
        if (!root || root.dataset.pickerInitialized === '1') return;
        root.dataset.pickerInitialized = '1';

        let canonicalOrder = [];
        try {
            canonicalOrder = JSON.parse(root.dataset.canonicalOrder || '[]');
        } catch (e) {
            canonicalOrder = [];
        }

        const canonicalLookup = new Map(
            canonicalOrder.map(label => [label.toLowerCase(), label])
        );

        const hiddenInput = root.querySelector('[data-activities-hidden]');
        const customInput = root.querySelector('[data-activities-custom]');
        const chips = Array.from(root.querySelectorAll('[data-activity-chip]'));

        const selectedSet = new Set(
            chips
                .filter(chip => chip.getAttribute('aria-pressed') === 'true')
                .map(chip => chip.dataset.label)
        );

        function updateChipVisuals() {
            chips.forEach(chip => {
                const isSelected = selectedSet.has(chip.dataset.label);
                chip.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
                chip.classList.toggle('bg-emerald-50', isSelected);
                chip.classList.toggle('border-emerald-500', isSelected);
                chip.classList.toggle('text-emerald-800', isSelected);
                chip.classList.toggle('shadow-sm', isSelected);
                chip.classList.toggle('bg-white', !isSelected);
                chip.classList.toggle('border-gray-200', !isSelected);
                chip.classList.toggle('text-gray-700', !isSelected);
                chip.classList.toggle('hover:border-emerald-300', !isSelected);
                chip.classList.toggle('hover:bg-emerald-50/40', !isSelected);

                const check = chip.querySelector('[data-chip-check]');
                if (check) {
                    check.classList.toggle('bg-emerald-600', isSelected);
                    check.classList.toggle('text-white', isSelected);
                    check.classList.toggle('bg-gray-100', !isSelected);
                    check.classList.toggle('text-transparent', !isSelected);
                }
            });
        }

        function composeValue() {
            const fixedChosen = canonicalOrder.filter(label => selectedSet.has(label));
            const seenLower = new Set(fixedChosen.map(l => l.toLowerCase()));
            const customChosen = [];

            if (customInput) {
                customInput.value.split(',').forEach(rawPart => {
                    const cleaned = stripEmojis(rawPart);
                    if (!cleaned) return;

                    const lower = cleaned.toLowerCase();
                    if (canonicalLookup.has(lower)) {
                        const canonical = canonicalLookup.get(lower);
                        if (!seenLower.has(canonical.toLowerCase())) {
                            fixedChosen.push(canonical);
                            seenLower.add(canonical.toLowerCase());
                        }
                        return;
                    }

                    if (!seenLower.has(lower)) {
                        customChosen.push(cleaned);
                        seenLower.add(lower);
                    }
                });
            }

            // Re-sort fixedChosen in canonical order in case custom input added a fixed label
            const orderedFixed = canonicalOrder.filter(label =>
                fixedChosen.some(chosen => chosen.toLowerCase() === label.toLowerCase())
            );

            const combined = [...orderedFixed, ...customChosen];
            if (hiddenInput) {
                hiddenInput.value = combined.join(', ');
            }
        }

        chips.forEach(chip => {
            chip.addEventListener('click', () => {
                const label = chip.dataset.label;
                if (selectedSet.has(label)) {
                    selectedSet.delete(label);
                } else {
                    selectedSet.add(label);
                }
                updateChipVisuals();
                composeValue();
            });
        });

        if (customInput) {
            customInput.addEventListener('input', composeValue);
        }

        const form = root.closest('form') || (hiddenInput && hiddenInput.form);
        if (form) {
            form.addEventListener('submit', composeValue);
        }

        updateChipVisuals();
        composeValue();
    }

    window.initPreferredActivitiesPickers = function () {
        document.querySelectorAll('[data-activities-picker]').forEach(initPicker);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initPreferredActivitiesPickers);
    } else {
        window.initPreferredActivitiesPickers();
    }
})();
</script>
@endonce
