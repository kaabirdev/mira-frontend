@extends('layouts.dashboard', ['pageTitle' => 'Overview'])

@php
  $kpis = $data['kpis'];
  $usage = $data['usage'];
  $today = $usage['today'];
  $plan = $usage['plan'];
  $activeProject = collect($data['projects'])->firstWhere('id', $data['activeProject'] ?? null) ?? ($data['projects'][0] ?? []);
  $used = (int) $today['used'];
  $limit = max(1, (int) $today['limit']);
  $quotaPct = min(100, (int) round(($used / $limit) * 100));
  $remaining = max(0, $limit - $used);
  $subscriberCount = (int) $kpis['subscribers'];
  $totalDevices = (int) ($activeProject['subscribers'] ?? $subscriberCount);
  $notificationCount = (int) $kpis['notifications'];
  $acceptedCount = (int) $kpis['accepted'];
  $failedCount = (int) $kpis['failed'];
  $successRate = (float) $kpis['successRate'];
  $subscriberChange = (float) ($kpis['subscribersChange'] ?? 0);
  $periodRows = collect($data['deliveriesSeries']);
  $periodAccepted = (int) $periodRows->sum('accepted');
  $periodFailed = (int) $periodRows->sum('failed');
  $periodTotal = $periodAccepted + $periodFailed;
  $periodRate = $periodTotal > 0 ? round(($periodAccepted / $periodTotal) * 100, 2) : 100.0;
  $platformRows = collect($data['platformSeries']);
  $platformTotal = max(1, (int) $platformRows->sum('value'));
  $platformTone = ['web' => 'bg-primary', 'android' => 'bg-success', 'ios' => 'bg-muted'];
@endphp

