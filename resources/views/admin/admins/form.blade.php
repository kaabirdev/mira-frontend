@extends('layouts.admin', ['adminTitle' => $admin->exists ? 'Edit administrator' : 'New administrator'])

@php
  $editing = $admin->exists;
  $action = $editing ? route('admin.admins.update', $admin) : route('admin.admins.store');
@endphp

@section('content')
  <div class="page-header">
    <div>
      <div class="flex items-center gap-2">
        <a href="{{ route('admin.admins.index') }}" class="btn btn-ghost btn-icon !size-8" aria-label="Back to administrators"><i data-lucide="arrow-left" class="size-4"></i></a>
        <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">{{ $editing ? 'Edit administrator' : 'New administrator' }}</h1>
      </div>
      <p class="mt-1.5 text-[13.5px] text-muted">Use a unique email and a password of at least 12 characters.</p>
    </div>
    <button type="submit" form="admin-form" class="btn btn-primary btn-sm"><i data-lucide="save" class="size-3.5"></i>{{ $editing ? 'Save admin' : 'Create admin' }}</button>
  </div>

  <form id="admin-form" method="POST" action="{{ $action }}" class="card max-w-2xl">
    @csrf
    @if ($editing)
      @method('PUT')
    @endif
    <div class="card-body grid gap-4 sm:grid-cols-2">
      <div>
        <label class="label" for="name">Full name</label>
        <input id="name" name="name" type="text" value="{{ old('name', $admin->name) }}" class="input @error('name') border-danger @enderror" required autofocus>
        @error('name')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div>
        <label class="label" for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email', $admin->email) }}" class="input @error('email') border-danger @enderror" required>
        @error('email')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div>
        <label class="label" for="password">Password {{ $editing ? '(leave empty to keep)' : '' }}</label>
        <input id="password" name="password" type="password" class="input @error('password') border-danger @enderror" autocomplete="new-password" @if (! $editing) required @endif>
        @error('password')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div>
        <label class="label" for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" class="input" autocomplete="new-password" @if (! $editing) required @endif>
      </div>
      <div>
        <label class="label" for="role">Role</label>
        <select id="role" name="role" class="select">
          <option value="admin" @selected(old('role', $admin->role) === 'admin')>Administrator</option>
          <option value="super" @selected(old('role', $admin->role) === 'super')>Super administrator</option>
        </select>
        <p class="hint">Super admins can manage other administrators.</p>
      </div>
      <div class="flex items-end">
        <label class="flex items-center gap-2.5 pb-2.5 text-[12.5px] text-sub">
          <input type="checkbox" name="is_active" value="1" class="checkbox" @checked(old('is_active', $admin->is_active ?? true))>
          <span class="font-medium text-ink">Active account</span>
        </label>
      </div>
    </div>
    <div class="flex items-center justify-between gap-3 border-t border-line px-4 py-3 sm:px-5">
      <p class="text-[11px] text-muted">Password changes are not logged with the value.</p>
      <button type="submit" class="btn btn-primary btn-sm">{{ $editing ? 'Save admin' : 'Create admin' }}</button>
    </div>
  </form>
@endsection
