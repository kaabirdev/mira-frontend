@extends('layouts.admin', ['adminTitle' => 'Plans'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Plans</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Pricing, daily delivery limits and features shown on the customer billing page. Prices are stored in minor units per plan currency.</p>
    </div>
    <a href="{{ route('admin.billing.plans.create') }}" class="btn btn-primary btn-sm"><i data-lucide="plus" class="size-4"></i>New plan</a>
  </div>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">All plans</h2>
        <p class="card-sub">The default plan is the free fallback applied when a paid subscription expires or is refunded.</p>
      </div>
      <span class="badge badge-neutral">{{ $plans->count() }} plans</span>
    </div>
    <div class="table-wrap">
      <table class="data-table min-w-[900px]">
        <thead>
          <tr>
            <th scope="col">Plan</th>
            <th scope="col">Price</th>
            <th scope="col" class="text-right">Daily units</th>
            <th scope="col" class="text-right">Payments</th>
            <th scope="col" class="text-right">Subscriptions</th>
            <th scope="col">Status</th>
            <th scope="col">Public pages</th>
            <th scope="col" class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($plans as $plan)
            <tr>
              <td>
                <div class="flex flex-wrap items-center gap-2">
                  <p class="cell-main">{{ $plan->name }}</p>
                  <span class="badge badge-outline font-mono">{{ $plan->slug }}</span>
                  @if ($plan->is_default)
                    <span class="badge badge-primary">Default fallback</span>
                  @endif
                </div>
                @if ($plan->description)
                  <p class="mt-0.5 text-[11.5px] text-muted">{{ $plan->description }}</p>
                @endif
                <p class="mt-1 text-[10.5px] text-muted">{{ count($plan->featureList()) }} features &middot; sort {{ $plan->sort }}</p>
              </td>
              <td>
                <p class="font-mono text-[12px] text-ink">{{ $plan->priceLabel('month') }} <span class="font-sans text-[10.5px] text-muted">/ month</span></p>
                <p class="mt-0.5 font-mono text-[11px] text-muted">{{ $plan->priceLabel('year') }} / year</p>
                <p class="mt-0.5 text-[10.5px] text-muted">{{ $plan->currency }}</p>
              </td>
              <td class="text-right font-mono text-[12px]">{{ number_format($plan->daily_limit) }}</td>
              <td class="text-right font-mono text-[12px]">{{ number_format($plan->payments_count) }}</td>
              <td class="text-right font-mono text-[12px]">{{ number_format($plan->subscriptions_count) }}</td>
              <td>
                @if ($plan->is_active)
                  <span class="badge badge-success"><span class="dot"></span>Active</span>
                @else
                  <span class="badge badge-neutral"><span class="dot"></span>Hidden</span>
                @endif
              </td>
              <td>
                <div class="flex flex-wrap gap-1">
                  @if ($plan->is_active && $plan->show_on_landing)
                    <span class="badge badge-outline">Landing</span>
                  @endif
                  @if ($plan->is_active && $plan->show_on_pricing)
                    <span class="badge badge-outline">Pricing</span>
                  @endif
                  @if (! $plan->is_active || (! $plan->show_on_landing && ! $plan->show_on_pricing))
                    <span class="text-[11px] text-muted">&mdash;</span>
                  @endif
                </div>
              </td>
              <td>
                <div class="flex items-center justify-end gap-1.5">
                  <a href="{{ route('admin.billing.plans.edit', $plan) }}" class="btn btn-secondary btn-sm !h-7 !px-2"><i data-lucide="pencil" class="size-3.5"></i>Edit</a>
                  <form method="POST" action="{{ route('admin.billing.plans.toggle', $plan) }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-icon !size-7" title="{{ $plan->is_active ? 'Hide' : 'Show' }} plan" aria-label="{{ $plan->is_active ? 'Hide' : 'Show' }} {{ $plan->name }}">
                      <i data-lucide="{{ $plan->is_active ? 'eye-off' : 'eye' }}" class="size-3.5"></i>
                    </button>
                  </form>
                  @if (! $plan->is_default && $plan->payments_count === 0 && $plan->subscriptions_count === 0)
                    <form method="POST" action="{{ route('admin.billing.plans.destroy', $plan) }}" data-confirm="Delete plan “{{ $plan->name }}”?">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-ghost btn-icon !size-7 !text-danger" title="Delete plan" aria-label="Delete {{ $plan->name }}"><i data-lucide="trash-2" class="size-3.5"></i></button>
                    </form>
                  @endif
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="8">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="layers" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No plans yet</p>
                  <p class="mt-1 text-[12px] text-muted">Create a free fallback plan first, then add the plans customers can buy.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endsection
