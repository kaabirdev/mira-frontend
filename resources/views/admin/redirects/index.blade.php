@extends('layouts.admin', ['adminTitle' => 'Redirects'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Redirects</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">301s are created automatically when a page handle changes. Add manual rules for campaigns and legacy URLs.</p>
    </div>
  </div>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Add a redirect</h2>
        <p class="card-sub">Paths are stored without a leading slash.</p>
      </div>
    </div>
    <form method="POST" action="{{ route('admin.redirects.store') }}" class="card-body grid gap-3 sm:grid-cols-[1fr_1fr_auto_auto]">
      @csrf
      <div>
        <label class="label" for="new-from">From path</label>
        <input id="new-from" name="from_path" type="text" value="{{ old('from_path') }}" class="input font-mono @error('from_path') border-danger @enderror" placeholder="old-pricing" required>
        @error('from_path')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div>
        <label class="label" for="new-to">To path or URL</label>
        <input id="new-to" name="to_path" type="text" value="{{ old('to_path') }}" class="input font-mono @error('to_path') border-danger @enderror" placeholder="pricing" required>
        @error('to_path')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
      </div>
      <div>
        <label class="label" for="new-code">Code</label>
        <select id="new-code" name="status_code" class="select">
          @foreach ([301, 302, 307, 308] as $code)
            <option value="{{ $code }}" @selected(old('status_code', 301) == $code)>{{ $code }}</option>
          @endforeach
        </select>
      </div>
      <div class="flex items-end gap-2">
        <label class="flex items-center gap-2 pb-2.5 text-[12px] text-sub">
          <input type="checkbox" name="is_active" value="1" class="checkbox" @checked(old('is_active', true))>Active
        </label>
        <button type="submit" class="btn btn-primary btn-sm">Add</button>
      </div>
      <div class="sm:col-span-4">
        <label class="label" for="new-note">Note</label>
        <input id="new-note" name="note" type="text" value="{{ old('note') }}" class="input" placeholder="Optional context for the team">
      </div>
    </form>
  </section>

  <section class="card">
    <form method="GET" action="{{ route('admin.redirects.index') }}" class="flex gap-2 border-b border-line p-4 sm:px-5">
      <div class="relative flex-1">
        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted"></i>
        <input type="search" name="q" value="{{ request('q') }}" class="input pl-9" placeholder="Search paths…" aria-label="Search redirects">
      </div>
      <button type="submit" class="btn btn-secondary btn-sm">Search</button>
      @if (request('q'))<a href="{{ route('admin.redirects.index') }}" class="btn btn-ghost btn-sm">Reset</a>@endif
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">From</th>
            <th scope="col">To</th>
            <th scope="col">Code</th>
            <th scope="col">Active</th>
            <th scope="col">Hits</th>
            <th scope="col" class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($redirects as $redirect)
            @php($formId = 'redirect-'.$redirect->id)
            <form id="{{ $formId }}" method="POST" action="{{ route('admin.redirects.update', $redirect) }}">
              @csrf
              @method('PUT')
            </form>
            <tr>
              <td><input form="{{ $formId }}" name="from_path" type="text" value="{{ $redirect->from_path }}" class="input h-8 font-mono text-[11px]" aria-label="From path"></td>
              <td><input form="{{ $formId }}" name="to_path" type="text" value="{{ $redirect->to_path }}" class="input h-8 font-mono text-[11px]" aria-label="To path"></td>
              <td>
                <select form="{{ $formId }}" name="status_code" class="select select-sm font-mono" aria-label="Status code">
                  @foreach ([301, 302, 307, 308] as $code)
                    <option value="{{ $code }}" @selected((int) $redirect->status_code === $code)>{{ $code }}</option>
                  @endforeach
                </select>
              </td>
              <td>
                <input form="{{ $formId }}" type="checkbox" name="is_active" value="1" class="checkbox" @checked($redirect->is_active) aria-label="Active">
              </td>
              <td>
                <span class="font-mono text-[11.5px]">{{ number_format($redirect->hits) }}</span>
                <p class="mt-0.5 text-[10px] text-muted">{{ $redirect->last_hit_at?->diffForHumans() ?? 'never' }}</p>
              </td>
              <td>
                <div class="flex justify-end gap-1">
                  <button form="{{ $formId }}" type="submit" class="btn btn-secondary btn-sm !h-7 !px-2">Save</button>
                  <form method="POST" action="{{ route('admin.redirects.destroy', $redirect) }}" data-confirm="Delete redirect /{{ $redirect->from_path }}?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-ghost btn-icon !size-7 !text-danger" aria-label="Delete redirect"><i data-lucide="trash-2" class="size-3.5"></i></button>
                  </form>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="6">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="corner-up-right" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No redirects</p>
                  <p class="mt-1 text-[12px] text-muted">Rename a page handle and a 301 will appear here automatically.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    {{ $redirects->links() }}
  </section>
@endsection
