@extends('layouts.dashboard', ['pageTitle' => 'Settings'])

@section('content')
  @php
    $plan = $data['usage']['plan'];
    $today = $data['usage']['today'];
    $activeProjectId = $data['activeProject'] ?? null;
    $activeProject = collect($data['projects'])->firstWhere('id', $activeProjectId) ?? ($data['projects'][0] ?? []);
    $projectCount = count($data['projects']);
    $activeSubscribers = (int) ($activeProject['active'] ?? 0);
    $quotaUsed = (int) $today['used'];
    $quotaLimit = max(1, (int) $today['limit']);
    $quotaPct = min(100, (int) round(($quotaUsed / $quotaLimit) * 100));
  @endphp

  <main id="main" class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto w-full max-w-page space-y-5">
      <div class="page-header">
        <div>
          <div class="flex flex-wrap items-center gap-2.5">
            <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Settings</h1>
            <span class="badge badge-neutral">Account workspace</span>
          </div>
          <p class="mt-1.5 text-[13.5px] text-muted">Profile, security, appearance, notifications and workspace defaults in one place.</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="btn btn-secondary btn-sm" id="export-account-data"><i data-lucide="download" class="size-[15px]"></i>Export my data</button>
          <a href="{{ page_url('docs') }}" class="btn btn-ghost btn-sm"><i data-lucide="book-open" class="size-[15px]"></i>Developer docs</a>
        </div>
      </div>

      {{-- Account snapshot --}}
      <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div class="stat-card">
          <p class="stat-label"><i data-lucide="badge-check" class="size-3.5"></i>Current plan</p>
          <p class="mt-2 text-[21px] font-semibold leading-none tracking-[-0.03em] text-ink">{{ $plan['name'] }}</p>
          <p class="stat-meta">{{ $plan['monthlyLabel'] }} / month</p>
        </div>
        <div class="stat-card">
          <p class="stat-label"><i data-lucide="folder-kanban" class="size-3.5"></i>Projects</p>
          <p class="stat-value">{{ $projectCount }}</p>
          <p class="stat-meta">{{ $activeProject['name'] ?? 'No project selected' }} active</p>
        </div>
        <div class="stat-card">
          <p class="stat-label"><i data-lucide="users" class="size-3.5"></i>Active subscribers</p>
          <p class="stat-value">{{ number_format($activeSubscribers) }}</p>
          <p class="stat-meta">in the active project</p>
        </div>
        <div class="stat-card">
          <p class="stat-label"><i data-lucide="gauge" class="size-3.5"></i>Quota today</p>
          <p class="stat-value">{{ number_format($quotaUsed) }}<span class="ml-1 text-[13px] font-medium text-muted">/ {{ number_format($quotaLimit) }}</span></p>
          <div class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-sunken"><div class="h-full rounded-full {{ $quotaPct >= 80 ? 'bg-warning' : 'bg-primary' }}" style="width: {{ $quotaPct }}%"></div></div>
        </div>
      </div>

      {{-- Side-by-side settings cards --}}
      <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-2" data-settings-grid>
        <!-- Profile -->
        <section id="profile" class="card scroll-mt-24" aria-labelledby="profile-title">
          <div class="card-header">
            <div class="flex items-center gap-2.5">
              <span class="grid size-8 place-items-center rounded-lg bg-primary-soft text-link"><i data-lucide="user-round" class="size-4"></i></span>
              <div>
                <h2 id="profile-title" class="card-title">Profile</h2>
                <p class="card-sub">Your account details across all projects</p>
              </div>
            </div>
          </div>
          <form id="profile-form" class="card-body space-y-4" novalidate>
            <div class="flex flex-wrap items-center gap-4 rounded-xl border border-line bg-sunken/40 p-3.5">
              <span class="relative grid size-14 shrink-0 place-items-center overflow-hidden rounded-full bg-ink text-[17px] font-semibold text-canvas">
                <span data-avatar-initials>{{ $data['user']['initials'] ?? 'U' }}</span>
                <img data-avatar-image alt="" class="absolute inset-0 hidden size-14 object-cover">
              </span>
              <div class="min-w-0 flex-1">
                <p class="text-[13px] font-medium text-ink">Profile photo</p>
                <p class="mt-0.5 text-[11.5px] text-muted">PNG, JPG or WebP. Stored locally in this browser for the demo.</p>
                <div class="mt-2 flex flex-wrap gap-2">
                  <input type="file" id="avatar-input" accept="image/png,image/jpeg,image/webp" class="hidden">
                  <button type="button" class="btn btn-secondary btn-sm" id="change-avatar"><i data-lucide="upload" class="size-3.5"></i>Upload photo</button>
                  <button type="button" class="btn btn-ghost btn-sm hidden" id="reset-avatar">Remove</button>
                </div>
              </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
              <div>
                <label class="label" for="profile-name">Full name</label>
                <input class="input" id="profile-name" name="name" type="text" value="{{ $data['user']['name'] ?? '' }}" autocomplete="name">
              </div>
              <div>
                <label class="label" for="profile-email">Email address</label>
                <input class="input" id="profile-email" name="email" type="email" value="{{ $data['user']['email'] ?? '' }}" autocomplete="email">
              </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
              <div>
                <label class="label" for="profile-timezone">Timezone</label>
                <select class="select" id="profile-timezone">
                  <option value="UTC">UTC (Coordinated Universal Time)</option>
                  <option value="Asia/Kolkata">Asia/Kolkata (IST, UTC+5:30)</option>
                  <option value="Asia/Dhaka">Asia/Dhaka (BST, UTC+6)</option>
                  <option value="Europe/London">Europe/London (GMT, UTC+0)</option>
                  <option value="Europe/Berlin">Europe/Berlin (CET, UTC+1)</option>
                  <option value="America/New_York">America/New_York (EST, UTC-5)</option>
                  <option value="America/Los_Angeles">America/Los_Angeles (PST, UTC-8)</option>
                  <option value="Asia/Tokyo">Asia/Tokyo (JST, UTC+9)</option>
                </select>
                <p class="hint">Saved for this browser and used as your dashboard display preference.</p>
              </div>
              <div>
                <label class="label" for="profile-role">Role</label>
                <input class="input" id="profile-role" type="text" value="{{ $data['user']['role'] ?? 'Owner' }}" disabled>
                <p class="hint">Workspace owner with full project access.</p>
              </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-line pt-4">
              <button type="reset" class="btn btn-ghost btn-sm">Discard</button>
              <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="save" class="size-3.5"></i>Save profile</button>
            </div>
          </form>
        </section>

        <!-- Appearance -->
        <section id="appearance" class="card scroll-mt-24" aria-labelledby="appearance-title">
          <div class="card-header">
            <div class="flex items-center gap-2.5">
              <span class="grid size-8 place-items-center rounded-lg bg-info-soft text-info"><i data-lucide="palette" class="size-4"></i></span>
              <div>
                <h2 id="appearance-title" class="card-title">Appearance</h2>
                <p class="card-sub">Theme, motion and density for this browser</p>
              </div>
            </div>
          </div>
          <div class="card-body space-y-5">
            <fieldset>
              <legend class="label">Theme</legend>
              <div class="grid grid-cols-3 gap-2.5">
                <button type="button" class="group rounded-lg border border-line p-2 text-left transition hover:border-line-strong" data-theme-choice="light" aria-pressed="false">
                  <span class="block h-16 rounded-md border border-line bg-[#f6f8fc] p-1.5"><span class="block h-2 w-8 rounded-sm bg-[#e2e8f0]"></span><span class="mt-1.5 block h-8 rounded-sm bg-white ring-1 ring-[#e2e8f0]"></span></span>
                  <span class="mt-2 flex items-center justify-between px-0.5 text-[11.5px] font-medium text-sub">Light<i data-lucide="check" class="hidden size-3.5 text-link" data-theme-check="light"></i></span>
                </button>
                <button type="button" class="group rounded-lg border border-line p-2 text-left transition hover:border-line-strong" data-theme-choice="dark" aria-pressed="false">
                  <span class="block h-16 rounded-md border border-[#1f2b3f] bg-[#080d17] p-1.5"><span class="block h-2 w-8 rounded-sm bg-[#1f2b3f]"></span><span class="mt-1.5 block h-8 rounded-sm bg-[#0f172a] ring-1 ring-[#1f2b3f]"></span></span>
                  <span class="mt-2 flex items-center justify-between px-0.5 text-[11.5px] font-medium text-sub">Dark<i data-lucide="check" class="hidden size-3.5 text-link" data-theme-check="dark"></i></span>
                </button>
                <button type="button" class="group rounded-lg border border-line p-2 text-left transition hover:border-line-strong" data-theme-choice="system" aria-pressed="false">
                  <span class="flex h-16 overflow-hidden rounded-md border border-line"><span class="w-1/2 bg-[#f6f8fc] p-1.5"><span class="block h-2 w-4 rounded-sm bg-[#e2e8f0]"></span><span class="mt-1.5 block h-8 rounded-sm bg-white ring-1 ring-[#e2e8f0]"></span></span><span class="w-1/2 bg-[#080d17] p-1.5"><span class="block h-2 w-4 rounded-sm bg-[#1f2b3f]"></span><span class="mt-1.5 block h-8 rounded-sm bg-[#0f172a] ring-1 ring-[#1f2b3f]"></span></span></span>
                  <span class="mt-2 flex items-center justify-between px-0.5 text-[11.5px] font-medium text-sub">System<i data-lucide="check" class="hidden size-3.5 text-link" data-theme-check="system"></i></span>
                </button>
              </div>
            </fieldset>

            <div class="divider"></div>

            <div class="divide-y divide-line">
              <div class="flex items-center justify-between gap-4 pb-4">
                <div>
                  <p class="text-[13px] font-medium text-ink">Reduce motion</p>
                  <p class="mt-0.5 text-[11.5px] text-muted">Disable non-essential transitions and chart animation.</p>
                </div>
                <button type="button" class="switch" role="switch" aria-checked="false" id="reduce-motion-toggle" aria-label="Reduce motion"><span class="sr-only">Reduce motion</span></button>
              </div>
              <div class="flex items-center justify-between gap-4 py-4">
                <div>
                  <p class="text-[13px] font-medium text-ink">Compact tables</p>
                  <p class="mt-0.5 text-[11.5px] text-muted">Tighter rows in delivery logs, subscribers and other tables.</p>
                </div>
                <button type="button" class="switch" role="switch" aria-checked="false" id="compact-tables-toggle" data-pref="compact-tables" aria-label="Compact tables"><span class="sr-only">Compact tables</span></button>
              </div>
              <div class="flex items-center justify-between gap-4 pt-4">
                <div>
                  <p class="text-[13px] font-medium text-ink">Always expand code</p>
                  <p class="mt-0.5 text-[11.5px] text-muted">Wrap long code sample lines instead of horizontal scrolling.</p>
                </div>
                <button type="button" class="switch" role="switch" aria-checked="false" id="wrap-code-toggle" data-pref="wrap-code" aria-label="Wrap code samples"><span class="sr-only">Wrap code samples</span></button>
              </div>
            </div>
          </div>
        </section>

        <!-- Security -->
        <section id="security" class="card scroll-mt-24" aria-labelledby="security-title">
          <div class="card-header">
            <div class="flex items-center gap-2.5">
              <span class="grid size-8 place-items-center rounded-lg bg-success-soft text-success"><i data-lucide="shield-check" class="size-4"></i></span>
              <div>
                <h2 id="security-title" class="card-title">Security</h2>
                <p class="card-sub">Password, two-factor authentication and sessions</p>
              </div>
            </div>
            <span class="badge badge-success"><span class="dot"></span>Protected</span>
          </div>
          <div class="card-body space-y-5">
            <form id="password-form" class="space-y-4" novalidate>
              <div>
                <label class="label" for="current-password">Current password</label>
                <input class="input" id="current-password" type="password" autocomplete="current-password">
              </div>
              <div class="grid gap-4 sm:grid-cols-2">
                <div>
                  <label class="label" for="new-password">New password</label>
                  <input class="input" id="new-password" type="password" autocomplete="new-password">
                  <p class="hint">At least 8 characters. Use a unique phrase.</p>
                </div>
                <div>
                  <label class="label" for="confirm-password">Confirm new password</label>
                  <input class="input" id="confirm-password" type="password" autocomplete="new-password" aria-describedby="settings-password-match">
                  <p id="settings-password-match" class="mt-1.5 flex items-center gap-1.5 text-[11.5px] font-medium text-muted" data-settings-password-match role="status" aria-live="polite">
                    <span class="dot" aria-hidden="true"></span><span data-settings-password-text>Confirm your new password.</span>
                  </p>
                </div>
              </div>
              <div class="flex justify-end"><button type="submit" class="btn btn-secondary btn-sm"><i data-lucide="key-round" class="size-3.5"></i>Update password</button></div>
            </form>

            <div class="divider"></div>

            <div class="flex flex-col gap-3 rounded-xl border border-line bg-sunken/40 p-3.5 sm:flex-row sm:items-center sm:justify-between">
              <div class="flex items-start gap-2.5">
                <span class="grid size-8 shrink-0 place-items-center rounded-lg border border-line bg-surface text-muted"><i data-lucide="smartphone" class="size-4"></i></span>
                <div>
                  <p class="flex items-center gap-2 text-[13px] font-medium text-ink">Two-factor authentication <span class="badge badge-neutral">Recommended</span></p>
                  <p class="mt-1 text-[11.5px] leading-relaxed text-muted">Require a time-based code from an authenticator app when signing in.</p>
                </div>
              </div>
              <button type="button" class="btn btn-secondary btn-sm shrink-0" id="enable-2fa">Enable 2FA</button>
            </div>

            <div>
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <p class="text-[13px] font-medium text-ink">Active sessions</p>
                  <p class="mt-0.5 text-[11.5px] text-muted">Mira revokes other sessions when a password changes.</p>
                </div>
                <button type="button" class="btn btn-ghost btn-sm !text-danger" id="revoke-other-sessions">Sign out others</button>
              </div>
              <div class="mt-3 divide-y divide-line rounded-lg border border-line" id="sessions-list">
                <div class="flex items-center justify-between gap-3 p-3" data-session-row>
                  <div class="flex min-w-0 items-center gap-2.5">
                    <i data-lucide="monitor" class="size-4 shrink-0 text-muted"></i>
                    <div class="min-w-0"><p class="truncate text-[12px] font-medium text-ink">Chrome &middot; Windows 11</p><p class="text-[10.5px] text-muted">Current session &middot; active now</p></div>
                  </div>
                  <span class="badge badge-success">Current</span>
                </div>
                <div class="flex items-center justify-between gap-3 p-3" data-session-row>
                  <div class="flex min-w-0 items-center gap-2.5">
                    <i data-lucide="smartphone" class="size-4 shrink-0 text-muted"></i>
                    <div class="min-w-0"><p class="truncate text-[12px] font-medium text-ink">Safari &middot; iPhone</p><p class="text-[10.5px] text-muted">2 days ago &middot; Mumbai, IN</p></div>
                  </div>
                  <button type="button" class="btn btn-ghost btn-sm !text-danger" data-revoke-session>Revoke</button>
                </div>
                <div class="flex items-center justify-between gap-3 p-3" data-session-row>
                  <div class="flex min-w-0 items-center gap-2.5">
                    <i data-lucide="laptop" class="size-4 shrink-0 text-muted"></i>
                    <div class="min-w-0"><p class="truncate text-[12px] font-medium text-ink">Firefox &middot; Ubuntu</p><p class="text-[10.5px] text-muted">8 days ago &middot; Frankfurt, DE</p></div>
                  </div>
                  <button type="button" class="btn btn-ghost btn-sm !text-danger" data-revoke-session>Revoke</button>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- Notifications -->
        <section id="notifications" class="card scroll-mt-24" aria-labelledby="notifications-title">
          <div class="card-header">
            <div class="flex items-center gap-2.5">
              <span class="grid size-8 place-items-center rounded-lg bg-warning-soft text-warning"><i data-lucide="mail" class="size-4"></i></span>
              <div>
                <h2 id="notifications-title" class="card-title">Email notifications</h2>
                <p class="card-sub">Alerts sent to {{ $data['user']['email'] ?? 'your account email' }}</p>
              </div>
            </div>
          </div>
          <div class="card-body divide-y divide-line !py-0">
            @php
              $prefs = [
                ['delivery_failures', 'Delivery failures', 'Alert when a notification exceeds a 5% failure rate.', true],
                ['quota_warnings', 'Quota warnings', 'Alert at 80% and 100% of the daily allowance.', true],
                ['weekly_summary', 'Weekly summary', 'Delivery performance and subscriber growth each Monday.', true],
                ['security_alerts', 'Security alerts', 'New sign-ins, password changes and API key events.', true],
                ['billing_receipts', 'Billing receipts', 'Invoices, renewals, refunds and payment failures.', true],
                ['product_updates', 'Product updates', 'New features, API changes and maintenance notices.', false],
              ];
            @endphp
            @foreach ($prefs as [$key, $label, $description, $default])
              <div class="flex items-center justify-between gap-4 py-3.5">
                <div>
                  <p class="text-[13px] font-medium text-ink">{{ $label }}</p>
                  <p class="mt-0.5 text-[11.5px] leading-relaxed text-muted">{{ $description }}</p>
                </div>
                <button type="button" class="switch" role="switch" aria-checked="{{ $default ? 'true' : 'false' }}" data-pref="{{ $key }}" aria-label="{{ $label }} emails"><span class="sr-only">{{ $label }} emails</span></button>
              </div>
            @endforeach
          </div>
        </section>

        <!-- Workspace defaults -->
        <section id="workspace" class="card scroll-mt-24" aria-labelledby="workspace-title">
          <div class="card-header">
            <div class="flex items-center gap-2.5">
              <span class="grid size-8 place-items-center rounded-lg bg-primary-soft text-link"><i data-lucide="sliders-horizontal" class="size-4"></i></span>
              <div>
                <h2 id="workspace-title" class="card-title">Workspace defaults</h2>
                <p class="card-sub">Preferences that speed up daily work</p>
              </div>
            </div>
          </div>
          <div class="card-body space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
              <div>
                <label class="label" for="default-project-select">Default project</label>
                <select class="select" id="default-project-select">
                  @foreach ($data['projects'] as $project)
                    <option value="{{ $project['id'] }}" @selected($project['id'] === $activeProjectId)>{{ $project['name'] }} ({{ $project['env'] }})</option>
                  @endforeach
                </select>
                <p class="hint">Switches the active project across the dashboard.</p>
              </div>
              <div>
                <label class="label" for="default-environment">New project environment</label>
                <select class="select" id="default-environment">
                  <option value="live">Live</option>
                  <option value="test">Test / sandbox</option>
                </select>
                <p class="hint">Pre-selected when creating a new project.</p>
              </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
              <div>
                <label class="label" for="page-size-select">Rows per page</label>
                <select class="select" id="page-size-select">
                  <option value="10">10 rows</option>
                  <option value="25">25 rows</option>
                  <option value="50">50 rows</option>
                </select>
                <p class="hint">Used by subscribers, notifications and delivery tables.</p>
              </div>
              <div>
                <label class="label" for="default-time-format">Default time format</label>
                <select class="select" id="default-time-format">
                  <option value="24">24-hour (14:30)</option>
                  <option value="12">12-hour (2:30 PM)</option>
                </select>
                <p class="hint">Stored locally for this workspace browser.</p>
              </div>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3 text-[11.5px] leading-relaxed text-sub">
              <p class="flex items-start gap-2"><i data-lucide="info" class="mt-0.5 size-3.5 shrink-0 text-muted"></i><span>These browser preferences are applied immediately on this device. Account-level profile fields are saved to the database.</span></p>
            </div>
          </div>
        </section>

        <!-- Plan & usage -->
        <section id="plan-billing" class="card scroll-mt-24" aria-labelledby="plan-billing-title">
          <div class="card-header">
            <div class="flex items-center gap-2.5">
              <span class="grid size-8 place-items-center rounded-lg bg-primary-soft text-link"><i data-lucide="credit-card" class="size-4"></i></span>
              <div>
                <h2 id="plan-billing-title" class="card-title">Plan &amp; usage</h2>
                <p class="card-sub">{{ $plan['name'] }} plan &middot; {{ $activeProject['name'] ?? 'active project' }}</p>
              </div>
            </div>
            <span class="badge {{ $plan['isFree'] ? 'badge-neutral' : 'badge-success' }}">{{ $plan['name'] }}</span>
          </div>
          <div class="card-body space-y-4">
            <div class="grid gap-3 sm:grid-cols-2">
              <div class="rounded-xl border border-line bg-sunken/40 p-3.5">
                <p class="text-[10.5px] uppercase tracking-[0.1em] text-muted">Delivery units today</p>
                <p class="mt-1 font-mono text-[20px] font-semibold text-ink">{{ number_format($quotaUsed) }}<span class="text-[12px] font-normal text-muted"> / {{ number_format($quotaLimit) }}</span></p>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-sunken"><div class="h-full rounded-full {{ $quotaPct >= 80 ? 'bg-warning' : 'bg-primary' }}" style="width: {{ $quotaPct }}%"></div></div>
                <p class="mt-1.5 text-[11px] text-muted">{{ $quotaPct }}% of today&rsquo;s allowance used</p>
              </div>
              <div class="rounded-xl border border-line bg-sunken/40 p-3.5">
                <p class="text-[10.5px] uppercase tracking-[0.1em] text-muted">Active subscribers</p>
                <p class="mt-1 font-mono text-[20px] font-semibold text-ink">{{ number_format($activeSubscribers) }}</p>
                <p class="mt-1 text-[11px] text-muted">{{ $projectCount }} {{ \Illuminate\Support\Str::plural('project', $projectCount) }} in this workspace</p>
                <p class="mt-1 text-[11px] text-muted">{{ number_format((int) $today['failed']) }} failed delivery attempts today</p>
              </div>
            </div>
            @if (! empty($plan['features']))
              <ul class="grid gap-2 sm:grid-cols-2">
                @foreach (array_slice($plan['features'], 0, 6) as $feature)
                  <li class="flex items-start gap-2 text-[12px] text-sub"><i data-lucide="check" class="mt-0.5 size-3.5 shrink-0 text-success"></i>{{ $feature }}</li>
                @endforeach
              </ul>
            @endif
            <div class="flex flex-wrap gap-2 border-t border-line pt-4">
              <a href="{{ route('dashboard.usage') }}" class="btn btn-primary btn-sm"><i data-lucide="zap" class="size-3.5"></i>{{ $plan['isFree'] ? 'Upgrade plan' : 'Manage plan' }}</a>
              <a href="{{ route('dashboard.usage') }}#billing-title" class="btn btn-secondary btn-sm"><i data-lucide="receipt" class="size-3.5"></i>Billing history</a>
              <a href="{{ route('dashboard.keys') }}" class="btn btn-ghost btn-sm"><i data-lucide="key-round" class="size-3.5"></i>API keys</a>
            </div>
          </div>
        </section>

        <!-- Danger zone -->
        <section id="danger" class="card scroll-mt-24 border-danger/30 xl:col-span-2" aria-labelledby="danger-title">
          <div class="card-header border-danger/20">
            <div class="flex items-center gap-2.5">
              <span class="grid size-8 place-items-center rounded-lg bg-danger-soft text-danger"><i data-lucide="triangle-alert" class="size-4"></i></span>
              <div>
                <h2 id="danger-title" class="card-title">Danger zone</h2>
                <p class="card-sub">Export or permanently remove account data</p>
              </div>
            </div>
          </div>
          <div class="card-body grid gap-4 sm:grid-cols-2">
            <div class="flex flex-col justify-between gap-3 rounded-xl border border-line bg-sunken/35 p-4">
              <div>
                <p class="text-[13px] font-medium text-ink">Export account data</p>
                <p class="mt-1 text-[11.5px] leading-relaxed text-muted">Download a JSON snapshot of your profile, projects, subscribers and delivery summary.</p>
              </div>
              <button type="button" class="btn btn-secondary btn-sm w-fit" id="export-account-data-secondary"><i data-lucide="download" class="size-3.5"></i>Download JSON</button>
            </div>
            <div class="flex flex-col justify-between gap-3 rounded-xl border border-danger/30 bg-danger-soft/40 p-4">
              <div>
                <p class="text-[13px] font-medium text-ink">Delete account</p>
                <p class="mt-1 text-[11.5px] leading-relaxed text-muted">Permanently delete your account, projects, subscribers, API keys and delivery logs. This cannot be undone.</p>
              </div>
              <button type="button" class="btn btn-danger btn-sm w-fit" id="delete-account">Delete account</button>
            </div>
          </div>
        </section>
      </div>
    </div>
  </main>

  {{-- Two-factor authentication dialog --}}
  <dialog id="twofactor-dialog" class="modal" aria-labelledby="twofactor-title">
    <form id="twofactor-form" novalidate>
      <div class="modal-header">
        <div class="flex items-start gap-3">
          <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-success-soft text-success"><i data-lucide="shield-check" class="size-4"></i></span>
          <div>
            <h2 id="twofactor-title" class="text-[16px] font-semibold tracking-[-0.02em]">Enable two-factor authentication</h2>
            <p class="mt-0.5 text-[12.5px] text-muted">Scan the setup key in your authenticator app, then enter the 6-digit code.</p>
          </div>
        </div>
        <button type="button" class="btn btn-ghost btn-icon !size-8" data-dialog-close aria-label="Close dialog"><i data-lucide="x" class="size-4"></i></button>
      </div>
      <div class="modal-body space-y-4">
        <div class="rounded-xl border border-line bg-sunken/40 p-4">
          <p class="text-[10.5px] font-semibold uppercase tracking-[0.11em] text-muted">Manual setup key</p>
          <div class="mt-2 flex items-center gap-2">
            <code id="twofactor-secret" class="min-w-0 flex-1 break-all rounded-lg border border-line bg-surface px-3 py-2 font-mono text-[12px] text-ink">JBSW Y3DP EHPK 3PXP</code>
            <button type="button" class="btn btn-secondary btn-sm shrink-0" data-copy-target="#twofactor-secret"><i data-lucide="copy" class="size-3.5"></i>Copy</button>
          </div>
          <p class="mt-2 text-[11px] leading-relaxed text-muted">Use a 30-second time-based authenticator (Google Authenticator, 1Password, Authy).</p>
        </div>
        <div>
          <label class="label" for="twofactor-code">Verification code</label>
          <input id="twofactor-code" name="code" type="text" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" class="input font-mono tracking-[0.3em]" placeholder="000000" autocomplete="one-time-code" required data-autofocus>
          <p class="error-text hidden" data-error-for="twofactor-code"><i data-lucide="alert-circle" class="size-3.5 shrink-0"></i>Enter the 6-digit code from your authenticator app.</p>
        </div>
        <div class="rounded-lg border border-info/30 bg-info-soft p-3 text-[11.5px] leading-relaxed text-sub">
          <span class="font-medium text-ink">Demo mode:</span> any 6-digit code verifies the flow in this preview. Real deployments wire this dialog to the TOTP secret.
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-dialog-close>Cancel</button>
        <button type="submit" class="btn btn-primary btn-sm"><i data-lucide="shield-check" class="size-[15px]"></i>Verify and enable</button>
      </div>
    </form>
  </dialog>
@endsection
