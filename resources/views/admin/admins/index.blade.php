@extends('layouts.admin', ['adminTitle' => 'Administrators'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Administrators</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Only super administrators can manage other admins. At least one super admin must remain.</p>
    </div>
    <a href="{{ route('admin.admins.create') }}" class="btn btn-primary btn-sm"><i data-lucide="user-plus" class="size-4"></i>New admin</a>
  </div>

  <section class="card">
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Administrator</th>
            <th scope="col">Role</th>
            <th scope="col">Status</th>
            <th scope="col">Last sign-in</th>
            <th scope="col">Actions</th>
            <th scope="col" class="text-right">Manage</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($admins as $admin)
            <tr>
              <td>
                <div class="cell-main">{{ $admin->name }}</div>
                <p class="mt-0.5 text-[10.5px] text-muted">{{ $admin->email }}</p>
              </td>
              <td>
                @if ($admin->isSuperAdmin())
                  <span class="badge badge-primary">Super admin</span>
                @else
                  <span class="badge badge-neutral">Admin</span>
                @endif
              </td>
              <td>
                @if ($admin->is_active)
                  <span class="badge badge-success"><span class="dot"></span>Active</span>
                @else
                  <span class="badge badge-danger"><span class="dot"></span>Disabled</span>
                @endif
              </td>
              <td class="text-[11.5px] text-muted">
                {{ $admin->last_login_at?->diffForHumans() ?? 'Never' }}
                @if ($admin->last_login_ip)
                  <p class="mt-0.5 font-mono text-[10px]">{{ $admin->last_login_ip }}</p>
                @endif
              </td>
              <td class="font-mono text-[11.5px] text-muted">{{ $admin->audit_logs_count }} events</td>
              <td>
                <div class="flex justify-end gap-1">
                  <a href="{{ route('admin.admins.edit', $admin) }}" class="btn btn-secondary btn-sm !h-7 !px-2">Edit</a>
                  @if ($admin->id !== auth('admin')->id())
                    <form method="POST" action="{{ route('admin.admins.destroy', $admin) }}" data-confirm="Delete administrator “{{ $admin->email }}”?">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-ghost btn-icon !size-7 !text-danger" aria-label="Delete {{ $admin->email }}"><i data-lucide="trash-2" class="size-3.5"></i></button>
                    </form>
                  @endif
                </div>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>
@endsection
