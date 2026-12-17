<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'ServeDavao')</title>
  <link rel="icon" type="image/png" href="{{ asset('assets/img/logoDav.png') }}">
  @stack('head')

  <!-- Tailwind CSS -->
  @vite(['resources/css/app.css', 'resources/js/app.js'])

  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />

  <style>
    body {
      font-family: 'Inter', sans-serif;
    }
  </style>
</head>
<body class="bg-gray-50 text-gray-800 min-h-screen flex flex-col">
  <header class="bg-white border-b border-gray-200">
    <div class="max-w-5xl mx-auto px-6 py-4 flex items-center justify-between">
      <div class="flex items-center gap-3">
        <img src="{{ asset('assets/img/logoDav.png') }}" alt="ServeDavao Logo" class="w-10 h-10 object-contain">
        <span class="text-lg font-extrabold text-gray-900 tracking-tight">ServeDavao</span>
      </div>

      <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit"
                class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-900 border border-gray-200 rounded-xl hover:bg-gray-50 transition-all">
          <i class="bi bi-box-arrow-right"></i>
          <span>Sign out</span>
        </button>
      </form>
    </div>
  </header>

  <main class="flex-1">
    @yield('content')
  </main>

  @stack('scripts')
</body>
</html>
