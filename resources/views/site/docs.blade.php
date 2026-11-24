@extends('layouts.site')

@php
  $sections = \App\Support\DocsOutline::sections($page->content ?? '');
  $apiBase = rtrim((string) mira_setting('developers.api_base_url', 'https://api.lazytown.dev/v1'), '/');
  $updated = (string) mira_setting('developers.docs_updated_label', '');
  if ($updated === '') {
      $updated = ($page->updated_at ?? now())->format('F Y');
  }

  $groupOrder = [
      'introduction' => 'Getting started',
      'authentication' => 'Getting started',
      'projects' => 'Getting started',
      'quickstart' => 'Core API',
      'subscribers' => 'Core API',
      'notifications' => 'Core API',
      'delivery-statuses' => 'Core API',
      'delivery-logs' => 'Core API',
      'errors' => 'Platform',
      'webhooks' => 'Platform',
      'quotas' => 'Platform',
      'pagination' => 'Platform',
      'versioning' => 'Platform',
  ];

  $grouped = [];
  foreach ($sections as $section) {
      $grouped[$groupOrder[$section['id']] ?? 'More'][] = $section;
  }

  $navGroups = [];
  foreach (['Getting started', 'Core API', 'Platform', 'More'] as $group) {
      if (! empty($grouped[$group])) {
          $navGroups[$group] = $grouped[$group];
      }
  }
@endphp

