@php
    $calendarUser = $calendarUser ?? auth()->user();
    $calendarId = $calendarId ?? ('availability-date-calendar-' . uniqid());
    $tz = config('app.timezone');
    $serverToday = \Carbon\Carbon::now($tz)->toDateString();
    $hasOldInput = session()->has('_old_input');

    $normalizedSaved = $calendarUser ? $calendarUser->normalizedAvailableDates() : [];
    $expiredDates = $hasOldInput
        ? []
        : array_values(array_filter($normalizedSaved, fn (string $d): bool => $d < $serverToday));

    if ($hasOldInput) {
        $rawOld = old('available_dates');
        $initialDates = [];
        if (is_array($rawOld)) {
            foreach ($rawOld as $entry) {
                if (! is_string($entry)) {
                    continue;
                }
                $trimmed = trim($entry);
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
                    continue;
                }
                $parsed = \Carbon\Carbon::createFromFormat('Y-m-d', $trimmed, $tz);
                if ($parsed && $parsed->format('Y-m-d') === $trimmed && $trimmed >= $serverToday) {
                    $initialDates[$trimmed] = $trimmed;
                }
            }
            $initialDates = array_values($initialDates);
            sort($initialDates);
        }
    } else {
        $initialDates = $calendarUser ? $calendarUser->futureAvailableDates() : [];
    }
@endphp

<div id="{{ $calendarId }}"
     data-availability-calendar
     data-today="{{ $serverToday }}"
     data-initial-dates='@json($initialDates)'
     class="rounded-2xl border border-gray-200 bg-gray-50/50 p-4 space-y-4">

    {{-- Month Navigation --}}
    <div class="flex items-center justify-between gap-2">
        <button type="button"
                data-cal-prev
                aria-label="Previous month"
                class="w-9 h-9 rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-emerald-50 hover:border-emerald-300 hover:text-emerald-700 disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center transition-colors">
            <i class="bi bi-chevron-left text-sm"></i>
        </button>

        <span data-cal-month-label
              aria-live="polite"
              class="text-sm sm:text-base font-bold text-gray-900 tracking-tight"></span>

        <button type="button"
                data-cal-next
                aria-label="Next month"
                class="w-9 h-9 rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-emerald-50 hover:border-emerald-300 hover:text-emerald-700 flex items-center justify-center transition-colors">
            <i class="bi bi-chevron-right text-sm"></i>
        </button>
    </div>

    {{-- Weekday Headers --}}
    <div class="grid grid-cols-7 gap-1.5 text-center">
        @foreach(['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $wd)
            <div class="text-[11px] font-bold uppercase tracking-wider text-gray-400 py-1">{{ $wd }}</div>
        @endforeach
    </div>

    {{-- Day Grid --}}
    <div data-cal-grid
         role="grid"
         aria-label="Select available dates"
         class="grid grid-cols-7 gap-1.5"></div>

    {{-- Selected Date Chips --}}
    <div class="pt-3 border-t border-gray-200/80 space-y-2">
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-semibold text-gray-600">
                Selected Dates (<span data-cal-count>{{ count($initialDates) }}</span>)
            </span>
            <button type="button"
                    data-cal-clear
                    class="text-xs font-semibold text-red-600 hover:text-red-700 px-2 py-0.5 rounded-lg hover:bg-red-50 transition-colors {{ count($initialDates) === 0 ? 'hidden' : '' }}">
                Clear all
            </button>
        </div>

        <div data-cal-chips class="flex flex-wrap gap-2"></div>

        <p data-cal-empty
           class="text-xs text-gray-400 {{ count($initialDates) > 0 ? 'hidden' : '' }}">
            Tap upcoming dates on the calendar to mark when you can volunteer.
        </p>
    </div>

    {{-- Expired Saved Dates Notice (never submitted) --}}
    @if(count($expiredDates) > 0)
        <div class="rounded-xl bg-amber-50 border border-amber-200 px-3 py-2.5 text-xs text-amber-800 space-y-1.5">
            <p class="font-semibold flex items-center gap-1.5">
                <i class="bi bi-clock-history text-amber-600"></i>
                <span>Previous dates have passed and will not be kept:</span>
            </p>
            <div class="flex flex-wrap gap-1.5">
                @foreach($expiredDates as $expired)
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-100/80 text-amber-800 line-through opacity-75">
                        {{ \Carbon\Carbon::createFromFormat('Y-m-d', $expired, $tz)->format('M j, Y') }}
                    </span>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Hidden Form Inputs --}}
    <template data-cal-input-template>
        <input type="hidden" name="available_dates[]" value="">
    </template>
    <input type="hidden"
           name="available_dates"
           value=""
           data-cal-empty-sentinel
           @if(count($initialDates) > 0) disabled @endif>
    <div data-cal-inputs class="hidden">
        @foreach($initialDates as $dateVal)
            <input type="hidden" name="available_dates[]" value="{{ $dateVal }}">
        @endforeach
    </div>
