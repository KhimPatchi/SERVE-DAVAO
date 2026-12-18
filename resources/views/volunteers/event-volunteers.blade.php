@extends('layouts.sidebar.sidebar')

@section('title', 'Volunteer Roster — ' . $event->title)

@section('content')
<div class="min-h-screen bg-gradient-to-br from-gray-50 to-gray-100/50 p-4 sm:p-8">
  <div class="max-w-6xl mx-auto space-y-6">

    {{-- Top Navigation & Actions --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <nav class="flex items-center space-x-2 text-sm text-gray-400">
        <a href="{{ route('dashboard') }}" class="transition-colors hover:text-emerald-600 font-medium">Dashboard</a>
        <span>/</span>
        <a href="{{ route('volunteers.organized-events') }}" class="transition-colors hover:text-emerald-600 font-medium">My Events</a>
        <span>/</span>
        <span class="text-gray-700 font-semibold">Volunteer Roster</span>
      </nav>

      <div class="flex flex-wrap items-center gap-3">
        <a href="{{ route('volunteers.organized-events') }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:border-gray-300 text-gray-700 hover:text-gray-900 font-semibold rounded-xl text-sm transition-all shadow-sm">
          <i class="bi bi-arrow-left"></i>
          <span>Back to My Events</span>
        </a>
        <a href="{{ route('events.show', $event) }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-xl text-sm transition-all shadow-sm">
          <i class="bi bi-box-arrow-up-right"></i>
          <span>View Event Page</span>
        </a>
      </div>
    </div>

    {{-- Event Summary Card --}}
    @php
      $progressPercent = $event->required_volunteers > 0
          ? min(100, round(($event->current_volunteers / $event->required_volunteers) * 100, 1))
          : 0;
      $formattedDate = $event->date
          ? $event->date->copy()->setTimezone(config('app.timezone'))->format('M j, Y g:i A')
          : 'TBD';
    @endphp
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 sm:p-8">
      <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
        <div class="space-y-2">
          <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-semibold border border-emerald-100">
            <i class="bi bi-people-fill"></i>
            <span>Event Volunteer Roster</span>
          </div>
          <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 tracking-tight">{{ $event->title }}</h1>
          <div class="flex flex-wrap items-center gap-4 text-sm text-gray-600 pt-1">
            <span class="inline-flex items-center gap-1.5">
              <i class="bi bi-calendar-event text-emerald-500"></i>
              <span>{{ $formattedDate }}</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
              <i class="bi bi-geo-alt text-emerald-500"></i>
              <span>{{ $event->location }}</span>
            </span>
          </div>
        </div>

        <div class="w-full lg:w-72 bg-gray-50 rounded-xl p-4 border border-gray-100">
          <div class="flex items-center justify-between text-sm font-semibold text-gray-700 mb-2">
            <span>Filled Spots</span>
            <span class="text-emerald-700">{{ $event->current_volunteers }}/{{ $event->required_volunteers }}</span>
          </div>
          <div class="w-full bg-gray-200 rounded-full h-2.5 overflow-hidden">
            <div class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-teal-500 transition-all duration-500"
                 style="width: {{ $progressPercent }}%"></div>
          </div>
          <p class="text-xs text-gray-500 mt-2">{{ $progressPercent }}% of required volunteers</p>
        </div>
      </div>
    </div>

    {{-- Roster List --}}
    @if($volunteers->isEmpty())
      <div class="bg-white rounded-2xl border-2 border-dashed border-gray-200 p-12 text-center">
        <div class="w-16 h-16 bg-emerald-50 rounded-full flex items-center justify-center mx-auto mb-4">
          <i class="bi bi-people text-3xl text-emerald-500"></i>
        </div>
        <h2 class="text-xl font-bold text-gray-900 mb-2">No volunteers registered yet</h2>
        <p class="text-gray-500 max-w-md mx-auto mb-6">
          Once volunteers join or interact with this event, their registration status and details will appear here.
        </p>
        <a href="{{ route('volunteers.organized-events') }}"
           class="inline-flex items-center gap-2 px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-xl text-sm transition-all shadow-sm">
          <i class="bi bi-arrow-left"></i>
          <span>Back to My Events</span>
        </a>
      </div>
    @else
      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
          <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
            <span class="w-1.5 h-5 bg-gradient-to-b from-emerald-500 to-teal-500 rounded-full"></span>
            <span>Registrations ({{ $volunteers->count() }})</span>
          </h2>
        </div>

        <div class="divide-y divide-gray-100">
          @foreach($volunteers as $vRecord)
            @php
              $vUser = $vRecord->volunteer;
              $vAvatarUrl = null;
              if ($vUser && $vUser->google_avatar) {
                  $vAvatarUrl = $vUser->google_avatar;
              } elseif ($vUser && $vUser->avatar) {
                  $vAvatarUrl = str_starts_with($vUser->avatar, 'http')
                      ? $vUser->avatar
                      : asset('storage/' . $vUser->avatar);
              }
              $vInitial = $vUser ? strtoupper(substr($vUser->name, 0, 1)) : 'V';

              $statusStyles = [
                  'registered' => ['bg-green-100 text-green-800 border-green-200', 'bi-person-check-fill', 'Registered'],
                  'attended'   => ['bg-emerald-100 text-emerald-800 border-emerald-200', 'bi-check2-circle', 'Attended'],
                  'no-show'    => ['bg-red-100 text-red-800 border-red-200', 'bi-x-circle', 'No-Show'],
                  'cancelled'  => ['bg-gray-100 text-red-700 border-gray-200', 'bi-slash-circle', 'Cancelled'],
              ];
              [$badgeClass, $badgeIcon, $badgeLabel] = $statusStyles[$vRecord->status]
                  ?? ['bg-gray-100 text-gray-700 border-gray-200', 'bi-info-circle', ucfirst($vRecord->status)];

              $registeredAt = $vRecord->created_at
                  ? $vRecord->created_at->copy()->setTimezone(config('app.timezone'))->format('M j, Y g:i A')
                  : 'N/A';
            @endphp

            <div class="p-6 hover:bg-gray-50/70 transition-colors">
              <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div class="flex items-start sm:items-center gap-4 min-w-0">
                  {{-- Avatar --}}
                  <div class="w-12 h-12 rounded-full bg-gradient-to-br from-emerald-500 to-teal-500 flex items-center justify-center border-2 border-emerald-200 shadow-sm overflow-hidden flex-shrink-0">
                    @if($vAvatarUrl)
                      <img src="{{ $vAvatarUrl }}" alt="{{ $vUser->name ?? 'Volunteer' }}" class="w-full h-full object-cover">
                    @else
                      <span class="text-white font-bold text-base">{{ $vInitial }}</span>
                    @endif
                  </div>

                  {{-- Volunteer Info --}}
                  <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2.5">
                      <h3 class="font-bold text-gray-900 text-base truncate">{{ $vUser->name ?? 'Volunteer' }}</h3>
                      <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $badgeClass }}">
                        <i class="bi {{ $badgeIcon }}"></i>
                        <span>{{ $badgeLabel }}</span>
                      </span>
                      @if(($vRecord->hours_volunteered ?? 0) > 0)
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-teal-50 text-teal-700 border border-teal-200">
                          <i class="bi bi-clock-fill"></i>
                          <span>{{ $vRecord->hours_volunteered }} {{ (float) $vRecord->hours_volunteered === 1.0 ? 'hr' : 'hrs' }}</span>
                        </span>
                      @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-600">
                      @if($vUser && $vUser->email)
                        <span class="inline-flex items-center gap-1.5 truncate">
                          <i class="bi bi-envelope text-gray-400"></i>
                          <span>{{ $vUser->email }}</span>
                        </span>
                      @endif
                      @if($vUser && $vUser->phone)
                        <span class="inline-flex items-center gap-1.5">
                          <i class="bi bi-telephone text-gray-400"></i>
                          <span>{{ $vUser->phone }}</span>
                        </span>
                      @endif
                    </div>
                  </div>
                </div>

                {{-- Registration Timestamp --}}
                <div class="text-xs text-gray-500 md:text-right flex-shrink-0">
                  <span class="block font-medium text-gray-400 uppercase tracking-wider">Registered</span>
                  <span class="font-semibold text-gray-700">{{ $registeredAt }}</span>
                </div>
              </div>

              {{-- Cancellation Reason Block (cancelled rows only) --}}
              @if($vRecord->status === 'cancelled')
                <div class="mt-4 ml-0 sm:ml-16 p-3.5 rounded-xl bg-red-50/70 border border-red-100 text-sm space-y-2">
                  @if($vRecord->isAutoWithdrawn())
                    <div>
                      <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-200">
                        <i class="bi bi-calendar-x-fill"></i>
                        <span>Auto-withdrawn (availability mismatch)</span>
                      </span>
                    </div>
                  @endif
                  <div class="flex items-start gap-2 text-red-800">
                    <i class="bi bi-chat-left-text-fill text-red-500 mt-0.5 flex-shrink-0"></i>
                    <div>
                      <span class="font-semibold">Cancellation reason:</span>
                      <span class="text-red-700">{{ $vRecord->cancellation_reason ?: 'No reason provided.' }}</span>
                    </div>
                  </div>
                </div>
              @endif
            </div>
          @endforeach
        </div>
      </div>
    @endif

  </div>
</div>
@endsection
