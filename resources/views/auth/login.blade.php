@extends('layouts.auth', ['authTitle' => 'Sign in'])

@section('auth')
  <div>
    <span class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-2.5 py-1 text-[11px] font-medium text-sub">
      <span class="dot text-success"></span>Workspace access
    </span>
    <h1 class="mt-4 text-[28px] font-semibold leading-tight tracking-[-0.035em] text-ink">Sign in to {{ mira_brand('name', 'Mira') }}</h1>
    <p class="mt-2 text-[13.5px] leading-relaxed text-sub">Send notifications, inspect delivery logs and manage project keys.</p>
  </div>

  @if (session('status'))
    <div class="mt-5 flex items-start gap-2 rounded-lg border border-success/30 bg-success-soft px-3 py-2.5 text-[12px] text-sub" role="status">
      <i data-lucide="check-circle-2" class="mt-0.5 size-3.5 shrink-0 text-success"></i>
      <span>{{ session('status') }}</span>
    </div>
  @endif

  <form method="POST" action="{{ route('login.attempt') }}" class="mt-8 space-y-4" novalidate data-auth-form data-submit-label="Signing in…">
    @csrf
    <div data-field>
      <label class="label" for="email">Work email</label>
      <input id="email" name="email" type="email" value="{{ old('email') }}" class="input input-lg @error('email') border-danger @enderror" placeholder="you@company.com" autocomplete="email" required data-required-message="Enter your work email." aria-describedby="email-error" autofocus>
      @error('email')
        <p class="error-text" id="email-error" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
      @else
        <p class="error-text hidden" id="email-error" data-error-for="email" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span></span></p>
      @enderror
    </div>

    <div data-field>
      <div class="mb-1.5 flex items-center justify-between gap-3">
        <label class="label !mb-0" for="password">Password</label>
        <a href="{{ route('password.request') }}" class="text-[12px] font-medium text-link hover:underline">Forgot password?</a>
      </div>
      <div class="relative">
        <input id="password" name="password" type="password" class="input input-lg pr-11 @error('password') border-danger @enderror" placeholder="Enter your password" autocomplete="current-password" required minlength="8" data-required-message="Enter your password." aria-describedby="password-error">
        <button type="button" class="absolute inset-y-0 right-1 my-auto grid size-9 place-items-center rounded-md text-muted transition hover:bg-sunken hover:text-ink" data-password-toggle="password" aria-label="Show password" aria-pressed="false">
          <i data-lucide="eye" class="size-4" data-eye-show></i>
          <i data-lucide="eye-off" class="hidden size-4" data-eye-hide></i>
        </button>
      </div>
      @error('password')
        <p class="error-text" id="password-error" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
      @else
        <p class="error-text hidden" id="password-error" data-error-for="password" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span></span></p>
      @enderror
    </div>

    <label class="flex items-center gap-2 text-[12.5px] text-sub">
      <input type="checkbox" name="remember" class="checkbox" checked>Keep me signed in for 30 days
    </label>

    <button type="submit" class="btn btn-primary btn-lg w-full" data-submit>
      Sign in<i data-lucide="arrow-right" class="size-4"></i>
    </button>
  </form>

  @include('partials.social-buttons')

  <p class="mt-6 text-center text-[13px] text-sub">
    New to {{ mira_brand('name', 'Mira') }}? <a href="{{ route('register') }}" class="link">Create a free account</a>
  </p>

  @if (app()->environment('local'))
    <div class="mt-8 flex items-start gap-2.5 rounded-lg border border-line bg-sunken/60 p-3 text-[11.5px] leading-relaxed text-muted">
      <i data-lucide="info" class="mt-0.5 size-3.5 shrink-0"></i>
      <p><span class="font-medium text-sub">Demo account.</span> Use <span class="font-mono text-sub">kabir@acme.dev</span> with password <span class="font-mono text-sub">password</span>.</p>
    </div>
  @endif
@endsection
