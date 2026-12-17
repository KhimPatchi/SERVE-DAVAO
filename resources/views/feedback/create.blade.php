@extends('layouts.sidebar.sidebar')

@section('title', 'Event Feedback — ' . $event->title)

@section('content')
<div class="min-h-screen bg-gradient-to-br from-gray-50 to-gray-100/50 p-4 sm:p-8">
  <div class="max-w-3xl mx-auto space-y-6">

    {{-- Top Navigation --}}
    <div class="flex items-center justify-between">
      <a href="{{ route('events.show', $event) }}"
         class="inline-flex items-center gap-2 text-sm font-medium text-gray-500 hover:text-emerald-600 transition-colors">
        <i class="bi bi-arrow-left"></i>
        <span>Back to Event</span>
      </a>
    </div>

    {{-- Flash Banners --}}
    @if(session('success'))
      <div class="flex items-center gap-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800">
        <i class="bi bi-check-circle-fill text-emerald-500 text-lg"></i>
        <span class="font-medium">{{ session('success') }}</span>
      </div>
    @endif

    @if(session('info'))
      <div class="flex items-center gap-3 p-4 rounded-xl bg-blue-50 border border-blue-200 text-blue-800">
        <i class="bi bi-info-circle-fill text-blue-500 text-lg"></i>
        <span class="font-medium">{{ session('info') }}</span>
      </div>
    @endif

    @if(session('error'))
      <div class="flex items-center gap-3 p-4 rounded-xl bg-red-50 border border-red-200 text-red-800">
        <i class="bi bi-exclamation-triangle-fill text-red-500 text-lg"></i>
        <span class="font-medium">{{ session('error') }}</span>
      </div>
    @endif

    {{-- Event Summary Header --}}
    @php
      $formattedDate = $event->date
          ? $event->date->copy()->setTimezone(config('app.timezone'))->format('M j, Y g:i A')
          : 'TBD';
    @endphp
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 sm:p-8">
      <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-semibold border border-emerald-100 mb-3">
        <i class="bi bi-star-fill"></i>
        <span>Share Your Feedback</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 tracking-tight">{{ $event->title }}</h1>
      <div class="flex flex-wrap items-center gap-4 text-sm text-gray-600 mt-3">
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

    {{-- Feedback Form --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 sm:p-8">
      <form action="{{ route('feedback.store', $event) }}" method="POST" class="space-y-6">
        @csrf

        {{-- Overall Rating (Required 1-5) --}}
        <div>
          <label class="block text-sm font-semibold text-gray-800 mb-2">
            Overall Experience <span class="text-red-500">*</span>
          </label>
          <p class="text-xs text-gray-500 mb-3">Rate your overall experience from 1 (Poor) to 5 (Excellent).</p>
          <div class="grid grid-cols-5 gap-2 sm:gap-3">
            @for($rating = 1; $rating <= 5; $rating++)
              <label class="cursor-pointer">
                <input type="radio"
                       name="overall_rating"
                       value="{{ $rating }}"
                       class="peer sr-only"
                       {{ (string) old('overall_rating') === (string) $rating ? 'checked' : '' }}
                       required>
                <div class="flex flex-col items-center justify-center py-3 px-2 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 peer-checked:bg-emerald-50 peer-checked:border-emerald-500 peer-checked:text-emerald-700 hover:border-emerald-300 transition-all">
                  <span class="text-lg font-bold">{{ $rating }}</span>
                  <span class="text-[11px] font-medium flex items-center gap-0.5 text-amber-500">
                    <i class="bi bi-star-fill"></i>
                  </span>
                </div>
              </label>
            @endfor
          </div>
          @error('overall_rating')
            <p class="mt-2 text-sm text-red-600 font-medium">{{ $message }}</p>
          @enderror
        </div>

        {{-- Organization Rating (Optional 1-5) --}}
        <div>
          <label class="block text-sm font-semibold text-gray-800 mb-2">
            Event Organization <span class="text-xs font-normal text-gray-400">(Optional)</span>
          </label>
          <p class="text-xs text-gray-500 mb-3">How well-organized and coordinated was the event?</p>
          <div class="grid grid-cols-5 gap-2 sm:gap-3">
            @for($rating = 1; $rating <= 5; $rating++)
              <label class="cursor-pointer">
                <input type="radio"
                       name="organization_rating"
                       value="{{ $rating }}"
                       class="peer sr-only"
                       {{ (string) old('organization_rating') === (string) $rating ? 'checked' : '' }}>
                <div class="flex flex-col items-center justify-center py-2.5 px-2 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 peer-checked:bg-emerald-50 peer-checked:border-emerald-500 peer-checked:text-emerald-700 hover:border-emerald-300 transition-all">
                  <span class="text-base font-bold">{{ $rating }}</span>
                  <span class="text-[11px] text-amber-500"><i class="bi bi-star-fill"></i></span>
                </div>
              </label>
            @endfor
          </div>
          @error('organization_rating')
            <p class="mt-2 text-sm text-red-600 font-medium">{{ $message }}</p>
          @enderror
        </div>

        {{-- Impact Rating (Optional 1-5) --}}
        <div>
          <label class="block text-sm font-semibold text-gray-800 mb-2">
            Community Impact <span class="text-xs font-normal text-gray-400">(Optional)</span>
          </label>
          <p class="text-xs text-gray-500 mb-3">How meaningful was the event's impact on the community?</p>
          <div class="grid grid-cols-5 gap-2 sm:gap-3">
            @for($rating = 1; $rating <= 5; $rating++)
              <label class="cursor-pointer">
                <input type="radio"
                       name="impact_rating"
                       value="{{ $rating }}"
                       class="peer sr-only"
                       {{ (string) old('impact_rating') === (string) $rating ? 'checked' : '' }}>
                <div class="flex flex-col items-center justify-center py-2.5 px-2 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 peer-checked:bg-emerald-50 peer-checked:border-emerald-500 peer-checked:text-emerald-700 hover:border-emerald-300 transition-all">
                  <span class="text-base font-bold">{{ $rating }}</span>
                  <span class="text-[11px] text-amber-500"><i class="bi bi-star-fill"></i></span>
                </div>
              </label>
            @endfor
          </div>
          @error('impact_rating')
            <p class="mt-2 text-sm text-red-600 font-medium">{{ $message }}</p>
          @enderror
        </div>

        {{-- Would Recommend (Required Boolean 1/0) --}}
        <div>
          <label class="block text-sm font-semibold text-gray-800 mb-2">
            Would you recommend this organizer's events to other volunteers? <span class="text-red-500">*</span>
          </label>
          <div class="grid grid-cols-2 gap-3">
            <label class="cursor-pointer">
              <input type="radio"
                     name="would_recommend"
                     value="1"
                     class="peer sr-only"
                     {{ old('would_recommend') === '1' ? 'checked' : '' }}
                     required>
              <div class="flex items-center justify-center gap-2 py-3 px-4 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 font-semibold peer-checked:bg-emerald-50 peer-checked:border-emerald-500 peer-checked:text-emerald-700 hover:border-emerald-300 transition-all">
                <i class="bi bi-hand-thumbs-up-fill"></i>
                <span>Yes</span>
              </div>
            </label>
            <label class="cursor-pointer">
              <input type="radio"
                     name="would_recommend"
                     value="0"
                     class="peer sr-only"
                     {{ old('would_recommend') === '0' ? 'checked' : '' }}
                     required>
              <div class="flex items-center justify-center gap-2 py-3 px-4 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 font-semibold peer-checked:bg-red-50 peer-checked:border-red-400 peer-checked:text-red-700 hover:border-red-300 transition-all">
                <i class="bi bi-hand-thumbs-down-fill"></i>
                <span>No</span>
              </div>
            </label>
          </div>
          @error('would_recommend')
            <p class="mt-2 text-sm text-red-600 font-medium">{{ $message }}</p>
          @enderror
        </div>

        {{-- Comment (Optional, maxlength 1000) --}}
        <div>
          <label for="comment" class="block text-sm font-semibold text-gray-800 mb-2">
            Comments <span class="text-xs font-normal text-gray-400">(Optional)</span>
          </label>
          <textarea id="comment"
                    name="comment"
                    rows="4"
                    maxlength="1000"
                    placeholder="Share what went well or what could be improved..."
                    class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-emerald-400 focus:border-transparent transition-all">{{ old('comment') }}</textarea>
          <div class="flex items-center justify-between mt-1.5">
            <div>
              @error('comment')
                <p class="text-sm text-red-600 font-medium">{{ $message }}</p>
              @enderror
            </div>
            <span class="text-xs text-gray-400">Max 1000 characters</span>
          </div>
        </div>

        {{-- Submit --}}
        <div class="flex items-center justify-between pt-2 border-t border-gray-100">
          <a href="{{ route('events.show', $event) }}"
             class="text-sm font-medium text-gray-500 hover:text-gray-800 transition-colors">
            Cancel
          </a>
          <button type="submit"
                  class="inline-flex items-center gap-2 px-6 py-3 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-xl shadow-sm transition-all">
            <i class="bi bi-send-fill"></i>
            <span>Submit Feedback</span>
          </button>
        </div>
      </form>
    </div>

  </div>
</div>
@endsection
