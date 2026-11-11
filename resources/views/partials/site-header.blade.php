@php
  $headerMenu = \App\Models\Menu::query()->where('key', 'header')->where('is_active', true)->first();
  $resolveMenuUrl = function (string $url): string {
      if (str_starts_with($url, 'page:')) {
          return page_url(substr($url, 5));
      }
      if (str_starts_with($url, 'http') || str_starts_with($url, '#') || str_starts_with($url, 'mailto:')) {
          return $url;
      }
      return url($url);
  };
  $navItems = $headerMenu ? $headerMenu->visibleItems() : [
      ['label' => 'Product', 'url' => '#product'],
      ['label' => 'Delivery', 'url' => '#delivery'],
      ['label' => 'Developers', 'url' => '#developers'],
      ['label' => 'Pricing', 'url' => page_url('pricing')],
      ['label' => 'Docs', 'url' => page_url('docs')],
  ];
@endphp

<header class="sticky top-0 z-40 border-b border-line bg-canvas/95">
  <div class="container-page flex h-16 items-center gap-3">
    <a href="{{ page_url('home') }}" class="flex items-center gap-2.5 rounded-lg" aria-label="{{ mira_brand('name', 'Mira') }} home">
      <span class="brand-mark size-8"><svg class="size-5" aria-hidden="true"><use href="#mira-mark"/></svg></span>
      <span class="text-[19px] font-bold leading-none tracking-[-0.045em] text-ink">{{ mira_brand('name', 'Mira') }}</span>
    </a>
    <span class="ml-1 hidden rounded border border-line px-1.5 py-0.5 font-mono text-[9.5px] font-medium uppercase tracking-wider text-muted sm:inline">by {{ mira_brand('company', 'LazyTown') }}</span>

    <nav class="ml-6 hidden items-center gap-0.5 lg:flex" aria-label="Main">
      @foreach ($navItems as $item)
        <a href="{{ $resolveMenuUrl($item['url']) }}" class="nav-link {{ request()->url() === url(parse_url($resolveMenuUrl($item['url']), PHP_URL_PATH) ?: '/') ? 'text-ink' : '' }}">{{ $item['label'] }}</a>
      @endforeach
    </nav>

    <div class="ml-auto flex items-center gap-1.5">
      <button type="button" class="btn btn-ghost btn-icon" data-theme-toggle aria-label="Toggle color theme">
        <i data-lucide="sun-moon" class="size-[18px]"></i>
      </button>
      @auth
        <a href="{{ route('dashboard') }}" class="btn btn-ghost btn-sm hidden sm:inline-flex">Dashboard</a>
        <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">
          @csrf
          <button type="submit" class="btn btn-ghost btn-sm">Sign out</button>
        </form>
      @else
        <a href="{{ route('login') }}" class="btn btn-ghost btn-sm hidden sm:inline-flex">Sign in</a>
        <a href="{{ route('register') }}" class="btn btn-primary btn-sm">{{ mira_setting('marketing.cta_label', 'Start free') }}<i data-lucide="arrow-right" class="size-3.5"></i></a>
      @endauth
      <button type="button" class="btn btn-ghost btn-icon lg:hidden" aria-label="Open menu" aria-controls="mobile-nav" x-data="{ open: false }" @click="open = !open" :aria-expanded="open">
        <i data-lucide="menu" class="size-5"></i>
      </button>
    </div>
  </div>

  <div id="mobile-nav" class="border-t border-line bg-canvas px-4 py-3 lg:hidden" x-data="{ open: false }" x-show="open" x-cloak @keydown.escape.window="open = false">
    <nav class="flex flex-col gap-0.5" aria-label="Mobile">
      @foreach ($navItems as $item)
        <a href="{{ $resolveMenuUrl($item['url']) }}" class="nav-link" @click="open = false">{{ $item['label'] }}</a>
      @endforeach
      @guest
        <a href="{{ route('login') }}" class="nav-link">Sign in</a>
        <a href="{{ route('register') }}" class="nav-link">Create account</a>
      @else
        <a href="{{ route('dashboard') }}" class="nav-link">Dashboard</a>
      @endguest
    </nav>
  </div>
</header>
