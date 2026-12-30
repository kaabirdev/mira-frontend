@php
  $adminUser = auth('admin')->user();
  $isSuper = $adminUser && $adminUser->isSuperAdmin();
  $navGroups = [
      'Content' => [
          ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard'],
          ['route' => 'admin.pages.index', 'match' => 'admin.pages.*', 'label' => 'Pages', 'icon' => 'files'],
          ['route' => 'admin.seo.index', 'match' => 'admin.seo.*', 'label' => 'SEO audit', 'icon' => 'search-check'],
          ['route' => 'admin.menus.index', 'match' => 'admin.menus.*', 'label' => 'Navigation', 'icon' => 'menu'],
          ['route' => 'admin.redirects.index', 'match' => 'admin.redirects.*', 'label' => 'Redirects', 'icon' => 'corner-up-right'],
      ],
      'Platform' => [
          ['route' => 'admin.projects.index', 'match' => 'admin.projects.*', 'label' => 'Projects', 'icon' => 'folder-kanban'],
          ['route' => 'admin.emails.index', 'match' => 'admin.emails.*', 'label' => 'Email templates', 'icon' => 'mail'],
          ['route' => 'admin.backups.index', 'match' => 'admin.backups.*', 'label' => 'Backups', 'icon' => 'database'],
          ['route' => 'admin.system.index', 'match' => 'admin.system.*', 'label' => 'Cron & tasks', 'icon' => 'timer'],
          ['route' => 'admin.settings.index', 'match' => 'admin.settings.*', 'label' => 'Settings', 'icon' => 'settings'],
          ['route' => 'admin.docs.index', 'match' => 'admin.docs.*', 'label' => 'Admin guide', 'icon' => 'book-open-text'],
      ],
      'Billing' => [
          ['route' => 'admin.billing.plans.index', 'match' => 'admin.billing.plans.*', 'label' => 'Plans', 'icon' => 'layers'],
          ['route' => 'admin.billing.gateways.index', 'match' => 'admin.billing.gateways.*', 'label' => 'Payment gateways', 'icon' => 'credit-card'],
          ['route' => 'admin.billing.payments.index', 'match' => 'admin.billing.payments.*', 'label' => 'Payments', 'icon' => 'receipt'],
      ],
      'Security' => array_values(array_filter([
          $isSuper ? ['route' => 'admin.developer-guide', 'match' => 'admin.developer-guide', 'label' => 'Developer guide', 'icon' => 'terminal'] : null,
          $isSuper ? ['route' => 'admin.admins.index', 'match' => 'admin.admins.*', 'label' => 'Administrators', 'icon' => 'shield-check'] : null,
          ['route' => 'admin.audit.index', 'match' => 'admin.audit.*', 'label' => 'Audit log', 'icon' => 'scroll-text'],
      ])),
  ];
@endphp

<div id="sidebar-overlay" class="fixed inset-0 z-40 hidden bg-[#030712]/55 lg:hidden" data-sidebar-close></div>

<aside id="sidebar" class="fixed inset-y-0 left-0 z-50 flex w-[264px] -translate-x-full flex-col border-r border-line bg-surface transition-transform duration-200 ease-out lg:translate-x-0" aria-label="Admin navigation">
  <div class="flex h-16 items-center gap-2 px-4">
    <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 rounded-lg" aria-label="Admin home">
      <span class="brand-mark size-8"><svg class="size-5" aria-hidden="true"><use href="#mira-mark"/></svg></span>
      <span class="text-[18px] font-bold leading-none tracking-[-0.045em] text-ink">{{ mira_brand('name', 'Mira') }}</span>
    </a>
    <span class="ml-1 rounded border border-line px-1.5 py-0.5 font-mono text-[9.5px] font-medium uppercase tracking-wider text-muted">Admin</span>
    <button type="button" class="btn btn-ghost btn-icon ml-auto lg:hidden" data-sidebar-close aria-label="Close navigation">
      <i data-lucide="x" class="size-5"></i>
    </button>
  </div>

  <nav class="mt-2 flex-1 overflow-y-auto px-3 pb-4">
    @foreach ($navGroups as $group => $items)
      <p class="sidebar-label">{{ $group }}</p>
      <div class="space-y-0.5">
        @foreach ($items as $item)
          <a class="sidebar-link" href="{{ route($item['route']) }}" @if (request()->routeIs($item['match'])) aria-current="page" @endif>
            <i data-lucide="{{ $item['icon'] }}"></i>{{ $item['label'] }}
          </a>
        @endforeach
      </div>
    @endforeach

    <p class="sidebar-label">Site</p>
    <div class="space-y-0.5">
      <a class="sidebar-link" href="{{ url('/') }}" target="_blank" rel="noopener"><i data-lucide="external-link"></i>View public site</a>
      <a class="sidebar-link" href="{{ url('/sitemap.xml') }}" target="_blank" rel="noopener"><i data-lucide="map"></i>Sitemap</a>
      <a class="sidebar-link" href="{{ url('/robots.txt') }}" target="_blank" rel="noopener"><i data-lucide="bot"></i>robots.txt</a>
    </div>
  </nav>

  <div class="border-t border-line p-3">
    <div class="flex items-center gap-2.5 rounded-lg border border-line bg-sunken/60 p-2.5">
      <span class="grid size-8 shrink-0 place-items-center rounded-full bg-ink text-[11px] font-semibold text-canvas">{{ $adminUser?->name ? \Illuminate\Support\Str::of($adminUser->name)->explode(' ')->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') : 'A' }}</span>
      <div class="min-w-0 flex-1">
        <p class="truncate text-[12px] font-semibold text-ink">{{ $adminUser?->name }}</p>
        <p class="truncate text-[10.5px] text-muted">{{ $isSuper ? 'Super administrator' : 'Administrator' }}</p>
      </div>
      <form method="POST" action="{{ route('admin.logout') }}">
        @csrf
        <button type="submit" class="btn btn-ghost btn-icon !size-7" aria-label="Sign out" title="Sign out"><i data-lucide="log-out" class="size-3.5"></i></button>
      </form>
    </div>
  </div>
</aside>
