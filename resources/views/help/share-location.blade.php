<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/png" href="{{ asset('assets/img/logoDav.png') }}">
    <title>{{ config('location_help.title') }} — ServeDavao Help</title>
    <meta name="description" content="Troubleshooting steps when Share my location fails on Windows, macOS, Android, or iOS in ServeDavao.">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:ital,opsz,wght@0,14..32,300;0,14..32,400;0,14..32,500;0,14..32,600;0,14..32,700;0,14..32,800;1,14..32,400&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Inter', sans-serif; }
        .gradient-hero {
            background: linear-gradient(135deg, #064e3b 0%, #065f46 40%, #047857 100%);
        }
        .section-anchor { scroll-margin-top: 96px; }
    </style>
</head>
<body class="bg-slate-50 antialiased text-slate-800"
      x-data="{
          detectedOs: 'windows',
          init() {
              const primary = (navigator.userAgentData?.platform || navigator.platform || navigator.userAgent || '').toLowerCase();
              const ua = (navigator.userAgent || '').toLowerCase();
              if (primary.includes('android') || ua.includes('android')) this.detectedOs = 'android';
              else if (primary.includes('iphone') || primary.includes('ipad') || primary.includes('ipod') || primary.includes('ios') || ua.includes('iphone') || ua.includes('ipad') || (primary.includes('mac') && navigator.maxTouchPoints > 1)) this.detectedOs = 'ios';
              else if (primary.includes('mac')) this.detectedOs = 'macos';
              else if (primary.includes('win')) this.detectedOs = 'windows';
          }
      }">

    <!-- Sticky Top Nav -->
    <nav class="sticky top-0 z-50 bg-white/95 backdrop-blur-sm border-b border-slate-200 shadow-sm">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <a href="{{ route('landing') }}" class="flex items-center gap-2.5">
                <img src="{{ asset('assets/img/logoDav.png') }}" alt="ServeDavao Logo" class="w-9 h-9 rounded-full shadow">
                <span class="font-extrabold text-slate-900 text-lg tracking-tight">Serve<span class="text-emerald-600">Davao</span></span>
            </a>
            <div class="flex items-center gap-3">
                @auth
                    <a href="{{ route('messages.index') }}" class="text-sm bg-emerald-600 text-white px-4 py-2 rounded-lg hover:bg-emerald-700 transition-colors font-medium">
                        Back to Messages
                    </a>
                @else
                    <a href="{{ route('login') }}" class="text-sm bg-emerald-600 text-white px-4 py-2 rounded-lg hover:bg-emerald-700 transition-colors font-medium">
                        Sign In
                    </a>
                @endauth
            </div>
        </div>
    </nav>

    <!-- Hero Banner -->
    <header class="gradient-hero py-12 px-6 text-center">
        <div class="max-w-3xl mx-auto">
            <div class="inline-flex items-center gap-2 bg-white/15 text-white text-xs font-semibold px-4 py-1.5 rounded-full mb-4 backdrop-blur-sm">
                <i class="bi bi-geo-alt-fill"></i>
                Location Troubleshooting Guide
            </div>
            <h1 class="text-3xl md:text-4xl font-extrabold text-white mb-3 leading-tight">
                {{ config('location_help.title') }}
            </h1>
            <p class="text-emerald-100 text-sm md:text-base max-w-2xl mx-auto leading-relaxed">
                Follow the steps for your device below to fix GPS / location timeouts or blocked site permissions.
            </p>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="flex flex-col lg:flex-row gap-8">

            <!-- Quick Navigation Sidebar -->
            <aside class="lg:w-64 shrink-0">
                <div class="sticky top-24 bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-3">Jump to device</p>
                    <nav class="space-y-1.5 text-sm">
                        @foreach (config('location_help.oses') as $osKey => $osData)
                            <a href="#os-{{ $osKey }}"
                               class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 font-medium transition-colors"
                               :class="detectedOs === '{{ $osKey }}' ? 'bg-emerald-50 text-emerald-700 font-semibold' : ''">
                                <span class="flex items-center gap-2">
                                    <i class="bi {{ $osData['icon'] }}"></i>
                                    {{ $osData['label'] }}
                                </span>
                                <span x-cloak x-show="detectedOs === '{{ $osKey }}'"
                                      class="text-[10px] font-bold uppercase tracking-wide px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700">
                                    Detected
                                </span>
                            </a>
                        @endforeach
                        <a href="#browser-permission"
                           class="flex items-center gap-2 px-3 py-2 rounded-xl text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 font-medium transition-colors">
                            <i class="bi bi-shield-lock"></i>
                            How to allow location
                        </a>
                    </nav>
                </div>
            </aside>

            <!-- Content Sections -->
            <div class="flex-1 space-y-6">
                @foreach (config('location_help.oses') as $osKey => $osData)
                    <section id="os-{{ $osKey }}"
                             class="section-anchor bg-white rounded-2xl shadow-sm border border-slate-200 p-6"
                             :class="detectedOs === '{{ $osKey }}' ? 'ring-2 ring-emerald-500/25 border-emerald-300' : ''">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                            <h2 class="text-lg font-extrabold text-slate-900 flex items-center gap-2.5">
                                <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                                    <i class="bi {{ $osData['icon'] }}"></i>
                                </span>
                                {{ $osData['label'] }}
                            </h2>
                            <div class="flex items-center gap-2">
                                @if (!empty($osData['badge']))
                                    <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-200">
                                        {{ $osData['badge'] }}
                                    </span>
                                @endif
                                <span x-cloak x-show="detectedOs === '{{ $osKey }}'"
                                      class="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    Your device
                                </span>
                            </div>
                        </div>

                        @include('help.partials.location-steps', [
                            'mode' => 'os',
                            'osKey' => $osKey,
                            'osData' => $osData,
                        ])
                    </section>
                @endforeach

                <section id="browser-permission" class="section-anchor bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
                    <h2 class="text-lg font-extrabold text-slate-900 flex items-center gap-2.5 mb-4">
                        <span class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <i class="bi bi-shield-lock"></i>
                        </span>
                        {{ config('location_help.permission_title') }}
                    </h2>

                    @include('help.partials.location-steps', ['mode' => 'permission'])
                </section>

                <!-- Fallback Footer Callout -->
                <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-5 flex items-start gap-3">
                    <i class="bi bi-pin-map-fill text-emerald-600 text-lg mt-0.5 shrink-0"></i>
                    <p class="text-sm font-medium text-emerald-900">
                        {{ config('location_help.footer_note') }}
                    </p>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
