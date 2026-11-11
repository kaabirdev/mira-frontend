@extends('layouts.admin', ['adminTitle' => 'Navigation'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Navigation menus</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Header and footer links. Prefix a URL with <span class="font-mono">page:</span> to follow a page’s current handle.</p>
    </div>
    <a href="{{ route('admin.menus.create') }}" class="btn btn-primary btn-sm"><i data-lucide="plus" class="size-4"></i>New menu</a>
  </div>

  <section class="card">
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Menu</th>
            <th scope="col">Location</th>
            <th scope="col">Items</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($menus as $menu)
            <tr>
              <td>
                <a href="{{ route('admin.menus.edit', $menu) }}" class="cell-main hover:text-link">{{ $menu->name }}</a>
                <p class="mt-0.5 font-mono text-[10px] text-muted">{{ $menu->key }}</p>
              </td>
              <td><span class="badge badge-outline">{{ $menu->location }}</span></td>
              <td class="font-mono text-[12px]">{{ count($menu->items ?? []) }}</td>
              <td>
                @if ($menu->is_active)
                  <span class="badge badge-success"><span class="dot"></span>Active</span>
                @else
                  <span class="badge badge-neutral"><span class="dot"></span>Inactive</span>
                @endif
              </td>
              <td>
                <div class="flex justify-end gap-1">
                  <a href="{{ route('admin.menus.edit', $menu) }}" class="btn btn-secondary btn-sm !h-7 !px-2">Edit</a>
                  <form method="POST" action="{{ route('admin.menus.destroy', $menu) }}" data-confirm="Delete menu “{{ $menu->name }}”?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-ghost btn-icon !size-7 !text-danger" aria-label="Delete {{ $menu->name }}"><i data-lucide="trash-2" class="size-3.5"></i></button>
                  </form>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="5">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="menu" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No menus yet</p>
                  <a href="{{ route('admin.menus.create') }}" class="btn btn-primary btn-sm mt-4">Create a menu</a>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endsection
