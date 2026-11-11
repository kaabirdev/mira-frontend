@extends('layouts.admin', ['adminTitle' => $menu->exists ? 'Edit menu' : 'New menu'])

@php
  $editing = $menu->exists;
  $action = $editing ? route('admin.menus.update', $menu) : route('admin.menus.store');
  $items = old('items', $menu->items ?? []);
  if (! is_array($items)) { $items = []; }
  $rows = max(10, count($items) + 2);
@endphp

@section('content')
  <div class="page-header">
    <div>
      <div class="flex items-center gap-2">
        <a href="{{ route('admin.menus.index') }}" class="btn btn-ghost btn-icon !size-8" aria-label="Back to menus"><i data-lucide="arrow-left" class="size-4"></i></a>
        <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">{{ $editing ? $menu->name : 'New menu' }}</h1>
      </div>
      <p class="mt-1.5 text-[13.5px] text-muted">Use <span class="font-mono">page:docs</span> to track the docs page handle automatically.</p>
    </div>
    <button type="submit" form="menu-form" class="btn btn-primary btn-sm"><i data-lucide="save" class="size-3.5"></i>{{ $editing ? 'Save menu' : 'Create menu' }}</button>
  </div>

  <form id="menu-form" method="POST" action="{{ $action }}" class="space-y-5">
    @csrf
    @if ($editing)
      @method('PUT')
    @endif

    <section class="card">
      <div class="card-header">
        <h2 class="card-title">Menu details</h2>
      </div>
      <div class="card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div>
          <label class="label" for="key">Key</label>
          <input id="key" name="key" type="text" value="{{ old('key', $menu->key) }}" class="input font-mono @error('key') border-danger @enderror" placeholder="header" required>
          @error('key')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
        </div>
        <div>
          <label class="label" for="name">Name</label>
          <input id="name" name="name" type="text" value="{{ old('name', $menu->name) }}" class="input @error('name') border-danger @enderror" placeholder="Header navigation" required>
          @error('name')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
        </div>
        <div>
          <label class="label" for="location">Location</label>
          <select id="location" name="location" class="select">
            @foreach (['header' => 'Header', 'footer' => 'Footer', 'sidebar' => 'Sidebar', 'mobile' => 'Mobile'] as $value => $label)
              <option value="{{ $value }}" @selected(old('location', $menu->location) === $value)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="flex items-end">
          <label class="flex items-center gap-2.5 pb-2.5 text-[12.5px] text-sub">
            <input type="checkbox" name="is_active" value="1" class="checkbox" @checked(old('is_active', $menu->is_active))>
            <span class="font-medium text-ink">Active</span>
          </label>
        </div>
      </div>
    </section>

    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Links</h2>
          <p class="card-sub">Rows without a label are ignored. Drag-free ordering: lower rows appear later.</p>
        </div>
      </div>
      <div class="card-body space-y-2">
        <div class="hidden gap-2 px-1 text-[10px] font-semibold uppercase tracking-[0.1em] text-muted sm:grid sm:grid-cols-[1fr_1.4fr_auto]">
          <span>Label</span><span>URL</span><span>Enabled</span>
        </div>
        @for ($i = 0; $i < $rows; $i++)
          @php($item = $items[$i] ?? [])
          <div class="grid items-center gap-2 rounded-lg border border-line p-2 sm:grid-cols-[1fr_1.4fr_auto] sm:border-0 sm:p-0">
            <input name="items[{{ $i }}][label]" type="text" value="{{ $item['label'] ?? '' }}" class="input" placeholder="Label" aria-label="Link {{ $i + 1 }} label">
            <input name="items[{{ $i }}][url]" type="text" value="{{ $item['url'] ?? '' }}" class="input font-mono text-[12px]" placeholder="/pricing or page:pricing" aria-label="Link {{ $i + 1 }} URL">
            <label class="flex items-center gap-2 px-1 text-[12px] text-sub">
              <input type="checkbox" name="items[{{ $i }}][enabled]" value="1" class="checkbox" @checked($item['enabled'] ?? false)>
              <span class="sm:sr-only">Enabled</span>
            </label>
          </div>
        @endfor
      </div>
    </section>
  </form>
@endsection
