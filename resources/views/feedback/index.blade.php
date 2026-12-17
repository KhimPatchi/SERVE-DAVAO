@extends('layouts.sidebar.sidebar')

@section('title', 'Event Feedback — ' . $event->title)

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
        <span class="text-gray-700 font-semibold">Event Feedback</span>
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

    {{-- Event Header --}}
    @php
      $formattedDate = $event->date
          ? $event->date->copy()->setTimezone(config('app.timezone'))->format('M j, Y g:i A')
          : 'TBD';
      $totalFeedback = (int) ($stats->total_feedback ?? 0);
      $recommendCount = (int) ($stats->recommend_count ?? 0);
      $recommendPct = $totalFeedback > 0 ? round(($recommendCount / $totalFeedback) * 100) : 0;
      $avgOverall = $stats && $stats->avg_overall !== null ? number_format((float) $stats->avg_overall, 1) : 'N/A';
      $avgOrganization = $stats && $stats->avg_organization !== null ? number_format((float) $stats->avg_organization, 1) : 'N/A';
      $avgImpact = $stats && $stats->avg_impact !== null ? number_format((float) $stats->avg_impact, 1) : 'N/A';
    @endphp
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 sm:p-8">
      <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-semibold border border-emerald-100 mb-3">
        <i class="bi bi-chat-square-quote-fill"></i>
        <span>Volunteer Feedback Summary</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 tracking-tight">{{ $event->title }}</h1>
      <div class="flex flex-wrap items-center gap-4 text-sm text-gray-600 mt-2">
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

    {{-- Stats Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <div class="flex items-center justify-between mb-2">
          <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Overall Rating</span>
          <i class="bi bi-star-fill text-amber-500"></i>
        </div>
        <div class="text-3xl font-bold text-gray-900">{{ $avgOverall }}</div>
        <p class="text-xs text-gray-400 mt-1">Out of 5.0</p>
      </div>

      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <div class="flex items-center justify-between mb-2">
          <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Organization</span>
          <i class="bi bi-diagram-3-fill text-emerald-500"></i>
        </div>
        <div class="text-3xl font-bold text-gray-900">{{ $avgOrganization }}</div>
        <p class="text-xs text-gray-400 mt-1">Average score</p>
      </div>

      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <div class="flex items-center justify-between mb-2">
          <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Community Impact</span>
          <i class="bi bi-heart-fill text-teal-500"></i>
        </div>
        <div class="text-3xl font-bold text-gray-900">{{ $avgImpact }}</div>
        <p class="text-xs text-gray-400 mt-1">Average score</p>
      </div>

      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <div class="flex items-center justify-between mb-2">
          <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Responses</span>
          <i class="bi bi-chat-dots-fill text-blue-500"></i>
        </div>
        <div class="text-3xl font-bold text-gray-900">{{ $totalFeedback }}</div>
        <p class="text-xs text-gray-400 mt-1">Total feedback</p>
      </div>

      <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <div class="flex items-center justify-between mb-2">
          <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Recommend</span>
          <i class="bi bi-hand-thumbs-up-fill text-emerald-600"></i>
        </div>
        <div class="text-3xl font-bold text-emerald-700">{{ $recommendPct }}%</div>
        <p class="text-xs text-gray-400 mt-1">{{ $recommendCount }} of {{ $totalFeedback }} volunteers</p>
      </div>
    </div>

    {{-- Feedback List --}}
    @if($feedbacks->isEmpty())
      <div class="bg-white rounded-2xl border-2 border-dashed border-gray-200 p-12 text-center">
        <div class="w-16 h-16 bg-emerald-50 rounded-full flex items-center justify-center mx-auto mb-4">
          <i class="bi bi-chat-square-text text-3xl text-emerald-500"></i>
        </div>
        <h2 class="text-xl font-bold text-gray-900 mb-2">No feedback submitted yet</h2>
        <p class="text-gray-500 max-w-md mx-auto">
          Volunteer ratings and comments will appear here once participants submit their post-event feedback.
        </p>
      </div>
    @else
      <div class="space-y-4">
        @foreach($feedbacks as $feedback)
          @php
            $submittedAt = $feedback->created_at
                ? $feedback->created_at->copy()->setTimezone(config('app.timezone'))->format('M j, Y g:i A')
                : 'N/A';
          @endphp
          <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
              <div>
                <h3 class="font-bold text-gray-900 text-base">{{ $feedback->volunteer->name ?? 'Volunteer' }}</h3>
                <p class="text-xs text-gray-500">Submitted {{ $submittedAt }}</p>
              </div>
              <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold w-fit {{ $feedback->would_recommend ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-700' }}">
                <i class="bi {{ $feedback->would_recommend ? 'bi-hand-thumbs-up-fill' : 'bi-hand-thumbs-down-fill' }}"></i>
                <span>{{ $feedback->would_recommend ? 'Recommends' : 'Does not recommend' }}</span>
              </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
              <div class="px-4 py-2.5 rounded-xl bg-gray-50 border border-gray-100 flex items-center justify-between">
                <span class="text-xs font-semibold text-gray-500">Overall</span>
                <span class="text-sm font-bold text-gray-900">{{ $feedback->overall_rating }}/5</span>
              </div>
              <div class="px-4 py-2.5 rounded-xl bg-gray-50 border border-gray-100 flex items-center justify-between">
                <span class="text-xs font-semibold text-gray-500">Organization</span>
                <span class="text-sm font-bold text-gray-900">{{ $feedback->organization_rating !== null ? $feedback->organization_rating . '/5' : 'N/A' }}</span>
              </div>
              <div class="px-4 py-2.5 rounded-xl bg-gray-50 border border-gray-100 flex items-center justify-between">
                <span class="text-xs font-semibold text-gray-500">Impact</span>
                <span class="text-sm font-bold text-gray-900">{{ $feedback->impact_rating !== null ? $feedback->impact_rating . '/5' : 'N/A' }}</span>
              </div>
            </div>

            @if($feedback->comment)
              <div class="p-4 rounded-xl bg-emerald-50/50 border border-emerald-100 text-sm text-gray-700 leading-relaxed">
                {{ $feedback->comment }}
              </div>
            @endif
          </div>
        @endforeach
      </div>

      <div class="pt-2">
        {{ $feedbacks->links() }}
      </div>
    @endif

  </div>
</div>
@endsection
