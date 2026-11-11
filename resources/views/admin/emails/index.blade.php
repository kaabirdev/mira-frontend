@extends('layouts.admin', ['adminTitle' => 'Email templates'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Email templates</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Edit every transactional email, preview it with sample data, and add your own templates. Wired templates fall back safely when disabled.</p>
    </div>
    <a href="{{ route('admin.emails.create') }}" class="btn btn-primary btn-sm"><i data-lucide="plus" class="size-3.5"></i>New template</a>
  </div>

  <div class="grid gap-3 sm:grid-cols-3">
    <div class="card p-4">
      <p class="text-[10px] uppercase tracking-wider text-muted">Templates</p>
      <p class="mt-1 font-mono text-[22px] font-semibold text-ink">{{ number_format($templates->count()) }}</p>
    </div>
    <div class="card p-4">
      <p class="text-[10px] uppercase tracking-wider text-muted">Enabled</p>
      <p class="mt-1 font-mono text-[22px] font-semibold text-success">{{ number_format($templates->where('is_enabled', true)->count()) }}</p>
    </div>
    <div class="card p-4">
      <p class="text-[10px] uppercase tracking-wider text-muted">Disabled</p>
      <p class="mt-1 font-mono text-[22px] font-semibold text-muted">{{ number_format($templates->where('is_enabled', false)->count()) }}</p>
    </div>
  </div>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">All templates</h2>
        <p class="card-sub">Variables use <span class="font-mono">@{{ name }}</span> syntax.</p>
      </div>
      <span class="badge badge-outline">{{ $categories->count() }} categories</span>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Template</th>
            <th scope="col">Category</th>
            <th scope="col">Subject</th>
            <th scope="col">Status</th>
            <th scope="col">Updated</th>
            <th scope="col" class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($templates as $template)
            <tr>
              <td>
                <p class="cell-main truncate">{{ $template->name }}</p>
                <p class="mt-0.5 font-mono text-[10px] text-muted">{{ $template->key }}</p>
              </td>
              <td><span class="badge badge-neutral">{{ $template->category }}</span></td>
              <td class="max-w-[280px] truncate text-[12px] text-sub">{{ $template->subject }}</td>
              <td>
                @if ($template->is_enabled)
                  <span class="badge badge-success"><span class="dot"></span>Enabled</span>
                @else
                  <span class="badge badge-neutral">Disabled</span>
                @endif
              </td>
              <td class="text-[11.5px] text-muted">{{ $template->updated_at?->diffForHumans() }}</td>
              <td>
                <div class="flex justify-end gap-1">
                  <a href="{{ route('admin.emails.preview', $template) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-icon !size-7" aria-label="Preview {{ $template->name }}" title="Preview"><i data-lucide="eye" class="size-3.5"></i></a>
                  <a href="{{ route('admin.emails.edit', $template) }}" class="btn btn-secondary btn-sm !h-7 !px-2">Edit</a>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="6">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="mail" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No email templates</p>
                  <p class="mt-1 text-[12px] text-muted">Create one or reseed the platform defaults.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Recent sends</h2>
        <p class="card-sub">Recorded by the template mailer. Transport failures are captured here.</p>
      </div>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Recipient</th>
            <th scope="col">Template</th>
            <th scope="col">Subject</th>
            <th scope="col">Status</th>
            <th scope="col">When</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($recentLogs as $log)
            <tr>
              <td class="font-mono text-[11px]">{{ $log->to_email }}</td>
              <td class="font-mono text-[10.5px] text-muted">{{ $log->template_key }}</td>
              <td class="max-w-[260px] truncate text-[12px] text-sub">{{ $log->subject }}</td>
              <td>
                @if ($log->status === 'sent')
                  <span class="badge badge-success">Sent</span>
                @else
                  <span class="badge badge-danger">Failed</span>
                @endif
              </td>
              <td class="text-[11px] text-muted">{{ $log->created_at?->diffForHumans() }}</td>
            </tr>
          @empty
            <tr>
              <td colspan="5">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="inbox" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No email has been sent yet</p>
                  <p class="mt-1 text-[12px] text-muted">Send a test from any template to verify your mail transport.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endsection
