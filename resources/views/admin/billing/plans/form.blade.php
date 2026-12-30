@extends('layouts.admin', ['adminTitle' => $plan->exists ? 'Edit plan' : 'New plan'])

@section('content')
  @php
    $isEdit = $plan->exists;
    $currency = old('currency', $plan->currency ?: 'USD');
    $price = old('price', $isEdit ? \App\Support\Payments\Money::toDecimal((int) $plan->price, $currency) : '19.00');
    $yearlyPrice = old('yearly_price', $isEdit && $plan->yearly_price !== null ? \App\Support\Payments\Money::toDecimal((int) $plan->yearly_price, $currency) : '');
    $features = old('features', implode("\n", $plan->exists ? $plan->featureList() : []));
  @endphp

  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">{{ $isEdit ? 'Edit plan' : 'New plan' }}</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">{{ $isEdit ? 'Changes apply to new checkouts and renewals. Existing payments keep their recorded amounts.' : 'Create a plan customers can buy with the enabled payment gateways.' }}</p>
    </div>
    <a href="{{ route('admin.billing.plans.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="arrow-left" class="size-3.5"></i>Back to plans</a>
  </div>

  <form method="POST" action="{{ $isEdit ? route('admin.billing.plans.update', $plan) : route('admin.billing.plans.store') }}" class="card">
    @csrf
    @if ($isEdit)
      @method('PUT')
    @endif
    <div class="card-header">
      <div>
        <h2 class="card-title">Plan details</h2>
        <p class="card-sub">Enter prices in major units (for example 19.00). They are stored in minor units for the selected currency.</p>
      </div>
    </div>
    <div class="card-body grid gap-5 sm:grid-cols-2">
      <div>
        <label class="label" for="plan-name">Name</label>
        <input id="plan-name" name="name" type="text" class="input" value="{{ old('name', $plan->name) }}" maxlength="80" required placeholder="Growth">
        @error('name')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div>
        <label class="label" for="plan-slug">Slug</label>
        <input id="plan-slug" name="slug" type="text" class="input font-mono" value="{{ old('slug', $plan->slug) }}" maxlength="60" required placeholder="growth">
        <p class="hint">Lowercase letters, numbers and dashes. Used internally and in metadata.</p>
        @error('slug')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div class="sm:col-span-2">
        <label class="label" for="plan-description">Short description</label>
        <input id="plan-description" name="description" type="text" class="input" value="{{ old('description', $plan->description) }}" maxlength="255" placeholder="More daily units and longer log retention">
        @error('description')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>

      <div>
        <label class="label" for="plan-currency">Currency</label>
        <input id="plan-currency" name="currency" type="text" class="input font-mono uppercase" value="{{ $currency }}" maxlength="3" required placeholder="USD">
        <p class="hint">ISO 4217 code, for example USD, EUR, GBP, INR, BDT or NGN. Gateways convert using each gateway&rsquo;s exchange rate.</p>
        @error('currency')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div>
        <label class="label" for="plan-daily-limit">Daily delivery units</label>
        <input id="plan-daily-limit" name="daily_limit" type="number" min="1" step="1" class="input" value="{{ old('daily_limit', $plan->daily_limit ?: 50000) }}" required>
        <p class="hint">Per project, per day. Applied when a payment for this plan is confirmed.</p>
        @error('daily_limit')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div>
        <label class="label" for="plan-price">Monthly price</label>
        <input id="plan-price" name="price" type="number" min="0" step="0.01" class="input font-mono" value="{{ $price }}" required>
        <p class="hint">Set to 0 for a free plan.</p>
        @error('price')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div>
        <label class="label" for="plan-yearly-price">Yearly price <span class="font-normal text-muted">(optional)</span></label>
        <input id="plan-yearly-price" name="yearly_price" type="number" min="0" step="0.01" class="input font-mono" value="{{ $yearlyPrice }}" placeholder="Leave blank to charge 12 &times; monthly">
        @error('yearly_price')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div class="sm:col-span-2">
        <label class="label" for="plan-features">Features</label>
        <textarea id="plan-features" name="features" rows="5" class="textarea" placeholder="50,000 units / day per project&#10;30-day delivery logs&#10;Email support">{{ $features }}</textarea>
        <p class="hint">One feature per line. Shown on the pricing cards.</p>
        @error('features')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div>
        <label class="label" for="plan-sort">Sort order</label>
        <input id="plan-sort" name="sort" type="number" min="0" step="1" class="input" value="{{ old('sort', $plan->sort ?? 0) }}">
        @error('sort')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div class="flex flex-col justify-end gap-2.5">
        <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
          <input type="checkbox" name="is_active" value="1" class="checkbox mt-0.5" @checked(old('is_active', $plan->exists ? $plan->is_active : true))>
          <span><span class="font-medium text-ink">Active</span><span class="mt-0.5 block text-[11.5px] text-muted">Visible to customers at checkout.</span></span>
        </label>
        <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
          <input type="checkbox" name="is_default" value="1" class="checkbox mt-0.5" @checked(old('is_default', $plan->is_default))>
          <span><span class="font-medium text-ink">Default fallback plan</span><span class="mt-0.5 block text-[11.5px] text-muted">Must be free. Applied on expiry or full refund.</span></span>
        </label>
        @error('is_default')<p class="error-text mt-1">{{ $message }}</p>@enderror
      </div>
      <div class="sm:col-span-2 rounded-xl border border-line bg-sunken/35 p-4">
        <p class="text-[12.5px] font-semibold text-ink">Public pricing visibility</p>
        <p class="mt-0.5 text-[11.5px] text-muted">Choose where this active plan appears. Inactive plans are hidden everywhere.</p>
        <div class="mt-3 grid gap-2.5 sm:grid-cols-2">
          <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
            <input type="checkbox" name="show_on_landing" value="1" class="checkbox mt-0.5" @checked(old('show_on_landing', $plan->exists ? $plan->show_on_landing : true))>
            <span><span class="font-medium text-ink">Landing page</span><span class="mt-0.5 block text-[11.5px] text-muted">Show in the home page pricing section.</span></span>
          </label>
          <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
            <input type="checkbox" name="show_on_pricing" value="1" class="checkbox mt-0.5" @checked(old('show_on_pricing', $plan->exists ? $plan->show_on_pricing : true))>
            <span><span class="font-medium text-ink">Pricing page</span><span class="mt-0.5 block text-[11.5px] text-muted">Show on the public pricing page.</span></span>
          </label>
        </div>
      </div>
    </div>
    <div class="flex items-center justify-end gap-2 border-t border-line px-4 py-3 sm:px-5">
      <a href="{{ route('admin.billing.plans.index') }}" class="btn btn-secondary btn-sm">Cancel</a>
      <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="save" class="size-3.5"></i>{{ $isEdit ? 'Save plan' : 'Create plan' }}</button>
    </div>
  </form>
@endsection
