@extends('layouts.auth', ['authTitle' => 'Reset password'])

@section('auth')
  <div>
    <span class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-2.5 py-1 text-[11px] font-medium text-sub">
      <span class="dot text-success"></span>Account recovery
    </span>
    <h1 class="mt-4 text-[28px] font-semibold leading-tight tracking-[-0.035em] text-ink">Reset your password</h1>
    <p class="mt-2 text-[13.5px] leading-relaxed text-sub">We will email a single-use link that expires in 30 minutes.</p>
  </div>

  @if (session('status'))
    <div class="mt-5 rounded-lg border border-success/30 bg-success-soft px-3 py-2.5 text-[12px] text-sub" role="status">{{ session('status') }}</div>
  @endif

  <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-4" novalidate data-auth-form data-submit-label="Sending…">
    @csrf
    <div data-field>
      <label class="label" for="email">Account email</label>
      <input id="email" name="email" type="email" value="{{ old('email') }}" class="input input-lg @error('email') border-danger @enderror" placeholder="you@company.com" autocomplete="email" required autofocus>
      @error('email')
        <p class="error-text" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
      @enderror
    </div>
    <button type="submit" class="btn btn-primary btn-lg w-full" data-submit>Send reset link<i data-lucide="arrow-right" class="size-4"></i></button>
  </form>

  <p class="mt-6 text-center text-[13px] text-sub"><a href="{{ route('login') }}" class="link">Back to sign in</a></p>
  <p class="mt-4 flex items-start gap-2 text-[11.5px] leading-relaxed text-muted"><i data-lucide="shield-check" class="mt-0.5 size-3.5 shrink-0"></i>For security, we do not reveal whether an email is registered.</p>
@endsection