@section('content')
  <main id="main" class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto w-full max-w-page space-y-5">

      <div class="page-header">
        <div>
          <div class="flex flex-wrap items-center gap-2.5">
            <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Overview</h1>
            <span class="badge badge-success"><span class="dot"></span>Operational</span>
          </div>
          <p class="mt-1.5 text-[13.5px] text-muted">Delivery health for <span class="js-project-name font-medium text-sub">{{ $activeProject['name'] ?? 'your project' }}</span> &middot; {{ $plan['name'] }} plan</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button type="button" class="btn btn-secondary btn-sm" id="overview-refresh">
            <i data-lucide="refresh-cw" class="size-[15px]"></i>Refresh
          </button>
          <a href="{{ route('dashboard.notifications') }}?compose=1" class="btn btn-primary btn-sm">
            <i data-lucide="send" class="size-[15px]"></i>Send notification
          </a>
        </div>
      </div>

      <!-- Quota warning -->
      @if ($quotaPct >= 80)
        <div class="flex flex-col gap-3 rounded-xl border border-warning/30 bg-warning-soft px-4 py-3 sm:flex-row sm:items-center">
          <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-warning/10 text-warning">
            <i data-lucide="triangle-alert" class="size-4"></i>
          </span>
          <div class="min-w-0 flex-1">
            <p class="text-[13px] font-semibold text-ink">You&rsquo;ve used {{ $quotaPct }}% of today&rsquo;s delivery quota</p>
            <p class="mt-0.5 text-[12px] text-sub">{{ number_format($remaining) }} of {{ number_format($limit) }} delivery units remaining &middot; resets at 00:00 UTC</p>
          </div>
          <a href="{{ route('dashboard.usage') }}" class="btn btn-secondary btn-sm shrink-0">View usage</a>
        </div>
      @endif

      <!-- KPI cards -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="stat-card">
          <div class="flex items-start justify-between gap-2">
            <p class="stat-label"><i data-lucide="users" class="size-3.5"></i>Active subscribers</p>
            <span class="badge {{ $subscriberChange > 0 ? 'badge-success' : 'badge-neutral' }}">{{ $subscriberChange > 0 ? '+' : '' }}{{ number_format($subscriberChange, 1) }}%</span>
          </div>
          <p class="stat-value">{{ number_format($subscriberCount) }}</p>
          <p class="stat-meta">of {{ number_format($totalDevices) }} total devices <span class="text-line-strong">/</span> {{ $activeProject['env'] ?? 'live' }} env</p>
        </div>
        <div class="stat-card">
          <div class="flex items-start justify-between gap-2">
            <p class="stat-label"><i data-lucide="bell" class="size-3.5"></i>Notifications</p>
            <span class="badge badge-neutral">All sends</span>
          </div>
          <p class="stat-value">{{ number_format($notificationCount) }}</p>
          <p class="stat-meta">recorded in this project</p>
        </div>
        <div class="stat-card">
          <div class="flex items-start justify-between gap-2">
            <p class="stat-label"><i data-lucide="check-check" class="size-3.5"></i>Acceptance rate</p>
            <span class="badge {{ $successRate >= 98 ? 'badge-success' : 'badge-warning' }}">{{ $successRate >= 98 ? 'Healthy' : 'Review' }}</span>
          </div>
          <p class="stat-value">{{ number_format($successRate, 2) }}%</p>
          <p class="stat-meta">{{ number_format($acceptedCount) }} accepted <span class="text-line-strong">/</span> {{ number_format($failedCount) }} failed</p>
        </div>
        <div class="stat-card">
          <div class="flex items-start justify-between gap-2">
            <p class="stat-label"><i data-lucide="gauge" class="size-3.5"></i>Quota today</p>
            <span class="badge {{ $quotaPct >= 80 ? 'badge-warning' : 'badge-success' }}">{{ $quotaPct }}%</span>
          </div>
          <p class="stat-value">{{ number_format($used) }}<span class="ml-1 text-[15px] font-medium text-muted">/ {{ number_format($limit) }}</span></p>
          <div class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-sunken" role="progressbar" aria-label="Daily quota used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $quotaPct }}">
            <div class="h-full rounded-full {{ $quotaPct >= 80 ? 'bg-warning' : 'bg-primary' }}" style="width: {{ $quotaPct }}%"></div>
          </div>
        </div>
      </div>

      <!-- Charts -->
      <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
        <section class="card xl:col-span-2" aria-labelledby="volume-title">
          <div class="card-header">
            <div>
              <h2 id="volume-title" class="card-title">Delivery volume</h2>
              <p class="card-sub">Accepted vs failed &middot; last 14 days</p>
            </div>
            <a href="{{ route('dashboard.analytics') }}" class="btn btn-ghost btn-sm">Analytics<i data-lucide="arrow-right" class="size-4"></i></a>
          </div>
          <div class="p-5 pt-4">
            <div class="h-[264px]">
              <canvas id="chart-deliveries" aria-label="Stacked bar chart of accepted and failed deliveries over the last 14 days"></canvas>
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
              <p class="text-[12px] text-muted">{{ number_format($periodTotal) }} deliveries this period &middot; <span class="font-medium text-success">{{ number_format($periodRate, 2) }}% accepted</span></p>
              <button type="button" class="btn btn-ghost btn-sm" data-toggle-table="overview-data-table" aria-expanded="false" aria-controls="overview-data-table">View data table</button>
            </div>
            <div id="overview-data-table" class="hidden pt-3">
              <div class="table-wrap rounded-lg border border-line">
                <table class="data-table min-w-[420px]">
                  <caption class="sr-only">Delivery volume by day</caption>
                  <thead>
                    <tr><th scope="col">Date</th><th scope="col">Accepted</th><th scope="col">Failed</th><th scope="col">Success rate</th></tr>
                  </thead>
                  <tbody id="overview-data-body"></tbody>
                </table>
              </div>
            </div>
          </div>
        </section>

        <section class="card" aria-labelledby="platform-title">
          <div class="card-header">
            <div>
              <h2 id="platform-title" class="card-title">Platform distribution</h2>
              <p class="card-sub">Active subscribers</p>
            </div>
            <span class="badge badge-neutral">{{ number_format($subscriberCount) }}</span>
          </div>
          <div class="card-body pt-4">
            <div class="mx-auto h-[212px] max-w-[240px]">
              <canvas id="chart-platform" aria-label="Doughnut chart of active subscribers by platform"></canvas>
            </div>
            <dl class="mt-4 space-y-2.5 border-t border-line pt-4">
              @foreach ($platformRows as $platform)
                <div class="flex items-center justify-between text-[12.5px]">
                  <dt class="flex items-center gap-2 text-sub"><span class="size-2 rounded-[2px] {{ $platformTone[$platform['key']] ?? 'bg-muted' }}"></span>{{ $platform['label'] }}</dt>
                  <dd class="font-mono text-[11.5px] text-muted">{{ number_format($platform['value']) }} <span class="text-line-strong">&middot;</span> {{ round(($platform['value'] / $platformTotal) * 100, 1) }}%</dd>
                </div>
              @endforeach
            </dl>
          </div>
        </section>
      </div>

      <!-- Recent activity -->
      <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
        <section class="card xl:col-span-2" aria-labelledby="recent-title">
          <div class="card-header">
            <div>
              <h2 id="recent-title" class="card-title">Recent notifications</h2>
              <p class="card-sub">Latest sends across all platforms</p>
            </div>
            <a href="{{ route('dashboard.notifications') }}" class="btn btn-ghost btn-sm">View all<i data-lucide="arrow-right" class="size-4"></i></a>
          </div>
          <div class="table-wrap">
            <table class="data-table min-w-[600px]">
              <thead>
                <tr>
                  <th scope="col">Notification</th>
                  <th scope="col">Audience</th>
                  <th scope="col">Status</th>
                  <th scope="col" class="text-right">Delivered</th>
                </tr>
              </thead>
              <tbody id="overview-notif-body"></tbody>
            </table>
          </div>
        </section>

        <section class="card" aria-labelledby="activity-title">
          <div class="card-header">
            <div>
              <h2 id="activity-title" class="card-title">Activity</h2>
              <p class="card-sub">Project event stream</p>
            </div>
            <span class="inline-flex items-center gap-1.5 text-[11px] text-muted"><span class="dot text-success"></span>Live</span>
          </div>
          <div class="card-body py-2">
            <ol id="activity-list" class="relative space-y-0.5"></ol>
          </div>
          <div class="border-t border-line px-5 py-3">
            <a href="{{ route('dashboard.deliveries') }}" class="link text-[12px]">Open delivery logs</a>
          </div>
        </section>
      </div>

      <!-- Quick start -->
      <section class="card overflow-hidden" aria-labelledby="quickstart-title">
        <div class="grid lg:grid-cols-[0.9fr_1.1fr]">
          <div class="min-w-0 p-5 sm:p-6">
            <p class="text-[10.5px] font-semibold uppercase tracking-[0.12em] text-muted">Quick start</p>
            <h2 id="quickstart-title" class="mt-2 text-[19px] tracking-[-0.025em]">Send your first notification</h2>
            <p class="mt-1.5 max-w-md text-[13px] leading-relaxed text-sub">One REST call fans out to every subscriber. Mira queues each delivery, retries failures and records the provider response.</p>
            <ol class="mt-4 space-y-2.5">
              <li class="flex gap-2.5 text-[12.5px] text-sub"><span class="grid size-5 shrink-0 place-items-center rounded-md bg-primary-soft font-mono text-[10px] font-semibold text-link">1</span><span>Create a secret key with <code class="inline-code">notifications:send</code></span></li>
              <li class="flex gap-2.5 text-[12.5px] text-sub"><span class="grid size-5 shrink-0 place-items-center rounded-md bg-primary-soft font-mono text-[10px] font-semibold text-link">2</span><span>Register subscribers through the publishable key</span></li>
              <li class="flex gap-2.5 text-[12.5px] text-sub"><span class="grid size-5 shrink-0 place-items-center rounded-md bg-primary-soft font-mono text-[10px] font-semibold text-link">3</span><span>POST to <code class="inline-code">/v1/notifications</code></span></li>
            </ol>
            <div class="mt-5 flex flex-wrap gap-2">
              <a href="{{ page_url('docs') }}" class="btn btn-secondary btn-sm">Read the docs</a>
              <a href="{{ route('dashboard.keys') }}" class="btn btn-ghost btn-sm">Manage API keys<i data-lucide="arrow-right" class="size-3.5"></i></a>
            </div>
          </div>
          <div class="min-w-0 border-t border-line bg-surface/60 p-5 backdrop-blur-md lg:border-l lg:border-t-0">
            <div class="flex items-center justify-between gap-3">
              <div class="flex items-center gap-2 text-[11px] text-muted">
                <span class="rounded bg-primary-soft px-1.5 py-0.5 font-mono text-[10px] font-medium text-link">POST</span>
                <span class="font-mono">/v1/notifications</span>
              </div>
              <button type="button" class="inline-flex items-center gap-1.5 rounded-md border border-line px-2 py-1 text-[11px] text-ink transition hover:bg-sunken" data-copy-target="#quickstart-code">
                <i data-lucide="copy" class="size-3"></i>Copy
              </button>
            </div>
            <pre id="quickstart-code" class="mt-3 overflow-x-auto text-[11.5px] leading-[1.8] text-ink"><code><span class="token-fn">curl</span> https://api.lazytown.dev/v1/notifications \
  -H <span class="token-str">"Authorization: Bearer mira_sk_live_&hellip;f9a2"</span> \
  -H <span class="token-str">"Content-Type: application/json"</span> \
  -H <span class="token-str">"Idempotency-Key: launch-2026-11-10"</span> \
  -d <span class="token-str">'{
    "title": "New dashboard is live",
    "body": "Charts and delivery logs are here.",
    "url": "https://acme.dev/changelog",
    "target": { "type": "segment", "id": "seg_active_web" }
  }'</span></code></pre>
            <p class="mt-3 flex items-center gap-1.5 text-[10.5px] text-muted"><i data-lucide="shield-check" class="size-3"></i><span>Secret keys are hashed with HMAC-SHA256 and never stored in plaintext.</span></p>
          </div>
        </div>
      </section>

    </div>
  </main>
@endsection
