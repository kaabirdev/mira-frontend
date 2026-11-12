@extends('layouts.admin', ['adminTitle' => 'Backups'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Backups</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Export the CMS configuration as JSON, import it on another install, or download the database. Works without terminal access.</p>
    </div>
    <a href="{{ route('admin.system.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="timer" class="size-3.5"></i>Cron &amp; tasks</a>
  </div>

  <div class="grid gap-4 lg:grid-cols-2">
    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Configuration file</h2>
          <p class="card-sub">Settings, pages, menus, redirects and email templates.</p>
        </div>
        <span class="badge badge-outline font-mono">JSON</span>
      </div>
      <div class="card-body space-y-4">
        <dl class="grid grid-cols-2 gap-3 text-[12px]">
          <div class="rounded-lg border border-line bg-sunken/50 p-3">
            <dt class="text-[10px] uppercase tracking-wider text-muted">Settings</dt>
            <dd class="mt-1 font-mono text-[15px] text-ink">{{ number_format($counts['settings']) }}</dd>
          </div>
          <div class="rounded-lg border border-line bg-sunken/50 p-3">
            <dt class="text-[10px] uppercase tracking-wider text-muted">Pages</dt>
            <dd class="mt-1 font-mono text-[15px] text-ink">{{ number_format($counts['pages']) }}</dd>
          </div>
          <div class="rounded-lg border border-line bg-sunken/50 p-3">
            <dt class="text-[10px] uppercase tracking-wider text-muted">Email templates</dt>
            <dd class="mt-1 font-mono text-[15px] text-ink">{{ number_format($counts['email_templates']) }}</dd>
          </div>
          <div class="rounded-lg border border-line bg-sunken/50 p-3">
            <dt class="text-[10px] uppercase tracking-wider text-muted">Social accounts</dt>
            <dd class="mt-1 font-mono text-[15px] text-ink">{{ number_format($counts['social_accounts']) }}</dd>
          </div>
        </dl>

        <div class="flex flex-wrap gap-2">
          <a href="{{ route('admin.backups.config') }}" class="btn btn-primary btn-sm"><i data-lucide="download" class="size-3.5"></i>Download config</a>
        </div>

        <form method="POST" action="{{ route('admin.backups.config.import') }}" enctype="multipart/form-data" class="rounded-lg border border-line bg-sunken/40 p-3.5">
          @csrf
          <label class="label" for="config-file">Import configuration</label>
          <input id="config-file" name="config" type="file" accept=".json,application/json" class="input h-auto py-2 text-[12px]" required>
          <p class="hint">Existing records are matched by key and updated. Nothing is deleted. Include this only on a trusted machine: the file can contain OAuth secrets.</p>
          @error('config')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          <button type="submit" class="btn btn-secondary btn-sm mt-3" data-confirm="Import this configuration file and overwrite matching settings, pages, menus, redirects and templates?"><i data-lucide="upload" class="size-3.5"></i>Import and merge</button>
        </form>
      </div>
    </section>

    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Database</h2>
          <p class="card-sub">Download a snapshot, or store one in <span class="font-mono text-[11px]">storage/app/backups</span>.</p>
        </div>
        <span class="badge badge-outline font-mono">{{ $driver }}</span>
      </div>
      <div class="card-body space-y-4">
        <dl class="grid grid-cols-2 gap-3 text-[12px]">
          <div class="rounded-lg border border-line bg-sunken/50 p-3">
            <dt class="text-[10px] uppercase tracking-wider text-muted">Driver</dt>
            <dd class="mt-1 font-mono text-[13px] text-ink">{{ $driver }}</dd>
          </div>
          <div class="rounded-lg border border-line bg-sunken/50 p-3">
            <dt class="text-[10px] uppercase tracking-wider text-muted">Size on disk</dt>
            <dd class="mt-1 font-mono text-[13px] text-ink">{{ $databaseSize ? number_format($databaseSize / 1024, 1).' KB' : 'n/a' }}</dd>
          </div>
        </dl>

        @if ($databasePath)
          <p class="break-all font-mono text-[10.5px] text-muted">{{ $databasePath }}</p>
        @endif

        <div class="flex flex-wrap gap-2">
          <a href="{{ route('admin.backups.database.download') }}" class="btn btn-primary btn-sm"><i data-lucide="download" class="size-3.5"></i>Download database</a>
          <form method="POST" action="{{ route('admin.backups.database.create') }}">
            @csrf
            <button type="submit" class="btn btn-secondary btn-sm"><i data-lucide="hard-drive-download" class="size-3.5"></i>Store a snapshot</button>
          </form>
        </div>
        @error('database')<p class="error-text mt-1.5">{{ $message }}</p>@enderror

        <p class="hint">SQLite downloads the live database file. MySQL/MariaDB downloads a portable SQL dump. Restore through phpMyAdmin or your hosting panel. Stored snapshots are pruned after {{ $retention }} days by the backup cron task.</p>
      </div>
    </section>
  </div>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Stored snapshots</h2>
        <p class="card-sub">Created by the backup task or the button above.</p>
      </div>
      <form method="POST" action="{{ route('admin.system.run', 'backup') }}">
        @csrf
        <button type="submit" class="btn btn-secondary btn-sm"><i data-lucide="play" class="size-3.5"></i>Run backup now</button>
      </form>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">File</th>
            <th scope="col" class="text-right">Size</th>
            <th scope="col">Created</th>
            <th scope="col" class="text-right">Download</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($backups as $backup)
            <tr>
              <td class="font-mono text-[11px] text-ink">{{ $backup['name'] }}</td>
              <td class="text-right font-mono text-[11.5px]">{{ number_format($backup['size'] / 1024, 1) }} KB</td>
              <td class="text-[12px] text-sub">{{ \Illuminate\Support\Carbon::createFromTimestamp($backup['modified'])->diffForHumans() }}</td>
              <td class="text-right">
                <a href="{{ route('admin.backups.file', $backup['name']) }}" class="btn btn-ghost btn-sm"><i data-lucide="download" class="size-3.5"></i>Download</a>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="4">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="database" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">No stored snapshots yet</p>
                  <p class="mt-1 text-[12px] text-muted">Run the backup task or store one with the button above.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <div class="flex items-start gap-2.5 rounded-lg border border-warning/30 bg-warning-soft px-4 py-3 text-[12px] leading-relaxed text-sub">
    <i data-lucide="shield-alert" class="mt-0.5 size-4 shrink-0 text-warning"></i>
    <p><span class="font-semibold text-ink">Treat both files as secrets.</span> The configuration file can include OAuth client secrets and the database contains password hashes, API key hashes and customer data. Store them encrypted and delete downloads when finished.</p>
  </div>

  @if (auth('admin')->user()?->isSuperAdmin())
    <section class="card border-danger/40">
      <div class="card-header">
        <div>
          <h2 class="card-title text-danger">Reset database</h2>
          <p class="card-sub">Return the site to a clean install without deleting administrator accounts.</p>
        </div>
        <span class="badge badge-danger">Danger zone</span>
      </div>
      <div class="card-body space-y-4">
        <div class="rounded-lg border border-danger/30 bg-danger-soft px-3.5 py-3 text-[12px] leading-relaxed text-sub">
          <p class="flex items-start gap-2"><i data-lucide="triangle-alert" class="mt-0.5 size-4 shrink-0 text-danger"></i><span><span class="font-semibold text-ink">This cannot be undone.</span> Customer accounts, projects, subscribers, notifications, deliveries, API keys, webhooks, audit history, OAuth credentials, custom settings, pages and uploads are removed. The site is then reseeded with the default pages, settings and email templates. Administrator accounts and your current session are kept.</span></p>
        </div>

        <ol class="list-decimal space-y-1 pl-5 text-[12px] leading-relaxed text-sub">
          <li>Download the database and configuration from the sections above.</li>
          <li>Type <span class="font-mono font-semibold text-ink">RESET</span> below and confirm.</li>
          <li>Sign in again if your browser session was previously using a customer account.</li>
        </ol>

        <form method="POST" action="{{ route('admin.backups.reset') }}" class="space-y-3" data-confirm="Reset the entire database and rebuild a clean site? Administrator accounts are preserved, all other data is permanently deleted.">
          @csrf
          <div class="max-w-xs">
            <label class="label" for="reset-confirm">Confirmation</label>
            <input id="reset-confirm" name="confirm" type="text" class="input font-mono" placeholder="RESET" autocomplete="off" required pattern="RESET" aria-describedby="reset-hint">
            <p class="hint" id="reset-hint">Type RESET in capitals.</p>
            @error('confirm')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
            @error('reset')<p class="error-text mt-1.5">{{ $message }}</p>@enderror
          </div>
          <button type="submit" class="btn btn-danger btn-sm"><i data-lucide="database-zap" class="size-3.5"></i>Reset database and reseed</button>
        </form>
      </div>
    </section>
  @endif
@endsection
