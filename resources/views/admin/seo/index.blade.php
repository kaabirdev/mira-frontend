@extends('layouts.admin', ['adminTitle' => 'SEO audit'])

@php
  $tone = fn (int $score) => $score >= 85 ? 'success' : ($score >= 60 ? 'warning' : 'danger');
@endphp

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">SEO audit</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Per-page checks for titles, descriptions, keywords, robots, sitemap inclusion and social metadata.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <form method="POST" action="{{ route('admin.seo.rebuild') }}">
        @csrf
        <button type="submit" class="btn btn-secondary btn-sm"><i data-lucide="refresh-cw" class="size-3.5"></i>Rebuild cache</button>
      </form>
      <a href="{{ route('admin.settings.index', ['group' => 'seo']) }}" class="btn btn-primary btn-sm"><i data-lucide="settings-2" class="size-3.5"></i>SEO defaults</a>
    </div>
  </div>

  <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="stat-card">
      <p class="stat-label">Average score</p>
      <p class="stat-value">{{ $average }}<span class="text-[16px] text-muted">%</span></p>
      <p class="stat-meta">{{ $audit->where('score', '>=', 85)->count() }} of {{ $audit->count() }} pages above 85%</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Pages analysed</p>
      <p class="stat-value">{{ number_format($audit->count()) }}</p>
      <p class="stat-meta">Including drafts and noindex pages</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Indexable</p>
      <p class="stat-value">{{ number_format($audit->filter(fn ($row) => $row['page']->is_indexable)->count()) }}</p>
      <p class="stat-meta">Published, in sitemap, robots follow</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Needs attention</p>
      <p class="stat-value">{{ number_format($audit->where('score', '<', 85)->count()) }}</p>
      <p class="stat-meta">Below the 85% target</p>
    </div>
  </div>

  <div class="grid gap-5 lg:grid-cols-[1.4fr_0.6fr]">
    <section class="card min-w-0">
      <div class="card-header">
        <div>
          <h2 class="card-title">Page scores</h2>
          <p class="card-sub">Expand a row to see each check and the value used.</p>
        </div>
        <a href="{{ route('admin.pages.index') }}" class="btn btn-ghost btn-sm">All pages<i data-lucide="arrow-right" class="size-3.5"></i></a>
      </div>

      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">Page</th>
              <th scope="col">Handle</th>
              <th scope="col">Status</th>
              <th scope="col" class="w-40">Score</th>
              <th scope="col" class="text-right">Edit</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($audit as $row)
              @php
                $page = $row['page'];
                $score = $row['score'];
                $variant = $tone($score);
              @endphp
              <tr>
                <td>
                  <details class="group">
                    <summary class="flex cursor-pointer list-none items-center gap-2">
                      <i data-lucide="chevron-right" class="size-3.5 shrink-0 text-muted transition group-open:rotate-90"></i>
                      <span class="cell-main">{{ $page->name }}</span>
                    </summary>
                    <ul class="mt-2 space-y-1.5 pl-5">
                      @foreach ($row['checks'] as $check)
                        <li class="flex items-start gap-2 text-[11.5px]">
                          <i data-lucide="{{ $check['pass'] ? 'check-circle-2' : 'x-circle' }}" class="mt-0.5 size-3.5 shrink-0 {{ $check['pass'] ? 'text-success' : 'text-danger' }}"></i>
                          <span class="text-sub">{{ $check['label'] }}</span>
                          <span class="ml-auto shrink-0 font-mono text-[10.5px] text-muted">{{ $check['hint'] }}</span>
                        </li>
                      @endforeach
                    </ul>
                  </details>
                </td>
                <td><span class="inline-flex items-center gap-1 rounded bg-sunken px-1.5 py-0.5 font-mono text-[11px] text-sub">/{{ ltrim($page->path, '/') }}</span></td>
                <td>
                  @if ($page->is_published)
                    <span class="badge badge-success"><span class="dot"></span>Live</span>
                  @else
                    <span class="badge badge-neutral"><span class="dot"></span>Draft</span>
                  @endif
                </td>
                <td>
                  <div class="flex items-center gap-2">
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-sunken">
                      <div class="h-full rounded-full bg-{{ $variant }}" style="width: {{ $score }}%"></div>
                    </div>
                    <span class="w-8 shrink-0 text-right font-mono text-[11px] text-sub">{{ $score }}%</span>
                  </div>
                </td>
                <td class="text-right">
                  <a href="{{ route('admin.pages.edit', $page) }}#seo" class="btn btn-ghost btn-icon !size-7" aria-label="Edit SEO for {{ $page->name }}"><i data-lucide="pencil" class="size-3.5"></i></a>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="5">
                  <div class="empty-state">
                    <span class="empty-icon"><i data-lucide="search-check" class="size-5"></i></span>
                    <p class="text-[13px] font-medium text-ink">No pages to audit</p>
                    <a href="{{ route('admin.pages.create') }}" class="btn btn-primary btn-sm mt-4">Create a page</a>
                  </div>
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </section>

    <div class="space-y-5">
      <section class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">Crawler endpoints</h2>
            <p class="card-sub">Generated from published pages.</p>
          </div>
        </div>
        <div class="panel-divide">
          <a href="{{ $sitemapUrl }}" target="_blank" rel="noopener" class="flex items-center gap-2.5 px-4 py-3 text-[12.5px] text-sub hover:text-link sm:px-5">
            <i data-lucide="map" class="size-4 text-muted"></i>
            <span class="font-mono text-[11.5px]">/sitemap.xml</span>
            <i data-lucide="external-link" class="ml-auto size-3.5 text-muted"></i>
          </a>
          <a href="{{ $robotsUrl }}" target="_blank" rel="noopener" class="flex items-center gap-2.5 px-4 py-3 text-[12.5px] text-sub hover:text-link sm:px-5">
            <i data-lucide="bot" class="size-4 text-muted"></i>
            <span class="font-mono text-[11.5px]">/robots.txt</span>
            <i data-lucide="external-link" class="ml-auto size-3.5 text-muted"></i>
          </a>
        </div>
      </section>

      <section class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">How scoring works</h2>
            <p class="card-sub">Seven checks per page.</p>
          </div>
        </div>
        <div class="card-body space-y-2.5 text-[12px] leading-relaxed text-sub">
          <p class="flex items-start gap-2"><i data-lucide="type" class="mt-0.5 size-3.5 shrink-0 text-muted"></i>SEO title between 30 and 60 characters.</p>
          <p class="flex items-start gap-2"><i data-lucide="align-left" class="mt-0.5 size-3.5 shrink-0 text-muted"></i>Meta description between 70 and 160 characters.</p>
          <p class="flex items-start gap-2"><i data-lucide="target" class="mt-0.5 size-3.5 shrink-0 text-muted"></i>Focus keyword present in the title, description or handle.</p>
          <p class="flex items-start gap-2"><i data-lucide="shield-check" class="mt-0.5 size-3.5 shrink-0 text-muted"></i>Robots directive allows indexing and the page is in the sitemap.</p>
          <p class="flex items-start gap-2"><i data-lucide="image" class="mt-0.5 size-3.5 shrink-0 text-muted"></i>A social share image is set per page or globally.</p>
        </div>
      </section>
    </div>
  </div>
@endsection
