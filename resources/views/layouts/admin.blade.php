<!doctype html>
<html lang="{{ mira_setting('site.locale', 'en') }}" class="h-full">
<head>
@php($adminSeo = \App\Support\Seo::for(null, $adminTitle ?? 'Admin'))
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $adminTitle ?? 'Admin' }} · {{ mira_brand('name', 'Mira') }} Admin</title>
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
        var mode = localStorage.getItem('mira-admin-theme') || 'system';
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
<body class="bg-canvas" data-page="admin">
@include('partials.sprite')
@include('partials.admin-sidebar')

<div class="flex min-h-screen flex-col lg:pl-[264px]">
  @include('partials.admin-topbar')

  <main id="main" class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto w-full max-w-page space-y-5">
      @if (session('status'))
        <div class="flex items-start gap-2.5 rounded-lg border border-success/30 bg-success-soft px-4 py-3 text-[12.5px] text-sub" role="status">
          <i data-lucide="check-circle-2" class="mt-0.5 size-4 shrink-0 text-success"></i>
          <span>{{ session('status') }}</span>
        </div>
      @endif

      @if (session('error'))
        <div class="flex items-start gap-2.5 rounded-lg border border-danger/30 bg-danger-soft px-4 py-3 text-[12.5px] text-sub" role="alert">
          <i data-lucide="circle-alert" class="mt-0.5 size-4 shrink-0 text-danger"></i>
          <span>{{ session('error') }}</span>
        </div>
      @endif

      @if ($errors->any())
        <div class="rounded-lg border border-danger/30 bg-danger-soft px-4 py-3 text-[12.5px] text-sub" role="alert">
          <p class="flex items-center gap-2 font-semibold text-danger"><i data-lucide="circle-alert" class="size-4"></i>Please fix the following:</p>
          <ul class="mt-2 list-disc space-y-1 pl-6">
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      @yield('content')
    </div>
  </main>

  <footer class="border-t border-line px-4 py-4 text-[11px] text-muted sm:px-6 lg:px-8">
    <div class="mx-auto flex w-full max-w-page flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
      <p>&copy; {{ date('Y') }} {{ mira_brand('company', 'LazyTown') }} · Admin panel</p>
      <p class="font-mono">{{ config('mira.admin_host') }}</p>
    </div>
  </footer>
</div>

<div id="toast-region" class="pointer-events-none fixed bottom-4 right-4 z-[80] flex w-[calc(100vw-2rem)] max-w-sm flex-col gap-2" role="region" aria-label="Notifications" aria-live="polite" aria-atomic="false"></div>
<script src="{{ mira_asset('js/ui.js') }}"></script>
<script>
  (function () {
    if (window.lucide) window.lucide.createIcons();
    document.querySelectorAll('[data-admin-theme]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var current = document.documentElement.dataset.themeMode || 'system';
        var next = current === 'light' ? 'dark' : current === 'dark' ? 'system' : 'light';
        var dark = next === 'dark' || (next === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        document.documentElement.dataset.themeMode = next;
        try { localStorage.setItem('mira-admin-theme', next); } catch (e) {}
        if (window.lucide) window.lucide.createIcons();
      });
    });
    document.querySelectorAll('[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
      });
    });
  })();
</script>
@stack('scripts')
</body>
</html>
