@extends('layouts.dashboard', ['pageTitle' => 'Usage & billing'])

@section('content')
  @php
    $usage = $data['usage'];
    $today = $usage['today'];
    $month = $usage['month'];
    $plan = $usage['plan'];
    $plans = $usage['plans'];
    $gateways = $usage['gateways'];
    $paidPlans = array_values(array_filter($plans, fn ($p) => ! $p['isFree']));
    $availableGateways = array_values(array_filter($gateways, fn ($g) => ! empty($g['isAvailable'])));
    $unavailableGateways = array_values(array_filter($gateways, fn ($g) => empty($g['isAvailable'])));
    $defaultGatewayCode = $availableGateways[0]['code'] ?? null;
    $used = (int) $today['used'];
    $limit = max(1, (int) $today['limit']);
    $ratio = min(1, $used / $limit);
    $pct = (int) round($ratio * 100);
    $remaining = max(0, $limit - $used);
    $circumference = 2 * M_PI * 54;
    $offset = $circumference * (1 - $ratio);
    $tone = $pct >= 100 ? 'danger' : ($pct >= 80 ? 'warning' : 'primary');
    $monthTotal = max(1, (int) $month['total']);
    $failPct = round(((int) $month['failed'] / $monthTotal) * 100, 2);
    $avgPct = (int) round(((int) $month['avgDaily'] / $limit) * 100);
    $defaultPlanId = null;
    foreach ($paidPlans as $paidPlan) {
        if ($paidPlan['isCurrent']) {
            $defaultPlanId = $paidPlan['id'];
            break;
        }
    }
    $defaultPlanId ??= $paidPlans[0]['id'] ?? null;
  @endphp

  <main id="main" class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto w-full max-w-page space-y-5">

      @if (session('payment_status'))
        @php($paymentTone = session('payment_tone', 'success'))
        <div class="flex items-start gap-2.5 rounded-lg border {{ $paymentTone === 'error' ? 'border-danger/30 bg-danger-soft' : ($paymentTone === 'info' ? 'border-line bg-sunken/60' : 'border-success/30 bg-success-soft') }} px-4 py-3 text-[12.5px] text-sub" role="status">
          <i data-lucide="{{ $paymentTone === 'error' ? 'circle-alert' : 'check-circle-2' }}" class="mt-0.5 size-4 shrink-0 {{ $paymentTone === 'error' ? 'text-danger' : ($paymentTone === 'info' ? 'text-muted' : 'text-success') }}"></i>
          <span>{{ session('payment_status') }}</span>
        </div>
      @endif

      @if ($errors->any())
        <div class="rounded-lg border border-danger/30 bg-danger-soft px-4 py-3 text-[12.5px] text-sub" role="alert">
          <p class="flex items-center gap-2 font-semibold text-danger"><i data-lucide="circle-alert" class="size-4"></i>Please fix the following:</p>
          <ul class="mt-2 list-disc space-y-1 pl-6">
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <div class="page-header">
        <div>
          <div class="flex flex-wrap items-center gap-2.5">
            <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Usage &amp; billing</h1>
            <span class="badge {{ $plan['isFree'] ? 'badge-neutral' : 'badge-primary' }}">{{ $plan['name'] }} plan</span>
          </div>
          <p class="mt-1.5 text-[13.5px] text-muted">One notification to 100 subscribers consumes 100 delivery units &mdash; not one request.</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <a href="{{ page_url('docs') }}#quotas" class="btn btn-secondary btn-sm"><i data-lucide="book-open" class="size-[15px]"></i>Quota docs</a>
          <button type="button" class="btn btn-primary btn-sm" data-upgrade-open><i data-lucide="zap" class="size-[15px]"></i>{{ $plan['isFree'] ? 'Upgrade plan' : 'Change plan' }}</button>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
        <section class="card xl:col-span-2" aria-labelledby="today-usage-title">
          <div class="card-header">
            <div>
              <h2 id="today-usage-title" class="card-title">Today&rsquo;s usage</h2>
              <p class="card-sub">Resets at 00:00 UTC &middot; {{ now()->utc()->format('M j, Y') }}</p>
            </div>
            @if ($pct >= 100)
              <span class="badge badge-danger"><span class="dot"></span>Daily limit reached</span>
            @elseif ($pct >= 80)
              <span class="badge badge-warning"><span class="dot"></span>Warning threshold reached</span>
            @else
              <span class="badge badge-success"><span class="dot"></span>Within daily limit</span>
            @endif
          </div>
          <div class="card-body">
            <div class="flex flex-col items-center gap-6 sm:flex-row sm:items-center sm:gap-8">
              <div class="relative shrink-0">
                <svg class="size-[148px] -rotate-90" viewBox="0 0 128 128" role="img" aria-label="{{ number_format($used) }} of {{ number_format($limit) }} daily delivery units used, {{ $pct }} percent">
                  <circle cx="64" cy="64" r="54" fill="none" stroke="rgb(var(--c-sunken))" stroke-width="10"/>
                  <circle id="usage-ring" cx="64" cy="64" r="54" fill="none" stroke="currentColor" class="text-{{ $tone }}" stroke-width="10" stroke-linecap="round" stroke-dasharray="{{ number_format($circumference, 3, '.', '') }}" stroke-dashoffset="{{ number_format($offset, 3, '.', '') }}"/>
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center">
                  <span class="text-[27px] font-semibold leading-none tracking-[-0.03em] text-ink">{{ $pct }}%</span>
                  <span class="mt-1 text-[10.5px] uppercase tracking-[0.1em] text-muted">used today</span>
                </div>
              </div>
              <div class="w-full flex-1">
                <div class="flex items-end justify-between">
                  <div>
                    <p class="text-[12px] text-muted">Delivery units used</p>
                    <p class="mt-1 font-mono text-[22px] font-medium tracking-[-0.02em] text-ink">{{ number_format($used) }} <span class="text-[13px] text-muted">/ {{ number_format($limit) }}</span></p>
                  </div>
                  <p class="font-mono text-[11px] text-muted">{{ number_format($remaining) }} remaining</p>
                </div>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-sunken" role="progressbar" aria-label="Daily quota used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}">
                  <div class="h-full rounded-full bg-{{ $tone }}" style="width: {{ $pct }}%"></div>
                </div>
                <dl class="mt-5 grid grid-cols-3 gap-3 border-t border-line pt-4">
                  <div><dt class="text-[11px] text-muted">Accepted</dt><dd class="mt-0.5 font-mono text-[14px] text-ink">{{ number_format((int) $today['accepted']) }}</dd></div>
                  <div><dt class="text-[11px] text-muted">Failed</dt><dd class="mt-0.5 font-mono text-[14px] text-ink">{{ number_format((int) $today['failed']) }}</dd></div>
                  <div><dt class="text-[11px] text-muted">Remaining</dt><dd class="mt-0.5 font-mono text-[14px] text-ink">{{ number_format($remaining) }}</dd></div>
                </dl>
                <p class="mt-4 flex items-start gap-2 rounded-lg bg-warning-soft p-3 text-[11.5px] leading-relaxed text-sub"><i data-lucide="triangle-alert" class="mt-0.5 size-3.5 shrink-0 text-warning"></i><span>At 80% Mira emits a <code class="inline-code">quota.warning</code> webhook. At 100% new sends are rejected with <code class="inline-code">429</code> until the daily reset.</span></p>
              </div>
            </div>
          </div>
        </section>

        <section class="card flex flex-col" aria-labelledby="plan-title">
          <div class="card-header">
            <div>
              <h2 id="plan-title" class="card-title">Current plan</h2>
              <p class="card-sub">{{ $plan['description'] ?: ($plan['isFree'] ? 'Free forever' : 'Active subscription') }}</p>
            </div>
            <span class="badge {{ $plan['isFree'] ? 'badge-primary' : 'badge-success' }}">{{ $plan['name'] }}</span>
          </div>
          <div class="card-body flex flex-1 flex-col">
            <p class="flex items-baseline gap-1">
              <span class="text-[30px] font-semibold tracking-[-0.04em] text-ink">{{ $plan['monthlyLabel'] }}</span>
              <span class="text-[12.5px] text-muted">/ month</span>
            </p>
            <p class="mt-1 text-[12px] text-muted">
              {{ number_format($plan['dailyLimit']) }} delivery units per day, per project.
              @if (! $plan['isFree'] && $plan['expiresLabel'])
                <span class="block mt-0.5 font-medium text-ink">Active until {{ $plan['expiresLabel'] }}</span>
              @endif
            </p>
            <ul class="mt-4 space-y-2.5 border-t border-line pt-4">
              @forelse (array_slice($plan['features'], 0, 5) as $feature)
                <li class="flex items-start gap-2 text-[12px] text-sub"><i data-lucide="check" class="mt-0.5 size-3.5 shrink-0 text-success"></i>{{ $feature }}</li>
              @empty
                <li class="flex items-start gap-2 text-[12px] text-sub"><i data-lucide="check" class="mt-0.5 size-3.5 shrink-0 text-success"></i>{{ number_format($plan['dailyLimit']) }} delivery units per day</li>
                <li class="flex items-start gap-2 text-[12px] text-sub"><i data-lucide="check" class="mt-0.5 size-3.5 shrink-0 text-success"></i>Web Push, FCM and APNs</li>
                <li class="flex items-start gap-2 text-[12px] text-sub"><i data-lucide="check" class="mt-0.5 size-3.5 shrink-0 text-success"></i>Community support</li>
              @endforelse
            </ul>
            <button type="button" class="btn btn-primary btn-sm mt-5 w-full" data-upgrade-open>{{ $plan['isFree'] ? 'Upgrade' : 'Renew or change plan' }}</button>
            <p class="mt-2 text-center text-[10.5px] text-muted">
              @if (! $plan['isFree'] && $plan['expiresLabel'])
                Renew before {{ $plan['expiresLabel'] }} to avoid downgrade
              @else
                Paid plans are billed per cycle
              @endif
            </p>
          </div>
        </section>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="stat-card"><p class="stat-label"><i data-lucide="gauge" class="size-3.5"></i>Today</p><p class="stat-value">{{ number_format($used) }}</p><p class="stat-meta">{{ $pct }}% of {{ number_format($limit) }} units</p></div>
        <div class="stat-card"><p class="stat-label"><i data-lucide="send" class="size-3.5"></i>Delivered &middot; this month</p><p class="stat-value">{{ number_format((int) $month['delivered']) }}</p><p class="stat-meta">across {{ number_format((int) $month['notifications']) }} notifications</p></div>
        <div class="stat-card"><p class="stat-label"><i data-lucide="circle-x" class="size-3.5"></i>Failed &middot; this month</p><p class="stat-value">{{ number_format((int) $month['failed']) }}</p><p class="stat-meta">{{ number_format($failPct, 2) }}% of attempts</p></div>
        <div class="stat-card"><p class="stat-label"><i data-lucide="activity" class="size-3.5"></i>Avg daily units</p><p class="stat-value">{{ number_format((int) $month['avgDaily']) }}</p><p class="stat-meta">{{ $avgPct }}% of daily allowance</p></div>
      </div>

      <section class="card" aria-labelledby="usage-chart-title">
        <div class="card-header">
          <div>
            <h2 id="usage-chart-title" class="card-title">Usage history</h2>
            <p class="card-sub">Daily delivery units against the plan limit</p>
          </div>
          <span class="text-[11px] text-muted">Last 14 days</span>
        </div>
        <div class="p-5 pt-4"><div class="h-[250px]"><canvas id="chart-usage" aria-label="Bar chart of daily delivery units with the daily limit line"></canvas></div></div>
      </section>

      <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
        <section class="card xl:col-span-2" aria-labelledby="usage-history-title">
          <div class="card-header">
            <div>
              <h2 id="usage-history-title" class="card-title">Daily breakdown</h2>
              <p class="card-sub">Newest first</p>
            </div>
            <button type="button" class="btn btn-ghost btn-sm" id="export-usage"><i data-lucide="download" class="size-3.5"></i>Export CSV</button>
          </div>
          <div class="table-wrap">
            <table class="data-table min-w-[520px]">
              <caption class="sr-only">Daily usage history</caption>
              <thead><tr><th scope="col">Date</th><th scope="col" class="text-right">Units</th><th scope="col" class="text-right">% of quota</th><th scope="col">Status</th></tr></thead>
              <tbody id="usage-history-body"></tbody>
            </table>
          </div>
        </section>

        <section class="card" aria-labelledby="billing-title">
          <div class="card-header">
            <div>
              <h2 id="billing-title" class="card-title">Billing history</h2>
              <p class="card-sub">Invoices and receipts</p>
            </div>
          </div>
          @if (! empty($usage['invoices']))
            <div class="panel-divide">
              @foreach (array_slice($usage['invoices'], 0, 6) as $invoice)
                <div class="flex items-center justify-between gap-3 px-4 py-3 sm:px-5">
                  <div class="min-w-0">
                    <p class="truncate font-mono text-[11.5px] font-medium text-ink">{{ $invoice['number'] }}</p>
                    <p class="mt-0.5 text-[10.5px] text-muted">{{ $invoice['issuedLabel'] }} &middot; {{ $invoice['total'] }}</p>
                  </div>
                  <a href="{{ $invoice['url'] }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm !h-7 !px-2.5"><i data-lucide="receipt" class="size-3.5"></i>View</a>
                </div>
              @endforeach
            </div>
            <div class="border-t border-line px-4 py-3 text-center text-[11px] text-muted sm:px-5">
              Showing {{ min(6, count($usage['invoices'])) }} of {{ count($usage['invoices']) }} invoices
            </div>
          @else
            <div class="empty-state !py-10">
              <span class="empty-icon"><i data-lucide="receipt" class="size-5"></i></span>
              <p class="text-[13px] font-medium text-ink">No invoices yet</p>
              <p class="mt-1 max-w-[220px] text-[11.5px] leading-relaxed text-muted">You&rsquo;re on the {{ $plan['name'] }} plan. Invoices appear here after your first paid billing cycle.</p>
              <button type="button" class="btn btn-secondary btn-sm mt-4" data-upgrade-open>Compare plans</button>
            </div>
          @endif
        </section>
      </div>

      <section class="card" aria-labelledby="payment-history-title">
        <div class="card-header">
          <div>
            <h2 id="payment-history-title" class="card-title">Payment history</h2>
            <p class="card-sub">Checkout attempts, confirmed payments and renewals</p>
          </div>
          <span class="badge badge-neutral">{{ count($usage['payments']) }} recent</span>
        </div>
        <div class="table-wrap">
          <table class="data-table min-w-[760px]">
            <caption class="sr-only">Recent payment attempts and receipts</caption>
            <thead>
              <tr>
                <th scope="col">Date</th>
                <th scope="col">Reference</th>
                <th scope="col">Plan</th>
                <th scope="col">Gateway</th>
                <th scope="col" class="text-right">Amount</th>
                <th scope="col">Status</th>
                <th scope="col" class="text-right">Action</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($usage['payments'] as $payment)
                <tr>
                  <td class="whitespace-nowrap text-[12px] text-sub">{{ $payment['createdLabel'] }}</td>
                  <td><span class="font-mono text-[11px] text-ink">{{ $payment['reference'] }}</span></td>
                  <td class="text-[12px] text-sub">{{ $payment['planName'] }} <span class="text-muted">&middot; {{ $payment['cycle'] === 'year' ? 'yearly' : 'monthly' }}</span></td>
                  <td class="text-[12px] text-sub">{{ $payment['gateway'] }}</td>
                  <td class="text-right font-mono text-[12px] text-ink">{{ $payment['amount'] }}</td>
                  <td><span class="badge badge-{{ $payment['statusTone'] }}"><span class="dot"></span>{{ $payment['statusLabel'] }}</span></td>
                  <td class="text-right">
                    @if ($payment['resumeUrl'])
                      <a href="{{ $payment['resumeUrl'] }}" class="btn btn-secondary btn-sm !h-7 !px-2.5"><i data-lucide="external-link" class="size-3.5"></i>Resume</a>
                    @else
                      <span class="text-[11px] text-muted">&mdash;</span>
                    @endif
                  </td>
                </tr>
              @empty
                <tr>
                  <td colspan="7">
                    <div class="empty-state !py-8">
                      <span class="empty-icon"><i data-lucide="credit-card" class="size-5"></i></span>
                      <p class="text-[13px] font-medium text-ink">No payments yet</p>
                      <p class="mt-1 text-[12px] text-muted">Choose a paid plan to start a secure hosted checkout.</p>
                    </div>
                  </td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </section>

      <section class="card card-body" aria-labelledby="quota-rules-title">
        <h2 id="quota-rules-title" class="text-[14px] font-semibold text-ink">How quota accounting works</h2>
        <div class="mt-3 grid gap-4 sm:grid-cols-3">
          <div class="rounded-lg border border-line bg-sunken/40 p-3"><p class="flex items-center gap-1.5 text-[11.5px] font-medium text-ink"><i data-lucide="lock" class="size-3.5 text-muted"></i>Reserved atomically</p><p class="mt-1 text-[11px] leading-relaxed text-muted">Concurrent requests cannot overspend. Units are reserved inside a transaction before jobs are dispatched.</p></div>
          <div class="rounded-lg border border-line bg-sunken/40 p-3"><p class="flex items-center gap-1.5 text-[11.5px] font-medium text-ink"><i data-lucide="refresh-cw" class="size-3.5 text-muted"></i>Retries are free</p><p class="mt-1 text-[11px] leading-relaxed text-muted">A retry reuses the original reservation. Failed attempts never consume quota twice.</p></div>
          <div class="rounded-lg border border-line bg-sunken/40 p-3"><p class="flex items-center gap-1.5 text-[11.5px] font-medium text-ink"><i data-lucide="calendar" class="size-3.5 text-muted"></i>Daily reset</p><p class="mt-1 text-[11px] leading-relaxed text-muted">Allowance resets at 00:00 UTC. Unused units do not roll over.</p></div>
        </div>
      </section>

    </div>
  </main>

  @include('dashboard.partials.upgrade-modal')

@endsection
