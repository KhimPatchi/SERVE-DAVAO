@extends ('layouts.sidebar.sidebar')

@section ('title', 'Edit Profile')

@push ('head')
<link href="https://api.mapbox.com/mapbox-gl-js/v3.3.0/mapbox-gl.css" rel="stylesheet">
<link href="https://api.mapbox.com/mapbox-gl-js/plugins/mapbox-gl-geocoder/v5.0.0/mapbox-gl-geocoder.css" rel="stylesheet">
<style>
    #user-map { width: 100%; height: 280px; border-radius: 1rem; }
    .mapboxgl-ctrl-geocoder {
        width: 100% !important;
        max-width: 100% !important;
        min-width: 100% !important;
        box-shadow: none !important;
        border: 1px solid #e5e7eb !important;
        border-radius: 0.75rem !important;
        float: none !important;
        margin: 0 0 0.75rem 0 !important;
        position: relative !important;
        box-sizing: border-box !important;
    }
    .mapboxgl-ctrl-geocoder--input {
        padding-left: 36px !important;
        padding-right: 36px !important;
        height: 44px !important;
        font-size: 0.875rem !important;
        width: 100% !important;
        box-sizing: border-box !important;
        border-radius: 0.75rem !important;
    }
    .mapboxgl-ctrl-geocoder--icon-search {
        top: 12px !important;
        left: 10px !important;
        position: absolute !important;
    }
</style>
@endpush

