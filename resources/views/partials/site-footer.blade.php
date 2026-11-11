@php
  $footerMenus = [
      'footer-product' => ['title' => 'Product', 'menu' => \App\Models\Menu::query()->where('key', 'footer-product')->where('is_active', true)->first()],
      'footer-developers' => ['title' => 'Developers', 'menu' => \App\Models\Menu::query()->where('key', 'footer-developers')->where('is_active', true)->first()],
      'footer-company' => ['title' => 'Company', 'menu' => \App\Models\Menu::query()->where('key', 'footer-company')->where('is_active', true)->first()],
  ];
  $resolveFooterUrl = function (string $url): string {
      if (str_starts_with($url, 'page:')) {
          return page_url(substr($url, 5));
      }
      if (str_starts_with($url, 'http') || str_starts_with($url, '#') || str_starts_with($url, 'mailto:')) {
          return $url;
      }
      return url($url);
  };
@endphp

<footer class="border-t border-line bg-surface">
  <div class="container-page py-12">
    <div class="grid gap-8 md:grid-cols-[1.4fr_1fr_1fr_1fr]">
      <div>
        <div class="flex items-center gap-2.5">
          <span class="brand-mark size-8"><svg class="size-5" aria-hidden="true"><use href="#mira-mark"/></svg></span>
          <span class="text-[18px] font-bold tracking-[-0.045em] text-ink">{{ mira_brand('name', 'Mira') }}</span>
        </div>
        <p class="mt-3 max-w-xs text-[12px] leading-relaxed text-sub">{{ mira_setting('site.tagline', 'Push notification infrastructure for web, Android and iOS.') }} Built by {{ mira_brand('company', 'LazyTown') }}.</p>
        <a href="{{ page_url('status') }}" class="mt-4 inline-flex items-center gap-1.5 rounded-md border border-line px-2 py-1 text-[11px] font-medium text-sub transition hover:bg-sunken"><span class="dot text-success"></span>All systems operational</a>
      </div>
      @foreach ($footerMenus as $entry)
        <div>
          <p class="text-[10.5px] font-semibold uppercase tracking-[0.12em] text-muted">{{ $entry['title'] }}</p>
          <ul class="mt-3 space-y-2 text-[12px] text-sub">
            @if ($entry['menu'])
              @foreach ($entry['menu']->visibleItems() as $item)
                <li><a href="{{ $resolveFooterUrl($item['url']) }}" class="hover:text-ink">{{ $item['label'] }}</a></li>
              @endforeach
            @endif
          </ul>
        </div>
      @endforeach
    </div>
    <div class="mt-10 flex flex-col gap-3 border-t border-line pt-5 text-[11px] text-muted sm:flex-row sm:items-center sm:justify-between">
      <p>&copy; <span class="js-year">{{ date('Y') }}</span> {{ mira_brand('company', 'LazyTown') }}. All rights reserved.</p>
      <div class="flex flex-wrap gap-4">
        <a href="{{ page_url('privacy') }}" class="hover:text-ink">Privacy</a>
        <a href="{{ page_url('terms') }}" class="hover:text-ink">Terms</a>
        <a href="{{ page_url('security') }}" class="hover:text-ink">Security</a>
        <a href="{{ page_url('docs') }}" class="hover:text-ink">API docs</a>
      </div>
    </div>
  </div>
</footer>
