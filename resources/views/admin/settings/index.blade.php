@extends('layouts.admin', ['adminTitle' => 'Settings'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Settings</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Brand, SEO defaults, marketing copy, integrations and email. Changes are audited.</p>
    </div>
  </div>

  <div class="flex flex-wrap gap-1.5" role="tablist" aria-label="Setting groups">
    @foreach ($groups as $group => $items)
      <a href="{{ route('admin.settings.index', ['group' => $group]) }}" role="tab" aria-selected="{{ $active === $group ? 'true' : 'false' }}" class="btn btn-sm {{ $active === $group ? 'btn-primary' : 'btn-secondary' }}">
        {{ ucfirst($group) }}
        <span class="badge badge-neutral !px-1.5 !py-0 !text-[9.5px]">{{ $items->count() }}</span>
      </a>
    @endforeach
  </div>

  <form method="POST" action="{{ route('admin.settings.update') }}" class="card">
    @csrf
    <input type="hidden" name="__group" value="{{ $active }}">
    <div class="card-header">
      <div>
        <h2 class="card-title">{{ ucfirst($active) }} settings</h2>
        <p class="card-sub">Values are cached for 5 minutes and flushed on save.</p>
      </div>
      <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="save" class="size-3.5"></i>Save group</button>
    </div>

    <div class="card-body space-y-5">
      @forelse ($settings as $setting)
        <div class="{{ $setting->type === 'textarea' || $setting->type === 'json' ? '' : 'grid gap-1.5' }}">
          @if ($setting->type === 'boolean')
            <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
              <input type="checkbox" name="settings[{{ $setting->key }}]" value="1" class="checkbox mt-0.5" @checked(filter_var($setting->value, FILTER_VALIDATE_BOOL))>
              <span>
                <span class="font-medium text-ink">{{ $setting->label }}</span>
                @if ($setting->description)<span class="mt-0.5 block text-[11.5px] text-muted">{{ $setting->description }}</span>@endif
                <span class="mt-0.5 block font-mono text-[10px] text-muted">{{ $setting->key }}</span>
              </span>
            </label>
          @else
            <div class="flex items-center justify-between gap-2">
              <label class="label !mb-0" for="setting-{{ $setting->id }}">{{ $setting->label }}</label>
              <span class="font-mono text-[10px] text-muted">{{ $setting->key }}</span>
            </div>
            @if ($setting->type === 'textarea')
              <textarea id="setting-{{ $setting->id }}" name="settings[{{ $setting->key }}]" rows="3" class="textarea">{{ old('settings.'.$setting->key, $setting->value) }}</textarea>
            @elseif ($setting->type === 'json')
              <textarea id="setting-{{ $setting->id }}" name="settings[{{ $setting->key }}]" rows="6" class="textarea font-mono text-[11px]" spellcheck="false">{{ old('settings.'.$setting->key, $setting->value) }}</textarea>
            @elseif ($setting->type === 'integer')
              <input id="setting-{{ $setting->id }}" name="settings[{{ $setting->key }}]" type="number" value="{{ old('settings.'.$setting->key, $setting->value) }}" class="input">
            @elseif ($setting->type === 'secret')
              <input id="setting-{{ $setting->id }}" name="settings[{{ $setting->key }}]" type="password" value="" class="input font-mono" placeholder="{{ $setting->value ? 'Stored — leave blank to keep' : 'Not set' }}" autocomplete="new-password">
            @else
              <input id="setting-{{ $setting->id }}" name="settings[{{ $setting->key }}]" type="text" value="{{ old('settings.'.$setting->key, $setting->value) }}" class="input">
            @endif
            @if ($setting->description)<p class="hint">{{ $setting->description }}</p>@endif
          @endif
          @error('settings.'.$setting->key)<p class="error-text mt-1.5">{{ $message }}</p>@enderror
        </div>
      @empty
        <p class="text-[12.5px] text-muted">No settings in this group yet.</p>
      @endforelse
    </div>

    @if ($settings->isNotEmpty())
      <div class="flex items-center justify-end border-t border-line px-4 py-3 sm:px-5">
        <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="save" class="size-3.5"></i>Save {{ ucfirst($active) }} settings</button>
      </div>
    @endif
  </form>

  <details class="card">
    <summary class="flex cursor-pointer items-center gap-2 px-4 py-3.5 text-[13px] font-medium text-ink sm:px-5">
      <i data-lucide="plus" class="size-4 text-muted"></i>Add a custom setting
    </summary>
    <form method="POST" action="{{ route('admin.settings.store') }}" class="border-t border-line">
      @csrf
      <div class="card-body grid gap-4 sm:grid-cols-2">
        <div>
          <label class="label" for="new-key">Key</label>
          <input id="new-key" name="key" type="text" value="{{ old('key') }}" class="input font-mono" placeholder="feature.flag" required>
        </div>
        <div>
          <label class="label" for="new-label">Label</label>
          <input id="new-label" name="label" type="text" value="{{ old('label') }}" class="input" placeholder="Feature flag" required>
        </div>
        <div>
          <label class="label" for="new-group">Group</label>
          <input id="new-group" name="group" type="text" value="{{ old('group', $active) }}" class="input" placeholder="general" required>
        </div>
        <div>
          <label class="label" for="new-type">Type</label>
          <select id="new-type" name="type" class="select">
            <option value="text">Text</option>
            <option value="textarea">Textarea</option>
            <option value="boolean">Boolean</option>
            <option value="integer">Integer</option>
            <option value="json">JSON</option>
            <option value="secret">Secret (write-only)</option>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="label" for="new-value">Value</label>
          <input id="new-value" name="value" type="text" value="{{ old('value') }}" class="input">
        </div>
        <div class="sm:col-span-2">
          <label class="label" for="new-description">Description</label>
          <input id="new-description" name="description" type="text" value="{{ old('description') }}" class="input">
        </div>
      </div>
      <div class="flex items-center justify-end border-t border-line px-4 py-3 sm:px-5">
        <button type="submit" class="btn btn-secondary btn-sm">Create setting</button>
      </div>
    </form>
  </details>

  @if ($settings->isNotEmpty())
    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Remove settings</h2>
          <p class="card-sub">Deleting a setting may affect templates that read it.</p>
        </div>
      </div>
      <div class="panel-divide">
        @foreach ($settings as $setting)
          <form method="POST" action="{{ route('admin.settings.destroy', $setting) }}" class="flex items-center justify-between gap-3 px-4 py-2.5 sm:px-5" data-confirm="Delete setting “{{ $setting->key }}”?">
            @csrf
            @method('DELETE')
            <span class="truncate font-mono text-[11px] text-sub">{{ $setting->key }}</span>
            <button type="submit" class="btn btn-ghost btn-icon !size-7 !text-danger" aria-label="Delete {{ $setting->key }}"><i data-lucide="trash-2" class="size-3.5"></i></button>
          </form>
        @endforeach
      </div>
    </section>
  @endif
@endsection
