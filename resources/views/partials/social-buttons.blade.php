@php($socialProviders = \App\Support\SocialProviders::enabled())

@if (! empty($socialProviders))
  <div class="mt-6">
    <div class="relative flex items-center gap-3" aria-hidden="true">
      <span class="h-px flex-1 bg-line"></span>
      <span class="text-[11px] font-medium uppercase tracking-wider text-muted">or continue with</span>
      <span class="h-px flex-1 bg-line"></span>
    </div>

    <div class="mt-4 grid gap-2.5 sm:grid-cols-2">
      @foreach ($socialProviders as $provider => $meta)
        <a href="{{ route('social.redirect', $provider) }}" class="btn btn-secondary btn-lg w-full" rel="nofollow">
          @if ($provider === 'google')
            <svg viewBox="0 0 24 24" class="size-[18px]" aria-hidden="true">
              <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47a5.54 5.54 0 0 1-2.4 3.63v3.02h3.89c2.28-2.1 3.53-5.19 3.53-8.89z"/>
              <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.89-3.02c-1.08.72-2.45 1.16-4.04 1.16-3.11 0-5.74-2.1-6.68-4.92H1.3v3.12A12 12 0 0 0 12 24z"/>
              <path fill="#FBBC05" d="M5.32 14.31A7.2 7.2 0 0 1 4.94 12c0-.8.14-1.58.38-2.31V6.57H1.3A12 12 0 0 0 0 12c0 1.93.46 3.76 1.3 5.43l4.02-3.12z"/>
              <path fill="#EA4335" d="M12 4.77c1.76 0 3.34.61 4.58 1.8l3.44-3.44C17.95 1.19 15.24 0 12 0A12 12 0 0 0 1.3 6.57l4.02 3.12C6.26 6.87 8.89 4.77 12 4.77z"/>
            </svg>
          @else
            <svg viewBox="0 0 24 24" class="size-[18px]" fill="currentColor" aria-hidden="true">
              <path d="M12 .5C5.65.5.5 5.65.5 12c0 5.08 3.29 9.39 7.86 10.91.58.1.79-.25.79-.56v-2.18c-3.2.7-3.87-1.36-3.87-1.36-.53-1.34-1.29-1.7-1.29-1.7-1.05-.71.08-.7.08-.7 1.16.08 1.77 1.19 1.77 1.19 1.03 1.77 2.7 1.26 3.36.96.1-.75.4-1.26.73-1.55-2.55-.29-5.24-1.28-5.24-5.68 0-1.26.45-2.28 1.19-3.09-.12-.29-.52-1.46.11-3.05 0 0 .97-.31 3.18 1.18a11.1 11.1 0 0 1 5.79 0c2.2-1.49 3.17-1.18 3.17-1.18.63 1.59.23 2.76.11 3.05.74.81 1.19 1.83 1.19 3.09 0 4.41-2.69 5.38-5.25 5.67.41.36.78 1.06.78 2.14v3.17c0 .31.21.67.8.56A11.51 11.51 0 0 0 23.5 12C23.5 5.65 18.35.5 12 .5z"/>
            </svg>
          @endif
          <span>Continue with {{ $meta['label'] }}</span>
        </a>
      @endforeach
    </div>

    <p class="mt-3 text-center text-[11px] leading-relaxed text-muted">We only use your name, email and avatar. No social graph access.</p>
  </div>
@endif
