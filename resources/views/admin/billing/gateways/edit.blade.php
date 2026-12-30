@extends('layouts.admin', ['adminTitle' => 'Configure '.$gateway->name])

@section('content')
  @php
    $supportsWebhook = $driver->supportsWebhook();
    $configured = $driver->isConfigured();
    $billingCurrency = strtoupper((string) mira_setting('billing.currency', 'USD'));
  @endphp

  <div class="page-header">
    <div>
      <div class="flex flex-wrap items-center gap-2.5">
        <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">{{ $gateway->name }}</h1>
        <span class="badge badge-outline font-mono">{{ $gateway->code }}</span>
        @if ($gateway->is_enabled)
          <span class="badge badge-success"><span class="dot"></span>Enabled</span>
        @elseif ($configured)
          <span class="badge badge-warning"><span class="dot"></span>Ready, switched off</span>
        @else
          <span class="badge badge-neutral"><span class="dot"></span>Setup needed</span>
        @endif
      </div>
      <p class="mt-1.5 text-[13.5px] text-muted">Credentials are encrypted with <span class="font-mono">APP_KEY</span>. Secret values are never rendered back into the browser &mdash; leave them blank to keep the stored value.</p>
    </div>
    <a href="{{ route('admin.billing.gateways.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="arrow-left" class="size-3.5"></i>Back to gateways</a>
  </div>

  <form method="POST" action="{{ route('admin.billing.gateways.update', $gateway) }}" class="card">
    @csrf
    @method('PUT')
    <div class="card-header">
      <div>
        <h2 class="card-title">Gateway settings</h2>
        <p class="card-sub">Save changes first, then enable the gateway from the list or with the checkbox below.</p>
      </div>
      <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="save" class="size-3.5"></i>Save gateway</button>
    </div>

    <div class="card-body space-y-6">
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div>
          <label class="label" for="gateway-name">Display name</label>
          <input id="gateway-name" name="name" type="text" class="input" value="{{ old('name', $gateway->name) }}" maxlength="80" required>
          @error('name')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
        </div>
        <div>
          <label class="label" for="gateway-mode">Mode</label>
          <select id="gateway-mode" name="mode" class="select" required>
            <option value="sandbox" @selected(old('mode', $gateway->mode) === 'sandbox')>Sandbox (test)</option>
            <option value="live" @selected(old('mode', $gateway->mode) === 'live')>Live</option>
          </select>
          @error('mode')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
        </div>
        <div>
          <label class="label" for="gateway-currency">Charge currency</label>
          <select id="gateway-currency" name="currency" class="select" required>
            @foreach ($currencies as $currency)
              <option value="{{ $currency }}" @selected(strtoupper(old('currency', $gateway->currency)) === $currency)>{{ $currency }}</option>
            @endforeach
          </select>
          <p class="hint">Must be a currency supported by {{ $driver->name() }}.</p>
          @error('currency')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
        </div>
        <div>
          <label class="label" for="gateway-rate">Exchange rate</label>
          <input id="gateway-rate" name="exchange_rate" type="number" step="0.00000001" min="0.00000001" class="input font-mono" value="{{ old('exchange_rate', $gateway->exchange_rate) }}" required>
          <p class="hint">1 {{ $billingCurrency }} = ? {{ strtoupper(old('currency', $gateway->currency)) }}. Use 1 when plan and gateway currencies match.</p>
          @error('exchange_rate')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
        </div>
      </div>

      <div class="flex flex-wrap items-start gap-6 rounded-lg border border-line bg-sunken/40 p-4">
        <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
          <input type="checkbox" name="is_enabled" value="1" class="checkbox mt-0.5" @checked(old('is_enabled', $gateway->is_enabled))>
          <span>
            <span class="font-medium text-ink">Enabled at checkout</span>
            <span class="mt-0.5 block text-[11.5px] text-muted">Shown to customers on the usage &amp; billing page. Requires all required credentials.</span>
          </span>
        </label>
        <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
          <input type="checkbox" name="probe" value="1" class="checkbox mt-0.5" disabled>
          <span>
            <span class="font-medium text-ink">Validation</span>
            <span class="mt-0.5 block text-[11.5px] text-muted">Required fields are checked on save; {{ $driver->name() }} keys are verified on the first API call.</span>
          </span>
        </label>
      </div>

      <div>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-[13.5px] font-semibold text-ink">{{ $driver->name() }} credentials</h3>
            <p class="mt-0.5 text-[11.5px] text-muted">Stored encrypted. Fields marked secret are write-only.</p>
          </div>
          <span class="badge {{ $configured ? 'badge-success' : 'badge-warning' }}">{{ $configured ? 'Configured' : 'Incomplete' }}</span>
        </div>

        @if (! empty($credentialIssues))
          <div class="mb-4 flex items-start gap-2.5 rounded-lg border border-warning/30 bg-warning-soft px-4 py-3 text-[12px] leading-relaxed text-sub" role="alert">
            <i data-lucide="triangle-alert" class="mt-0.5 size-4 shrink-0 text-warning"></i>
            <div>
              <p class="font-semibold text-ink">Stored credentials need attention</p>
              <ul class="mt-1 list-disc space-y-0.5 pl-4">
                @foreach ($credentialIssues as $issue)
                  <li>{{ $issue }}</li>
                @endforeach
              </ul>
              <p class="mt-1.5 text-[11.5px] text-muted">Enter corrected secret values below and save to replace them.</p>
            </div>
          </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
          @foreach ($fields as $field)
            @php
              $key = $field['key'];
              $type = $field['type'] ?? 'text';
              $isSecret = $type === 'secret';
              $isTextarea = $type === 'textarea';
              $stored = isset($storedCredentials[$key]) && trim((string) $storedCredentials[$key]) !== '';
              $current = $isSecret || $isTextarea ? '' : old('credentials.'.$key, $stored ? $storedCredentials[$key] : '');
              $placeholder = $isSecret || $isTextarea
                  ? ($stored ? 'Stored - leave blank to keep' : ($field['placeholder'] ?? ''))
                  : ($field['placeholder'] ?? '');
              $required = (bool) ($field['required'] ?? false);
            @endphp
            <div class="{{ $isTextarea ? 'sm:col-span-2' : '' }}">
              <label class="label" for="credential-{{ $key }}">
                {{ $field['label'] }}
                @if ($required)
                  <span class="text-danger" aria-hidden="true">*</span>
                @else
                  <span class="font-normal text-muted">(optional)</span>
                @endif
                @if ($stored && ($isSecret || $isTextarea))
                  <span class="badge badge-success !px-1.5 !py-0 !text-[9.5px]">Stored</span>
                @endif
              </label>
              @if ($isTextarea)
                <textarea id="credential-{{ $key }}" name="credentials[{{ $key }}]" rows="4" class="textarea font-mono text-[11px]" spellcheck="false" autocomplete="off" placeholder="{{ $placeholder }}" @required($required && ! $stored)>{{ old('credentials.'.$key) }}</textarea>
              @elseif ($isSecret)
                <input id="credential-{{ $key }}" name="credentials[{{ $key }}]" type="password" class="input font-mono" value="" autocomplete="new-password" placeholder="{{ $placeholder }}" @required($required && ! $stored)>
              @else
                <input id="credential-{{ $key }}" name="credentials[{{ $key }}]" type="text" class="input font-mono" value="{{ $current }}" autocomplete="off" placeholder="{{ $placeholder }}" @required($required)>
              @endif
              @if (! empty($field['help']))
                <p class="hint">{{ $field['help'] }}</p>
              @endif
              @error('credentials.'.$key)<p class="error-text mt-1.5">{{ $message }}</p>@enderror
            </div>
          @endforeach
        </div>
        @error('is_enabled')<p class="error-text mt-3">{{ $message }}</p>@enderror
      </div>

      <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-lg border border-line bg-sunken/40 p-4">
          <p class="text-[10px] font-semibold uppercase tracking-[0.1em] text-muted">Callback URL (return)</p>
          <div class="mt-2 flex items-start gap-2">
            <code id="gateway-edit-return" class="min-w-0 flex-1 break-all font-mono text-[11px] leading-relaxed text-sub">{{ $gateway->returnUrl() }}</code>
            <button type="button" class="btn btn-ghost btn-icon !size-7 shrink-0" data-copy-target="#gateway-edit-return" aria-label="Copy return URL" title="Copy"><i data-lucide="copy" class="size-3.5"></i></button>
          </div>
          <p class="mt-2 text-[11px] leading-relaxed text-muted">
            Set as the success/callback URL in {{ $driver->name() }}. Mira appends a signature-checked <span class="font-mono">payment</span> reference and verifies the result server-side before activating a plan.
          </p>
        </div>

        <div class="rounded-lg border border-line bg-sunken/40 p-4">
          @if ($supportsWebhook)
            <p class="text-[10px] font-semibold uppercase tracking-[0.1em] text-muted">Webhook URL</p>
            <div class="mt-2 flex items-start gap-2">
              <code id="gateway-edit-webhook" class="min-w-0 flex-1 break-all font-mono text-[11px] leading-relaxed text-sub">{{ $gateway->webhookUrl() }}</code>
              <button type="button" class="btn btn-ghost btn-icon !size-7 shrink-0" data-copy-target="#gateway-edit-webhook" aria-label="Copy webhook URL" title="Copy"><i data-lucide="copy" class="size-3.5"></i></button>
            </div>
            <p class="mt-2 text-[11px] leading-relaxed text-muted">
              Create a webhook endpoint in {{ $driver->name() }} with this URL. Mira verifies each signature, stores the raw event and ignores duplicate deliveries. Refund events update the payment and cancel entitlements on a full refund.
            </p>
          @else
            <p class="text-[10px] font-semibold uppercase tracking-[0.1em] text-muted">No webhook endpoint</p>
            <p class="mt-2 flex items-start gap-2 text-[11px] leading-relaxed text-sub">
              <i data-lucide="shield-check" class="mt-0.5 size-3.5 shrink-0 text-success"></i>
              <span>{{ $driver->name() }} does not use signed webhooks. Payment status is confirmed by querying the provider from the return URL, the customer refresh and the billing reconciliation task. The webhook endpoint rejects callbacks for this gateway.</span>
            </p>
          @endif
        </div>
      </div>

      @if ($gateway->mode === 'live')
        <div class="flex items-start gap-2.5 rounded-lg border border-danger/30 bg-danger-soft px-4 py-3 text-[12px] leading-relaxed text-sub">
          <i data-lucide="triangle-alert" class="mt-0.5 size-4 shrink-0 text-danger"></i>
          <span><span class="font-semibold text-ink">Live mode is active.</span> Real charges will be made to customers. Confirm the site is served over HTTPS and that the webhook endpoint is reachable from {{ $driver->name() }} before enabling.</span>
        </div>
      @else
        <div class="flex items-start gap-2.5 rounded-lg border border-warning/30 bg-warning-soft px-4 py-3 text-[12px] leading-relaxed text-sub">
          <i data-lucide="flask-conical" class="mt-0.5 size-4 shrink-0 text-warning"></i>
          <span><span class="font-semibold text-ink">Sandbox mode.</span> Use the provider&rsquo;s test keys and test cards/wallets. Switch to Live only after a successful end-to-end test payment and refund.</span>
        </div>
      @endif
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-4 py-3 sm:px-5">
      <a href="{{ route('admin.billing.gateways.index') }}" class="btn btn-secondary btn-sm">Cancel</a>
      <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="save" class="size-3.5"></i>Save gateway</button>
    </div>
  </form>
@endsection
