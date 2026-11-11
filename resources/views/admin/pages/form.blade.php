@extends('layouts.admin', ['adminTitle' => $page->exists ? 'Edit page' : 'New page'])

@php
  $editing = $page->exists;
  $action = $editing ? route('admin.pages.update', $page) : route('admin.pages.store');
@endphp

@section('content')
  <div class="page-header">
    <div>
      <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.pages.index') }}" class="btn btn-ghost btn-icon !size-8" aria-label="Back to pages"><i data-lucide="arrow-left" class="size-4"></i></a>
        <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">{{ $editing ? $page->name : 'New page' }}</h1>
        @if ($editing)
          @if ($page->is_published)
            <span class="badge badge-success"><span class="dot"></span>Published</span>
          @else
            <span class="badge badge-neutral"><span class="dot"></span>Draft</span>
          @endif
        @endif
      </div>
      <p class="mt-1.5 text-[13.5px] text-muted">
        @if ($editing)
          <span class="font-mono">/{{ ltrim($page->path, '/') }}</span> · last edited {{ $page->updated_at?->diffForHumans() ?? 'now' }}
        @else
          Create a page, choose its handle and control how it appears in search.
        @endif
      </p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      @if ($editing)
        <a href="{{ route('admin.pages.preview', $page) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><i data-lucide="external-link" class="size-3.5"></i>Preview</a>
        <form method="POST" action="{{ route('admin.pages.toggle', $page) }}">
          @csrf
          <button type="submit" class="btn btn-secondary btn-sm"><i data-lucide="{{ $page->is_published ? 'eye-off' : 'eye' }}" class="size-3.5"></i>{{ $page->is_published ? 'Unpublish' : 'Publish' }}</button>
        </form>
      @endif
      <button type="submit" form="page-form" class="btn btn-primary btn-sm"><i data-lucide="save" class="size-3.5"></i>{{ $editing ? 'Save changes' : 'Create page' }}</button>
    </div>
  </div>

  <form id="page-form" method="POST" action="{{ $action }}" class="grid gap-5 xl:grid-cols-[1.25fr_0.75fr]">
    @csrf
    @if ($editing)
      @method('PUT')
    @endif

    <div class="space-y-5">
      <section class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">Page</h2>
            <p class="card-sub">The internal key, public handle and template.</p>
          </div>
        </div>
        <div class="card-body grid gap-4 sm:grid-cols-2">
          <div>
            <label class="label" for="key">Page key</label>
            <input id="key" name="key" type="text" value="{{ old('key', $page->key) }}" class="input font-mono @error('key') border-danger @enderror" placeholder="pricing" required pattern="[A-Za-z0-9_-]+">
            <p class="hint">Used by menus and templates. Letters, numbers, dashes.</p>
            @error('key')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
          <div>
            <label class="label" for="name">Internal name</label>
            <input id="name" name="name" type="text" value="{{ old('name', $page->name) }}" class="input @error('name') border-danger @enderror" placeholder="Pricing" required>
            @error('name')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
          <div>
            <label class="label" for="path">URL handle</label>
            <div class="flex items-center gap-0 rounded-lg border border-line bg-surface focus-within:border-primary">
              <span class="pl-3 font-mono text-[12px] text-muted">{{ rtrim(config('app.url'), '/') }}/</span>
              <input id="path" name="path" type="text" value="{{ old('path', $page->path) }}" class="input border-0 bg-transparent pl-0 focus:ring-0 @error('path') border-danger @enderror" placeholder="pricing">
            </div>
            <p class="hint">Leave empty only for the home page. Changing this creates a 301 redirect from the old handle.</p>
            @error('path')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
          <div>
            <label class="label" for="template">Template</label>
            <select id="template" name="template" class="select @error('template') border-danger @enderror">
              @foreach ($templates as $value => $label)
                <option value="{{ $value }}" @selected(old('template', $page->template) === $value)>{{ $label }}</option>
              @endforeach
            </select>
            @error('template')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
          <div class="sm:col-span-2">
            <label class="label" for="title">Page title</label>
            <input id="title" name="title" type="text" value="{{ old('title', $page->title) }}" class="input @error('title') border-danger @enderror" placeholder="Simple pricing that starts at zero" required>
            @error('title')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
          <div>
            <label class="label" for="eyebrow">Eyebrow</label>
            <input id="eyebrow" name="eyebrow" type="text" value="{{ old('eyebrow', $page->eyebrow) }}" class="input" placeholder="Optional label above the title">
          </div>
          <div>
            <label class="label" for="sort">Sort order</label>
            <input id="sort" name="sort" type="number" min="0" value="{{ old('sort', $page->sort ?? 0) }}" class="input">
          </div>
          <div class="sm:col-span-2">
            <label class="label" for="excerpt">Excerpt</label>
            <textarea id="excerpt" name="excerpt" rows="2" class="textarea @error('excerpt') border-danger @enderror" placeholder="Short summary used on the page and as the default meta description.">{{ old('excerpt', $page->excerpt) }}</textarea>
            @error('excerpt')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
        </div>
      </section>

      <section class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">Content</h2>
            <p class="card-sub">HTML rendered inside the standard page template. Leave empty for pages with a custom template.</p>
          </div>
        </div>
        <div class="card-body">
          <label class="sr-only" for="content">Page content</label>
          <textarea id="content" name="content" rows="16" class="textarea font-mono text-[12px] leading-relaxed @error('content') border-danger @enderror" spellcheck="false" placeholder="<p>Your page content…</p>">{{ old('content', $page->content) }}</textarea>
          @error('content')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          <p class="hint">Tip: use the existing card classes, e.g. <code class="font-mono">&lt;div class="card"&gt;&lt;div class="card-body"&gt;…&lt;/div&gt;&lt;/div&gt;</code>.</p>
        </div>
      </section>
    </div>

    <div class="space-y-5">
      <section class="card">
        <div class="card-header">
          <h2 class="card-title">Publishing</h2>
        </div>
        <div class="card-body space-y-3">
          <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
            <input type="checkbox" name="is_published" value="1" class="checkbox mt-0.5" @checked(old('is_published', $page->is_published))>
            <span><span class="font-medium text-ink">Published</span><br>Visible on the public site.</span>
          </label>
          <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
            <input type="checkbox" name="is_home" value="1" class="checkbox mt-0.5" @checked(old('is_home', $page->is_home))>
            <span><span class="font-medium text-ink">Use as home page</span><br>Forces the handle to <span class="font-mono">/</span>.</span>
          </label>
          <label class="flex items-start gap-2.5 text-[12.5px] text-sub">
            <input type="checkbox" name="in_sitemap" value="1" class="checkbox mt-0.5" @checked(old('in_sitemap', $page->in_sitemap))>
            <span><span class="font-medium text-ink">Include in sitemap</span><br>Only indexable pages are listed.</span>
          </label>
        </div>
      </section>

      <section class="card" id="seo">
        <div class="card-header">
          <div>
            <h2 class="card-title">Search engine optimisation</h2>
            <p class="card-sub">Overrides for this page. Empty fields use global defaults.</p>
          </div>
        </div>
        <div class="card-body space-y-4">
          <div>
            <label class="label" for="seo_title">SEO title</label>
            <input id="seo_title" name="seo_title" type="text" value="{{ old('seo_title', $page->seo_title) }}" class="input @error('seo_title') border-danger @enderror" placeholder="Aim for 30–60 characters">
            @error('seo_title')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
          <div>
            <label class="label" for="seo_description">Meta description</label>
            <textarea id="seo_description" name="seo_description" rows="3" class="textarea @error('seo_description') border-danger @enderror" placeholder="Aim for 70–160 characters.">{{ old('seo_description', $page->seo_description) }}</textarea>
            @error('seo_description')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
          <div>
            <label class="label" for="focus_keyword">Focus keyword</label>
            <input id="focus_keyword" name="focus_keyword" type="text" value="{{ old('focus_keyword', $page->focus_keyword) }}" class="input" placeholder="push notifications">
          </div>
          <div>
            <label class="label" for="seo_keywords">Keywords</label>
            <input id="seo_keywords" name="seo_keywords" type="text" value="{{ old('seo_keywords', $page->seo_keywords) }}" class="input" placeholder="comma, separated, keywords">
          </div>
          <div>
            <label class="label" for="canonical_url">Canonical URL</label>
            <input id="canonical_url" name="canonical_url" type="url" value="{{ old('canonical_url', $page->canonical_url) }}" class="input @error('canonical_url') border-danger @enderror" placeholder="https://example.com/pricing">
            @error('canonical_url')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label class="label" for="robots">Robots</label>
              <select id="robots" name="robots" class="select">
                @foreach (['index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow'] as $option)
                  <option value="{{ $option }}" @selected(old('robots', $page->robots) === $option)>{{ $option }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label class="label" for="twitter_card">Twitter card</label>
              <select id="twitter_card" name="twitter_card" class="select">
                <option value="summary_large_image" @selected(old('twitter_card', $page->twitter_card) === 'summary_large_image')>Large image</option>
                <option value="summary" @selected(old('twitter_card', $page->twitter_card) === 'summary')>Summary</option>
              </select>
            </div>
          </div>
          <div>
            <label class="label" for="og_title">Social title</label>
            <input id="og_title" name="og_title" type="text" value="{{ old('og_title', $page->og_title) }}" class="input" placeholder="Defaults to the SEO title">
          </div>
          <div>
            <label class="label" for="og_description">Social description</label>
            <textarea id="og_description" name="og_description" rows="2" class="textarea">{{ old('og_description', $page->og_description) }}</textarea>
          </div>
          <div>
            <label class="label" for="og_image">Social image URL</label>
            <input id="og_image" name="og_image" type="text" value="{{ old('og_image', $page->og_image) }}" class="input" placeholder="https://example.com/og.png">
            <p class="hint">1200×630 recommended. Falls back to the global image.</p>
          </div>
          <div>
            <label class="label" for="schema_json">Structured data (JSON-LD)</label>
            <textarea id="schema_json" name="schema_json" rows="6" class="textarea font-mono text-[11px] @error('schema_json') border-danger @enderror" spellcheck="false" placeholder='{"@@context":"https://schema.org","@type":"WebPage"}'>{{ old('schema_json', $page->schema_json) }}</textarea>
            @error('schema_json')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
        </div>
      </section>

      @if ($editing && ! $page->is_home && ! $page->is_system)
        <section class="card border-danger/30">
          <div class="card-header">
            <div>
              <h2 class="card-title text-danger">Delete page</h2>
              <p class="card-sub">This cannot be undone. Existing links will return 404 unless a redirect exists.</p>
            </div>
          </div>
          <div class="card-body">
            <button type="submit" form="delete-page-form" class="btn btn-danger btn-sm"><i data-lucide="trash-2" class="size-3.5"></i>Delete page</button>
          </div>
        </section>
      @endif
    </div>
  </form>

  @if ($editing && ! $page->is_home && ! $page->is_system)
    <form id="delete-page-form" method="POST" action="{{ route('admin.pages.destroy', $page) }}" class="hidden" data-confirm="Delete “{{ $page->name }}”? This cannot be undone.">
      @csrf
      @method('DELETE')
    </form>
  @endif
@endsection
