@extends('layouts.admin', ['adminTitle' => 'Payment '.$payment->reference])

@section('content')
  @php
    $customer = (array) ($payment->customer ?? []);
    $metadata = (array) ($payment->metadata ?? []);
    $canRefund = $payment->isRefundable() && $availableRefund > 0 && $payment->gateway !== null;
    $canReconcile = in_array($payment->status, ['pending', 'processing'], true) && $payment->gateway !== null;
  @endphp

  <div class="page-header">
    <div>
      <div class="flex flex-wrap items-center gap-2.5">
        <h1 class="font-mono text-[22px] font-semibold leading-tight tracking-[-0.02em]">{{ $payment->reference }}</h1>
        <span class="badge badge-{{ $payment->statusTone() }}"><span class="dot"></span>{{ $payment->statusLabel() }}</span>
        @if ($payment->gateway)
          <span class="badge badge-outline">{{ $payment->gateway->name }} &middot; {{ ucfirst($payment->gateway->mode) }}</span>
        @endif
      </div>
      <p class="mt-1.5 text-[13px] text-muted">Created {{ $payment->created_at?->format('F j, Y H:i') }} UTC &middot; {{ $payment->plan_name }} plan &middot; {{ $payment->billing_cycle === 'year' ? 'yearly' : 'monthly' }} billing cycle</p>
    </div>
    <div class="flex flex-wrap gap-2">
      @if ($payment->invoice)
        <a href="{{ route('admin.billing.payments.invoice', $payment) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><i data-lucide="receipt" class="size-3.5"></i>View invoice</a>
      @endif
      @if ($canReconcile)
        <form method="POST" action="{{ route('admin.billing.payments.reconcile', $payment) }}">
          @csrf
          <button type="submit" class="btn btn-secondary btn-sm"><i data-lucide="refresh-cw" class="size-3.5"></i>Reconcile now</button>
        </form>
      @endif
      <a href="{{ route('admin.billing.payments.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="arrow-left" class="size-3.5"></i>Back to payments</a>
    </div>
  </div>

  <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <div class="card p-4">
      <p class="text-[10px] uppercase tracking-wider text-muted">Amount charged</p>
      <p class="mt-1 font-mono text-[20px] font-semibold text-ink">{{ $payment->formattedAmount() }}</p>
      <p class="mt-1 font-mono text-[10.5px] text-muted">{{ $payment->currency }} &middot; {{ number_format($payment->amount) }} minor units</p>
    </div>
    <div class="card p-4">
      <p class="text-[10px] uppercase tracking-wider text-muted">Refunded</p>
      <p class="mt-1 font-mono text-[20px] font-semibold {{ (int) $payment->refunded_amount > 0 ? 'text-danger' : 'text-ink' }}">{{ \App\Support\Payments\Money::format($payment->refunded_amount, $payment->currency) }}</p>
      <p class="mt-1 font-mono text-[10.5px] text-muted">{{ number_format($payment->refunded_amount) }} minor units</p>
    </div>
    <div class="card p-4">
      <p class="text-[10px] uppercase tracking-wider text-muted">Refundable now</p>
      <p class="mt-1 font-mono text-[20px] font-semibold text-ink">{{ \App\Support\Payments\Money::format($availableRefund, $payment->currency) }}</p>
      <p class="mt-1 text-[10.5px] text-muted">After completed and pending refunds</p>
    </div>
    <div class="card p-4">
      <p class="text-[10px] uppercase tracking-wider text-muted">Base price</p>
      <p class="mt-1 font-mono text-[20px] font-semibold text-ink">{{ $payment->base_amount !== null ? \App\Support\Payments\Money::format($payment->base_amount, $payment->base_currency ?: $payment->currency) : '—' }}</p>
      <p class="mt-1 font-mono text-[10.5px] text-muted">Rate {{ $payment->exchange_rate ?? '1' }}</p>
    </div>
  </div>

  @if ($payment->failure_reason)
    <div class="flex items-start gap-2.5 rounded-lg border border-danger/30 bg-danger-soft px-4 py-3 text-[12.5px] leading-relaxed text-sub" role="alert">
      <i data-lucide="circle-alert" class="mt-0.5 size-4 shrink-0 text-danger"></i>
      <span><span class="font-semibold text-ink">Failure reason:</span> {{ $payment->failure_reason }}</span>
    </div>
  @endif

  <div class="grid gap-4 xl:grid-cols-3">
    <section class="card xl:col-span-2" aria-labelledby="payment-details-title">
      <div class="card-header">
        <div>
          <h2 id="payment-details-title" class="card-title">Payment details</h2>
          <p class="card-sub">Order context, gateway identifiers and conversion</p>
        </div>
      </div>
      <div class="card-body">
        <dl class="grid gap-x-6 gap-y-4 text-[12px] sm:grid-cols-2 lg:grid-cols-3">
          <div>
            <dt class="text-[10.5px] text-muted">Customer</dt>
            <dd class="mt-1 font-medium text-ink">{{ $customer['name'] ?? $payment->user?->name ?? 'Unknown' }}</dd>
            <dd class="mt-0.5 break-all text-[11px] text-muted">{{ $customer['email'] ?? $payment->user?->email }}</dd>
            @if (! empty($customer['phone']))
              <dd class="mt-0.5 font-mono text-[11px] text-muted">{{ $customer['phone'] }}</dd>
            @endif
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Customer account</dt>
            <dd class="mt-1"><a href="{{ route('admin.projects.index', ['q' => $payment->user?->email]) }}" class="link break-all text-[12px]">{{ $payment->user?->email ?? 'Deleted user' }}</a></dd>
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Project / Plan</dt>
            <dd class="mt-1 text-[12px] text-ink">{{ $payment->project?->name ?? 'No project (deleted)' }}</dd>
            <dd class="mt-0.5 text-[11px] text-muted">{{ $payment->plan_name ?? $payment->plan?->name ?? 'Plan deleted' }} &middot; {{ $payment->billing_cycle === 'year' ? 'yearly' : 'monthly' }}</dd>
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Gateway</dt>
            <dd class="mt-1 text-[12px] text-ink">{{ $payment->gateway?->name ?? ucfirst($payment->gateway_code) }}</dd>
            <dd class="mt-0.5 font-mono text-[11px] text-muted">{{ $payment->gateway_code }} &middot; {{ strtoupper($payment->currency) }}</dd>
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Gateway order / session ID</dt>
            <dd class="mt-1 break-all font-mono text-[11px] text-sub">{{ $payment->gateway_order_id ?: 'Not assigned' }}</dd>
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Gateway payment / transaction ID</dt>
            <dd class="mt-1 break-all font-mono text-[11px] text-sub">{{ $payment->gateway_payment_id ?: 'Not assigned' }}</dd>
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Internal UUID</dt>
            <dd class="mt-1 break-all font-mono text-[11px] text-sub">{{ $payment->uuid }}</dd>
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Created</dt>
            <dd class="mt-1 text-[12px] text-ink">{{ $payment->created_at?->format('M j, Y H:i:s') }} UTC</dd>
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Paid at</dt>
            <dd class="mt-1 text-[12px] text-ink">{{ $payment->paid_at?->format('M j, Y H:i:s') ?? 'Not paid' }}@if ($payment->paid_at) <span class="text-muted">UTC</span>@endif</dd>
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Checkout / plan expiry</dt>
            <dd class="mt-1 text-[12px] text-ink">{{ $payment->expires_at?->format('M j, Y H:i:s') ?? 'None' }}@if ($payment->expires_at) <span class="text-muted">UTC</span>@endif</dd>
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Base amount &rarr; charge</dt>
            <dd class="mt-1 font-mono text-[11px] text-sub">{{ $payment->base_amount !== null ? number_format($payment->base_amount).' '.( $payment->base_currency ?: '?') : '—' }} &times; {{ $payment->exchange_rate ?? '1' }} = {{ number_format($payment->amount) }} {{ $payment->currency }}</dd>
          </div>
          <div>
            <dt class="text-[10.5px] text-muted">Idempotency key</dt>
            <dd class="mt-1 break-all font-mono text-[11px] text-sub">{{ $payment->idempotency_key ?: 'None' }}</dd>
          </div>
          @if ($payment->subscription)
            <div>
              <dt class="text-[10.5px] text-muted">Subscription</dt>
              <dd class="mt-1 text-[12px] text-ink">{{ ucfirst($payment->subscription->status) }} &middot; ends {{ $payment->subscription->ends_at?->format('M j, Y') }}</dd>
              <dd class="mt-0.5 font-mono text-[11px] text-muted">{{ $payment->subscription->uuid }}</dd>
            </div>
          @endif
          @if ($payment->invoice)
            <div>
              <dt class="text-[10.5px] text-muted">Invoice</dt>
              <dd class="mt-1 font-mono text-[11px] text-ink">{{ $payment->invoice->number }}</dd>
              <dd class="mt-0.5 text-[11px] text-muted">{{ $payment->invoice->email_sent_at ? 'Emailed '.$payment->invoice->email_sent_at->format('M j, Y H:i') : 'Email not sent yet' }}</dd>
            </div>
          @endif
        </dl>

        @if (! empty($metadata))
          <details class="mt-5 rounded-lg border border-line bg-sunken/40">
            <summary class="cursor-pointer px-3.5 py-2.5 text-[11.5px] font-medium text-sub">Metadata</summary>
            <pre class="overflow-x-auto border-t border-line p-3 font-mono text-[10.5px] leading-relaxed text-sub">{{ json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
          </details>
        @endif
      </div>
    </section>

    <section class="card h-fit" aria-labelledby="refund-title">
      <div class="card-header">
        <div>
          <h2 id="refund-title" class="card-title">Issue refund</h2>
          <p class="card-sub">Sent to {{ $payment->gateway?->name ?? ucfirst($payment->gateway_code) }}. Full refunds cancel the plan entitlement.</p>
        </div>
      </div>
      <div class="card-body space-y-3">
        @if ($canRefund)
          <form method="POST" action="{{ route('admin.billing.payments.refund', $payment) }}" class="space-y-3" data-confirm="Issue this refund? Gateway refunds can take several business days to reach the customer.">
            @csrf
            <div>
              <label class="label" for="refund-amount">Refund amount ({{ $payment->currency }})</label>
              <input id="refund-amount" name="amount" type="number" step="0.01" min="0.01" max="{{ \App\Support\Payments\Money::toDecimal($availableRefund, $payment->currency) }}" class="input font-mono" value="{{ old('amount', \App\Support\Payments\Money::toDecimal($availableRefund, $payment->currency)) }}" required>
              <p class="hint">Up to {{ \App\Support\Payments\Money::format($availableRefund, $payment->currency) }} refundable.</p>
              @error('amount')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
            </div>
            <div>
              <label class="label" for="refund-reason">Reason <span class="font-normal text-muted">(optional)</span></label>
              <input id="refund-reason" name="reason" type="text" maxlength="255" class="input" value="{{ old('reason') }}" placeholder="Customer request">
              @error('reason')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-danger btn-sm w-full"><i data-lucide="rotate-ccw" class="size-3.5"></i>Refund {{ \App\Support\Payments\Money::format($availableRefund, $payment->currency) }}</button>
            <p class="text-[11px] leading-relaxed text-muted">If the gateway accepts refunds asynchronously the refund stays pending and reserves the balance until a webhook, reconciliation or manual update confirms it.</p>
          </form>
        @elseif ($payment->isRefundable() && $payment->gateway)
          <p class="flex items-start gap-2 rounded-lg border border-warning/30 bg-warning-soft px-3 py-2.5 text-[11.5px] leading-relaxed text-sub">
            <i data-lucide="clock" class="mt-0.5 size-3.5 shrink-0 text-warning"></i>
            <span>No refundable balance remains. Pending refunds reserve the remaining amount until they complete or fail.</span>
          </p>
        @elseif ($payment->status === 'refunded')
          <p class="flex items-start gap-2 rounded-lg border border-line bg-sunken/50 px-3 py-2.5 text-[11.5px] leading-relaxed text-sub">
            <i data-lucide="check-circle-2" class="mt-0.5 size-3.5 shrink-0 text-success"></i>
            <span>This payment has been fully refunded. The plan was downgraded to the default fallback plan.</span>
          </p>
        @elseif (! $payment->isPaid())
          <p class="flex items-start gap-2 rounded-lg border border-line bg-sunken/50 px-3 py-2.5 text-[11.5px] leading-relaxed text-sub">
            <i data-lucide="info" class="mt-0.5 size-3.5 shrink-0 text-muted"></i>
            <span>Only paid payments can be refunded. This payment is {{ strtolower($payment->statusLabel()) }}.</span>
          </p>
        @else
          <p class="rounded-lg border border-danger/30 bg-danger-soft px-3 py-2.5 text-[11.5px] leading-relaxed text-sub">The payment gateway record is missing. Restore the gateway configuration before issuing refunds.</p>
        @endif
      </div>
    </section>
  </div>

  <section class="card" aria-labelledby="refunds-title">
    <div class="card-header">
      <div>
        <h2 id="refunds-title" class="card-title">Refund history</h2>
        <p class="card-sub">Refunds are idempotent per request and reserve balance while pending</p>
      </div>
      <span class="badge badge-neutral">{{ $payment->refunds->count() }} refunds</span>
    </div>
    <div class="table-wrap">
      <table class="data-table min-w-[860px]">
        <thead>
          <tr>
            <th scope="col">Created</th>
            <th scope="col">Refund ID</th>
            <th scope="col" class="text-right">Amount</th>
            <th scope="col">Status</th>
            <th scope="col">Reason</th>
            <th scope="col">Gateway refund ID</th>
            <th scope="col">By</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($payment->refunds as $refund)
            <tr>
              <td class="whitespace-nowrap text-[12px] text-sub">{{ $refund->created_at?->format('M j, Y H:i') }}</td>
              <td class="font-mono text-[10.5px] text-muted">{{ $refund->uuid }}</td>
              <td class="text-right font-mono text-[12px] text-ink">{{ $refund->formattedAmount() }}</td>
              <td>
                @php
                  $refundTone = $refund->status === 'completed' ? 'success' : ($refund->status === 'failed' ? 'danger' : 'warning');
                  $refundLabel = $refund->status === 'completed' ? 'Completed' : ($refund->status === 'failed' ? 'Failed' : 'Pending');
                @endphp
                <span class="badge badge-{{ $refundTone }}"><span class="dot"></span>{{ $refundLabel }}</span>
                @if ($refund->failure_reason)
                  <p class="mt-1 max-w-[220px] text-[10.5px] leading-relaxed text-danger">{{ $refund->failure_reason }}</p>
                @endif
              </td>
              <td class="max-w-[200px] text-[11.5px] text-sub">{{ $refund->reason ?: '—' }}</td>
              <td class="break-all font-mono text-[10.5px] text-muted">{{ $refund->gateway_refund_id ?: '—' }}</td>
              <td class="text-[11.5px] text-sub">{{ $refund->admin?->name ?? 'System / webhook' }}</td>
            </tr>
          @empty
            <tr>
              <td colspan="7">
                <div class="empty-state !py-8">
                  <span class="empty-icon"><i data-lucide="rotate-ccw" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No refunds</p>
                  <p class="mt-1 text-[11.5px] text-muted">Refunds issued here or reported by gateway webhooks are recorded in this table.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <section class="card" aria-labelledby="events-title">
    <div class="card-header">
      <div>
        <h2 id="events-title" class="card-title">Webhook &amp; gateway events</h2>
        <p class="card-sub">Newest first. Every verified delivery is deduplicated by gateway event ID.</p>
      </div>
      <span class="badge badge-neutral">{{ $payment->events->count() }} events</span>
    </div>
    <div class="table-wrap">
      <table class="data-table min-w-[760px]">
        <thead>
          <tr>
            <th scope="col">Received</th>
            <th scope="col">Event</th>
            <th scope="col">Event ID</th>
            <th scope="col">Signature</th>
            <th scope="col">Status</th>
            <th scope="col">Error / notes</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($payment->events as $event)
            <tr>
              <td class="whitespace-nowrap text-[12px] text-sub">{{ $event->created_at?->format('M j, Y H:i:s') }}</td>
              <td class="max-w-[200px] truncate font-mono text-[10.5px] text-ink" title="{{ $event->event_type }}">{{ $event->event_type ?: '—' }}</td>
              <td class="max-w-[180px] truncate font-mono text-[10.5px] text-muted" title="{{ $event->event_id }}">{{ $event->event_id ?: '—' }}</td>
              <td>
                @if ($event->signature_valid)
                  <span class="badge badge-success">Valid</span>
                @else
                  <span class="badge badge-danger">Not verified</span>
                @endif
              </td>
              <td>
                @php
                  $eventTone = in_array($event->status, ['processed', 'received'], true) ? 'success' : (in_array($event->status, ['ignored'], true) ? 'neutral' : 'danger');
                @endphp
                <span class="badge badge-{{ $eventTone }}">{{ ucfirst($event->status) }}</span>
              </td>
              <td class="max-w-[320px] text-[11px] leading-relaxed text-sub">
                @if ($event->error)
                  <span class="text-danger">{{ $event->error }}</span>
                @else
                  <span class="text-muted">Processed {{ $event->processed_at?->diffForHumans() ?? 'pending' }}</span>
                @endif
                @if (! empty($event->payload))
                  <details class="mt-1">
                    <summary class="cursor-pointer text-[10.5px] text-muted">Payload</summary>
                    <pre class="mt-1 max-h-48 overflow-auto rounded border border-line bg-sunken/50 p-2 font-mono text-[10px] leading-relaxed text-sub">{{ json_encode($event->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                  </details>
                @endif
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="6">
                <div class="empty-state !py-8">
                  <span class="empty-icon"><i data-lucide="webhook" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No gateway events yet</p>
                  <p class="mt-1 text-[11.5px] text-muted">Confirmed returns, rejected webhooks, duplicate deliveries and refund events appear here.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endsection
