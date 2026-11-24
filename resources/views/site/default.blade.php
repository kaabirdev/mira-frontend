@extends('layouts.site')

@section('content')
<main id="main">
  <section class="border-b border-line bg-surface">
    <div class="container-page py-14 sm:py-16">
      <div class="max-w-3xl">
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
    <div class="prose-mira max-w-3xl">
      {!! mira_content_urls($page->content) !!}
    </div>

    <div class="mt-12 flex flex-wrap items-center gap-3 border-t border-line pt-8">
      <a href="{{ page_url('home') }}" class="btn btn-secondary btn-sm"><i data-lucide="arrow-left" class="size-3.5"></i>Back to home</a>
      <a href="{{ route('register') }}" class="btn btn-primary btn-sm">{{ mira_setting('marketing.cta_label', 'Start free') }}<i data-lucide="arrow-right" class="size-3.5"></i></a>
    </div>
  </section>
</main>
@endsection
