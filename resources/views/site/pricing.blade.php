@extends('layouts.site')

@section('content')
<main id="main">
  <section class="border-b border-line bg-surface">
    <div class="container-page py-14 sm:py-16">
      <div class="mx-auto max-w-2xl text-center">
        @if ($page->eyebrow)
          <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-link">{{ $page->eyebrow }}</p>
        @endif
        <h1 class="mt-2 text-[34px] font-bold leading-[1.08] tracking-[-0.04em] sm:text-[44px]">{{ $page->title }}</h1>
        @if ($page->excerpt)
          <p class="mt-4 text-[15.5px] leading-relaxed text-sub">{{ $page->excerpt }}</p>
        @endif
      </div>
    </div>
  </section>

  <section class="container-page py-12 sm:py-16">
    @include('site.partials.pricing-cards', ['plans' => $plans])

    <p class="mt-8 text-center text-[11.5px] text-muted">No card required for Free. Prices are shown in each plan&rsquo;s currency, excluding tax.</p>

    <div class="mx-auto mt-10 flex max-w-2xl flex-wrap items-center justify-center gap-3 border-t border-line pt-8">
      <a href="{{ page_url('docs') }}" class="btn btn-secondary btn-sm"><i data-lucide="book-open" class="size-3.5"></i>Read the docs</a>
      <a href="{{ page_url('contact') }}" class="btn btn-ghost btn-sm">Talk to the team<i data-lucide="arrow-right" class="size-3.5"></i></a>
    </div>
  </section>
</main>
@endsection