@section('content')
<main id="main" class="container-page">
  <div class="flex flex-col gap-8 py-8 lg:flex-row lg:gap-10 lg:py-10">

    <!-- Docs navigation -->
    <aside class="lg:w-[232px] lg:shrink-0">
      <div class="lg:sticky lg:top-24">
        <label for="docs-filter" class="sr-only">Filter documentation sections</label>
        <div class="relative hidden lg:block">
          <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 size-3.5 -translate-y-1/2 text-muted"></i>
          <input id="docs-filter" type="search" class="input h-9 pl-9 text-[13px]" placeholder="Filter sections&hellip;" autocomplete="off" spellcheck="false" aria-controls="docs-nav">
        </div>

        <nav id="docs-nav" class="mt-5 hidden lg:block" aria-label="Documentation sections">
          @forelse ($navGroups as $group => $links)
            <p class="px-3 pb-1.5 pt-4 text-[10px] font-semibold uppercase tracking-[0.11em] text-muted first:pt-0" data-doc-group>{{ $group }}</p>
            <div class="space-y-px">
              @foreach ($links as $link)
                <a class="doc-link" data-doc-link="{{ $link['id'] }}" href="#{{ $link['id'] }}">{{ $link['title'] }}</a>
              @endforeach
            </div>
          @empty
            <p class="px-3 text-[12px] leading-relaxed text-muted">This documentation page has no sections yet.</p>
          @endforelse
          <p id="docs-filter-empty" class="hidden px-3 py-6 text-[12px] leading-relaxed text-muted">No sections match that filter.</p>
        </nav>

        <div class="mt-6 hidden space-y-3 rounded-xl border border-line bg-surface p-3 lg:block">
          <div>
            <p class="flex items-center gap-2 text-[11.5px] font-medium text-sub"><span class="dot text-success"></span>All systems operational</p>
            <p class="mt-1.5 font-mono text-[10.5px] text-muted">API p95 &middot; 212 ms</p>
          </div>
          <div class="border-t border-line pt-3">
            <p class="text-[10px] font-semibold uppercase tracking-[0.11em] text-muted">Base URL</p>
            <p class="mt-1 break-all font-mono text-[10.5px] text-sub">{{ $apiBase }}</p>
          </div>
          <div class="flex flex-col gap-1.5 border-t border-line pt-3">
            <a href="{{ page_url('status') }}" class="inline-flex items-center gap-1 text-[11px] font-medium text-link hover:underline">Status page<i data-lucide="arrow-up-right" class="size-3"></i></a>
            <a href="{{ route('dashboard.keys') }}" class="inline-flex items-center gap-1 text-[11px] font-medium text-link hover:underline">Get an API key<i data-lucide="arrow-up-right" class="size-3"></i></a>
          </div>
        </div>
      </div>
    </aside>

    <!-- Article -->
    <div class="min-w-0 flex-1">
      <div class="max-w-3xl">
        <div class="flex flex-wrap items-center gap-2">
          <span class="badge badge-primary">API v1</span>
          <span class="badge badge-neutral">REST / JSON</span>
          <span class="text-[11px] text-muted">Updated {{ $updated }}</span>
        </div>
        <h1 class="mt-4 text-[32px] font-semibold leading-tight tracking-[-0.04em] text-ink sm:text-[38px]">{{ $page->title }}</h1>
        <p class="mt-3 max-w-2xl text-[14px] leading-relaxed text-sub">{{ $page->excerpt }}</p>
        <div class="mt-6 flex flex-wrap items-center gap-2">
          @if (! empty($sections))
            <a href="#{{ $sections[0]['id'] }}" class="btn btn-primary btn-sm">Quickstart<i data-lucide="arrow-right" class="size-3.5"></i></a>
          @endif
          <a href="{{ route('dashboard.keys') }}" class="btn btn-secondary btn-sm"><i data-lucide="key-round" class="size-3.5"></i>Get an API key</a>
          <a href="{{ page_url('status') }}" class="btn btn-ghost btn-sm">Service status</a>
        </div>
        <div class="mt-6 flex items-start gap-2.5 rounded-lg border border-line bg-sunken/60 px-3.5 py-3">
          <i data-lucide="terminal" class="mt-0.5 size-4 shrink-0 text-muted"></i>
          <p class="text-[12px] leading-relaxed text-muted">Base URL <code class="inline-code">{{ $apiBase }}</code> &middot; all requests and responses are JSON over HTTPS.</p>
        </div>

        <!-- Mobile TOC -->
        @if (! empty($navGroups))
          <details class="group mt-6 rounded-xl border border-line bg-surface lg:hidden">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-[13px] font-medium text-ink [&::-webkit-details-marker]:hidden">
              On this page
              <i data-lucide="chevron-down" class="size-4 text-muted transition-transform group-open:rotate-180"></i>
            </summary>
            <nav class="grid grid-cols-2 gap-x-4 gap-y-1 border-t border-line px-4 py-3" aria-label="Sections on this page">
              @foreach ($navGroups as $links)
                @foreach ($links as $link)
                  <a class="py-1 text-[12.5px] text-sub hover:text-ink" href="#{{ $link['id'] }}">{{ $link['title'] }}</a>
                @endforeach
              @endforeach
            </nav>
          </details>
        @endif

        <article class="doc-prose mt-10">
          {!! mira_content_urls($page->content) !!}
        </article>

        <div class="mt-12 flex flex-col gap-3 border-t border-line pt-6 sm:flex-row sm:items-center sm:justify-between">
          <p class="text-[12px] text-muted">{{ mira_brand('name', 'Mira') }} API v1 &middot; Last updated {{ $updated }}</p>
          <div class="flex gap-2">
            <a href="{{ page_url('home') }}#pricing" class="btn btn-ghost btn-sm">Pricing</a>
            <a href="{{ page_url('status') }}" class="btn btn-secondary btn-sm">Service status</a>
            <a href="{{ route('dashboard') }}" class="btn btn-primary btn-sm">Open dashboard<i data-lucide="arrow-right" class="size-3.5"></i></a>
          </div>
        </div>
      </div>
    </div>

    <!-- On this page -->
    <aside class="hidden w-[168px] shrink-0 xl:block">
      <div class="sticky top-24">
        <p class="text-[10px] font-semibold uppercase tracking-[0.11em] text-muted">On this page</p>
        <nav id="docs-toc" class="mt-3 border-l border-line" aria-label="On this page"></nav>
      </div>
    </aside>
  </div>
</main>
@endsection

@push('scripts')
<script src="{{ mira_asset('js/docs.js') }}"></script>
@endpush
