@extends('layouts.auth', ['authTitle' => 'Create account'])

@section('auth')
  <div>
    <span class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-2.5 py-1 text-[11px] font-medium text-sub">
      <span class="dot text-success"></span>Free plan · no card
    </span>
    <h1 class="mt-4 text-[28px] font-semibold leading-tight tracking-[-0.035em] text-ink">Create your account</h1>
    <p class="mt-2 text-[13.5px] leading-relaxed text-sub">1,000 delivery units per day, per project. Web Push, Android and iOS included.</p>
  </div>

  <form method="POST" action="{{ route('register.store') }}" class="mt-7 space-y-4" novalidate data-auth-form data-submit-label="Creating account…">
    @csrf
    <div data-field>
      <label class="label" for="name">Full name</label>
      <input id="name" name="name" type="text" value="{{ old('name') }}" class="input input-lg @error('name') border-danger @enderror" placeholder="Kabir Sharma" autocomplete="name" required data-required-message="Enter your full name." aria-describedby="name-error" autofocus>
      @error('name')
        <p class="error-text" id="name-error" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
      @else
        <p class="error-text hidden" id="name-error" data-error-for="name" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span></span></p>
      @enderror
    </div>

    <div data-field>
      <label class="label" for="email">Work email</label>
      <input id="email" name="email" type="email" value="{{ old('email') }}" class="input input-lg @error('email') border-danger @enderror" placeholder="you@company.com" autocomplete="email" required data-required-message="Enter your work email." aria-describedby="email-error">
      @error('email')
        <p class="error-text" id="email-error" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
      @else
        <p class="error-text hidden" id="email-error" data-error-for="email" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span></span></p>
      @enderror
    </div>

    <div data-field>
      <label class="label" for="reg-password">Password</label>
      <div class="relative">
        <input id="reg-password" name="password" type="password" class="input input-lg pr-11 @error('password') border-danger @enderror" placeholder="At least 8 characters" autocomplete="new-password" required minlength="8" data-required-message="Choose a password." aria-describedby="password-error password-strength">
        <button type="button" class="absolute inset-y-0 right-1 my-auto grid size-9 place-items-center rounded-md text-muted transition hover:bg-sunken hover:text-ink" data-password-toggle="reg-password" aria-label="Show password" aria-pressed="false">
          <i data-lucide="eye" class="size-4" data-eye-show></i>
          <i data-lucide="eye-off" class="hidden size-4" data-eye-hide></i>
        </button>
      </div>
      <div id="password-strength" class="mt-2" data-strength-for="reg-password">
        <div class="flex items-center gap-1.5" aria-hidden="true">
          <span class="h-1 flex-1 rounded-full bg-line" data-strength-bar></span>
          <span class="h-1 flex-1 rounded-full bg-line" data-strength-bar></span>
          <span class="h-1 flex-1 rounded-full bg-line" data-strength-bar></span>
          <span class="h-1 flex-1 rounded-full bg-line" data-strength-bar></span>
        </div>
        <p class="mt-1.5 flex items-center justify-between gap-2 text-[11px] font-medium text-muted"><span data-strength-label>Use 8+ characters</span><span class="font-normal">Mixed case, numbers &amp; symbols help</span></p>
      </div>
      @error('password')
        <p class="error-text" id="password-error" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
      @else
        <p class="error-text hidden" id="password-error" data-error-for="password" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span></span></p>
      @enderror
    </div>

    <div data-field>
      <label class="label" for="password_confirmation">Confirm password</label>
      <input id="password_confirmation" name="password_confirmation" type="password" class="input input-lg" placeholder="Repeat your password" autocomplete="new-password" required data-required-message="Confirm your password." aria-describedby="password-match">
      <p id="password-match" class="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-muted" data-password-match role="status" aria-live="polite">
        <span class="dot" aria-hidden="true"></span>
        <span data-match-text>Confirm your password to check the match.</span>
      </p>
      @error('password_confirmation')
        <p class="error-text" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
      @enderror
    </div>

    <div data-field>
      <label class="flex items-start gap-2.5 text-[12px] leading-relaxed text-sub">
        <input type="checkbox" name="terms" id="terms" class="checkbox mt-0.5" required {{ old('terms') ? 'checked' : '' }}>
        <span>I agree to the <a href="{{ page_url('terms') }}" class="link">Terms of Service</a> and <a href="{{ page_url('privacy') }}" class="link">Privacy Policy</a>, and to receive essential account email.</span>
      </label>
      @error('terms')
        <p class="error-text" id="terms-error" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span>{{ $message }}</span></p>
      @else
        <p class="error-text hidden" id="terms-error" data-error-for="terms" role="alert"><i data-lucide="circle-alert" class="size-3.5 shrink-0"></i><span></span></p>
      @enderror
    </div>

    <button type="submit" class="btn btn-primary btn-lg w-full" data-submit>
      Create free account<i data-lucide="arrow-right" class="size-4"></i>
    </button>
  </form>

  @include('partials.social-buttons')

  <p class="mt-6 text-center text-[13px] text-sub">
    Already have an account? <a href="{{ route('login') }}" class="link">Sign in</a>
  </p>
@endsection
