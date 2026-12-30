@extends('layouts.admin', ['adminTitle' => 'Payments'])

@section('content')
  @php
    $statusLabels = [
      'all' => 'All',
      'paid' => 'Paid',
      'pending' => 'Pending',
      'processing' => 'Processing',
      'partially_refunded' => 'Partially refunded',
      'refunded' => 'Refunded',
      'failed' => 'Failed',
      'cancelled' => 'Cancelled',
      'expired' => 'Expired',
    ];
    $totalCount = (int) $counts->sum();
  @endphp

  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Payments</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Every hosted checkout attempt, confirmed payment and refund. Amounts are stored in minor units of the gateway charge currency.</p>
    </div>
    <a href="{{ route('admin.billing.gateways.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="credit-card" class="size-3.5"></i>Payment gateways</a>
  </div>

  @if ($paidByCurrency->isNotEmpty())
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
      @foreach ($paidByCurrency as $row)
        @php
          $gross = (int) $row->total;
          $refunded = (int) $row->refunded;
          $net = max(0, $gross - $refunded);
        @endphp
        <div class="card p-4">
          <div class="flex items-center justify-between gap-2">
            <p class="text-[10px] uppercase tracking-wider text-muted">{{ $row->currency }} collected</p>
            <span class="badge badge-outline font-mono">{{ $row->currency }}</span>
          </div>
          <p class="mt-1 font-mono text-[22px] font-semibold text-ink">{{ \App\Support\Payments\Money::format($gross, $row->currency) }}</p>
          <p class="mt-1 text-[11px] text-muted">Net after refunds: <span class="font-mono text-sub">{{ \App\Support\Payments\Money::format($net, $row->currency) }}</span> &middot; Refunded: <span class="font-mono text-sub">{{ \App\Support\Payments\Money::format($refunded, $row->currency) }}</span></p>
        </div>
      @endforeach
    </div>
  @endif

  <section class="card">
    <div class="flex flex-wrap gap-1.5 border-b border-line p-4 sm:px-5" role="tablist" aria-label="Payment status">
      @foreach ($statusLabels as $key => $label)
        @php
          $active = ($status === '' && $key === 'all') || $status === $key;
          $count = $key === 'all' ? $totalCount : (int) ($counts[$key] ?? 0);
          $params = array_filter(array_merge(request()->only(['gateway', 'q']), ['status' => $key === 'all' ? null : $key]));
        @endphp
        <a href="{{ route('admin.billing.payments.index', $params) }}" role="tab" aria-selected="{{ $active ? 'true' : 'false' }}" class="btn btn-sm {{ $active ? 'btn-primary' : 'btn-secondary' }}">
          {{ $label }}
          <span class="badge badge-neutral !px-1.5 !py-0 !text-[9.5px]">{{ number_format($count) }}</span>
        </a>
      @endforeach
    </div>

    <form method="GET" action="{{ route('admin.billing.payments.index') }}" class="flex flex-col gap-2 border-b border-line p-4 sm:flex-row sm:items-end sm:px-5">
      @if ($status !== '' && $status !== 'all')
        <input type="hidden" name="status" value="{{ $status }}">
      @endif
      <div class="flex-1">
        <label class="label" for="payment-search">Search</label>
        <div class="relative">
          <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted"></i>
          <input id="payment-search" type="search" name="q" value="{{ $search }}" class="input pl-9" placeholder="Reference, gateway ID, customer name or email">
        </div>
      </div>
      <div class="sm:w-48">
        <label class="label" for="payment-gateway-filter">Gateway</label>
        <select id="payment-gateway-filter" name="gateway" class="select">
          <option value="">All gateways</option>
          @foreach ($gateways as $gateway)
            <option value="{{ $gateway->code }}" @selected($gatewayCode === $gateway->code)>{{ $gateway->name }}</option>
          @endforeach
        </select>
      </div>
      <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
      @if ($search !== '' || $gatewayCode !== '' || ($status !== '' && $status !== 'all'))
        <a href="{{ route('admin.billing.payments.index') }}" class="btn btn-ghost btn-sm">Reset</a>
      @endif
    </form>

    <div class="table-wrap">
      <table class="data-table min-w-[980px]">
        <caption class="sr-only">Payment attempts and receipts</caption>
        <thead>
          <tr>
            <th scope="col">Date</th>
            <th scope="col">Reference</th>
            <th scope="col">Customer</th>
            <th scope="col">Project / Plan</th>
            <th scope="col">Gateway</th>
            <th scope="col" class="text-right">Amount</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($payments as $payment)
            <tr>
              <td class="whitespace-nowrap">
                <p class="text-[12px] text-ink">{{ $payment->created_at?->format('M j, Y') }}</p>
                <p class="mt-0.5 text-[10.5px] text-muted">{{ $payment->created_at?->format('H:i') }} UTC</p>
              </td>
              <td>
                <a href="{{ route('admin.billing.payments.show', $payment) }}" class="font-mono text-[11px] font-medium text-ink hover:text-primary">{{ $payment->reference }}</a>
                @if ($payment->gateway_order_id)
                  <p class="mt-0.5 max-w-[150px] truncate font-mono text-[10px] text-muted" title="{{ $payment->gateway_order_id }}">{{ $payment->gateway_order_id }}</p>
                @endif
              </td>
              <td>
                <p class="max-w-[160px] truncate text-[12px] text-ink">{{ $payment->user?->name ?? 'Unknown' }}</p>
                <p class="mt-0.5 max-w-[160px] truncate text-[10.5px] text-muted">{{ $payment->user?->email }}</p>
              </td>
              <td>
                <p class="max-w-[160px] truncate text-[12px] text-sub">{{ $payment->project?->name ?? 'No project' }}</p>
                <p class="mt-0.5 text-[10.5px] text-muted">{{ $payment->plan_name ?? $payment->plan?->name ?? 'Plan' }} &middot; {{ $payment->billing_cycle === 'year' ? 'yearly' : 'monthly' }}</p>
              </td>
              <td>
                <p class="text-[12px] text-sub">{{ $payment->gateway?->name ?? ucfirst($payment->gateway_code) }}</p>
                <p class="mt-0.5 font-mono text-[10px] uppercase text-muted">{{ $payment->gateway_code }}</p>
              </td>
              <td class="text-right">
                <p class="font-mono text-[12px] font-medium text-ink">{{ $payment->formattedAmount() }}</p>
                @if ((int) $payment->refunded_amount > 0)
                  <p class="mt-0.5 font-mono text-[10px] text-danger">-{{ \App\Support\Payments\Money::format($payment->refunded_amount, $payment->currency) }}</p>
                @endif
              </td>
              <td>
                <span class="badge badge-{{ $payment->statusTone() }}"><span class="dot"></span>{{ $payment->statusLabel() }}</span>
              </td>
              <td class="text-right">
                <a href="{{ route('admin.billing.payments.show', $payment) }}" class="btn btn-secondary btn-sm !h-7 !px-2"><i data-lucide="eye" class="size-3.5"></i>View</a>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="8">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="receipt" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No payments found</p>
                  <p class="mt-1 text-[12px] text-muted">Payments appear here when a customer starts a checkout from the usage &amp; billing page.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if ($payments->hasPages())
      <div class="border-t border-line px-4 py-3 sm:px-5">
        {{ $payments->links() }}
      </div>
    @endif
  </section>
@endsection
