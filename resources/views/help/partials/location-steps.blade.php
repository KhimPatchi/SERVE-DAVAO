@php
    $mode = $mode ?? 'os';
@endphp

@if ($mode === 'permission')
    <div class="space-y-3">
        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
            {{ config('location_help.permission_intro') }}
        </p>
        <ol class="space-y-2.5">
            @foreach (config('location_help.permission_steps') as $index => $step)
                <li class="flex items-start gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                    <span class="w-5 h-5 rounded-full bg-emerald-600 text-white text-[11px] font-bold flex items-center justify-center shrink-0 mt-0.5">
                        {{ $index + 1 }}
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-slate-800">{{ $step['label'] }}</p>
                        <p class="text-xs text-slate-600 leading-relaxed mt-0.5">{{ $step['detail'] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
@else
    @php
        $osKey = $osKey ?? 'windows';
        $osData = $osData ?? config("location_help.oses.{$osKey}", []);
    @endphp
    <div class="space-y-3">
        @if (!empty($osData['summary']))
            <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                {{ $osData['summary'] }}
            </p>
        @endif

        <ol class="space-y-2.5">
            @foreach ($osData['steps'] ?? [] as $index => $step)
                <li class="flex items-start gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                    <span class="w-5 h-5 rounded-full bg-emerald-600 text-white text-[11px] font-bold flex items-center justify-center shrink-0 mt-0.5">
                        {{ $index + 1 }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold text-slate-800">{{ $step['title'] }}</p>
                        @if (!empty($step['description']))
                            <p class="text-xs text-slate-600 leading-relaxed mt-0.5">{{ $step['description'] }}</p>
                        @endif
                        @if (!empty($step['items']))
                            <ul class="mt-1.5 space-y-1 text-xs text-slate-700 list-disc pl-4">
                                @foreach ($step['items'] as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
@endif
