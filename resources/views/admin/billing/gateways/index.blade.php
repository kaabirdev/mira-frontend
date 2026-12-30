@extends('layouts.admin', ['adminTitle' => 'Payment gateways'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Payment gateways</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Hosted checkout providers for plan purchases. Credentials are encrypted at rest with the application key and never shown again after saving.</p>
    </div>
    <a href="{{ route('admin.settings.index', ['group' => 'billing']) }}" class="btn btn-secondary btn-sm"><i data-lucide="settings" class="size-3.5"></i>Billing settings</a>
  </div>

  @if (! empty($notes))
    <div class="flex items-start gap-2.5 rounded-lg border border-info/30 bg-info-soft px-4 py-3 text-[12.5px] leading-relaxed text-sub" role="note">
      <i data-lucide="info" class="mt-0.5 size-4 shrink-0 text-info"></i>
      <span>{{ $notes }}</span>
    </div>
  @endif

  <div class="grid gap-3 sm:grid-cols-3">
    <div class="card p-4">
      <p class="text-[10px] uppercase tracking-wider text-muted">Enabled</p>
      <p class="mt-1 font-mono text-[22px] font-semibold text-ink">{{ $gateways->where('is_enabled', true)->count() }} <span class="font-sans text-[12px] font-normal text-muted">/ {{ $gateways->count() }}</span></p>
    </div>
    <div class="card p-4">
      <p class="text-[10px] uppercase tracking-wider text-muted">Configured</p>
      <p class="mt-1 font-mono text-[22px] font-semibold text-success">{{ collect($meta)->where('configured', true)->count() }}</p>
    </div>
    <div class="card p-4">
      <p class="text-[10px] uppercase tracking-wider text-muted">Live mode</p>
      <p class="mt-1 font-mono text-[22px] font-semibold text-ink">{{ $gateways->where('mode', 'live')->count() }}</p>
    </div>
  </div>

  <div class="grid gap-4 lg:grid-cols-2">
    @foreach ($gateways as $gateway)
      @php($info = $meta[$gateway->id] ?? ['name' => $gateway->name, 'currencies' => [], 'webhook' => false, 'configured' => false, 'error' => null])
      <section class="card flex flex-col" aria-labelledby="gateway-title-{{ $gateway->id }}">
        <div class="card-header">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h2 id="gateway-title-{{ $gateway->id }}" class="card-title">{{ $gateway->name }}</h2>
              <span class="badge badge-outline font-mono">{{ $gateway->code }}</span>
              <span class="badge {{ $gateway->mode === 'live' ? 'badge-success' : 'badge-warning' }}">{{ ucfirst($gateway->mode) }}</span>
            </div>
            <p class="card-sub">
              Supported: {{ implode(', ', array_slice($info['currencies'], 0, 8)) }}{{ count($info['currencies']) > 8 ? ' +'.(count($info['currencies']) - 8).' more' : '' }}
            </p>
          </div>
          @if ($gateway->is_enabled)
            <span class="badge badge-success"><span class="dot"></span>Enabled</span>
          @elseif ($info['configured'])
            <span class="badge badge-warning"><span class="dot"></span>Ready, off</span>
          @else
            <span class="badge badge-neutral"><span class="dot"></span>Setup needed</span>
          @endif
        </div>

        <div class="card-body flex flex-1 flex-col gap-4">
          @if (! empty($info['error']))
            <p class="flex items-start gap-2 rounded-md border border-danger/30 bg-danger-soft px-3 py-2 text-[11.5px] leading-relaxed text-sub">
              <i data-lucide="circle-alert" class="mt-0.5 size-3.5 shrink-0 text-danger"></i>
              <span>{{ $info['error'] }}</span>
            </p>
          @endif

          <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-[12px]">
            <div>
              <dt class="text-[10.5px] text-muted">Charge currency</dt>
              <dd class="mt-0.5 font-mono font-medium text-ink">{{ $gateway->currency }}</dd>
            </div>
            <div>
              <dt class="text-[10.5px] text-muted">Exchange rate</dt>
              <dd class="mt-0.5 font-mono font-medium text-ink">{{ rtrim(rtrim(number_format((float) $gateway->exchange_rate, 8, '.', ''), '0'), '.') ?: '0' }}</dd>
            </div>
            <div class="col-span-2">
              <dt class="text-[10.5px] text-muted">Credentials</dt>
              <dd class="mt-0.5 text-[12px] {{ $info['configured'] ? 'text-success' : 'text-muted' }}">
                {{ $info['configured'] ? 'Required credentials saved and validated.' : 'Not configured yet. Edit to add credentials.' }}
              </dd>
            </div>
          </dl>

          <div class="rounded-lg border border-line bg-sunken/50 p-3">
            <p class="text-[10px] font-semibold uppercase tracking-[0.1em] text-muted">Return / callback URL</p>
            <div class="mt-1.5 flex items-start gap-2">
              <code id="gateway-return-{{ $gateway->id }}" class="min-w-0 flex-1 break-all font-mono text-[10.5px] leading-relaxed text-sub">{{ $gateway->returnUrl() }}</code>
              <button type="button" class="btn btn-ghost btn-icon !size-7 shrink-0" data-copy-target="#gateway-return-{{ $gateway->id }}" aria-label="Copy return URL for {{ $gateway->name }}" title="Copy"><i data-lucide="copy" class="size-3.5"></i></button>
            </div>
            @if ($info['webhook'])
              <p class="mt-3 text-[10px] font-semibold uppercase tracking-[0.1em] text-muted">Webhook URL</p>
              <div class="mt-1.5 flex items-start gap-2">
                <code id="gateway-webhook-{{ $gateway->id }}" class="min-w-0 flex-1 break-all font-mono text-[10.5px] leading-relaxed text-sub">{{ $gateway->webhookUrl() }}</code>
                <button type="button" class="btn btn-ghost btn-icon !size-7 shrink-0" data-copy-target="#gateway-webhook-{{ $gateway->id }}" aria-label="Copy webhook URL for {{ $gateway->name }}" title="Copy"><i data-lucide="copy" class="size-3.5"></i></button>
              </div>
            @else
              <p class="mt-3 flex items-start gap-2 text-[11px] leading-relaxed text-muted">
                <i data-lucide="shield-check" class="mt-0.5 size-3.5 shrink-0"></i>
                <span>Server-verified callback. No public webhook is required; pending payments are reconciled by the billing cron task.</span>
              </p>
            @endif
          </div>

          <div class="mt-auto flex flex-wrap items-center justify-end gap-2 border-t border-line pt-4">
            <a href="{{ route('admin.billing.gateways.edit', $gateway) }}" class="btn btn-secondary btn-sm"><i data-lucide="pencil" class="size-3.5"></i>{{ $gateway->is_enabled || $info['configured'] ? 'Configure' : 'Set up' }}</a>
            @if ($gateway->is_enabled)
              <form method="POST" action="{{ route('admin.billing.gateways.toggle', $gateway) }}" data-confirm="Disable {{ $gateway->name }}? Customers will no longer see it at checkout.">
                @csrf
                <button type="submit" class="btn btn-ghost btn-sm !text-danger"><i data-lucide="power-off" class="size-3.5"></i>Disable</button>
              </form>
            @else
              <form method="POST" action="{{ route('admin.billing.gateways.toggle', $gateway) }}">
                @csrf
                <button type="submit" class="btn btn-primary btn-sm" @disabled(! $info['configured']) title="{{ $info['configured'] ? 'Enable gateway' : 'Save required credentials first' }}"><i data-lucide="power" class="size-3.5"></i>Enable</button>
              </form>
            @endif
          </div>
        </div>
      </section>
    @endforeach
  </div>

  <section class="card card-body">
    <h2 class="text-[14px] font-semibold text-ink">Before switching a gateway to live</h2>
    <ol class="mt-3 list-decimal space-y-2 pl-5 text-[12px] leading-relaxed text-sub">
      <li>Use HTTPS on the public site URL. Webhooks and returns are built from <span class="font-mono">APP_URL</span>.</li>
      <li>Paste the webhook URL above into the provider dashboard, subscribe to payment and refund events, and save the provider&rsquo;s signing secret or webhook ID in the gateway credentials.</li>
      <li>Check the exchange rate if the gateway charges in a different currency from your plans. Each plan stores its own currency; the rate converts one plan-currency unit into gateway-currency units.</li>
      <li>Enable the billing cron task so abandoned checkouts expire, pending payments reconcile and lapsed subscriptions downgrade.</li>
      <li>Run a low-value test payment in sandbox mode before switching the mode to Live.</li>
    </ol>
  </section>
@endsection
