<!doctype html>
<html lang="{{ mira_setting('site.locale', 'en') }}" class="h-full">
<head>
@php($seo = $seo ?? \App\Support\Seo::for(null, $authTitle ?? null))
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $seo['title'] }}</title>
  <meta name="description" content="{{ $seo['description'] }}">
  <meta name="robots" content="noindex,nofollow">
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
<body class="bg-canvas">
@include('partials.sprite')

<div class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,0.92fr)]">
  <div class="flex min-h-screen flex-col px-4 py-5 sm:px-8 lg:px-12">
    <header class="flex items-center justify-between gap-3">
      <a href="{{ page_url('home') }}" class="flex items-center gap-2.5 rounded-lg" aria-label="{{ mira_brand('name', 'Mira') }} home">
        <span class="brand-mark size-8"><svg class="size-5" aria-hidden="true"><use href="#mira-mark"/></svg></span>
        <span class="text-[19px] font-bold leading-none tracking-[-0.045em] text-ink">{{ mira_brand('name', 'Mira') }}</span>
        <span class="ml-1 hidden rounded border border-line px-1.5 py-0.5 font-mono text-[9.5px] font-medium uppercase tracking-wider text-muted sm:inline">by {{ mira_brand('company', 'LazyTown') }}</span>
      </a>
      <div class="flex items-center gap-1.5">
        <button type="button" class="btn btn-ghost btn-icon" data-theme-toggle aria-label="Toggle color theme">
          <i data-lucide="sun-moon" class="size-[18px]"></i>
        </button>
        @auth
          <a href="{{ route('dashboard') }}" class="btn btn-ghost btn-sm hidden sm:inline-flex">View dashboard</a>
        @else
          <a href="{{ page_url('home') }}" class="btn btn-ghost btn-sm hidden sm:inline-flex">Back to site</a>
        @endauth
      </div>
    </header>

    <main class="mx-auto flex w-full max-w-[420px] flex-1 flex-col justify-center py-10">
      @if (session('social_error'))
        <div class="mb-5 flex items-start gap-2 rounded-lg border border-danger/30 bg-danger-soft px-3 py-2.5 text-[12px] text-sub" role="alert">
          <i data-lucide="circle-alert" class="mt-0.5 size-3.5 shrink-0 text-danger"></i>
          <span>{{ session('social_error') }}</span>
        </div>
      @endif
      @if (session('error'))
        <div class="mb-5 flex items-start gap-2 rounded-lg border border-danger/30 bg-danger-soft px-3 py-2.5 text-[12px] text-sub" role="alert">
          <i data-lucide="circle-alert" class="mt-0.5 size-3.5 shrink-0 text-danger"></i>
          <span>{{ session('error') }}</span>
        </div>
      @endif
      @yield('auth')
    </main>

    <footer class="flex flex-col gap-2 border-t border-line py-4 text-[11px] text-muted sm:flex-row sm:items-center sm:justify-between">
      <p>&copy; <span class="js-year">{{ date('Y') }}</span> {{ mira_brand('company', 'LazyTown') }}. All rights reserved.</p>
      <div class="flex flex-wrap gap-4">
        <a href="{{ page_url('privacy') }}" class="hover:text-ink">Privacy</a>
        <a href="{{ page_url('terms') }}" class="hover:text-ink">Terms</a>
        <a href="{{ page_url('status') }}" class="inline-flex items-center gap-1.5 hover:text-ink"><span class="dot text-success"></span>Status</a>
      </div>
    </footer>
  </div>

  <aside class="relative hidden overflow-hidden border-l border-[#1b2739] bg-[#0b1220] lg:flex lg:flex-col lg:justify-between lg:p-10 xl:p-14" aria-label="Product overview">
    <div class="pointer-events-none absolute inset-0 opacity-[0.12]" style="background-image: linear-gradient(to right, #fff 1px, transparent 1px), linear-gradient(to bottom, #fff 1px, transparent 1px); background-size: 56px 56px; mask-image: radial-gradient(ellipse 100% 80% at 30% 0%, black, transparent 75%);" aria-hidden="true"></div>

    <div class="relative flex items-center gap-2.5 text-[#a8bdd4]">
      <span class="grid size-7 place-items-center rounded-md bg-[#16243a] text-white"><svg class="size-4" aria-hidden="true"><use href="#mira-mark"/></svg></span>
      <span class="font-mono text-[10.5px] uppercase tracking-[0.14em]">Delivery pipeline</span>
      <span class="ml-auto inline-flex items-center gap-1.5 rounded border border-[#26364f] px-1.5 py-0.5 font-mono text-[10px] text-[#86efac]"><span class="dot text-[#86efac]"></span>Operational</span>
    </div>

    <div class="relative my-10">
      <h2 class="max-w-md text-[32px] font-semibold leading-[1.1] tracking-[-0.04em] text-white">Delivery logs,<br>not guesswork.</h2>
      <p class="mt-4 max-w-sm text-[13px] leading-relaxed text-[#a8bdd4]">Every attempt is recorded with the provider response, attempt count and request ID. Accepted means accepted — never confused with displayed.</p>

      <div class="mt-8 overflow-hidden rounded-xl border border-[#1e2a3f] bg-[#0e1728]">
        <div class="flex items-center justify-between border-b border-[#1e2a3f] px-3.5 py-2.5">
          <span class="font-mono text-[10.5px] text-[#8ba0bb]">delivery · ntf_01JCH4K9X2</span>
          <span class="rounded bg-[#10281b] px-1.5 py-0.5 font-mono text-[10px] text-[#86efac]">accepted</span>
        </div>
        <div class="divide-y divide-[#1e2a3f]">
          <div class="flex items-center gap-3 px-3.5 py-3">
            <span class="grid size-6 place-items-center rounded-md bg-[#10281b] text-[#86efac]"><i data-lucide="check" class="size-3.5"></i></span>
            <div class="min-w-0 flex-1"><p class="font-mono text-[11px] text-[#dbe6f7]">sub_9f2c · web</p><p class="text-[10px] text-[#7c8ba1]">FCM accepted · attempt 1 of 3</p></div>
            <span class="font-mono text-[10px] text-[#7c8ba1]">142 ms</span>
          </div>
          <div class="flex items-center gap-3 px-3.5 py-3">
            <span class="grid size-6 place-items-center rounded-md bg-[#2d1517] text-[#fca5a5]"><i data-lucide="x" class="size-3.5"></i></span>
            <div class="min-w-0 flex-1"><p class="font-mono text-[11px] text-[#dbe6f7]">sub_4a81 · android</p><p class="text-[10px] text-[#7c8ba1]">Token unregistered · retry scheduled</p></div>
            <span class="font-mono text-[10px] text-[#7c8ba1]">attempt 1</span>
          </div>
          <div class="flex items-center gap-3 px-3.5 py-3">
            <span class="grid size-6 place-items-center rounded-md bg-[#2b210c] text-[#fcd34d]"><i data-lucide="clock" class="size-3.5"></i></span>
            <div class="min-w-0 flex-1"><p class="font-mono text-[11px] text-[#dbe6f7]">sub_71df · ios</p><p class="text-[10px] text-[#7c8ba1]">Queued · APNs worker</p></div>
            <span class="font-mono text-[10px] text-[#7c8ba1]">pending</span>
          </div>
        </div>
      </div>

      <dl class="mt-8 grid grid-cols-3 gap-4 border-t border-[#1e2a3f] pt-5">
        <div><dt class="text-[10px] uppercase tracking-[0.1em] text-[#7c8ba1]">Statuses</dt><dd class="mt-1 font-mono text-[13px] text-white">6</dd></div>
        <div><dt class="text-[10px] uppercase tracking-[0.1em] text-[#7c8ba1]">Free units</dt><dd class="mt-1 font-mono text-[13px] text-white">1,000/day</dd></div>
        <div><dt class="text-[10px] uppercase tracking-[0.1em] text-[#7c8ba1]">Webhooks</dt><dd class="mt-1 font-mono text-[13px] text-white">HMAC</dd></div>
      </dl>
    </div>

    <p class="relative flex flex-wrap items-center gap-x-4 gap-y-1.5 font-mono text-[10px] text-[#7c8ba1]">
      <span>REST / OpenAPI 3.1</span>
      <span class="text-[#2b3a52]">/</span>
      <span>Web Push · FCM · APNs</span>
      <a href="{{ page_url('status') }}" class="ml-auto inline-flex items-center gap-1.5 text-[#a8bdd4] hover:text-white"><span class="dot text-[#86efac]"></span>All systems</a>
    </p>
  </aside>
</div>

<div id="toast-region" class="pointer-events-none fixed bottom-4 right-4 z-[80] flex w-[calc(100vw-2rem)] max-w-sm flex-col gap-2" role="region" aria-label="Notifications" aria-live="polite" aria-atomic="false"></div>
<script src="{{ mira_asset('js/ui.js') }}"></script>
<script src="{{ mira_asset('js/auth.js') }}"></script>
</body>
</html>
