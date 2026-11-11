<!doctype html>
<html lang="{{ mira_setting('site.locale', 'en') }}" class="h-full">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin sign in · {{ mira_brand('name', 'Mira') }}</title>
  <meta name="robots" content="noindex,nofollow">
  <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#080d17" media="(prefers-color-scheme: dark)">
  <link rel="icon" href="{{ mira_asset('favicon.svg') }}" type="image/svg+xml">
  <link rel="preload" href="{{ mira_asset('fonts/plus-jakarta-sans-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="{{ mira_asset('css/app.css') }}">
  <script defer src="{{ mira_asset('vendor/alpine.min.js') }}"></script>
  <script defer src="{{ mira_asset('vendor/lucide.min.js') }}"></script>
</head>
<body class="bg-canvas">
@include('partials.sprite')

<div class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,0.9fr)]">
  <div class="flex min-h-screen flex-col px-4 py-5 sm:px-8 lg:px-12">
    <header class="flex items-center justify-between gap-3">
      <a href="{{ url('/') }}" class="flex items-center gap-2.5 rounded-lg" aria-label="{{ mira_brand('name', 'Mira') }} home">
        <span class="brand-mark size-8"><svg class="size-5" aria-hidden="true"><use href="#mira-mark"/></svg></span>
        <span class="text-[19px] font-bold leading-none tracking-[-0.045em] text-ink">{{ mira_brand('name', 'Mira') }}</span>
        <span class="ml-1 rounded border border-line px-1.5 py-0.5 font-mono text-[9.5px] font-medium uppercase tracking-wider text-muted">Admin</span>
      </a>
      <a href="{{ url('/') }}" class="btn btn-ghost btn-sm hidden sm:inline-flex">Back to site</a>
    </header>

    <main class="mx-auto flex w-full max-w-[400px] flex-1 flex-col justify-center py-10">
      <div>
        <span class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-2.5 py-1 text-[11px] font-medium text-sub">
          <span class="dot text-success"></span>Restricted area
        </span>
        <h1 class="mt-4 text-[28px] font-semibold leading-tight tracking-[-0.035em] text-ink">Admin sign in</h1>
        <p class="mt-2 text-[13.5px] leading-relaxed text-sub">Manage pages, URLs, SEO and platform settings. This host is separate from the customer app.</p>
      </div>

      @if (session('status'))
        <div class="mt-5 flex items-start gap-2 rounded-lg border border-success/30 bg-success-soft px-3 py-2.5 text-[12px] text-sub" role="status">
          <i data-lucide="check-circle-2" class="mt-0.5 size-3.5 shrink-0 text-success"></i>
          <span>{{ session('status') }}</span>
        </div>
      @endif

      <form method="POST" action="{{ route('admin.login.attempt') }}" class="mt-8 space-y-4" novalidate>
        @csrf
        <div>
          <label class="label" for="email">Admin email</label>
          <input id="email" name="email" type="email" value="{{ old('email') }}" class="input input-lg @error('email') border-danger @enderror" placeholder="admin@example.com" autocomplete="username" required autofocus>
          @error('email')
            <p class="error-text mt-1.5" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
          @enderror
        </div>

        <div>
          <label class="label" for="password">Password</label>
          <div class="relative">
            <input id="password" name="password" type="password" class="input input-lg pr-11 @error('password') border-danger @enderror" placeholder="Enter your password" autocomplete="current-password" required>
            <button type="button" class="absolute inset-y-0 right-1 my-auto grid size-9 place-items-center rounded-md text-muted transition hover:bg-sunken hover:text-ink" data-password-toggle="password" aria-label="Show password" aria-pressed="false">
              <i data-lucide="eye" class="size-4" data-eye-show></i>
              <i data-lucide="eye-off" class="hidden size-4" data-eye-hide></i>
            </button>
          </div>
          @error('password')
            <p class="error-text mt-1.5" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
          @enderror
        </div>

        <label class="flex items-center gap-2 text-[12.5px] text-sub">
          <input type="checkbox" name="remember" class="checkbox">Keep me signed in on this device
        </label>

        <button type="submit" class="btn btn-primary btn-lg w-full">
          Sign in to admin<i data-lucide="arrow-right" class="size-4"></i>
        </button>
      </form>

      @if (app()->environment('local'))
        <div class="mt-8 flex items-start gap-2.5 rounded-lg border border-line bg-sunken/60 p-3 text-[11.5px] leading-relaxed text-muted">
          <i data-lucide="info" class="mt-0.5 size-3.5 shrink-0"></i>
          <p><span class="font-medium text-sub">Demo admin.</span> <span class="font-mono text-sub">admin@mira.local</span> / <span class="font-mono text-sub">Admin!Mira2026</span></p>
        </div>
      @endif
    </main>

    <footer class="flex flex-col gap-2 border-t border-line py-4 text-[11px] text-muted sm:flex-row sm:items-center sm:justify-between">
      <p>&copy; {{ date('Y') }} {{ mira_brand('company', 'LazyTown') }}. Admin panel.</p>
      <span class="font-mono">{{ config('mira.admin_host') }}</span>
    </footer>
  </div>

  <aside class="relative hidden overflow-hidden border-l border-[#1b2739] bg-[#0b1220] lg:flex lg:flex-col lg:justify-between lg:p-10 xl:p-14" aria-label="CMS overview">
    <div class="pointer-events-none absolute inset-0 opacity-[0.12]" style="background-image: linear-gradient(to right, #fff 1px, transparent 1px), linear-gradient(to bottom, #fff 1px, transparent 1px); background-size: 56px 56px; mask-image: radial-gradient(ellipse 100% 80% at 30% 0%, black, transparent 75%);" aria-hidden="true"></div>
    <div class="relative flex items-center gap-2.5 text-[#a8bdd4]">
      <span class="grid size-7 place-items-center rounded-md bg-[#16243a] text-white"><svg class="size-4" aria-hidden="true"><use href="#mira-mark"/></svg></span>
      <span class="font-mono text-[10.5px] uppercase tracking-[0.14em]">Content operations</span>
      <span class="ml-auto inline-flex items-center gap-1.5 rounded border border-[#26364f] px-1.5 py-0.5 font-mono text-[10px] text-[#86efac]"><span class="dot text-[#86efac]"></span>Protected</span>
    </div>
    <div class="relative my-10">
      <h2 class="max-w-md text-[32px] font-semibold leading-[1.1] tracking-[-0.04em] text-white">Every page, URL<br>and meta tag.</h2>
      <p class="mt-4 max-w-sm text-[13px] leading-relaxed text-[#a8bdd4]">Change a page handle and Mira creates the 301 redirect automatically. Keep titles, descriptions, canonicals and structured data in one audited place.</p>
      <dl class="mt-8 grid grid-cols-3 gap-4 border-t border-[#1e2a3f] pt-5">
        <div><dt class="text-[10px] uppercase tracking-[0.1em] text-[#7c8ba1]">CMS</dt><dd class="mt-1 font-mono text-[13px] text-white">Dynamic</dd></div>
        <div><dt class="text-[10px] uppercase tracking-[0.1em] text-[#7c8ba1]">Host</dt><dd class="mt-1 font-mono text-[13px] text-white">Separate</dd></div>
        <div><dt class="text-[10px] uppercase tracking-[0.1em] text-[#7c8ba1]">Audit</dt><dd class="mt-1 font-mono text-[13px] text-white">Every write</dd></div>
      </dl>
    </div>
    <p class="relative flex flex-wrap items-center gap-x-4 gap-y-1.5 font-mono text-[10px] text-[#7c8ba1]">
      <span>Session timeout</span>
      <span class="text-[#2b3a52]">/</span>
      <span>{{ config('mira.admin_session_timeout') }} min</span>
      <span class="ml-auto">IP allowlist ready</span>
    </p>
  </aside>
</div>

<div id="toast-region" class="pointer-events-none fixed bottom-4 right-4 z-[80] flex w-[calc(100vw-2rem)] max-w-sm flex-col gap-2" role="region" aria-label="Notifications" aria-live="polite" aria-atomic="false"></div>
<script src="{{ mira_asset('js/ui.js') }}"></script>
<script src="{{ mira_asset('js/auth.js') }}"></script>
<script>if (window.lucide) window.lucide.createIcons();</script>
</body>
</html>
