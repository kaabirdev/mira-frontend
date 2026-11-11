@extends('layouts.admin', ['adminTitle' => $template->exists ? 'Edit email template' : 'New email template'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">{{ $template->exists ? 'Edit email template' : 'New email template' }}</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">
        @if ($template->exists)
          <span class="font-mono">{{ $template->key }}</span> · {{ $template->is_system ? 'system template' : 'custom template' }}
        @else
          Templates store HTML. Keep the layout email-safe and test before enabling.
        @endif
      </p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="{{ route('admin.emails.index') }}" class="btn btn-ghost btn-sm"><i data-lucide="arrow-left" class="size-3.5"></i>All templates</a>
      @if ($template->exists)
        <a href="{{ route('admin.emails.preview', $template) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><i data-lucide="eye" class="size-3.5"></i>Preview</a>
      @endif
    </div>
  </div>

  <form method="POST" action="{{ $template->exists ? route('admin.emails.update', $template) : route('admin.emails.store') }}">
    @csrf
    @if ($template->exists)
      @method('PUT')
    @endif

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
      <section class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">Content</h2>
            <p class="card-sub">Subject and HTML body sent to the recipient.</p>
          </div>
        </div>
        <div class="card-body space-y-5">
          <div>
            <label class="label" for="subject">Subject</label>
            <input id="subject" name="subject" type="text" value="{{ old('subject', $template->subject) }}" class="input @error('subject') border-danger @enderror" placeholder="Welcome to @{{ app_name }}" required>
            @error('subject')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>

          <div>
            <div class="flex flex-wrap items-center justify-between gap-2">
              <label class="label !mb-0" for="body">HTML body</label>
              <span class="font-mono text-[10px] text-muted">Variables are HTML-escaped before sending</span>
            </div>
            <textarea id="body" name="body" rows="20" class="textarea mt-1.5 font-mono text-[11.5px] leading-relaxed @error('body') border-danger @enderror" spellcheck="false" required>{{ old('body', $template->body) }}</textarea>
            @error('body')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
            <p class="hint">If the body has no <span class="font-mono">&lt;html&gt;</span> tag, Mira wraps it in the branded layout automatically. Inline styles are recommended.</p>
          </div>

          <div>
            <label class="label" for="description">Internal description</label>
            <input id="description" name="description" type="text" value="{{ old('description', $template->description) }}" class="input" placeholder="When this email is sent">
            @error('description')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>

          <div>
            <label class="label" for="variables">Variables</label>
            <input id="variables" name="variables" type="text" value="{{ old('variables', implode(', ', $template->variablesList())) }}" class="input font-mono text-[12px]" placeholder="name, email, action_url">
            <p class="hint">Comma or newline separated. Use them as <span class="font-mono">@{{ name }}</span>.</p>
          </div>

          <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">Always available</p>
            <div class="mt-2 flex flex-wrap gap-1.5 font-mono text-[10.5px] text-sub">
              @foreach (['app_name', 'company', 'support_email', 'app_url', 'dashboard_url', 'docs_url', 'year'] as $variable)
                <span class="rounded border border-line bg-surface px-1.5 py-0.5">&lbrace;&lbrace; {{ $variable }} &rbrace;&rbrace;</span>
              @endforeach
            </div>
          </div>
        </div>
        <div class="flex items-center justify-end gap-2 border-t border-line px-5 py-3">
          <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="save" class="size-3.5"></i>{{ $template->exists ? 'Save template' : 'Create template' }}</button>
        </div>
      </section>

      <div class="space-y-4">
        <section class="card">
          <div class="card-header">
            <h2 class="card-title">Settings</h2>
          </div>
          <div class="card-body space-y-4">
            <div>
              <label class="label" for="key">Key</label>
              <input id="key" name="key" type="text" value="{{ old('key', $template->key) }}" class="input font-mono @error('key') border-danger @enderror" placeholder="welcome" required pattern="[A-Za-z0-9_-]+">
              <p class="hint">Letters, digits, dashes and underscores. Used in code.</p>
              @error('key')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
            </div>
            <div>
              <label class="label" for="name">Name</label>
              <input id="name" name="name" type="text" value="{{ old('name', $template->name) }}" class="input @error('name') border-danger @enderror" placeholder="Welcome email" required>
              @error('name')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
            </div>
            <div>
              <label class="label" for="category">Category</label>
              <select id="category" name="category" class="select">
                @foreach ($categories as $category)
                  <option value="{{ $category }}" @selected(old('category', $template->category) === $category)>{{ ucfirst($category) }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label class="label" for="locale">Locale</label>
              <input id="locale" name="locale" type="text" value="{{ old('locale', $template->locale ?: 'en') }}" class="input font-mono" maxlength="10">
            </div>
            <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
              <input type="checkbox" name="is_enabled" value="1" class="checkbox mt-0.5" @checked(old('is_enabled', $template->is_enabled ?? true))>
              <span><span class="font-medium text-ink">Enabled</span><span class="mt-0.5 block text-[11.5px] text-muted">Disabled templates are skipped and the application falls back to its built-in behaviour where one exists.</span></span>
            </label>
          </div>
        </section>

        @if ($template->exists)
          <p class="rounded-lg border border-line bg-sunken/50 px-3.5 py-3 text-[11.5px] leading-relaxed text-muted">
            Created {{ $template->created_at?->diffForHumans() }} · updated {{ $template->updated_at?->diffForHumans() }}.
            @if ($template->is_system)
              System templates cannot be deleted; disable one instead.
            @endif
          </p>
        @endif
      </div>
    </div>
  </form>

  @if ($template->exists)
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
      <div></div>
      <div class="space-y-4">
        <section class="card">
          <div class="card-header">
            <div>
              <h2 class="card-title">Send a test</h2>
              <p class="card-sub">Uses sample values from the template.</p>
            </div>
          </div>
          <form method="POST" action="{{ route('admin.emails.test', $template) }}" class="card-body space-y-3">
            @csrf
            <div>
              <label class="label" for="test-email">Recipient</label>
              <input id="test-email" name="email" type="email" value="{{ auth('admin')->user()?->email }}" class="input" required>
              @error('email')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-secondary btn-sm w-full"><i data-lucide="send" class="size-3.5"></i>Send test email</button>
            <p class="hint">With <span class="font-mono">MAIL_MAILER=log</span> the message is written to <span class="font-mono">storage/logs/laravel.log</span>.</p>
          </form>
        </section>

        @if (! $template->is_system)
          <section class="card">
            <div class="card-body">
              <form method="POST" action="{{ route('admin.emails.destroy', $template) }}" data-confirm="Delete email template {{ $template->key }}?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-ghost btn-sm w-full !text-danger"><i data-lucide="trash-2" class="size-3.5"></i>Delete template</button>
              </form>
            </div>
          </section>
        @endif
      </div>
    </div>
  @endif
@endsection