@section ('content')
<div class="p-4 md:p-6 bg-gray-50 min-h-screen">
  
  <!-- Header -->
  <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center mb-8 gap-6">
    <div class="flex-1">
      <h1 class="text-3xl md:text-4xl font-bold text-gray-900 mb-3">
        Edit Your Profile
      </h1>
      <p class="text-base text-gray-600 max-w-2xl">
        Manage your personal information, security settings, and account preferences.
      </p>
    </div>
    
    <!-- User Profile Badge -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
      <div class="flex items-center gap-4">
        <div class="relative">
          @php
            $avatarSrc = Auth::user()->avatar_url;
          @endphp
          
          @if($avatarSrc)
            <img src="{{ $avatarSrc }}" 
                 alt="{{ Auth::user()->name }}" 
                 class="w-14 h-14 rounded-lg object-cover"
                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
            <div class="w-14 h-14 bg-gray-800 rounded-lg flex items-center justify-center" style="display: none;">
              <span class="text-white font-semibold text-lg">
                {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
              </span>
            </div>
          @else
            <div class="w-14 h-14 bg-gray-800 rounded-lg flex items-center justify-center">
              <span class="text-white font-semibold text-lg">
                {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
              </span>
            </div>
          @endif
        </div>
        <div class="flex-1 min-w-0">
          <h3 class="font-semibold text-gray-900 text-base truncate">{{ Auth::user()->name }}</h3>
          <p class="text-sm text-gray-500 truncate">{{ Auth::user()->email }}</p>
        </div>
      </div>
    </div>
  </div>

  <!-- Messages -->
  @if(session('success'))
    <div class="mb-8 bg-white border border-gray-300 text-gray-800 px-6 py-4 rounded-lg flex items-center gap-4 shadow-sm" role="alert">
      <div class="flex-shrink-0 w-10 h-10 bg-gray-100 rounded-lg flex items-center justify-center">
        <i class="bi bi-check-circle-fill text-gray-700 text-lg"></i>
      </div>
      <div class="flex-1">
        <strong class="font-semibold">Success!</strong>
        <p class="mt-1 text-sm">{{ session('success') }}</p>
      </div>
      <button class="text-gray-500 hover:text-gray-700 transition-colors" onclick="this.parentElement.remove()">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>
  @endif

  @if($errors->any())
    <div class="mb-8 bg-white border border-red-300 text-red-800 px-6 py-4 rounded-lg shadow-sm" role="alert">
      <div class="flex items-center gap-4">
        <div class="flex-shrink-0 w-10 h-10 bg-red-50 rounded-lg flex items-center justify-center">
          <i class="bi bi-exclamation-triangle-fill text-red-600 text-lg"></i>
        </div>
        <div class="flex-1">
          <strong class="font-semibold">Please check your input:</strong>
          <ul class="mt-2 space-y-1 text-sm">
            @foreach($errors->all() as $error)
              <li class="flex items-center gap-2">
                <i class="bi bi-dot"></i>
                {{ $error }}
              </li>
            @endforeach
          </ul>
        </div>
      </div>
    </div>
  @endif

  <div class="grid grid-cols-1 xl:grid-cols-4 gap-8">
    <!-- Navigation Sidebar -->
    <div class="xl:col-span-1 space-y-6">
      <!-- Progress Card -->
      <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <h3 class="font-semibold text-gray-900 mb-4 flex items-center gap-2">
          <i class="bi bi-graph-up text-gray-600"></i>
          Profile Completion
        </h3>
        <div class="space-y-4">
          <div class="flex justify-between items-center">
            <span class="text-sm font-medium text-gray-600">Basic Info</span>
            <span class="text-sm font-semibold text-gray-900">100%</span>
          </div>
          <div class="w-full bg-gray-200 rounded-full h-2">
            <div class="bg-gray-800 h-2 rounded-full transition-all duration-1000" style="width: 100%"></div>
          </div>
          
          <div class="flex justify-between items-center">
            <span class="text-sm font-medium text-gray-600">Contact Details</span>
            <span class="text-sm font-semibold text-gray-900">80%</span>
          </div>
          <div class="w-full bg-gray-200 rounded-full h-2">
            <div class="bg-gray-800 h-2 rounded-full transition-all duration-1000" style="width: 80%"></div>
          </div>
        </div>
      </div>

      <!-- Quick Stats -->
      <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <h3 class="font-semibold text-gray-900 mb-4 flex items-center gap-2">
          <i class="bi bi-activity text-gray-600"></i>
          Account Stats
        </h3>
        <div class="space-y-4">
          <div class="flex justify-between items-center">
            <span class="text-gray-600">Member Since</span>
            <span class="font-semibold text-gray-900">{{ $user->created_at->format('M Y') }}</span>
          </div>
          <div class="flex justify-between items-center">
            <span class="text-gray-600">Events Joined</span>
            <span class="font-semibold text-gray-900">12</span>
          </div>
          <div class="flex justify-between items-center">
            <span class="text-gray-600">Hours Volunteered</span>
            <span class="font-semibold text-gray-900">48h</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Main Content -->
    <div class="xl:col-span-3 space-y-8">
      <!-- Personal Information Card -->
      <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="border-b border-gray-200 px-6 py-5 bg-gray-50">
          <h2 class="text-xl font-semibold text-gray-900 flex items-center gap-3">
            <i class="bi bi-person-badge text-gray-700 text-xl"></i>
            Personal Information
          </h2>
          <p class="text-gray-600 mt-1 text-sm">Update your basic profile details and contact information</p>
        </div>
        <div class="p-6">
          <form id="profile-edit-form" method="POST" action="{{ route('profile.update') }}" class="space-y-6"
                x-data="{ availabilityInvalid: false }"
                @availability-window-invalid.window="availabilityInvalid = $event.detail.invalid"
                @submit="if (availabilityInvalid) { $event.preventDefault(); }">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
              <!-- Name Field -->
              <div class="group">
                <label for="name" class="block text-sm font-medium text-gray-700 mb-2">
                  Full Name *
                </label>
                <input id="name" type="text" 
                      class="block w-full border border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 px-4 py-2.5 transition-all @error ('name') border-red-300 bg-red-50 @enderror" 
                      name="name" value="{{ old('name', $user->name) }}" required
                      placeholder="Enter your full name">
                @error ('name')
                  <p class="mt-2 text-sm text-red-600 flex items-center gap-2">
                    <i class="bi bi-exclamation-circle"></i>
                    {{ $message }}
                  </p>
                @enderror
              </div>

              <!-- Email Field -->
              <div class="group">
                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                  Email Address *
                </label>
                <input id="email" type="email" 
                      class="block w-full border border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 px-4 py-2.5 transition-all @error ('email') border-red-300 bg-red-50 @enderror" 
                      name="email" value="{{ old('email', $user->email) }}" required
                      placeholder="Enter your email address">
                @error ('email')
                  <p class="mt-2 text-sm text-red-600 flex items-center gap-2">
                    <i class="bi bi-exclamation-circle"></i>
                    {{ $message }}
                  </p>
                @enderror
              </div>

              <!-- Phone Field -->
              <div class="group">
                <label for="phone" class="block text-sm font-medium text-gray-700 mb-2">
                  Phone Number
                </label>
                <input id="phone" type="tel" 
                      class="block w-full border border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 px-4 py-2.5 transition-all" 
                      name="phone" value="{{ old('phone', $user->phone ?? '') }}"
                      placeholder="+1 (555) 123-4567">
              </div>

              <!-- Location Field -->
              <div class="group">
                <label for="location" class="block text-sm font-medium text-gray-700 mb-2">
                  Location
                </label>
                <input id="location" type="text" 
                      class="block w-full border border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 px-4 py-2.5 transition-all" 
                      name="location" value="{{ old('location', $user->location ?? '') }}"
                      placeholder="Your city or region">
              </div>
            </div>

            <!-- Bio Field -->
            <div class="group">
              <label for="bio" class="block text-sm font-medium text-gray-700 mb-2">
                Bio
              </label>
              <textarea id="bio" name="bio" rows="4" 
                       class="block w-full border border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 px-4 py-2.5 transition-all resize-none"
                       placeholder="Tell us about yourself, your interests, and what motivates you to volunteer...">{{ old('bio', $user->bio ?? '') }}</textarea>
              <div class="flex justify-between items-center mt-2">
                <p class="text-sm text-gray-500 flex items-center gap-1">
                  <i class="bi bi-info-circle"></i>
                  Share your story with the community
                </p>
                <span id="bioCounter" class="text-xs text-gray-400">0/500</span>
              </div>
            </div>

            <hr class="border-gray-200 my-8">

            <!-- Volunteer Preferences Section -->
            <div class="space-y-6">
              <!-- Section Header -->
              <div class="rounded-lg bg-gray-50 border border-gray-200 p-5">
                <div class="flex items-start gap-3">
                  <div class="w-10 h-10 rounded-lg bg-purple-600 flex items-center justify-center text-white text-lg flex-shrink-0 shadow-sm">
                    <i class="bi bi-stars"></i>
                  </div>
                  <div class="flex-1">
                    <h3 class="text-lg font-bold text-gray-900 mb-1">Event Preferences</h3>
                    <p class="text-sm text-gray-500 font-medium">Personalize how we match you with Davao's volunteer opportunities</p>
                  </div>
                </div>
              </div>

              <!-- Your Location (Integrated) -->
              <div class="bg-white rounded-lg border border-gray-200 p-6 shadow-sm">
                <div class="flex items-center gap-3 mb-4">
                  <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center text-blue-600">
                    <i class="bi bi-geo-alt-fill"></i>
                  </div>
                  <h4 class="font-bold text-gray-900">Your Base Location</h4>
                </div>

                {{-- Hidden coordinate inputs --}}
                <input type="hidden" name="latitude"  id="user_latitude"  value="{{ old('latitude', $user->latitude) }}">
                <input type="hidden" name="longitude" id="user_longitude" value="{{ old('longitude', $user->longitude) }}">

                <div id="geocoder-container" class="mb-3 rounded-xl border border-gray-100"></div>
                <div id="user-map" class="border border-gray-100 shadow-sm mb-3"></div>

                <div id="coord-badge" class="{{ $user->latitude ? '' : 'hidden' }} flex items-center gap-2 text-xs text-purple-700 font-semibold bg-purple-50 px-3 py-2 rounded-lg inline-flex">
                    <i class="bi bi-geo-alt-fill text-purple-500"></i>
                    <span id="coord-text">
                        @if($user->latitude)
                            Stored Location: {{ number_format($user->latitude, 5) }}, {{ number_format($user->longitude, 5) }}
                        @endif
                    </span>
                </div>

                <!-- Explicit Nearby Toggle -->
                <div class="mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 bg-emerald-50/50 rounded-xl border border-emerald-100">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600 shrink-0">
                            <i class="bi bi-compass-fill"></i>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-gray-900">Match Radius Preference</p>
                            <p class="text-xs text-gray-500">Only recommend events within <span id="radius-val" class="font-bold text-emerald-600">{{ $user->preferred_radius ?? 15 }}km</span> of your location</p>
                        </div>
                    </div>
                    <div class="flex flex-col items-start sm:items-end gap-2 w-full sm:w-auto">
                        <input type="range" 
                               name="preferred_radius" 
                               id="preferred_radius" 
                               min="1" 
                               max="100" 
                               step="1"
                               value="{{ old('preferred_radius', $user->preferred_radius ?? 15) }}"
                               class="w-full sm:w-32 h-2 bg-emerald-100 rounded-lg appearance-none cursor-pointer accent-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                               oninput="document.getElementById('radius-val').innerText = this.value + 'km'">
                        <span class="text-[10px] text-gray-400 font-medium">1km - 100km</span>
                    </div>
                </div>
              </div>

              <!-- Preferred Activities Card -->
              <div class="bg-white rounded-lg border border-gray-200 p-5">
                <div class="flex items-center gap-2 mb-4">
                  <i class="bi bi-tag-fill text-gray-700"></i>
                  <label for="preferences" class="text-base font-medium text-gray-900">
                    Preferred Activities
                  </label>
                </div>
                <!-- Single input that is directly submitted — no hidden field needed -->
                <div class="relative">
                  <input type="text"
                         id="preferences"
                         name="preferences"
                         placeholder="e.g., teaching, tutoring, mentoring, environment, health..."
                         value="{{ old('preferences', $user->preferences) }}"
                         class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition-all placeholder:text-gray-400">
                </div>
                <p class="mt-2 text-xs text-gray-500 flex items-center gap-1">
                  <i class="bi bi-info-circle"></i>
                  Separate multiple activities with commas. This is used to match you with relevant events.
                </p>
              </div>
              <!-- Experience & Availability Row -->
              <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

                <!-- Match Priority Card -->
                <div class="col-span-full bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden mb-2">
                  <!-- Card Header -->
                  <div class="px-7 pt-6 pb-5 border-b border-gray-100">
                    <div class="flex items-center gap-2">
                      <i class="bi bi-sliders text-blue-500"></i>
                      <label class="text-sm font-bold text-gray-900">Recommendation Priority</label>
                      <span class="text-[10px] bg-blue-50 text-blue-600 px-2 py-0.5 rounded-full font-bold uppercase tracking-wide">Smart Match</span>
                    </div>
                    <p class="text-xs text-gray-400 mt-1.5 leading-relaxed">Choose what matters most to you. We'll adjust our recommendations accordingly.</p>
                  </div>

                  <!-- Priority Cards Grid -->
                  <div class="px-7 py-6">
                    {{-- Hidden Input for Priority --}}
                    <input type="hidden" name="primary_priority" id="primary_priority_input" value="{{ old('primary_priority', $user->primary_priority) ?? 'availability' }}">

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                      <!-- Schedule Card -->
                      <div id="card-availability"
                           onclick="selectPriority('availability')"
                           class="priority-card h-full p-6 border-2 rounded-2xl bg-white shadow-sm transition-all duration-300 cursor-pointer relative flex flex-col items-center text-center {{ (old('primary_priority', $user->primary_priority) == 'availability' || !$user->primary_priority) ? 'border-blue-500 bg-blue-50 ring-4 ring-blue-100/50' : 'border-gray-100 hover:border-blue-200 hover:bg-blue-50/30' }}">

                          <div class="icon-box w-14 h-14 rounded-2xl flex items-center justify-center mb-4 transition-colors {{ (old('primary_priority', $user->primary_priority) == 'availability' || !$user->primary_priority) ? 'bg-blue-200 text-blue-600' : 'bg-gray-100 text-gray-400' }}">
                            <i class="bi bi-calendar-event text-2xl"></i>
                          </div>
                          <h4 class="text-sm font-bold text-gray-900 mb-1.5">Schedule</h4>
                          <p class="text-[11px] text-gray-500 leading-relaxed">Focuses on events that fit your available time slots.</p>
                          <div class="selected-indicator mt-3 {{ (old('primary_priority', $user->primary_priority) == 'availability' || !$user->primary_priority) ? '' : 'hidden' }}">
                            <span class="inline-flex items-center gap-1 text-[10px] font-bold text-blue-600 bg-blue-100 px-2.5 py-0.5 rounded-full">
                              <i class="bi bi-check2"></i> Selected
                            </span>
                          </div>
                      </div>

                      <!-- Interests Card -->
                      <div id="card-interests"
                           onclick="selectPriority('interests')"
                           class="priority-card h-full p-6 border-2 rounded-2xl bg-white shadow-sm transition-all duration-300 cursor-pointer relative flex flex-col items-center text-center {{ old('primary_priority', $user->primary_priority) == 'interests' ? 'border-emerald-500 bg-emerald-50 ring-4 ring-emerald-100/50' : 'border-gray-100 hover:border-emerald-200 hover:bg-emerald-50/30' }}">

                          <div class="icon-box w-14 h-14 rounded-2xl flex items-center justify-center mb-4 transition-colors {{ old('primary_priority', $user->primary_priority) == 'interests' ? 'bg-emerald-200 text-emerald-600' : 'bg-gray-100 text-gray-400' }}">
                            <i class="bi bi-heart-fill text-2xl"></i>
                          </div>
                          <h4 class="text-sm font-bold text-gray-900 mb-1.5">Interests</h4>
                          <p class="text-[11px] text-gray-500 leading-relaxed">Prioritizes causes and activities you care about most.</p>
                          <div class="selected-indicator mt-3 {{ old('primary_priority', $user->primary_priority) == 'interests' ? '' : 'hidden' }}">
                            <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-600 bg-emerald-100 px-2.5 py-0.5 rounded-full">
                              <i class="bi bi-check2"></i> Selected
                            </span>
                          </div>
                      </div>

                      <!-- Location Card -->
                      <div id="card-location"
                           onclick="selectPriority('location')"
                           class="priority-card h-full p-6 border-2 rounded-2xl bg-white shadow-sm transition-all duration-300 cursor-pointer relative flex flex-col items-center text-center {{ old('primary_priority', $user->primary_priority) == 'location' ? 'border-orange-500 bg-orange-50 ring-4 ring-orange-100/50' : 'border-gray-100 hover:border-orange-200 hover:bg-orange-50/30' }}">

                          <div class="icon-box w-14 h-14 rounded-2xl flex items-center justify-center mb-4 transition-colors {{ old('primary_priority', $user->primary_priority) == 'location' ? 'bg-orange-200 text-orange-600' : 'bg-gray-100 text-gray-400' }}">
                            <i class="bi bi-geo-alt-fill text-2xl"></i>
                          </div>
                          <h4 class="text-sm font-bold text-gray-900 mb-1.5">Location</h4>
                          <p class="text-[11px] text-gray-500 leading-relaxed">Shows events closest to your current location first.</p>
                          <div class="selected-indicator mt-3 {{ old('primary_priority', $user->primary_priority) == 'location' ? '' : 'hidden' }}">
                            <span class="inline-flex items-center gap-1 text-[10px] font-bold text-orange-600 bg-orange-100 px-2.5 py-0.5 rounded-full">
                              <i class="bi bi-check2"></i> Selected
                            </span>
                          </div>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Experience Level Card -->
                <div class="col-span-full lg:col-span-1 bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                  <!-- Card Header -->
                  <div class="px-6 pt-6 pb-4 border-b border-gray-100">
                    <div class="flex items-center gap-2">
                      <i class="bi bi-bar-chart-fill text-purple-500"></i>
                      <label class="text-sm font-bold text-gray-900">Experience Level</label>
                    </div>
                    <p class="text-xs text-gray-400 mt-1.5">Select the level that best matches your background.</p>
                  </div>
                  <!-- Options -->
                  <div class="px-6 py-5">
                    <div class="grid grid-cols-3 gap-3">
                      <label class="relative cursor-pointer group">
                        <input type="radio" name="experience_level" value="beginner" class="peer sr-only" {{ old('experience_level', $user->experience_level) == 'beginner' ? 'checked' : '' }}>
                        <div class="h-full px-3 py-4 border-2 border-gray-100 rounded-xl peer-checked:border-purple-500 peer-checked:bg-purple-50 transition-all text-center hover:border-purple-200 shadow-sm">
                          <i class="bi bi-seedling text-2xl text-gray-400 group-hover:text-purple-400 peer-checked:text-purple-600 block mb-2.5"></i>
                          <p class="text-xs font-bold text-gray-800">Beginner</p>
                        </div>
                      </label>
                      <label class="relative cursor-pointer group">
                        <input type="radio" name="experience_level" value="intermediate" class="peer sr-only" {{ old('experience_level', $user->experience_level) == 'intermediate' ? 'checked' : '' }}>
                        <div class="h-full px-3 py-4 border-2 border-gray-100 rounded-xl peer-checked:border-purple-500 peer-checked:bg-purple-50 transition-all text-center hover:border-purple-200 shadow-sm">
                          <i class="bi bi-graph-up-arrow text-2xl text-gray-400 group-hover:text-purple-400 peer-checked:text-purple-600 block mb-2.5"></i>
                          <p class="text-xs font-bold text-gray-800">Intermediate</p>
                        </div>
                      </label>
                      <label class="relative cursor-pointer group">
                        <input type="radio" name="experience_level" value="advanced" class="peer sr-only" {{ old('experience_level', $user->experience_level) == 'advanced' ? 'checked' : '' }}>
                        <div class="h-full px-3 py-4 border-2 border-gray-100 rounded-xl peer-checked:border-purple-500 peer-checked:bg-purple-50 transition-all text-center hover:border-purple-200 shadow-sm">
                          <i class="bi bi-trophy-fill text-2xl text-gray-400 group-hover:text-purple-400 peer-checked:text-purple-600 block mb-2.5"></i>
                          <p class="text-xs font-bold text-gray-800">Advanced</p>
                        </div>
                      </label>
                    </div>
                  </div>
                </div>

                <!-- Availability Card -->
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden" x-data="availabilityPickerEdit('{{ old('availability', $user->availability) }}')" x-init="init()">
                  <!-- Card Header -->
                  <div class="px-6 pt-6 pb-4 border-b border-gray-100">
                    <div class="flex items-center gap-2">
                      <i class="bi bi-clock-fill text-emerald-500"></i>
                      <label class="text-sm font-bold text-gray-900">Time &amp; Days Available</label>
                    </div>
                    <p class="text-xs text-gray-400 mt-1.5">Select your available days and time window.</p>
                  </div>
                   <!-- Input Area -->
                   <div class="px-6 py-5">
                      <input type="hidden"
                             name="availability"
                             id="availability"
                             :value="composed">

                      <!-- Day Toggles -->
                      <div class="mb-5">
                        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Days of Week</label>
                        <div class="flex flex-wrap gap-1.5">
                          <template x-for="day in days" :key="day.short">
                            <button type="button"
                                    @click="toggleDay(day.short)"
                                    :class="selectedDays.includes(day.short) ? 'bg-emerald-600 border-emerald-600 text-white font-bold shadow-sm' : 'bg-gray-50 border-gray-200 text-gray-600 hover:border-emerald-400 hover:bg-emerald-50/50'"
                                    class="px-3 py-1.5 rounded-lg border text-xs font-medium transition-all select-none">
                              <span x-text="day.label"></span>
                            </button>
                          </template>
                        </div>
                        <div class="flex flex-wrap gap-1.5 mt-2.5">
                          <button type="button" @click="applyPreset('weekdays')" class="text-[11px] px-2.5 py-0.5 rounded-full border border-gray-200 bg-gray-50 text-gray-600 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 transition-all">Weekdays</button>
                          <button type="button" @click="applyPreset('weekends')" class="text-[11px] px-2.5 py-0.5 rounded-full border border-gray-200 bg-gray-50 text-gray-600 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 transition-all">Weekends</button>
                          <button type="button" @click="applyPreset('everyday')" class="text-[11px] px-2.5 py-0.5 rounded-full border border-gray-200 bg-gray-50 text-gray-600 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 transition-all">Everyday</button>
                          <button type="button" @click="applyPreset('clear')" class="text-[11px] px-2.5 py-0.5 rounded-full border border-red-200 bg-red-50 text-red-600 hover:bg-red-100 transition-all">Clear</button>
                        </div>
                      </div>

                      <!-- Time Window Triggers -->
                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                        <div>
                          <label class="block text-xs font-semibold text-gray-600 mb-1">From Time</label>
                          <button type="button" 
                                  @click="openClockModal('from')"
                                  class="w-full h-10 px-3 text-xs border border-gray-200 rounded-xl bg-gray-50/50 hover:bg-white hover:border-emerald-400 focus:ring-2 focus:ring-emerald-200 flex items-center justify-between text-gray-700 font-medium transition-all group shadow-sm">
                            <div class="flex items-center gap-2">
                              <i class="bi bi-clock text-emerald-500 group-hover:scale-110 transition-transform"></i>
                              <span x-text="formatTimeLabel(fromTime) || 'Select time (From)'" :class="fromTime ? 'text-gray-900 font-semibold' : 'text-gray-400'"></span>
                            </div>
                            <i class="bi bi-clock-history text-gray-400 text-[10px]"></i>
                          </button>
                        </div>
                        <div>
                          <label class="block text-xs font-semibold text-gray-600 mb-1">To Time</label>
                          <button type="button" 
                                  @click="openClockModal('to')"
                                  :class="windowError ? 'border-red-400 ring-2 ring-red-100' : 'border-gray-200'"
                                  class="w-full h-10 px-3 text-xs border border-gray-200 rounded-xl bg-gray-50/50 hover:bg-white hover:border-emerald-400 focus:ring-2 focus:ring-emerald-200 flex items-center justify-between text-gray-700 font-medium transition-all group shadow-sm">
                            <div class="flex items-center gap-2">
                              <i class="bi bi-clock-fill text-emerald-500 group-hover:scale-110 transition-transform"></i>
                              <span x-text="formatTimeLabel(toTime) || 'Select time (To)'" :class="toTime ? 'text-gray-900 font-semibold' : 'text-gray-400'"></span>
                            </div>
                            <i class="bi bi-clock-history text-gray-400 text-[10px]"></i>
                          </button>
                        </div>
                      </div>
                      <p x-show="windowError" x-text="windowError" style="display:none"
                         class="mt-2 text-sm font-semibold text-red-600"></p>

                      <!-- Material Clock Modal -->
                      <div x-show="showClockModal" 
                           x-transition:enter="transition ease-out duration-200"
                           x-transition:enter-start="opacity-0 scale-95"
                           x-transition:enter-end="opacity-100 scale-100"
                           x-transition:leave="transition ease-in duration-150"
                           x-transition:leave-start="opacity-100 scale-100"
                           x-transition:leave-end="opacity-0 scale-95"
                           class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm"
                           @keydown.escape.window="closeClockModal()"
                           style="display: none;">
                          
                          <div class="bg-white rounded-3xl shadow-2xl overflow-hidden w-full max-w-xs border border-gray-100 select-none"
                               @click.away="closeClockModal()">
                              
                              <!-- Header: Digital Display & AM/PM -->
                              <div class="bg-gradient-to-r from-emerald-600 to-teal-600 text-white p-5">
                                  <div class="text-[10px] uppercase tracking-widest font-bold text-emerald-200 mb-2" x-text="activeTimeField === 'from' ? 'Select Start Time' : 'Select End Time'"></div>
                                  <div class="flex items-center justify-between">
                                      <!-- Time Digits -->
                                      <div class="flex items-center text-4xl font-extrabold tracking-wider font-mono">
                                          <button type="button" 
                                                  @click="clockMode = 'hour'"
                                                  :class="clockMode === 'hour' ? 'text-white bg-white/20 px-1.5 py-0.5 rounded-lg' : 'text-emerald-200 hover:text-white px-1.5 py-0.5'"
                                                  class="transition-all"
                                                  x-text="formatHourDisplay(tempHour)"></button>
                                          <span class="text-emerald-300 mx-0.5 animate-pulse">:</span>
                                          <button type="button" 
                                                  @click="clockMode = 'minute'"
                                                  :class="clockMode === 'minute' ? 'text-white bg-white/20 px-1.5 py-0.5 rounded-lg' : 'text-emerald-200 hover:text-white px-1.5 py-0.5'"
                                                  class="transition-all"
                                                  x-text="formatMinuteDisplay(tempMinute)"></button>
                                      </div>

                                      <!-- AM / PM Selector -->
                                      <div class="flex flex-col bg-emerald-800/40 p-1 rounded-xl gap-1 text-xs font-bold border border-emerald-500/30">
                                          <button type="button" 
                                                  @click="tempAmpm = 'AM'"
                                                  :class="tempAmpm === 'AM' ? 'bg-white text-emerald-700 shadow-sm' : 'text-emerald-200 hover:text-white'"
                                                  class="px-2.5 py-1 rounded-lg transition-all">AM</button>
                                          <button type="button" 
                                                  @click="tempAmpm = 'PM'"
                                                  :class="tempAmpm === 'PM' ? 'bg-white text-emerald-700 shadow-sm' : 'text-emerald-200 hover:text-white'"
                                                  class="px-2.5 py-1 rounded-lg transition-all">PM</button>
                                      </div>
                                  </div>
                              </div>

                              <!-- Mode Sub-header -->
                              <div class="bg-emerald-50/80 border-b border-emerald-100/60 px-4 py-2 flex items-center justify-between text-xs text-emerald-800 font-medium">
                                  <span x-text="clockMode === 'hour' ? 'Tap an Hour number' : 'Tap Minutes number'"></span>
                                  <span class="text-[10px] uppercase font-bold text-emerald-700 bg-emerald-200/80 px-2 py-0.5 rounded-full" x-text="clockMode"></span>
                              </div>

                              <!-- Analog Clock Face -->
                              <div class="p-5 flex justify-center items-center bg-gray-50/40">
                                  <div class="relative w-56 h-56 rounded-full bg-white border-2 border-emerald-100 shadow-lg shadow-emerald-50/50 flex items-center justify-center">
                                      <!-- Pivot Dot -->
                                      <div class="absolute w-3.5 h-3.5 bg-emerald-600 rounded-full z-20 shadow-md"></div>
                                      
                                      <!-- Clock Hand -->
                                      <div class="absolute top-1/2 left-1/2 h-1/2 w-0.5 bg-emerald-500 origin-top z-10 transition-transform duration-300 pointer-events-none"
                                           :style="`transform: translate(-50%, 0) rotate(${getHandAngle()}deg);`">
                                          <!-- End Circular Highlight -->
                                          <div class="absolute bottom-0 left-1/2 -translate-x-1/2 translate-y-1/2 w-8 h-8 rounded-full bg-emerald-600 shadow-md flex items-center justify-center text-white font-bold text-xs"></div>
                                      </div>

                                      <!-- Hours Dial -->
                                      <div x-show="clockMode === 'hour'" class="absolute inset-0">
                                          <template x-for="h in [12,1,2,3,4,5,6,7,8,9,10,11]" :key="h">
                                              <button type="button"
                                                      @click="selectHour(h)"
                                                      :style="getClockPositionStyle(h === 12 ? 0 : h, 12)"
                                                      :class="tempHour === h ? 'text-white font-bold scale-110 z-30' : 'text-gray-700 hover:text-emerald-600 font-semibold hover:bg-emerald-100/50'"
                                                      class="absolute w-8 h-8 -ml-4 -mt-4 rounded-full flex items-center justify-center text-sm transition-all">
                                                  <span x-text="h"></span>
                                              </button>
                                          </template>
                                      </div>

                                      <!-- Minutes Dial -->
                                      <div x-show="clockMode === 'minute'" class="absolute inset-0">
                                          <template x-for="(m, idx) in [0,5,10,15,20,25,30,35,40,45,50,55]" :key="m">
                                              <button type="button"
                                                      @click="selectMinute(m)"
                                                      :style="getClockPositionStyle(idx, 12)"
                                                      :class="tempMinute === m ? 'text-white font-bold scale-110 z-30' : 'text-gray-700 hover:text-emerald-600 font-semibold hover:bg-emerald-100/50'"
                                                      class="absolute w-8 h-8 -ml-4 -mt-4 rounded-full flex items-center justify-center text-xs transition-all">
                                                  <span x-text="formatMinuteDisplay(m)"></span>
                                              </button>
                                          </template>
                                      </div>
                                  </div>
                              </div>

                              <!-- Footer Actions -->
                              <div class="px-5 py-3.5 bg-gray-50 border-t border-gray-100 flex items-center justify-between text-xs">
                                  <button type="button" 
                                          @click="clearActiveTime()"
                                          class="text-red-500 font-semibold hover:text-red-700 px-2 py-1 rounded hover:bg-red-50 transition-colors">
                                      Clear
                                  </button>
                                  <div class="flex items-center gap-2">
                                      <button type="button" 
                                              @click="closeClockModal()"
                                              class="text-gray-600 font-semibold hover:text-gray-800 px-3 py-1.5 rounded-lg border border-gray-200 hover:bg-gray-100 transition-colors">
                                          Cancel
                                      </button>
                                      <button type="button" 
                                              @click="confirmClockTime()"
                                              class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-4 py-1.5 rounded-lg shadow-sm transition-all">
                                          OK
                                      </button>
                                  </div>
                              </div>

                          </div>
                      </div>

                      <!-- Live Summary Preview -->
                      <div x-show="composed" class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-100 flex items-center gap-2 text-xs font-semibold text-emerald-800">
                        <i class="bi bi-clock-history text-emerald-600"></i>
                        <span x-text="composed"></span>
                      </div>
                      <div x-show="!composed" class="p-2.5 rounded-xl bg-gray-50 border border-dashed border-gray-200 text-xs text-gray-400">
                        Select days or time window above
                      </div>

                     <!-- Live AI Match Preview -->
                     <div id="availability-feedback" class="mt-3 empty:hidden space-y-2">
                       <!-- Dynamic badges appear here -->
                     </div>
                   </div>
                </div>
              </div>
            </div>

            <hr class="border-gray-200 my-8">

            <!-- Action Buttons -->
            <div class="flex flex-col sm:flex-row items-center justify-between gap-4 pt-6 border-t border-gray-200">
              <div class="text-sm text-gray-500 flex items-center gap-2">
                <i class="bi bi-shield-check text-gray-600"></i>
                <span>Your information is secure and encrypted</span>
              </div>
              <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
                <a href="{{ route('dashboard') }}" 
                   class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 font-medium py-2.5 px-6 rounded-lg transition-all flex items-center justify-center gap-2 order-2 sm:order-1">
                  <i class="bi bi-arrow-left"></i>
                  Back to Dashboard
                </a>
                <button type="submit" 
                        :disabled="availabilityInvalid"
                        :class="availabilityInvalid ? 'opacity-50 cursor-not-allowed' : ''"
                        class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2.5 px-8 rounded-lg transition-all flex items-center justify-center gap-2 order-1 sm:order-2 shadow-sm">
                  <i class="bi bi-check-lg"></i>
                  Save Changes
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>

        <!-- Security Section -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        <!-- Password Update Card -->
        @if(!$user->google_id)
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
          <div class="border-b border-gray-200 px-6 py-5 bg-gray-50">
            <h2 class="text-xl font-semibold text-gray-900 flex items-center gap-3">
              <i class="bi bi-shield-lock text-gray-700 text-xl"></i>
              Change Password
            </h2>
            <p class="text-gray-600 mt-1 text-sm">Keep your account secure with a strong password</p>
          </div>
          <div class="p-6">
            <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
              @csrf
              @method('PUT')

              <div class="space-y-4">
                <div class="group">
                  <label for="current_password" class="block text-sm font-medium text-gray-700 mb-2">
                    Current Password
                  </label>
                  <input id="current_password" type="password" 
                        class="block w-full border border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 px-4 py-2.5 transition-all" 
                        name="current_password" 
                        placeholder="Enter current password">
                </div>

                <div class="grid grid-cols-1 gap-4">
                  <div class="group">
                    <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                      New Password
                    </label>
                    <input id="password" type="password" 
                          class="block w-full border border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 px-4 py-2.5 transition-all" 
                          name="password" 
                          placeholder="Enter new password">
                  </div>

                  <div class="group">
                    <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-2">
                      Confirm Password
                    </label>
                    <input id="password_confirmation" type="password" 
                          class="block w-full border border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 px-4 py-2.5 transition-all" 
                          name="password_confirmation" 
                          placeholder="Confirm new password">
                  </div>
                </div>
              </div>

              <div class="pt-4 border-t border-gray-200">
                <button type="submit" 
                        class="w-full bg-gray-800 hover:bg-gray-900 text-white font-medium py-2.5 px-6 rounded-lg transition-all flex items-center justify-center gap-2">
                  <i class="bi bi-arrow-repeat"></i>
                  Update Password
                </button>
              </div>
            </form>
          </div>
        </div>
        @endif

        <!-- Account Status Card -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
          <div class="border-b border-gray-200 px-6 py-5 bg-gray-50">
            <h2 class="text-xl font-semibold text-gray-900 flex items-center gap-3">
              <i class="bi bi-person-check text-gray-700 text-xl"></i>
              Account Status
            </h2>
            <p class="text-gray-600 mt-1 text-sm">Your account information and verification status</p>
          </div>
          <div class="p-6">
            <div class="space-y-4">
              <div class="flex justify-between items-center p-3 bg-gray-50 rounded-lg">
                <div class="flex items-center gap-3">
                  <div class="w-10 h-10 bg-gray-100 rounded-lg flex items-center justify-center">
                    <i class="bi bi-envelope-check text-gray-700"></i>
                  </div>
                  <div>
                    <span class="block text-sm font-medium text-gray-700">Email Verified</span>
                    <span class="text-xs text-gray-500">Account security</span>
                  </div>
                </div>
                @if($user->hasVerifiedEmail())
                  <span class="bg-green-50 text-green-700 text-sm font-medium px-3 py-1 rounded-full flex items-center gap-1">
                    <i class="bi bi-check-circle-fill"></i>
                    Verified
                  </span>
                @else
                  <span class="bg-yellow-100 text-yellow-800 text-sm font-semibold px-3 py-1 rounded-full flex items-center gap-1">
                    <i class="bi bi-clock"></i>
                    Pending
                  </span>
                @endif
              </div>

              <div class="flex justify-between items-center p-3 bg-gray-50 rounded-lg">
                <div class="flex items-center gap-3">
                  <div class="w-10 h-10 bg-gray-100 rounded-lg flex items-center justify-center">
                    <i class="bi bi-calendar-check text-gray-700"></i>
                  </div>
                  <div>
                    <span class="block text-sm font-medium text-gray-700">Member Since</span>
                    <span class="text-xs text-gray-500">Community member</span>
                  </div>
                </div>
                <span class="text-sm font-medium text-gray-900">
                  {{ $user->created_at->format('M j, Y') }}
                </span>
              </div>

              @if($user->isVerifiedOrganizer())
                <div class="flex justify-between items-center p-3 bg-gray-50 rounded-lg">
                  <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-gray-100 rounded-lg flex items-center justify-center">
                      <i class="bi bi-patch-check text-gray-700"></i>
                    </div>
                    <div>
                      <span class="block text-sm font-medium text-gray-700">Organizer Status</span>
                      <span class="text-xs text-gray-500">Event creation</span>
                    </div>
                  </div>
                  <span class="bg-blue-50 text-blue-700 text-sm font-medium px-3 py-1 rounded-full flex items-center gap-1">
                    <i class="bi bi-star-fill"></i>
                    Verified
                  </span>
                </div>
              @endif
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<style>
  /* Character counter colors */
  .text-orange-500 {
    color: #f97316;
  }
  
  .text-red-500 {
    color: #ef4444;
  }
</style>

<script>
  document.addEventListener('DOMContentLoaded', function() {
    // Bio character counter
    const bioTextarea = document.getElementById('bio');
    const bioCounter = document.getElementById('bioCounter');
    
    if (bioTextarea && bioCounter) {
      function updateBioCounter() {
        const length = bioTextarea.value.length;
        bioCounter.textContent = `${length}/500`;
        
        if (length > 450) {
          bioCounter.classList.add('text-orange-500', 'font-semibold');
        } else if (length > 500) {
          bioCounter.classList.add('text-red-500', 'font-semibold');
        } else {
          bioCounter.classList.remove('text-orange-500', 'text-red-500', 'font-semibold');
        }
      }
      
      bioTextarea.addEventListener('input', updateBioCounter);
      updateBioCounter();
    }



    // Nearby toggle logic
    const nearbyToggle = document.getElementById('nearby-toggle');
    const availabilityInput = document.getElementById('availability');

    if (nearbyToggle && availabilityInput) {
        // Initialize
        if (availabilityInput.value.toLowerCase().includes('nearby')) {
            nearbyToggle.checked = true;
        }

        nearbyToggle.addEventListener('change', function() {
            let val = availabilityInput.value.trim();
            if (this.checked) {
                if (!val.toLowerCase().includes('nearby')) {
                    availabilityInput.value = val ? (val.endsWith(',') ? `${val} nearby` : `${val}, nearby`) : 'nearby';
                }
            } else {
                // Remove 'nearby' keyword and clean up separators
                availabilityInput.value = val
                    .replace(/,?\s*nearby\s*,?/gi, ' ')
                    .trim()
                    .replace(/^,|,$/g, '')
                    .replace(/\s+/g, ' ');
            }
        });
    }

    // --- Live Availability Validation ---
    const feedbackArea = document.getElementById('availability-feedback');
    const profileForm = document.getElementById('profile-edit-form');
    const submitBtn = profileForm ? profileForm.querySelector('button[type="submit"]') : null;
    let hasAvailabilityTypo = false;

    if (availabilityInput && feedbackArea) {
        const validateAvailability = () => {
            const val = availabilityInput.value.toLowerCase();
            const recognized = [];
            const warnings = [];
            hasAvailabilityTypo = false;

            // 1. Detect Keywords
            const keywords = ['morning', 'afternoon', 'evening', 'weekend', 'weekday', 'flexible', 'anytime', 'nearby'];
            keywords.forEach(kw => {
                if (val.includes(kw)) {
                    recognized.push({ type: 'keyword', label: kw.charAt(0).toUpperCase() + kw.slice(1) });
                }
            });

            // 2. Detect Specific Times (e.g., 8:30 AM/PM)
            const timeRegex = /\b(\d{1,2})[:.]?(\d{2})?\s?(am|pm|a\.m\.|p\.m\.)?\b/g;
            let match;
            while ((match = timeRegex.exec(val)) !== null) {
                const hour = parseInt(match[1]);
                const minute = match[2] ? parseInt(match[2]) : 0;
                const period = match[3];

                if (hour > 12 && period) {
                    warnings.push(`Invalid hour: ${hour} with ${period.toUpperCase()}`);
                } else if (hour > 23 || (minute > 59)) {
                    warnings.push(`Invalid time format: ${match[0]}`);
                } else {
                    recognized.push({ type: 'time', label: match[0].toUpperCase() });
                }
            }

            // 3. Detect Typo-like patterns (e.g., 8:3p, 8;30)
            const typoRegex = /\b(\d{1,2})[:.;]([0-9]{0,1}[a-z]+)\b/gi;
            let typoMatch;
            while ((typoMatch = typoRegex.exec(val)) !== null) {
                if (!typoMatch[0].match(/(am|pm)/i)) {
                    warnings.push(`Possible typo: "${typoMatch[0]}"`);
                    hasAvailabilityTypo = true;
                }
            }

            // Render Feedback
            feedbackArea.innerHTML = '';
            
            if (recognized.length > 0) {
                const badgeWrap = document.createElement('div');
                badgeWrap.className = 'flex flex-wrap gap-1.5';
                recognized.forEach(item => {
                    const icon = item.type === 'keyword' ? 'bi-check2' : 'bi-clock-history';
                    badgeWrap.innerHTML += `
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 text-[10px] font-bold border border-emerald-100 uppercase tracking-tighter">
                            <i class="bi ${icon}"></i> ${item.label}
                        </span>`;
                });
                feedbackArea.appendChild(badgeWrap);
            }

            if (warnings.length > 0) {
                warnings.forEach(warn => {
                    const warnDiv = document.createElement('div');
                    warnDiv.className = 'flex items-center gap-1.5 text-amber-600 font-bold text-[10px] bg-amber-50 rounded-md px-2 py-1 border border-amber-100 mt-1';
                    warnDiv.innerHTML = `<i class="bi bi-exclamation-triangle-fill"></i> ${warn}`;
                    feedbackArea.appendChild(warnDiv);
                });
            }

            // Update Submit Button State
            if (submitBtn) {
                if (hasAvailabilityTypo) {
                    submitBtn.classList.add('opacity-50', 'cursor-not-allowed', 'bg-red-600');
                    submitBtn.classList.remove('bg-blue-600', 'hover:bg-blue-700');
                    submitBtn.innerHTML = '<i class="bi bi-x-circle"></i> Fix errors to save';
                } else {
                    submitBtn.classList.remove('opacity-50', 'cursor-not-allowed', 'bg-red-600');
                    submitBtn.classList.add('bg-blue-600', 'hover:bg-blue-700');
                    submitBtn.innerHTML = '<i class="bi bi-check-lg"></i> Save Changes';
                }
            }
            
            if (recognized.length > 0 || warnings.length > 0) {
                feedbackArea.classList.remove('hidden');
            } else {
                feedbackArea.classList.add('hidden');
            }
        };

        availabilityInput.addEventListener('input', validateAvailability);
        
        // Block submission
        if (profileForm) {
            profileForm.addEventListener('submit', function(e) {
                if (hasAvailabilityTypo) {
                    e.preventDefault();
                    availabilityInput.focus();
                    availabilityInput.classList.add('border-red-500', 'ring-1', 'ring-red-500');
                    setTimeout(() => availabilityInput.classList.remove('border-red-500', 'ring-1', 'ring-red-500'), 2000);
                }
            });
        }

        validateAvailability(); 
    }
  });

  // Global Choice Handler for Priority Cards
  function selectPriority(val) {
      const input = document.getElementById('primary_priority_input');
      if (!input) return;

      input.value = val;

      const cards = ['availability', 'interests', 'location'];
      const themes = {
          'availability': { border: 'border-blue-500', bg: 'bg-blue-50', ring: 'ring-blue-100/50', icon: 'bg-blue-200', text: 'text-blue-600', pill: 'text-blue-600 bg-blue-100' },
          'interests':    { border: 'border-emerald-500', bg: 'bg-emerald-50', ring: 'ring-emerald-100/50', icon: 'bg-emerald-200', text: 'text-emerald-600', pill: 'text-emerald-600 bg-emerald-100' },
          'location':     { border: 'border-orange-500', bg: 'bg-orange-50', ring: 'ring-orange-100/50', icon: 'bg-orange-200', text: 'text-orange-600', pill: 'text-orange-600 bg-orange-100' }
      };

      cards.forEach(c => {
          const el        = document.getElementById('card-' + c);
          const iconBox   = el.querySelector('.icon-box');
          const indicator = el.querySelector('.selected-indicator');
          const pill      = indicator ? indicator.querySelector('span') : null;
          const theme     = themes[c];

          if (c === val) {
              el.className = `priority-card h-full p-6 border-2 rounded-2xl shadow-sm transition-all duration-300 cursor-pointer relative flex flex-col items-center text-center ${theme.border} ${theme.bg} ring-4 ${theme.ring}`;
              iconBox.className = `icon-box w-14 h-14 rounded-2xl flex items-center justify-center mb-4 transition-colors ${theme.icon} ${theme.text}`;
              if (indicator) indicator.classList.remove('hidden');
              if (pill) pill.className = `inline-flex items-center gap-1 text-[10px] font-bold px-2.5 py-0.5 rounded-full ${theme.pill}`;
          } else {
              el.className = `priority-card h-full p-6 border-2 rounded-2xl bg-white shadow-sm transition-all duration-300 cursor-pointer relative flex flex-col items-center text-center border-gray-100`;
              iconBox.className = `icon-box w-14 h-14 rounded-2xl flex items-center justify-center mb-4 transition-colors bg-gray-100 text-gray-400`;
              if (indicator) indicator.classList.add('hidden');
          }
      });
  }

  // ── Availability Picker (Alpine.js component for Edit Profile) ────────────
  function availabilityPickerEdit(savedValue) {
      return {
          days: [
              { short: 'Mon', label: 'Mon' },
              { short: 'Tue', label: 'Tue' },
              { short: 'Wed', label: 'Wed' },
              { short: 'Thu', label: 'Thu' },
              { short: 'Fri', label: 'Fri' },
              { short: 'Sat', label: 'Sat' },
              { short: 'Sun', label: 'Sun' },
          ],
          selectedDays: [],
          fromTime: '',
          toTime: '',
          composed: '',
          windowError: '',
          timeSlots: [],

          init() {
              this.buildTimeSlots();
              this.parseExisting(savedValue || '');
              this.compose();
              this.$watch('composed', () => this.validateWindow());
              this.validateWindow();
          },

          buildTimeSlots() {
              const slots = [];
              for (let h = 0; h < 24; h++) {
                  for (let m of [0, 30]) {
                      const hour12 = h === 0 ? 12 : h > 12 ? h - 12 : h;
                      const ampm   = h < 12 ? 'AM' : 'PM';
                      const hh     = String(h).padStart(2, '0');
                      const mm     = String(m).padStart(2, '0');
                      const label  = `${hour12}:${mm === '0' ? '00' : mm} ${ampm}`;
                      slots.push({ value: `${hh}:${mm}`, label });
                  }
              }
              this.timeSlots = slots;
          },

          parseExisting(val) {
              if (!val) return;
              const pipeIdx = val.indexOf('|');
              let daysPart  = pipeIdx !== -1 ? val.slice(0, pipeIdx).trim() : val.trim();
              let timePart  = pipeIdx !== -1 ? val.slice(pipeIdx + 1).trim() : '';

              const dayNames = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
              dayNames.forEach(d => {
                  if (daysPart.toLowerCase().includes(d.toLowerCase())) this.selectedDays.push(d);
              });

              if (timePart) {
                  const parts = timePart.split(/–|-/).map(s => s.trim());
                  if (parts[0]) this.fromTime = this.labelToValue(parts[0]);
                  if (parts[1]) this.toTime   = this.labelToValue(parts[1]);
              }
          },

          labelToValue(label) {
              const found = this.timeSlots.find(t => t.label.toLowerCase() === label.toLowerCase());
              return found ? found.value : '';
          },

          toggleDay(short) {
              const idx = this.selectedDays.indexOf(short);
              if (idx === -1) this.selectedDays.push(short);
              else            this.selectedDays.splice(idx, 1);

              const order = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
              this.selectedDays.sort((a,b) => order.indexOf(a) - order.indexOf(b));
              this.compose();
          },

          applyPreset(preset) {
              if (preset === 'weekdays')  this.selectedDays = ['Mon','Tue','Wed','Thu','Fri'];
              if (preset === 'weekends')  this.selectedDays = ['Sat','Sun'];
              if (preset === 'everyday')  this.selectedDays = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
              if (preset === 'clear') {
                  this.selectedDays = [];
                  this.fromTime = '';
                  this.toTime   = '';
              }
              this.compose();
          },

          // ── Material Clock Picker State ────────────────────
          showClockModal: false,
          activeTimeField: 'from',
          clockMode: 'hour',
          tempHour: 8,
          tempMinute: 0,
          tempAmpm: 'AM',

          openClockModal(field) {
              this.activeTimeField = field;
              this.clockMode = 'hour';
              const currentVal = field === 'from' ? this.fromTime : this.toTime;
              
              if (currentVal) {
                  const [hhStr, mmStr] = currentVal.split(':');
                  let h = parseInt(hhStr, 10);
                  let m = parseInt(mmStr, 10);
                  this.tempAmpm = h >= 12 ? 'PM' : 'AM';
                  this.tempHour = h % 12 === 0 ? 12 : h % 12;
                  this.tempMinute = Math.round(m / 5) * 5;
                  if (this.tempMinute === 60) this.tempMinute = 0;
              } else {
                  this.tempHour = field === 'from' ? 8 : 5;
                  this.tempMinute = 0;
                  this.tempAmpm = field === 'from' ? 'AM' : 'PM';
              }
              this.showClockModal = true;
          },

          closeClockModal() {
              this.showClockModal = false;
          },

          selectHour(h) {
              this.tempHour = h;
              setTimeout(() => {
                  this.clockMode = 'minute';
              }, 150);
          },

          selectMinute(m) {
              this.tempMinute = m;
          },

          confirmClockTime() {
              let h24 = this.tempHour;
              if (this.tempAmpm === 'PM' && h24 < 12) h24 += 12;
              if (this.tempAmpm === 'AM' && h24 === 12) h24 = 0;
              
              const val24 = `${String(h24).padStart(2, '0')}:${String(this.tempMinute).padStart(2, '0')}`;
              
              if (this.activeTimeField === 'from') {
                  this.fromTime = val24;
              } else {
                  this.toTime = val24;
              }
              this.compose();
              this.closeClockModal();
          },

          clearActiveTime() {
              if (this.activeTimeField === 'from') {
                  this.fromTime = '';
              } else {
                  this.toTime = '';
              }
              this.compose();
              this.closeClockModal();
          },

          formatTimeLabel(val24) {
              if (!val24) return '';
              const found = this.timeSlots.find(t => t.value === val24);
              if (found) return found.label;
              
              const [hStr, mStr] = val24.split(':');
              let h = parseInt(hStr, 10);
              const ampm = h >= 12 ? 'PM' : 'AM';
              h = h % 12 === 0 ? 12 : h % 12;
              return `${h}:${mStr} ${ampm}`;
          },

          formatHourDisplay(h) {
              return String(h);
          },

          formatMinuteDisplay(m) {
              return String(m).padStart(2, '0');
          },

          getClockPositionStyle(index, count) {
              const angleRad = ((index * 360 / count) - 90) * (Math.PI / 180);
              const radiusPct = 36;
              const x = 50 + radiusPct * Math.cos(angleRad);
              const y = 50 + radiusPct * Math.sin(angleRad);
              return `left: ${x}%; top: ${y}%;`;
          },

          getHandAngle() {
              if (this.clockMode === 'hour') {
                  const h = this.tempHour % 12;
                  return 180 + (h * 30);
              } else {
                  const idx = this.tempMinute / 5;
                  return 180 + (idx * 30);
              }
          },

          compose() {
              const dayFull = {
                  Mon: 'Monday', Tue: 'Tuesday', Wed: 'Wednesday', Thu: 'Thursday',
                  Fri: 'Friday', Sat: 'Saturday', Sun: 'Sunday'
              };
              const dayStr  = this.selectedDays.map(d => dayFull[d] || d).join(', ');
              const fromLbl = this.formatTimeLabel(this.fromTime);
              const toLbl   = this.formatTimeLabel(this.toTime);

              let result = dayStr;
              if (fromLbl || toLbl) {
                  const timeRange = [fromLbl, toLbl].filter(Boolean).join(' - ');
                  result = result ? `${result} | ${timeRange}` : timeRange;
              }
              this.composed = result;

              const hiddenEl = document.getElementById('availability');
              if (hiddenEl) {
                  hiddenEl.value = this.composed;
                  hiddenEl.dispatchEvent(new Event('input', { bubbles: true }));
              }
          },

          validateWindow() {
              if (this.fromTime && this.toTime) {
                  this.windowError = this.toTime <= this.fromTime
                      ? 'The "To" time must be later than the "From" time.'
                      : '';
              } else if (this.fromTime || this.toTime) {
                  this.windowError = 'Please select both a "From" and a "To" time.';
              } else {
                  this.windowError = '';
              }

              this.$dispatch('availability-window-invalid', { invalid: this.windowError !== '' });
          }
      };
  }
</script>

<script src="https://api.mapbox.com/mapbox-gl-js/v3.3.0/mapbox-gl.js"></script>
<script src="https://api.mapbox.com/mapbox-gl-js/plugins/mapbox-gl-geocoder/v5.0.0/mapbox-gl-geocoder.min.js"></script>
<script>
(function () {
    const TOKEN = '{{ config("services.mapbox.token") }}';
    if (!TOKEN || TOKEN === 'pk.your_mapbox_public_token_here' || !document.getElementById('user-map')) return;

    mapboxgl.accessToken = TOKEN;

    const defaultCenter = [125.6131, 7.0707]; // Davao City
    const initLat = document.getElementById('user_latitude').value;
    const initLng = document.getElementById('user_longitude').value;
    const startCenter = (initLat && initLng) ? [parseFloat(initLng), parseFloat(initLat)] : defaultCenter;

    const map = new mapboxgl.Map({
        container: 'user-map',
        style: 'mapbox://styles/mapbox/light-v11',
        center: startCenter,
        zoom: (initLat && initLng) ? 14 : 11
    });

    const marker = new mapboxgl.Marker({ color: '#8b5cf6', draggable: true })
        .setLngLat(startCenter).addTo(map);

    const geocoder = new MapboxGeocoder({
        accessToken: TOKEN,
        mapboxgl: mapboxgl,
        marker: false,
        placeholder: 'Search your area/barangay...',
        bbox: [125.0, 6.5, 126.2, 7.6],
        proximity: { longitude: 125.6131, latitude: 7.0707 },
        countries: 'ph',
        types: 'place,locality,neighborhood,address',
        limit: 5
    });
    document.getElementById('geocoder-container').appendChild(geocoder.onAdd(map));

    // Require an explicit choice before applying a search result.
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

    async function reverseGeocode(lngLat) {
        try {
            const url = `https://api.mapbox.com/geocoding/v5/mapbox.places/${lngLat.lng},${lngLat.lat}.json?access_token=${TOKEN}&limit=1`;
            const response = await fetch(url);
            const data = await response.json();
            if (data.features && data.features.length > 0) return data.features[0].place_name;
        } catch (error) {}
        return null;
    }

    async function pin(lngLat) {
        document.getElementById('user_latitude').value  = lngLat.lat.toFixed(7);
        document.getElementById('user_longitude').value = lngLat.lng.toFixed(7);
        const address = await reverseGeocode(lngLat);
        const displayLabel = address ? address : (lngLat.lat.toFixed(5) + ', ' + lngLat.lng.toFixed(5));
        const coordText = document.getElementById('coord-text');
        const coordBadge = document.getElementById('coord-badge');
        if (coordText) coordText.textContent = 'Location: ' + displayLabel;
        if (coordBadge) coordBadge.classList.remove('hidden');
    }

    geocoder.on('result', (e) => {
        const [lng, lat] = e.result.geometry.coordinates;
        marker.setLngLat([lng, lat]);
        pin({ lat, lng });
    });

    map.on('click', async (e) => { 
        marker.setLngLat(e.lngLat); 
        await pin(e.lngLat); 
    });

    marker.on('dragend', async () => {
        await pin(marker.getLngLat());
    });

    // Initial pin to show stored location address
    if (initLat && initLng) {
        pin({ lat: parseFloat(initLat), lng: parseFloat(initLng) });
    }
})();
</script>
@endsection
