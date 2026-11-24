<header class="sticky top-0 z-30 flex h-16 shrink-0 items-center gap-2 border-b border-line bg-canvas px-4 sm:gap-3 sm:px-6 lg:px-8">
  <button type="button" class="btn btn-ghost btn-icon lg:hidden" data-sidebar-open aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false">
    <i data-lucide="menu" class="size-5"></i>
  </button>

  <div class="crumb hidden min-w-0 md:flex" aria-label="Breadcrumb">
    <a href="{{ route('admin.dashboard') }}" class="hidden items-center gap-1.5 rounded px-1 py-0.5 hover:text-ink sm:inline-flex">
      <i data-lucide="shield" class="size-3.5"></i>
      <span>Admin</span>
    </a>
    <span class="hidden text-line-strong sm:inline" aria-hidden="true">/</span>
    <span id="page-title" class="truncate font-medium text-ink">{{ $adminTitle ?? 'Dashboard' }}</span>
  </div>

  <div class="ml-auto flex items-center gap-1.5 sm:gap-2">
    <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm hidden sm:inline-flex">
      <i data-lucide="external-link" class="size-3.5"></i>View site
    </a>
    <button type="button" class="btn btn-ghost btn-icon" data-admin-theme aria-label="Cycle color theme">
      <i data-lucide="sun-moon" class="size-[18px]"></i>
    </button>
    <span class="hidden rounded-md border border-line px-2 py-1 font-mono text-[10px] text-muted md:inline-flex" title="Admin access">{{ config('mira.admin_host') !== '' ? config('mira.admin_host') : '/'.config('mira.admin_path') }}</span>
  </div>
</header>
