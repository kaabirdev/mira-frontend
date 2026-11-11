@extends('layouts.admin', ['adminTitle' => 'Cron & tasks'])

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Cron &amp; tasks</h1>
      <p class="mt-1.5 text-[13.5px] text-muted">Run maintenance, backups and cache rebuilds from a VPS crontab or a shared-hosting URL scheduler. Every run is recorded.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <form method="POST" action="{{ route('admin.system.run', 'all') }}">
        @csrf
        <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="play" class="size-3.5"></i>Run all tasks</button>
      </form>
    </div>
  </div>

  <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
    @foreach ($checks as $check)
      <div class="card flex items-start gap-3 p-4">
        <span class="mt-0.5 grid size-7 shrink-0 place-items-center rounded-md {{ $check['ok'] ? 'bg-success-soft text-success' : 'bg-danger-soft text-danger' }}">
          <i data-lucide="{{ $check['ok'] ? 'check' : 'x' }}" class="size-4"></i>
        </span>
        <div class="min-w-0">
          <p class="text-[12px] font-semibold text-ink">{{ $check['label'] }}</p>
          <p class="mt-0.5 break-all font-mono text-[10.5px] text-muted">{{ $check['detail'] }}</p>
        </div>
      </div>
    @endforeach
  </div>

  <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_380px]">
    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Tasks</h2>
          <p class="card-sub">The scheduler runs all three; each can also be triggered alone.</p>
        </div>
        <span class="badge badge-outline font-mono">mira:run-task</span>
      </div>
      <div class="panel-divide">
        @foreach ($tasks as $task)
          <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center">
            <div class="min-w-0 flex-1">
              <p class="flex flex-wrap items-center gap-2 text-[13px] font-semibold text-ink">
                {{ $task['label'] }}
                @if ($task['last'])
                  <span class="badge {{ $task['last']->status === 'success' ? 'badge-success' : 'badge-danger' }}">{{ $task['last']->status }}</span>
                @else
                  <span class="badge badge-neutral">never run</span>
                @endif
              </p>
              <p class="mt-1 text-[12px] leading-relaxed text-muted">{{ $task['description'] }}</p>
              <p class="mt-1.5 font-mono text-[10.5px] text-muted">
                {{ $task['key'] }}
                @if ($task['last'])
                  · {{ $task['last']->ran_at?->diffForHumans() }} · {{ $task['last']->duration_ms }} ms
                @endif
              </p>
              @if ($task['last']?->output)
                <p class="mt-1.5 rounded border border-line bg-sunken/60 px-2 py-1.5 font-mono text-[10.5px] text-sub">{{ \Illuminate\Support\Str::limit($task['last']->output, 220) }}</p>
              @endif
            </div>
            <form method="POST" action="{{ route('admin.system.run', $task['key']) }}>
              @csrf
              <button type="submit" class="btn btn-secondary btn-sm"><i data-lucide="play" class="size-3.5"></i>Run</button>
            </form>
          </div>
        @endforeach
      </div>
    </section>

    <section class="card h-fit">
      <div class="card-header">
        <div>
          <h2 class="card-title">Shared-hosting web cron</h2>
          <p class="card-sub">No terminal required.</p>
        </div>
        <span class="badge badge-outline">HTTP</span>
      </div>
      <div class="card-body space-y-3">
        @if ($webCronUrl)
          <p class="text-[11px] font-medium text-sub">Daily URL (all tasks)</p>
          <div class="flex items-center gap-2">
            <code id="web-cron-url" class="min-w-0 flex-1 break-all rounded-md border border-line bg-sunken/60 px-2.5 py-2 font-mono text-[10.5px] text-ink">{{ $webCronUrl }}</code>
            <button type="button" class="btn btn-secondary btn-icon !size-8" data-copy-target="#web-cron-url" aria-label="Copy cron URL" title="Copy"><i data-lucide="copy" class="size-3.5"></i></button>
          </div>
          <div class="space-y-1.5 text-[11px] leading-relaxed text-muted">
            <p>Single task: append <span class="font-mono">?task=maintenance</span>, <span class="font-mono">?task=backup</span> or <span class="font-mono">?task=cache</span>.</p>
            <p>Schedule it once a day in cPanel → Cron Jobs. More frequent calls are safe but unnecessary for backups.</p>
          </div>
          <form method="POST" action="{{ route('admin.system.token') }}" data-confirm="Rotate the cron token? Every external cron URL must be updated.">
            @csrf
            <button type="submit" class="btn btn-ghost btn-sm !text-danger"><i data-lucide="refresh-cw" class="size-3.5"></i>Rotate token</button>
          </form>
        @else
          <p class="text-[12px] text-muted">No cron token is set. Rotate the token to generate one.</p>
          <form method="POST" action="{{ route('admin.system.token') }}">
            @csrf
            <button type="submit" class="btn btn-secondary btn-sm">Generate token</button>
          </form>
        @endif
        <p class="rounded border border-warning/30 bg-warning-soft px-2.5 py-2 text-[10.5px] leading-relaxed text-sub">The URL is a secret. Requests return 404 when the token does not match, and the endpoint is rate limited.</p>
      </div>
    </section>
  </div>

  <div class="grid gap-4 lg:grid-cols-2">
    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">VPS or dedicated server</h2>
          <p class="card-sub">One crontab entry runs the Laravel scheduler.</p>
        </div>
      </div>
      <div class="card-body space-y-3">
        <pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[11px] leading-relaxed text-sub">* * * * * cd /var/www/mira &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</pre>
        <p class="text-[12px] leading-relaxed text-muted">The scheduler registered in <span class="font-mono">routes/console.php</span> runs maintenance and backups daily, and flushes caches weekly. Run a single task manually with:</p>
        <pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[11px] text-sub">{{ $command }}</pre>
        <p class="text-[12px] leading-relaxed text-muted">Windows Task Scheduler can run the same command with <span class="font-mono">C:\xampp\php\php.exe C:\path\to\mira\artisan mira:run-task all</span>.</p>
      </div>
    </section>

    <section class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">cPanel / Plesk without terminal</h2>
          <p class="card-sub">Use the web cron URL above.</p>
        </div>
      </div>
      <div class="card-body space-y-3 text-[12px] leading-relaxed text-muted">
        <ol class="list-decimal space-y-2 pl-5">
          <li>Open <strong class="text-ink">Cron Jobs</strong> in your hosting panel.</li>
          <li>Add a new cron job, once per day at 02:30.</li>
          <li>Choose <strong class="text-ink">URL</strong> or use <span class="font-mono">wget -q -O /dev/null "&lt;url&gt;"</span>.</li>
          <li>Paste the web cron URL and save.</li>
        </ol>
        <pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[10.5px] leading-relaxed text-sub">wget -q -O /dev/null "{{ $webCronUrl ?: 'https://your-domain/cron/TOKEN' }}"</pre>
        <p>Parse the JSON response in your panel's cron email to confirm <span class="font-mono">"ok":true</span>.</p>
      </div>
    </section>
  </div>

  <section class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Recent runs</h2>
        <p class="card-sub">Last 25 executions, including failures.</p>
      </div>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Task</th>
            <th scope="col">Status</th>
            <th scope="col">Duration</th>
            <th scope="col">Run at</th>
            <th scope="col">Output</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($recent as $run)
            <tr>
              <td class="font-mono text-[11px] text-ink">{{ $run->task }}</td>
              <td>
                @if ($run->status === 'success')
                  <span class="badge badge-success">Success</span>
                @else
                  <span class="badge badge-danger">Failed</span>
                @endif
              </td>
              <td class="font-mono text-[11px]">{{ $run->duration_ms }} ms</td>
              <td class="text-[11.5px] text-muted">{{ $run->ran_at?->diffForHumans() }}</td>
              <td class="max-w-[420px] truncate font-mono text-[10.5px] text-sub" title="{{ $run->output }}">{{ $run->output }}</td>
            </tr>
          @empty
            <tr>
              <td colspan="5">
                <div class="empty-state">
                  <span class="empty-icon"><i data-lucide="timer" class="size-5"></i></span>
                  <p class="text-[13px] font-medium text-ink">Nothing has run yet</p>
                  <p class="mt-1 text-[12px] text-muted">Trigger a task above or wait for the scheduler.</p>
                </div>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
@endsection
