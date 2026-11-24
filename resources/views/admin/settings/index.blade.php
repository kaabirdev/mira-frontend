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

  @if ($active === 'oauth')
    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Set up Google &amp; GitHub sign-in</h2>
          <p class="card-sub">The buttons stay visible. These credentials decide whether the handshake completes.</p>
        </div>
        <span class="badge badge-neutral">OAuth</span>
      </div>
      <div class="card-body space-y-5 text-[13px] leading-relaxed text-sub">
        <div class="grid gap-3 sm:grid-cols-2">
          @foreach ($oauthProviders as $provider => $oauth)
            <div class="rounded-lg border border-line p-4">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="font-semibold text-ink">{{ $oauth['label'] }}</p>
                @if ($oauth['enabled'] && $oauth['configured'])
                  <span class="badge badge-success">Enabled</span>
                @elseif ($oauth['configured'])
                  <span class="badge badge-warning">Configured, switched off</span>
                @else
                  <span class="badge badge-neutral">Not configured</span>
                @endif
              </div>

              <p class="mt-3 text-[10px] font-semibold uppercase tracking-wider text-muted">Callback URL</p>
              <div class="mt-1 flex items-start gap-2">
                <code id="oauth-callback-{{ $provider }}" class="inline-code min-w-0 flex-1 break-all">{{ $oauth['callback'] }}</code>
                <button type="button" class="btn btn-ghost btn-icon !size-7 shrink-0" data-copy-target="#oauth-callback-{{ $provider }}" aria-label="Copy {{ $oauth['label'] }} callback URL"><i data-lucide="copy" class="size-3.5"></i></button>
              </div>

              @if ($oauth['enabled'] && $oauth['configured'] && empty($oauth['issues']) && empty($oauth['host_warning']))
                <a href="{{ $oauth['start_url'] }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm mt-3"><i data-lucide="external-link" class="size-3.5"></i>Test {{ $oauth['label'] }} sign-in</a>
              @endif

              @foreach ($oauth['issues'] as $message)
                <p class="mt-3 flex items-start gap-2 rounded-md border border-danger/30 bg-danger-soft px-2.5 py-2 text-[11px] leading-relaxed text-sub"><i data-lucide="circle-alert" class="mt-0.5 size-3.5 shrink-0 text-danger"></i><span>{{ $message }}</span></p>
              @endforeach

              @if ($oauth['host_warning'])
                <p class="mt-3 flex items-start gap-2 rounded-md border border-warning/30 bg-warning-soft px-2.5 py-2 text-[11px] leading-relaxed text-sub"><i data-lucide="triangle-alert" class="mt-0.5 size-3.5 shrink-0 text-warning"></i><span>{{ $oauth['host_warning'] }}</span></p>
              @endif
            </div>
          @endforeach
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
          <div class="rounded-lg border border-line p-4">
            <p class="font-semibold text-ink">Google credentials</p>
            <ol class="mt-2 list-decimal space-y-1.5 pl-5 text-[12px]">
              <li>Open Google Cloud Console → APIs &amp; Services → Credentials and create an OAuth client ID of type <span class="font-medium text-ink">Web application</span>.</li>
              <li>Under <span class="font-medium text-ink">Authorized redirect URIs</span>, add the Google callback above exactly.</li>
              <li>Copy the <span class="font-medium text-ink">Client ID</span> (ends with <code class="inline-code">.apps.googleusercontent.com</code>) and the <span class="font-medium text-ink">Client secret</span> (starts with <code class="inline-code">GOCSPX-</code>).</li>
              <li>Paste them into the fields above, tick <span class="font-medium text-ink">Enable Google sign-in</span>, and save.</li>
            </ol>
            <p class="mt-2 text-[11px] text-muted">Google can take five minutes to a few hours to accept a new redirect URI. The secret is shown only once, so copy it before closing the dialog.</p>
            <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener" class="link mt-2 inline-block text-[12px]">Open Google credentials</a>
          </div>

          <div class="rounded-lg border border-line p-4">
            <p class="font-semibold text-ink">GitHub credentials</p>
            <ol class="mt-2 list-decimal space-y-1.5 pl-5 text-[12px]">
              <li>Open GitHub → Settings → Developer settings → OAuth Apps → <span class="font-medium text-ink">New OAuth App</span>.</li>
              <li>Set <span class="font-medium text-ink">Homepage URL</span> to <code class="inline-code">{{ $publicUrl }}</code>.</li>
              <li>Set <span class="font-medium text-ink">Authorization callback URL</span> to the GitHub callback above exactly.</li>
              <li>Generate a client secret, paste the Client ID and secret above, tick <span class="font-medium text-ink">Enable GitHub sign-in</span>, and save.</li>
            </ol>
            <p class="mt-2 text-[11px] text-muted">GitHub lets you edit the callback later. If you change the hostname, update this field and the provider console together.</p>
            <a href="https://github.com/settings/developers" target="_blank" rel="noopener" class="link mt-2 inline-block text-[12px]">Open GitHub OAuth Apps</a>
          </div>
        </div>

        <div class="rounded-lg border border-info/30 bg-info-soft px-3.5 py-3 text-[12px] leading-relaxed">
          <p class="flex items-start gap-2"><i data-lucide="info" class="mt-0.5 size-3.5 shrink-0 text-info"></i><span><span class="font-semibold text-ink">Testing on localhost.</span> Google only accepts plain HTTP for <code class="inline-code">localhost</code> and <code class="inline-code">127.0.0.1</code>. A custom name such as <code class="inline-code">mira.localhost</code> or <code class="inline-code">mira.test</code> is rejected by Google. For local OAuth, browse Mira at <code class="inline-code">http://localhost/mira</code> (or <code class="inline-code">http://127.0.0.1/mira</code>), set <code class="inline-code">APP_URL</code> to that same URL, then register the callback shown above. GitHub accepts custom local hosts, but its callback must match exactly too.</span></p>
        </div>

        <div class="overflow-x-auto">
          <p class="mb-2 text-[10px] font-semibold uppercase tracking-wider text-muted">Common provider errors</p>
          <table class="w-full text-left text-[12px]">
            <thead class="border-b border-line text-[10px] uppercase tracking-[0.1em] text-muted">
              <tr><th class="py-2 pr-3">Error</th><th class="py-2 pr-3">Usually means</th><th class="py-2">Fix</th></tr>
            </thead>
            <tbody class="divide-y divide-line">
              <tr><td class="py-2 pr-3 font-mono text-[10.5px] text-ink">invalid_client</td><td class="py-2 pr-3">The client ID is wrong, often because the secret was pasted into the ID field.</td><td class="py-2">Google IDs end with <code class="inline-code">.apps.googleusercontent.com</code>; secrets start with <code class="inline-code">GOCSPX-</code>.</td></tr>
              <tr><td class="py-2 pr-3 font-mono text-[10.5px] text-ink">redirect_uri_mismatch</td><td class="py-2 pr-3">The callback in the provider console differs from the one above.</td><td class="py-2">Match scheme, host, port and path exactly. Copy the URL with the button.</td></tr>
              <tr><td class="py-2 pr-3 font-mono text-[10.5px] text-ink">invalid_request</td><td class="py-2 pr-3">Google rejected a non-public host such as <code class="inline-code">mira.localhost</code> or <code class="inline-code">mira.test</code>.</td><td class="py-2">Use <code class="inline-code">localhost</code> / <code class="inline-code">127.0.0.1</code> locally, or a real HTTPS domain.</td></tr>
              <tr><td class="py-2 pr-3 font-mono text-[10.5px] text-ink">Not configured yet</td><td class="py-2 pr-3">The client ID or secret is missing, or the provider is switched off.</td><td class="py-2">Save both values and tick the enable box.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  @endif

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
