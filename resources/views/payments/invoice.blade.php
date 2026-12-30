<!doctype html>
<html lang="{{ mira_setting('site.locale', 'en') }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Invoice {{ $invoice->number }} &middot; {{ mira_brand('name', 'Mira') }}</title>
  <link rel="stylesheet" href="{{ mira_asset('css/app.css') }}">
  <style>
    @media print {
      .no-print { display: none !important; }
      body { background: #fff !important; }
      .invoice-sheet { border: 0 !important; box-shadow: none !important; }
    }
  </style>
</head>
<body class="bg-canvas">
  <main class="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
    <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-2">
      <a href="{{ $forAdmin && $payment ? route('admin.billing.payments.show', $payment) : route('dashboard.usage') }}" class="btn btn-secondary btn-sm"><i data-lucide="arrow-left" class="size-3.5"></i>{{ $forAdmin ? 'Back to payment' : 'Back to billing' }}</a>
      <button type="button" class="btn btn-primary btn-sm" onclick="window.print()"><i data-lucide="printer" class="size-3.5"></i>Print / Save PDF</button>
    </div>

    <article class="invoice-sheet card overflow-hidden">
      <div class="border-b border-line p-6 sm:p-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
          <div>
            <p class="text-[22px] font-bold tracking-[-0.04em] text-ink">{{ mira_brand('name', 'Mira') }}</p>
            <p class="mt-1 text-[12px] text-muted">{{ mira_setting('site.company', 'LazyTown') }}</p>
            <p class="mt-1 text-[12px] text-muted">{{ mira_setting('site.email', 'support@mira.local') }}</p>
          </div>
          <div class="text-right">
            <p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-muted">Invoice</p>
            <p class="mt-1 font-mono text-[15px] font-semibold text-ink">{{ $invoice->number }}</p>
            <span class="badge {{ $invoice->status === 'paid' ? 'badge-success' : 'badge-warning' }} mt-2"><span class="dot"></span>{{ ucfirst($invoice->status) }}</span>
          </div>
        </div>
      </div>

      <div class="grid gap-6 border-b border-line p-6 sm:grid-cols-2 sm:p-8">
        <div>
          <p class="text-[10.5px] font-semibold uppercase tracking-[0.12em] text-muted">Billed to</p>
          <p class="mt-2 text-[13px] font-semibold text-ink">{{ $invoice->billing_name ?: $invoice->user?->name ?: 'Customer' }}</p>
          <p class="mt-0.5 text-[12px] text-sub">{{ $invoice->billing_email ?: $invoice->user?->email }}</p>
        </div>
        <div class="sm:text-right">
          <dl class="space-y-1 text-[12px]">
            <div><dt class="inline text-muted">Issued:</dt> <dd class="inline font-medium text-ink">{{ ($invoice->issued_at ?? $invoice->created_at)?->format('F j, Y') }}</dd></div>
            @if ($invoice->paid_at)
              <div><dt class="inline text-muted">Paid:</dt> <dd class="inline font-medium text-ink">{{ $invoice->paid_at->format('F j, Y') }}</dd></div>
            @endif
            <div><dt class="inline text-muted">Currency:</dt> <dd class="inline font-mono font-medium text-ink">{{ $invoice->currency }}</dd></div>
            @if ($payment)
              <div><dt class="inline text-muted">Payment:</dt> <dd class="inline font-mono font-medium text-ink">{{ $payment->reference }}</dd></div>
            @endif
            @if ($payment?->gateway)
              <div><dt class="inline text-muted">Gateway:</dt> <dd class="inline font-medium text-ink">{{ $payment->gateway->name }}</dd></div>
            @endif
          </dl>
        </div>
      </div>

      <div class="p-6 sm:p-8">
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th scope="col">Description</th>
                <th scope="col" class="text-right">Qty</th>
                <th scope="col" class="text-right">Amount</th>
              </tr>
            </thead>
            <tbody>
              @foreach (($invoice->line_items ?? []) as $item)
                <tr>
                  <td class="cell-main">{{ $item['description'] ?? 'Plan purchase' }}</td>
                  <td class="text-right font-mono text-[12px]">{{ $item['quantity'] ?? 1 }}</td>
                  <td class="text-right font-mono text-[12px]">{{ \App\Support\Payments\Money::format((int) ($item['amount'] ?? 0), $invoice->currency) }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        <div class="mt-6 ml-auto w-full max-w-xs space-y-2 border-t border-line pt-4 text-[12.5px]">
          <div class="flex items-center justify-between text-sub"><span>Subtotal</span><span class="font-mono">{{ \App\Support\Payments\Money::format((int) $invoice->subtotal, $invoice->currency) }}</span></div>
          <div class="flex items-center justify-between border-t border-line pt-2 text-[15px] font-semibold text-ink"><span>Total</span><span class="font-mono">{{ $invoice->formattedTotal() }}</span></div>
          @if ($invoice->status === 'paid')
            <p class="pt-1 text-right text-[11px] text-muted">Paid &mdash; thank you.</p>
          @endif
        </div>
      </div>

      <div class="border-t border-line bg-sunken/40 px-6 py-4 text-[11px] leading-relaxed text-muted sm:px-8">
        Questions about this invoice? Contact <a href="mailto:{{ mira_setting('site.email', 'support@mira.local') }}" class="link">{{ mira_setting('site.email', 'support@mira.local') }}</a>. Keep this invoice for your records. Refunds are processed to the original payment method.
      </div>
    </article>
  </main>
  <script defer src="{{ mira_asset('vendor/lucide.min.js') }}"></script>
  <script>window.addEventListener('DOMContentLoaded', function () { if (window.lucide) window.lucide.createIcons(); });</script>
</body>
</html>
