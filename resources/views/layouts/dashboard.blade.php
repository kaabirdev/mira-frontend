<!doctype html>
<html lang="{{ mira_setting('site.locale', 'en') }}" class="h-full">
<head>
@php($seo = \App\Support\Seo::for(null, $pageTitle ?? 'Dashboard'))
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $seo['title'] }}</title>
  <meta name="description" content="Mira workspace dashboard.">
  <meta name="robots" content="noindex,nofollow">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#080d17" media="(prefers-color-scheme: dark)">
  <link rel="icon" href="{{ mira_asset('favicon.svg') }}" type="image/svg+xml">
  <link rel="preload" href="{{ mira_asset('fonts/plus-jakarta-sans-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="{{ mira_asset('fonts/jetbrains-mono-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="{{ mira_asset('css/app.css') }}">
  <script>
    window.MIRA_BASE = '{{ url('/') }}/';
    (function () {
      try {
        var mode = localStorage.getItem('mira-theme') || 'system';
        var dark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        document.documentElement.dataset.themeMode = mode;
        document.documentElement.classList.add('js');
      } catch (e) {}
    })();
  </script>
  <script defer src="{{ mira_asset('vendor/alpine.min.js') }}"></script>
  <script defer src="{{ mira_asset('vendor/lucide.min.js') }}"></script>
</head>
<body class="bg-canvas" data-page="{{ $page }}" data-title="{{ $pageTitle ?? 'Dashboard' }}">
@include('partials.sprite')
@include('partials.dashboard-sidebar')

<div class="flex min-h-screen flex-col lg:pl-[264px]">
  @include('partials.dashboard-topbar')

  @yield('content')
</div>

<div id="toast-region" class="pointer-events-none fixed bottom-4 right-4 z-[80] flex w-[calc(100vw-2rem)] max-w-sm flex-col gap-2" role="region" aria-label="Notifications" aria-live="polite" aria-atomic="false"></div>

@include('partials.dashboard-data')
<script src="{{ mira_asset('vendor/chart.umd.js') }}"></script>
<script src="{{ mira_asset('js/charts.js') }}"></script>
<script src="{{ mira_asset('js/ui.js') }}"></script>
<script src="{{ mira_asset('js/app.js') }}"></script>
@stack('scripts')
</body>
</html>
