@extends('layouts.admin', ['adminTitle' => 'Dashboard'])

@section('content')
  <div class="page-header">
    <div>
      <div class="flex flex-wrap items-center gap-2.5">
        <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Content dashboard</h1>
        <span class="badge badge-success"><span class="dot"></span>{{ config('mira.admin_host') !== '' ? 'Admin host secured' : 'Admin path secured' }}</span>
      </div>
      <p class="mt-1.5 text-[13.5px] text-muted">Pages, SEO health and recent changes across the public site.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <a href="{{ route('admin.pages.create') }}" class="btn btn-primary btn-sm"><i data-lucide="plus" class="size-4"></i>New page</a>
      <a href="{{ route('admin.seo.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="search-check" class="size-4"></i>SEO audit</a>
    </div>
  </div>

  <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="stat-card">
      <p class="stat-label">Public pages</p>
      <p class="stat-value">{{ number_format($stats['pages']) }}</p>
      <p class="stat-meta">{{ $stats['published'] }} published · {{ $stats['drafts'] }} drafts</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">SEO score</p>
      <p class="stat-value">{{ $stats['seo_score'] }}<span class="text-[16px] text-muted">%</span></p>
      <p class="stat-meta">Based on titles and descriptions</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Redirects</p>
      <p class="stat-value">{{ number_format($stats['redirects']) }}</p>
      <p class="stat-meta">Automatic and manual rules</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Workspace</p>
      <p class="stat-value">{{ number_format($stats['projects']) }}<span class="text-[16px] text-muted"> projects</span></p>
      <p class="stat-meta">{{ number_format($stats['subscribers']) }} subscribers · {{ $stats['admins'] }} admins</p>
    </div>
  </div>

  <div class="grid gap-5 lg:grid-cols-[1.15fr_0.85fr]">
    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Recently updated pages</h2>
          <p class="card-sub">The last content edits, newest first.</p>
        </div>
        <a href="{{ route('admin.pages.index') }}" class="btn btn-ghost btn-sm">All pages<i data-lucide="arrow-right" class="size-3.5"></i></a>
      </div>
      <div class="panel-divide">
        @forelse ($recentPages as $page)
          <div class="flex items-center gap-3 px-4 py-3 sm:px-5">
            <span class="grid size-8 shrink-0 place-items-center rounded-md border border-line bg-sunken text-muted"><i data-lucide="file-text" class="size-4"></i></span>
            <div class="min-w-0 flex-1">
              <a href="{{ route('admin.pages.edit', $page) }}" class="block truncate text-[13px] font-medium text-ink hover:text-link">{{ $page->name }}</a>
              <p class="mt-0.5 flex flex-wrap items-center gap-1.5 font-mono text-[10.5px] text-muted">
                <span class="rounded bg-sunken px-1 py-0.5">/{{ ltrim($page->path, '/') }}</span>
                <span>{{ $page->updated_at?->diffForHumans() }}</span>
              </p>
            </div>
            @if ($page->is_published)
              <span class="badge badge-success"><span class="dot"></span>Live</span>
            @else
              <span class="badge badge-neutral"><span class="dot"></span>Draft</span>
            @endif
          </div>
        @empty
          <div class="px-5 py-10 text-center text-[12.5px] text-muted">No pages yet. Create your first page to get started.</div>
        @endforelse
      </div>
    </section>

    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">SEO attention needed</h2>
          <p class="card-sub">Pages missing a title or description.</p>
        </div>
      </div>
      <div class="panel-divide">
        @forelse ($missingSeo as $page)
          <div class="flex items-center gap-3 px-4 py-3 sm:px-5">
            <span class="grid size-7 shrink-0 place-items-center rounded-md border border-warning/30 bg-warning-soft text-warning"><i data-lucide="triangle-alert" class="size-3.5"></i></span>
            <div class="min-w-0 flex-1">
              <a href="{{ route('admin.pages.edit', $page) }}#seo" class="block truncate text-[12.5px] font-medium text-ink hover:text-link">{{ $page->name }}</a>
              <p class="mt-0.5 text-[10.5px] text-muted">{{ ! $page->seo_title ? 'Missing SEO title' : 'Missing meta description' }}</p>
            </div>
          </div>
        @empty
          <div class="px-5 py-10 text-center text-[12.5px] text-muted">Every page has a title and description. Nice.</div>
        @endforelse
      </div>
      <div class="border-t border-line px-4 py-3 sm:px-5">
        <a href="{{ route('admin.seo.index') }}" class="btn btn-secondary btn-sm w-full">Open SEO audit</a>
      </div>
    </section>
  </div>

  <div class="grid gap-5 lg:grid-cols-[0.85fr_1.15fr]">
    <section class="card">
      <div class="card-header">
        <h2 class="card-title">Quick actions</h2>
      </div>
      <div class="card-body grid gap-2 sm:grid-cols-2 lg:grid-cols-1">
        <a href="{{ route('admin.pages.create') }}" class="flex items-center gap-2.5 rounded-lg border border-line px-3 py-2.5 text-[12.5px] font-medium text-sub transition hover:border-line-strong hover:bg-sunken"><i data-lucide="file-plus-2" class="size-4 text-muted"></i>Create a page</a>
        <a href="{{ route('admin.menus.index') }}" class="flex items-center gap-2.5 rounded-lg border border-line px-3 py-2.5 text-[12.5px] font-medium text-sub transition hover:border-line-strong hover:bg-sunken"><i data-lucide="menu" class="size-4 text-muted"></i>Edit navigation</a>
        <a href="{{ route('admin.settings.index', ['group' => 'seo']) }}" class="flex items-center gap-2.5 rounded-lg border border-line px-3 py-2.5 text-[12.5px] font-medium text-sub transition hover:border-line-strong hover:bg-sunken"><i data-lucide="search-check" class="size-4 text-muted"></i>Global SEO defaults</a>
        <a href="{{ route('admin.redirects.index') }}" class="flex items-center gap-2.5 rounded-lg border border-line px-3 py-2.5 text-[12.5px] font-medium text-sub transition hover:border-line-strong hover:bg-sunken"><i data-lucide="corner-up-right" class="size-4 text-muted"></i>Manage redirects</a>
      </div>
    </section>

    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Recent admin activity</h2>
          <p class="card-sub">Every write is recorded with an IP address.</p>
        </div>
        <a href="{{ route('admin.audit.index') }}" class="btn btn-ghost btn-sm">Audit log<i data-lucide="arrow-right" class="size-3.5"></i></a>
      </div>
      <div class="panel-divide">
        @forelse ($recent as $log)
          <div class="flex items-start gap-3 px-4 py-3 sm:px-5">
            <span class="mt-0.5 grid size-7 shrink-0 place-items-center rounded-md border border-line bg-sunken text-muted"><i data-lucide="activity" class="size-3.5"></i></span>
            <div class="min-w-0 flex-1">
              <p class="text-[12.5px] text-ink">{{ $log->description }}</p>
              <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[10.5px] text-muted">
                <span class="font-mono">{{ $log->action }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ $log->admin?->name ?? 'System' }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ $log->created_at?->diffForHumans() }}</span>
              </p>
            </div>
          </div>
        @empty
          <div class="px-5 py-10 text-center text-[12.5px] text-muted">No activity recorded yet.</div>
        @endforelse
      </div>
    </section>
  </div>
@endsection
