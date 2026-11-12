@extends('layouts.admin', ['adminTitle' => 'Pages'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Pages</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Edit public URLs, templates, publishing state and SEO metadata. Changing a handle creates a 301 redirect automatically.</p>
    </div>
    <a href="{{ route('admin.pages.create') }}" class="btn btn-primary btn-sm"><i data-lucide="plus" class="size-4"></i>New page</a>
  </div>

  <section class="card">
    <form method="GET" action="{{ route('admin.pages.index') }}" class="flex flex-col gap-2 border-b border-line p-4 sm:flex-row sm:items-center sm:px-5">
      <div class="relative flex-1">
        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted"></i>
        <input type="search" name="q" value="{{ request('q') }}" class="input pl-9" placeholder="Search by name, handle or key&hellip;" aria-label="Search pages">
      </div>
      <select name="status" class="select sm:w-44" aria-label="Filter by status">
        <option value="">All statuses</option>
        <option value="published" @selected(request('status') === 'published')>Published</option>
        <option value="draft" @selected(request('status') === 'draft')>Draft</option>
      </select>
      <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
      @if (request('q') || request('status'))
        <a href="{{ route('admin.pages.index') }}" class="btn btn-ghost btn-sm">Reset</a>
      @endif
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Page</th>
            <th scope="col">Handle</th>
            <th scope="col">Template</th>
            <th scope="col">SEO</th>
            <th scope="col">Status</th>
            <th scope="col">Updated</th>
            <th scope="col" class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($pages as $page)
            <tr>
              <td>
                <a href="{{ route('admin.pages.edit', $page) }}" class="cell-main hover:text-link">{{ $page->name }}</a>
                <p class="mt-0.5 font-mono text-[10px] text-muted">{{ $page->key }}</p>
              </td>
              <td>
                <span class="inline-flex items-center gap-1 rounded bg-sunken px-1.5 py-0.5 font-mono text-[11px] text-sub">/{{ ltrim($page->path, '/') }}</span>
                @if ($page->is_home)
                  <span class="ml-1 badge badge-primary">Home</span>
                @endif
              </td>
              <td><span class="badge badge-neutral">{{ $page->template }}</span></td>
              <td>
                @if ($page->seo_title && $page->seo_description)
                  <span class="badge badge-success"><span class="dot"></span>Complete</span>
                @else
                  <span class="badge badge-warning"><span class="dot"></span>Needs work</span>
                @endif
              </td>
              <td>
                @if ($page->is_published)
                  <span class="badge badge-success"><span class="dot"></span>Published</span>
                @else
                  <span class="badge badge-neutral"><span class="dot"></span>Draft</span>
                @endif
              </td>
              <td class="whitespace-nowrap text-[11.5px] text-muted">{{ $page->updated_at?->diffForHumans() }}</td>
              <td>
                <div class="flex justify-end gap-1">
                  <a href="{{ route('admin.pages.edit', $page) }}" class="btn btn-secondary btn-sm !h-7 !px-2">Edit</a>
                  <a href="{{ route('admin.pages.preview', $page) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-icon !size-7" aria-label="Preview {{ $page->name }}"><i data-lucide="external-link" class="size-3.5"></i></a>
                  <form method="POST" action="{{ route('admin.pages.toggle', $page) }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-icon !size-7" aria-label="{{ $page->is_published ? 'Unpublish' : 'Publish' }} {{ $page->name }}"><i data-lucide="{{ $page->is_published ? 'eye-off' : 'eye' }}" class="size-3.5"></i></button>
                  </form>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="7">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="files" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No pages found</p>
                  <p class="mt-1 text-[12px] text-muted">Adjust the filters or create a new page.</p>
                  <a href="{{ route('admin.pages.create') }}" class="btn btn-primary btn-sm mt-4"><i data-lucide="plus" class="size-4"></i>New page</a>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    {{ $pages->links() }}
  </section>
@endsection
