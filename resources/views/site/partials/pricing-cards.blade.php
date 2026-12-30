@php
  $plans = $plans ?? collect();
@endphp

@if ($plans->isEmpty())
  <div class="mx-auto max-w-md rounded-xl border border-dashed border-line bg-surface px-6 py-10 text-center">
    <span class="empty-icon mx-auto"><i data-lucide="layers" class="size-5"></i></span>
    <p class="mt-4 text-[14px] font-semibold text-ink">No plans are published yet</p>
    <p class="mt-1 text-[12.5px] leading-relaxed text-muted">An administrator can publish plans under Billing &rarr; Plans.</p>
  </div>
@else
  <div class="mx-auto flex max-w-5xl flex-wrap items-stretch justify-center gap-4">
    @foreach ($plans as $plan)
      @php
        $isFree = $plan->isFree();
        $features = $plan->featureList();
        $ctaUrl = auth()->check() ? route('dashboard.usage') : route('register');
      @endphp
      <article class="card flex w-full max-w-[360px] flex-col p-5 sm:w-[calc(50%-0.5rem)] lg:w-[calc(33.333%-0.75rem)] lg:max-w-[340px]" data-reveal data-reveal-delay="{{ $loop->index * 60 }}">
        <div class="flex items-center justify-between gap-3">
          <h3 class="text-[14px] font-semibold text-ink">{{ $plan->name }}</h3>
          @if ($plan->is_default)
            <span class="badge badge-neutral">Start here</span>
          @endif
        </div>
        <p class="mt-4 flex items-baseline justify-center gap-1">
          <span class="text-[34px] font-semibold tracking-[-0.04em] text-ink">{{ $plan->priceLabel('month') }}</span>
          <span class="text-[12px] text-muted">/ month</span>
        </p>
        @if (! $isFree)
          <p class="mt-0.5 text-center text-[11.5px] text-muted">{{ $plan->priceLabel('year') }} / year</p>
        @endif
        <p class="mt-2 text-center text-[12px] leading-relaxed text-muted">
          {{ $plan->description ?: number_format($plan->daily_limit).' delivery units per day, per project.' }}
        </p>
        <p class="mt-1 text-center text-[11.5px] text-muted">{{ number_format($plan->daily_limit) }} delivery units / day</p>
        <ul class="mt-5 flex-1 space-y-2.5 border-t border-line pt-5 text-[12.5px] text-sub">
          @foreach ($features as $feature)
            <li class="flex gap-2"><i data-lucide="check" class="mt-0.5 size-3.5 shrink-0 text-success"></i>{{ $feature }}</li>
          @endforeach
        </ul>
        <a href="{{ $ctaUrl }}" class="btn {{ $isFree ? 'btn-secondary' : 'btn-primary' }} btn-sm mt-6 w-full">
          {{ $isFree ? 'Create free account' : 'Choose '.$plan->name }}
        </a>
      </article>
    @endforeach
  </div>
@endif
