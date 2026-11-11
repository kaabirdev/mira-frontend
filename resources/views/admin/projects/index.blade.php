@extends('layouts.admin', ['adminTitle' => 'Projects'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Projects</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Every customer workspace, its owner and resource counts. Disabling a project blocks API access.</p>
    </div>
  </div>

  <section class="card">
    <form method="GET" action="{{ route('admin.projects.index') }}" class="flex flex-col gap-2 border-b border-line p-4 sm:flex-row sm:items-center sm:px-5">
      <div class="relative flex-1">
        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted"></i>
        <input type="search" name="q" value="{{ request('q') }}" class="input pl-9" placeholder="Search by project name or slug…" aria-label="Search projects">
      </div>
      <button type="submit" class="btn btn-secondary btn-sm">Search</button>
      @if (request('q'))
        <a href="{{ route('admin.projects.index') }}" class="btn btn-ghost btn-sm">Reset</a>
      @endif
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Project</th>
            <th scope="col">Owner</th>
            <th scope="col">Environment</th>
            <th scope="col" class="text-right">Subscribers</th>
            <th scope="col" class="text-right">Notifications</th>
            <th scope="col" class="text-right">Keys</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($projects as $project)
            <tr>
              <td>
                <div class="flex items-center gap-2.5">
                  <span class="grid size-8 shrink-0 place-items-center rounded-md border border-line bg-sunken font-mono text-[10.5px] font-semibold text-sub">{{ $project->initials }}</span>
                  <div class="min-w-0">
                    <p class="cell-main truncate">{{ $project->name }}</p>
                    <p class="mt-0.5 font-mono text-[10px] text-muted">{{ $project->slug }}</p>
                  </div>
                </div>
              </td>
              <td>
                <div class="text-[12.5px] text-sub">{{ $project->user?->name ?? 'Unassigned' }}</div>
                <p class="mt-0.5 text-[10.5px] text-muted">{{ $project->user?->email ?? '—' }}</p>
              </td>
              <td><span class="badge badge-outline font-mono">{{ $project->environment }}</span></td>
              <td class="text-right font-mono text-[12px]">{{ number_format($project->subscribers_count) }}</td>
              <td class="text-right font-mono text-[12px]">{{ number_format($project->notifications_count) }}</td>
              <td class="text-right font-mono text-[12px]">{{ number_format($project->api_keys_count) }}</td>
              <td>
                @if ($project->is_active)
                  <span class="badge badge-success"><span class="dot"></span>Active</span>
                @else
                  <span class="badge badge-danger"><span class="dot"></span>Disabled</span>
                @endif
              </td>
              <td>
                <div class="flex justify-end">
                  <form method="POST" action="{{ route('admin.projects.toggle', $project) }}" data-confirm="{{ $project->is_active ? 'Disable' : 'Enable' }} project “{{ $project->name }}”?">
                    @csrf
                    <button type="submit" class="btn btn-secondary btn-sm !h-7 !px-2">
                      <i data-lucide="{{ $project->is_active ? 'power-off' : 'power' }}" class="size-3.5"></i>{{ $project->is_active ? 'Disable' : 'Enable' }}
                    </button>
                  </form>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="8">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="folder-kanban" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No projects found</p>
                  <p class="mt-1 text-[12px] text-muted">Adjust the search or create a project from the customer dashboard.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    {{ $projects->links() }}
  </section>
@endsection
