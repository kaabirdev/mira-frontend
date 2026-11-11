@extends('layouts.admin', ['adminTitle' => 'Audit log'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Audit log</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Every administrator write is recorded with an action, actor, IP address and user agent.</p>
    </div>
  </div>

  <section class="card">
    <form method="GET" action="{{ route('admin.audit.index') }}" class="flex flex-col gap-2 border-b border-line p-4 sm:flex-row sm:items-center sm:px-5">
      <div class="relative flex-1">
        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted"></i>
        <input type="search" name="q" value="{{ request('q') }}" class="input pl-9" placeholder="Search description, action or IP…" aria-label="Search audit log">
      </div>
      <select name="action" class="select sm:w-56" aria-label="Filter by action">
        <option value="">All actions</option>
        @foreach ($actions as $action)
          <option value="{{ $action }}" @selected(request('action') === $action)>{{ $action }}</option>
        @endforeach
      </select>
      <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
      @if (request('q') || request('action'))
        <a href="{{ route('admin.audit.index') }}" class="btn btn-ghost btn-sm">Reset</a>
      @endif
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">When</th>
            <th scope="col">Action</th>
            <th scope="col">Description</th>
            <th scope="col">Administrator</th>
            <th scope="col">Source</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($logs as $log)
            <tr>
              <td class="whitespace-nowrap">
                <span class="text-[11.5px] text-sub">{{ $log->created_at?->format('M j, Y') }}</span>
                <p class="mt-0.5 font-mono text-[10.5px] text-muted">{{ $log->created_at?->format('H:i:s') }}</p>
              </td>
              <td><span class="badge badge-outline font-mono">{{ $log->action }}</span></td>
              <td class="max-w-[420px] text-[12px] text-sub">{{ $log->description }}</td>
              <td>
                <div class="cell-main text-[12.5px]">{{ $log->admin?->name ?? 'System' }}</div>
                <p class="mt-0.5 text-[10.5px] text-muted">{{ $log->admin?->email ?? '—' }}</p>
              </td>
              <td>
                <span class="font-mono text-[11px] text-sub">{{ $log->ip_address ?: '—' }}</span>
                @if ($log->user_agent)
                  <p class="mt-0.5 max-w-[220px] truncate text-[10px] text-muted" title="{{ $log->user_agent }}">{{ $log->user_agent }}</p>
                @endif
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="5">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="scroll-text" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No activity found</p>
                  <p class="mt-1 text-[12px] text-muted">Adjust the filters or make a change in the admin panel.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    {{ $logs->links() }}
  </section>
@endsection