</div>

@once
<script>
(function () {
    const MONTH_NAMES = [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December'
    ];
    const SHORT_MONTHS = [
        'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
        'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'
    ];

    function parseYmd(ymd) {
        if (typeof ymd !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return null;
        const parts = ymd.split('-').map(Number);
        return { year: parts[0], month: parts[1], day: parts[2] };
    }

    function formatYmd(year, month, day) {
        return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    }

    function formatDisplay(ymd) {
        const p = parseYmd(ymd);
        if (!p) return ymd;
        return `${SHORT_MONTHS[p.month - 1]} ${p.day}, ${p.year}`;
    }

    function formatAriaLabel(ymd) {
        const p = parseYmd(ymd);
        if (!p) return ymd;
        return `${MONTH_NAMES[p.month - 1]} ${p.day}, ${p.year}`;
    }

    function initCalendar(root) {
        if (!root || root.dataset.calInitialized === '1') return;
        root.dataset.calInitialized = '1';

        const serverToday = root.dataset.today;
        const todayParsed = parseYmd(serverToday);
        if (!todayParsed) return;

        let initialList = [];
        try {
            initialList = JSON.parse(root.dataset.initialDates || '[]');
        } catch (e) {
            initialList = [];
        }

        const selected = new Set(
            (Array.isArray(initialList) ? initialList : [])
                .filter(d => parseYmd(d) !== null && d >= serverToday)
        );

        const sortedInitial = Array.from(selected).sort();
        const anchor = sortedInitial.length > 0 ? parseYmd(sortedInitial[0]) : todayParsed;
        let viewYear = anchor.year;
        let viewMonth = anchor.month;

        const prevBtn = root.querySelector('[data-cal-prev]');
        const nextBtn = root.querySelector('[data-cal-next]');
        const monthLabel = root.querySelector('[data-cal-month-label]');
        const gridEl = root.querySelector('[data-cal-grid]');
        const chipsEl = root.querySelector('[data-cal-chips]');
        const countEl = root.querySelector('[data-cal-count]');
        const emptyEl = root.querySelector('[data-cal-empty]');
        const clearBtn = root.querySelector('[data-cal-clear]');
        const inputsEl = root.querySelector('[data-cal-inputs]');
        const sentinelEl = root.querySelector('[data-cal-empty-sentinel]');

        function renderInputs(sortedDates) {
            if (!inputsEl) return;
            inputsEl.innerHTML = '';
            sortedDates.forEach(ymd => {
                if (ymd < serverToday) return;
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'available_dates[]';
                input.value = ymd;
                inputsEl.appendChild(input);
            });
            if (sentinelEl) {
                sentinelEl.disabled = sortedDates.length > 0;
            }
        }

        function renderChips(sortedDates) {
            if (!chipsEl) return;
            chipsEl.innerHTML = '';

            if (countEl) countEl.textContent = String(sortedDates.length);
            if (emptyEl) emptyEl.classList.toggle('hidden', sortedDates.length > 0);
            if (clearBtn) clearBtn.classList.toggle('hidden', sortedDates.length === 0);

            sortedDates.forEach(ymd => {
                const chip = document.createElement('span');
                chip.className = 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-semibold';

                const text = document.createElement('span');
                text.textContent = formatDisplay(ymd);

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.setAttribute('aria-label', `Remove ${formatAriaLabel(ymd)}`);
                removeBtn.className = 'w-4 h-4 rounded-full hover:bg-emerald-200 flex items-center justify-center text-emerald-700 transition-colors';
                removeBtn.innerHTML = '<i class="bi bi-x text-xs leading-none"></i>';
                removeBtn.addEventListener('click', () => {
                    selected.delete(ymd);
                    render();
                });

                chip.appendChild(text);
                chip.appendChild(removeBtn);
                chipsEl.appendChild(chip);
            });
        }

        function renderGrid() {
            if (!gridEl) return;
            gridEl.innerHTML = '';

            if (monthLabel) {
                monthLabel.textContent = `${MONTH_NAMES[viewMonth - 1]} ${viewYear}`;
            }

            if (prevBtn) {
                const isAtCurrentMonth = (viewYear < todayParsed.year)
                    || (viewYear === todayParsed.year && viewMonth <= todayParsed.month);
                prevBtn.disabled = isAtCurrentMonth;
            }

            const firstWeekday = new Date(Date.UTC(viewYear, viewMonth - 1, 1)).getUTCDay();
            const daysInMonth = new Date(Date.UTC(viewYear, viewMonth, 0)).getUTCDate();

            for (let i = 0; i < firstWeekday; i++) {
                const spacer = document.createElement('div');
                spacer.setAttribute('aria-hidden', 'true');
                gridEl.appendChild(spacer);
            }

            for (let day = 1; day <= daysInMonth; day++) {
                const ymd = formatYmd(viewYear, viewMonth, day);
                const isPast = ymd < serverToday;
                const isToday = ymd === serverToday;
                const isSelected = !isPast && selected.has(ymd);

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.textContent = String(day);
                btn.dataset.date = ymd;
                btn.setAttribute('aria-label', formatAriaLabel(ymd));
                btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');

                if (isPast) {
                    btn.disabled = true;
                    btn.setAttribute('aria-disabled', 'true');
                    btn.className = 'min-h-[2.5rem] rounded-xl text-xs sm:text-sm font-medium text-gray-300 bg-gray-100/60 line-through cursor-not-allowed select-none';
                } else {
                    btn.className = isSelected
                        ? 'min-h-[2.5rem] rounded-xl text-xs sm:text-sm font-bold bg-emerald-600 text-white border border-emerald-600 shadow-sm hover:bg-emerald-700 transition-all select-none'
                        : `min-h-[2.5rem] rounded-xl text-xs sm:text-sm font-semibold bg-white text-gray-700 border ${isToday ? 'border-emerald-400 ring-1 ring-emerald-200' : 'border-gray-200'} hover:border-emerald-400 hover:bg-emerald-50 hover:text-emerald-700 transition-all select-none`;

                    btn.addEventListener('click', () => {
                        if (selected.has(ymd)) {
                            selected.delete(ymd);
                        } else {
                            selected.add(ymd);
                        }
                        render();
                    });
                }

                gridEl.appendChild(btn);
            }
        }

        function render() {
            const sortedDates = Array.from(selected)
                .filter(d => d >= serverToday)
                .sort();
            renderGrid();
            renderChips(sortedDates);
            renderInputs(sortedDates);
        }

        if (prevBtn) {
            prevBtn.addEventListener('click', () => {
                if (viewYear === todayParsed.year && viewMonth <= todayParsed.month) return;
                viewMonth -= 1;
                if (viewMonth < 1) {
                    viewMonth = 12;
                    viewYear -= 1;
                }
                renderGrid();
            });
        }

        if (nextBtn) {
            nextBtn.addEventListener('click', () => {
                viewMonth += 1;
                if (viewMonth > 12) {
                    viewMonth = 1;
                    viewYear += 1;
                }
                renderGrid();
            });
        }

        if (clearBtn) {
            clearBtn.addEventListener('click', () => {
                selected.clear();
                render();
            });
        }

        render();
    }

    window.initAvailabilityDateCalendars = function () {
        document.querySelectorAll('[data-availability-calendar]').forEach(initCalendar);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initAvailabilityDateCalendars);
    } else {
        window.initAvailabilityDateCalendars();
    }
})();
</script>
@endonce
