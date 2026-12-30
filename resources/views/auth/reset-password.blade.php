@extends('layouts.auth', ['authTitle' => 'Choose a new password'])

@section('auth')
  <div>
    <span class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-2.5 py-1 text-[11px] font-medium text-sub">
      <span class="dot text-success"></span>Account recovery
    </span>
    <h1 class="mt-4 text-[28px] font-semibold leading-tight tracking-[-0.035em] text-ink">Choose a new password</h1>
    <p class="mt-2 text-[13.5px] leading-relaxed text-sub">Use at least 8 characters. All other sessions will be signed out.</p>
  </div>

  <form method="POST" action="{{ route('password.update') }}" class="mt-8 space-y-4" novalidate data-auth-form data-submit-label="Updating…">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div data-field>
      <label class="label" for="email">Account email</label>
      <input id="email" name="email" type="email" value="{{ old('email', $email) }}" class="input input-lg @error('email') border-danger @enderror" autocomplete="email" required>
      @error('email')
        <p class="error-text" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
      @enderror
    </div>
    <div data-field>
      <label class="label" for="password">New password</label>
      <input id="password" name="password" type="password" class="input input-lg" autocomplete="new-password" minlength="8" required data-required-message="Choose a new password.">
    </div>
    <div data-field>
      <label class="label" for="password_confirmation">Confirm new password</label>
      <input id="password_confirmation" name="password_confirmation" type="password" class="input input-lg" autocomplete="new-password" required data-required-message="Confirm your new password." aria-describedby="password-match">
      <p id="password-match" class="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-muted" data-password-match role="status" aria-live="polite">
        <span class="dot" aria-hidden="true"></span>
        <span data-match-text>Confirm your password to check the match.</span>
      </p>
      @error('password_confirmation')
        <p class="error-text" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
      @enderror
    </div>
    <button type="submit" class="btn btn-primary btn-lg w-full" data-submit>Update password<i data-lucide="arrow-right" class="size-4"></i></button>
  </form>
@endsection
