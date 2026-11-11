@extends('layouts.site')

@section('content')
<main id="main" class="container-page py-20 sm:py-28">
  <div class="mx-auto max-w-xl text-center">
    <span class="badge badge-outline font-mono">404</span>
    <h1 class="mt-5 text-[36px] font-bold tracking-[-0.04em] text-ink sm:text-[46px]">Page not found</h1>
    <p class="mt-3 text-[15px] leading-relaxed text-sub">The page you are looking for may have moved. If you followed an old link, the new address might be available from the home page.</p>
    <div class="mt-7 flex flex-wrap justify-center gap-3">
      <a href="{{ page_url('home') }}" class="btn btn-primary"><i data-lucide="home" class="size-4"></i>Back to home</a>
      <a href="{{ page_url('docs') }}" class="btn btn-secondary"><i data-lucide="book-open" class="size-4"></i>Read the docs</a>
    </div>
  </div>
</main>
@endsection
