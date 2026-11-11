<!doctype html>
<html lang="{{ mira_setting('site.locale', 'en') }}" class="h-full">
<head>
@php($seo = $seo ?? \App\Support\Seo::for(null))
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>{{ $seo['title'] ?? mira_setting('site.name', 'Mira') }}</title>
  <meta name="description" content="{{ $seo['description'] ?? '' }}">
  @if (! empty($seo['canonical']))
    <link rel="canonical" href="{{ $seo['canonical'] }}">
  @endif
  <meta name="robots" content="{{ $seo['robots'] ?? 'index,follow' }}">

  <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#080d17" media="(prefers-color-scheme: dark)">

  <meta property="og:type" content="{{ $seo['og_type'] ?? 'website' }}">
  <meta property="og:title" content="{{ $seo['og_title'] ?? $seo['title'] }}">
  <meta property="og:description" content="{{ $seo['og_description'] ?? $seo['description'] }}">
  <meta property="og:site_name" content="{{ $seo['site_name'] ?? 'Mira' }}">
  <meta property="og:url" content="{{ $seo['canonical'] ?? url()->current() }}">
  @if (! empty($seo['og_image']))
    <meta property="og:image" content="{{ $seo['og_image'] }}">
  @endif

  <meta name="twitter:card" content="{{ $seo['twitter_card'] ?? 'summary_large_image' }}">
  <meta name="twitter:title" content="{{ $seo['og_title'] ?? $seo['title'] }}">
  <meta name="twitter:description" content="{{ $seo['og_description'] ?? $seo['description'] }}">
  @if (! empty($seo['twitter_site']))
    <meta name="twitter:site" content="{{ $seo['twitter_site'] }}">
  @endif
  @if (! empty($seo['og_image']))
    <meta name="twitter:image" content="{{ $seo['og_image'] }}">
  @endif

  @if (! empty($seo['verification']['google']))
    <meta name="google-site-verification" content="{{ $seo['verification']['google'] }}">
  @endif
  @if (! empty($seo['verification']['bing']))
    <meta name="msvalidate.01" content="{{ $seo['verification']['bing'] }}">
  @endif

  @if (! empty($seo['schema']))
    <script type="application/ld+json">{!! json_encode($seo['schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) !!}</script>
  @endif
  @if (config('mira.structured_data'))
    <script type="application/ld+json">{!! json_encode(\App\Support\Seo::organizationSchema(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    <script type="application/ld+json">{!! json_encode(\App\Support\Seo::websiteSchema(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
  @endif

  <link rel="icon" href="{{ mira_asset('favicon.svg') }}" type="image/svg+xml">
  <link rel="preload" href="{{ mira_asset('fonts/plus-jakarta-sans-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="{{ mira_asset('fonts/jetbrains-mono-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="{{ mira_asset('css/app.css') }}">

  @php($pageUrls = mira_page_urls())
  <script>
    window.MIRA_BASE = '{{ url('/') }}/';
    window.MIRA_PAGE_URLS = @json($pageUrls);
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

  @if (! empty($seo['analytics']['gtm']))
    <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{{ $seo['analytics']['gtm'] }}');</script>
  @elseif (! empty($seo['analytics']['ga4']))
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ $seo['analytics']['ga4'] }}"></script>
    <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{{ $seo['analytics']['ga4'] }}');</script>
  @endif

  @stack('head')
</head>
<body class="bg-canvas" data-page="{{ $pageKey ?? ($page->key ?? 'site') }}">
@include('partials.sprite')

@if (mira_setting('announcement.enabled') === '1')
  @php($announcementText = mira_setting('announcement.text'))
  @if ($announcementText)
    <div id="announcement-bar" class="border-b border-line bg-primary-soft/70">
      <div class="container-page flex items-center justify-center gap-2 py-2 text-center text-[12px] text-sub">
        <span>{{ $announcementText }}</span>
        @if (mira_setting('announcement.url'))
          <a href="{{ mira_setting('announcement.url') }}" class="font-semibold text-link hover:underline">Read more</a>
        @endif
        <button type="button" class="btn btn-ghost btn-icon !size-6 ml-1" data-announcement-close aria-label="Dismiss announcement">
          <i data-lucide="x" class="size-3.5"></i>
        </button>
      </div>
    </div>
  @endif
@endif

@include('partials.site-header')

@yield('content')

@include('partials.site-footer')

<div id="toast-region" class="pointer-events-none fixed bottom-4 right-4 z-[80] flex w-[calc(100vw-2rem)] max-w-sm flex-col gap-2" role="region" aria-label="Notifications" aria-live="polite" aria-atomic="false"></div>
<script src="{{ mira_asset('js/ui.js') }}"></script>
@stack('scripts')
<script>
  (function () {
    var bar = document.getElementById('announcement-bar');
    var close = document.querySelector('[data-announcement-close]');
    if (bar && close) {
      try { if (localStorage.getItem('mira-announcement') === 'hidden') bar.remove(); } catch (e) {}
      close.addEventListener('click', function () {
        bar.remove();
        try { localStorage.setItem('mira-announcement', 'hidden'); } catch (e) {}
      });
    }
  })();
</script>
@if (! empty($seo['analytics']['gtm']))
  <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $seo['analytics']['gtm'] }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
@endif
</body>
</html>
