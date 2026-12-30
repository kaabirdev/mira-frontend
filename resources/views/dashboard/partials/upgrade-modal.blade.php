{{-- Checkout dialog --}}
<dialog id="upgrade-dialog" class="modal modal-wide !max-w-3xl" aria-labelledby="upgrade-title">
  <form id="checkout-form" method="POST" action="{{ $usage['checkoutUrl'] }}">
    @csrf
    <input type="hidden" name="idempotency_key" id="checkout-idempotency" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
    <div class="modal-header">
      <div class="flex min-w-0 items-start gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary-soft text-link"><i data-lucide="zap" class="size-5"></i></span>
        <div class="min-w-0">
          <h2 id="upgrade-title" class="text-[17px] font-semibold tracking-[-0.02em]">{{ $plan['isFree'] ? 'Upgrade your plan' : 'Renew or change plan' }}</h2>
          <p class="mt-0.5 text-[12.5px] text-muted">More daily units, longer retention and higher limits. No auto-renewal.</p>
        </div>
      </div>
      <button type="button" class="btn btn-ghost btn-icon !size-8" data-dialog-close aria-label="Close dialog"><i data-lucide="x" class="size-4"></i></button>
    </div>

    <div class="modal-body !p-0">
      @if (empty($paidPlans))
        <div class="m-5 rounded-xl border border-warning/30 bg-warning-soft px-4 py-3 text-[12px] leading-relaxed text-sub">
          <p class="font-medium text-ink">No paid plans are available right now.</p>
          <p class="mt-1">An administrator needs to create an active paid plan under Billing &rarr; Plans before checkout can begin.</p>
        </div>
      @else
        <div class="grid gap-0 lg:grid-cols-[1.15fr_0.85fr]">
          <div class="space-y-6 p-5">
            {{-- Plan --}}
            <section aria-labelledby="checkout-plan-label">
              <div class="flex items-center justify-between gap-3">
                <p id="checkout-plan-label" class="text-[11px] font-semibold uppercase tracking-[0.11em] text-muted">1 &middot; Choose a plan</p>
                <span class="text-[11px] text-muted">Billed once per cycle</span>
              </div>
              <div class="mt-3 grid gap-3 sm:grid-cols-2">
                @foreach ($paidPlans as $option)
                  @php
                    $isGrowth = strtolower((string) $option['slug']) === 'growth';
                  @endphp
                  <label class="group relative flex cursor-pointer flex-col rounded-xl border border-line bg-surface p-4 transition hover:border-line-strong hover:shadow-card has-[:checked]:border-primary has-[:checked]:bg-primary-soft/35 has-[:checked]:ring-1 has-[:checked]:ring-primary/30">
                    <input type="radio" name="plan_id" value="{{ $option['id'] }}" class="sr-only" data-plan-option
                           data-plan-name="{{ $option['name'] }}"
                           data-plan-monthly="{{ $option['monthlyLabel'] }}"
                           data-plan-yearly="{{ $option['yearlyLabel'] }}"
                           data-plan-currency="{{ $option['currency'] }}"
                           data-plan-daily="{{ number_format($option['dailyLimit']) }}"
                           @checked($option['id'] === $defaultPlanId)>
                    <span class="flex items-start justify-between gap-2">
                      <span>
                        <span class="block text-[14px] font-semibold text-ink">{{ $option['name'] }}</span>
                        <span class="mt-0.5 block text-[11px] leading-snug text-muted">{{ $option['description'] }}</span>
                      </span>
                      <span class="flex shrink-0 flex-col items-end gap-1">
                        @if ($option['isCurrent'])
                          <span class="badge badge-success">Current</span>
                        @elseif ($isGrowth)
                          <span class="badge badge-primary">Popular</span>
                        @endif
                        <span class="grid size-4 place-items-center rounded-full border border-line-strong bg-surface text-transparent transition group-has-[:checked]:border-primary group-has-[:checked]:bg-primary group-has-[:checked]:text-onPrimary">
                          <i data-lucide="check" class="size-2.5"></i>
                        </span>
                      </span>
                    </span>
                    <span class="mt-3 flex items-baseline gap-1">
                      <span class="text-[25px] font-semibold tracking-[-0.04em] text-ink">{{ $option['monthlyLabel'] }}</span>
                      <span class="text-[11px] text-muted">/ month</span>
                    </span>
                    <span class="mt-0.5 text-[11px] text-muted">{{ $option['yearlyLabel'] }} / year &middot; {{ number_format($option['dailyLimit']) }} units/day</span>
                    <span class="mt-3 space-y-1.5 border-t border-line/80 pt-3 text-[11.5px] text-sub">
                      @foreach (array_slice($option['features'], 0, 4) as $feature)
                        <span class="flex items-start gap-1.5"><i data-lucide="check" class="mt-0.5 size-3.5 shrink-0 text-success"></i><span>{{ $feature }}</span></span>
                      @endforeach
                    </span>
                  </label>
                @endforeach
              </div>
            </section>

            {{-- Billing cycle --}}
            <section aria-labelledby="checkout-cycle-label">
              <p id="checkout-cycle-label" class="text-[11px] font-semibold uppercase tracking-[0.11em] text-muted">2 &middot; Billing cycle</p>
              <div class="mt-3 grid grid-cols-2 gap-2.5">
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-line bg-surface p-3 transition hover:border-line-strong has-[:checked]:border-primary has-[:checked]:bg-primary-soft/35 has-[:checked]:ring-1 has-[:checked]:ring-primary/25">
                  <input type="radio" name="billing_cycle" value="month" class="size-4" data-cycle-option checked style="accent-color: rgb(var(--c-primary))">
                  <span class="min-w-0">
                    <span class="block text-[12.5px] font-semibold text-ink">Monthly</span>
                    <span class="mt-0.5 block text-[10.5px] text-muted">Flexible, renew monthly</span>
                  </span>
                </label>
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-line bg-surface p-3 transition hover:border-line-strong has-[:checked]:border-primary has-[:checked]:bg-primary-soft/35 has-[:checked]:ring-1 has-[:checked]:ring-primary/25">
                  <input type="radio" name="billing_cycle" value="year" class="size-4" data-cycle-option style="accent-color: rgb(var(--c-primary))">
                  <span class="min-w-0">
                    <span class="block text-[12.5px] font-semibold text-ink">Yearly</span>
                    <span class="mt-0.5 block text-[10.5px] text-success">2 months free</span>
                  </span>
                </label>
              </div>
            </section>

            {{-- Gateways --}}
            <section aria-labelledby="checkout-gateway-label">
              <div class="flex items-center justify-between gap-3">
                <p id="checkout-gateway-label" class="text-[11px] font-semibold uppercase tracking-[0.11em] text-muted">3 &middot; Payment gateway</p>
                <span class="text-[11px] text-muted">{{ count($availableGateways) }} of {{ count($gateways) }} ready</span>
              </div>

              @if (empty($availableGateways))
                <div class="mt-3 rounded-xl border border-warning/30 bg-warning-soft px-3.5 py-3 text-[12px] leading-relaxed text-sub">
                  <p class="flex items-start gap-2 font-medium text-ink"><i data-lucide="triangle-alert" class="mt-0.5 size-4 shrink-0 text-warning"></i>No gateway is enabled yet.</p>
                  <p class="mt-1 pl-6">Configure and enable at least one provider under <span class="font-medium text-ink">Admin &rarr; Billing &rarr; Payment gateways</span>. You can still compare plans below.</p>
                  <a href="{{ route('admin.billing.gateways.index') }}" class="btn btn-secondary btn-sm mt-3">Open gateway settings<i data-lucide="arrow-up-right" class="size-3.5"></i></a>
                </div>
              @endif

              @if (! empty($availableGateways))
                <div class="mt-3 grid gap-2.5 sm:grid-cols-2">
                  @foreach ($availableGateways as $gateway)
                    <label class="group flex cursor-pointer items-center gap-3 rounded-xl border border-line bg-surface p-3 transition hover:border-line-strong hover:shadow-card has-[:checked]:border-primary has-[:checked]:bg-primary-soft/35 has-[:checked]:ring-1 has-[:checked]:ring-primary/25">
                      <input type="radio" name="gateway" value="{{ $gateway['code'] }}" class="sr-only" data-gateway-option
                             data-gateway-name="{{ $gateway['name'] }}"
                             data-gateway-currency="{{ $gateway['currency'] }}"
                             data-gateway-rate="{{ $gateway['exchangeRate'] }}"
                             @checked($gateway['code'] === $defaultGatewayCode)>
                      <span class="grid size-10 shrink-0 place-items-center rounded-lg border border-line bg-canvas font-mono text-[11px] font-semibold text-link">{{ strtoupper(substr($gateway['name'], 0, 2)) }}</span>
                      <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-1.5">
                          <span class="truncate text-[13px] font-semibold text-ink">{{ $gateway['name'] }}</span>
                        </span>
                        <span class="mt-0.5 block text-[10.5px] text-muted">{{ $gateway['currency'] }} &middot; {{ ucfirst($gateway['mode']) }} hosted checkout</span>
                      </span>
                      <span class="grid size-4 shrink-0 place-items-center rounded-full border border-line-strong bg-surface text-transparent transition group-has-[:checked]:border-primary group-has-[:checked]:bg-primary group-has-[:checked]:text-onPrimary">
                        <i data-lucide="check" class="size-2.5"></i>
                      </span>
                    </label>
                  @endforeach
                </div>
              @endif

              @if (! empty($unavailableGateways))
                <div class="mt-3">
                  <p class="mb-2 flex items-center gap-1.5 text-[11px] font-medium text-muted"><i data-lucide="lock" class="size-3.5"></i>Supported gateways not ready yet ({{ count($unavailableGateways) }})</p>
                  <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($unavailableGateways as $gateway)
                      <div class="flex items-center gap-2.5 rounded-lg border border-dashed border-line bg-sunken/35 px-3 py-2.5 opacity-80" aria-disabled="true">
                        <span class="grid size-8 shrink-0 place-items-center rounded-md border border-line bg-surface font-mono text-[10px] font-semibold text-muted">{{ strtoupper(substr($gateway['name'], 0, 2)) }}</span>
                        <span class="min-w-0 flex-1">
                          <span class="block truncate text-[12px] font-medium text-sub">{{ $gateway['name'] }}</span>
                          <span class="block text-[10px] text-muted">{{ $gateway['currency'] }} &middot; {{ ! empty($gateway['isEnabled']) ? 'Credentials required' : 'Setup needed' }}</span>
                        </span>
                        <span class="badge badge-neutral !px-1.5 !py-0 !text-[9.5px]">Unavailable</span>
                      </div>
                    @endforeach
                  </div>
                </div>
              @endif

              <p class="mt-3 flex items-start gap-2 text-[11px] leading-relaxed text-muted">
                <i data-lucide="shield-check" class="mt-0.5 size-3.5 shrink-0"></i>
                <span>Off-site hosted checkout. Card, wallet and bank details are entered on the gateway&rsquo;s secure page and never touch this server.</span>
              </p>
            </section>
          </div>

          {{-- Summary & billing details --}}
          <aside class="flex flex-col gap-4 border-t border-line bg-sunken/35 p-5 lg:border-l lg:border-t-0">
            <div class="rounded-xl border border-line bg-surface p-4 shadow-card">
              <p class="text-[11px] font-semibold uppercase tracking-[0.11em] text-muted">Order summary</p>
              <dl class="mt-3 space-y-2.5 text-[12px]">
                <div class="flex items-start justify-between gap-3"><dt class="text-muted">Plan</dt><dd class="text-right font-medium text-ink" data-summary-plan>&mdash;</dd></div>
                <div class="flex items-start justify-between gap-3"><dt class="text-muted">Billing cycle</dt><dd class="text-right font-medium text-ink" data-summary-cycle>&mdash;</dd></div>
                <div class="flex items-start justify-between gap-3"><dt class="text-muted">Daily limit</dt><dd class="text-right font-medium text-ink" data-summary-limit>&mdash;</dd></div>
                <div class="flex items-start justify-between gap-3"><dt class="text-muted">Gateway</dt><dd class="max-w-[170px] text-right font-medium text-ink" data-summary-gateway>&mdash;</dd></div>
                <div class="flex items-baseline justify-between gap-3 border-t border-line pt-3">
                  <dt class="font-medium text-ink">Total due today</dt>
                  <dd class="font-mono text-[20px] font-semibold text-ink" data-summary-total>&mdash;</dd>
                </div>
              </dl>
              <p id="checkout-summary-text" class="mt-3 rounded-lg bg-sunken/70 px-3 py-2.5 text-[11px] leading-relaxed text-sub" aria-live="polite">Select a plan and gateway to see the final amount. Plans are one-time purchases for the selected cycle and do not auto-renew.</p>
            </div>

            <div class="space-y-3.5">
              <div>
                <label class="label" for="checkout-project">Apply to project</label>
                <select id="checkout-project" name="project_id" class="select" required>
                  @foreach ($data['projects'] as $project)
                    <option value="{{ $project['dbId'] }}" @selected($project['dbId'] === ($data['activeProjectDbId'] ?? null))>{{ $project['name'] }} ({{ $project['plan'] }})</option>
                  @endforeach
                </select>
              </div>
              <div>
                <label class="label" for="checkout-name">Billing name</label>
                <input id="checkout-name" name="name" type="text" class="input" value="{{ old('name', $data['user']['name']) }}" autocomplete="name" required>
              </div>
              <div>
                <label class="label" for="checkout-email">Billing email</label>
                <input id="checkout-email" name="email" type="email" class="input" value="{{ old('email', $data['user']['email']) }}" autocomplete="email" required>
                <p class="hint">Receipts and invoices are sent here after confirmation.</p>
              </div>
              <div>
                <label class="label" for="checkout-phone">Phone <span class="font-normal text-muted">(optional)</span></label>
                <input id="checkout-phone" name="phone" type="tel" class="input" autocomplete="tel" placeholder="+1 555 010 1000">
                <p class="hint">Used for mobile-wallet receipts when supported.</p>
              </div>
            </div>

            <div class="mt-auto flex items-start gap-2 rounded-lg border border-line bg-surface/70 p-3 text-[10.5px] leading-relaxed text-muted">
              <i data-lucide="shield-check" class="mt-0.5 size-3.5 shrink-0 text-success"></i>
              <span>Payment status is verified server-side. Your plan activates only after the gateway confirms payment.</span>
            </div>
          </aside>
        </div>
      @endif
    </div>

    <div class="modal-footer sm:justify-between">
      <p class="hidden text-[11px] text-muted sm:block"><span class="dot mr-1.5 inline-block text-success"></span>Secure checkout &middot; PCI handled by gateway</p>
      <div class="flex flex-col-reverse gap-2 sm:flex-row">
        <button type="button" class="btn btn-secondary btn-sm" data-dialog-close>Not now</button>
        @if (! empty($paidPlans) && ! empty($availableGateways))
          <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="lock" class="size-[15px]"></i>Continue to secure checkout</button>
        @else
          <button type="button" class="btn btn-primary btn-sm" disabled><i data-lucide="lock" class="size-[15px]"></i>Checkout unavailable</button>
        @endif
      </div>
    </div>
  </form>
</dialog>
