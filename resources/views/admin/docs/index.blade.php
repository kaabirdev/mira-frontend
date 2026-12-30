@extends('layouts.admin', ['adminTitle' => 'Admin guide'])

@php
  $groupNotes = [
      'general' => 'Site identity, locale and timezone. These values appear in titles, structured data and the footer.',
      'seo' => 'Defaults for titles, descriptions, social cards, verification codes and the generated robots.txt file. Per-page overrides live under Pages.',
      'marketing' => 'Home page hero copy, calls to action and the optional announcement bar.',
      'developers' => 'API base URL and developer-facing labels used by the public documentation and home page code samples.',
      'integrations' => 'Optional analytics identifiers. Leave a field empty to load nothing for that provider.',
      'social' => 'Public profile URLs used in structured data and the site footer.',
      'email' => 'Sender identity for transactional email. The transport itself is configured with MAIL_* in .env.',
      'oauth' => 'Google and GitHub sign-in credentials. Buttons are always visible; unconfigured providers return a friendly notice instead of a broken redirect.',
      'billing' => 'Billing defaults. Plans, gateway currencies, exchange rates and encrypted provider credentials live under Billing.',
      'cron' => 'Token used by the shared-hosting web cron endpoint. Rotate it if it leaks.',
      'backup' => 'Retention for database snapshots stored in storage/app/backups.',
      'maintenance' => 'Retention windows applied by the daily maintenance task.',
      'security' => 'Read-only guidance. IP allowlisting is enforced from environment configuration before authentication.',
  ];

  $formatValue = function ($setting) {
      if ($setting->type === 'secret') {
          return $setting->value ? 'Stored' : 'Not set';
      }

      if ($setting->type === 'boolean') {
          return filter_var($setting->value, FILTER_VALIDATE_BOOL) ? 'Enabled' : 'Disabled';
      }

      $value = trim((string) $setting->value);

      return $value === '' ? '—' : \Illuminate\Support\Str::limit($value, 90);
  };
@endphp

@section('content')
  <div class="page-header">
    <div>
      <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Admin guide</h1>
      <p class="mt-1.5 max-w-3xl text-[13.5px] text-muted">A complete reference for every setting, the OAuth, backup and reset workflows, and the deployment steps for shipping an update.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="{{ route('admin.settings.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="settings-2" class="size-3.5"></i>Open settings</a>
      @if (auth('admin')->user()?->isSuperAdmin())
        <a href="{{ route('admin.developer-guide') }}" class="btn btn-secondary btn-sm"><i data-lucide="terminal" class="size-3.5"></i>Developer guide</a>
      @endif
      <a href="{{ route('admin.backups.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="database" class="size-3.5"></i>Backups</a>
    </div>
  </div>

  <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="stat-card">
      <p class="stat-label">Public site</p>
      <p class="mt-2 break-all font-mono text-[12px] text-ink">{{ $publicUrl }}</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Admin access</p>
      <p class="mt-2 break-all font-mono text-[12px] text-ink">{{ $adminHost !== '' ? $adminHost : 'Single host · /'.config('mira.admin_path') }}</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Runtime</p>
      <p class="mt-2 text-[13px] text-ink">PHP {{ $phpVersion }}</p>
      <p class="mt-0.5 text-[11px] text-muted">Laravel {{ $laravelVersion }} · {{ $driver }}</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">API base URL</p>
      <p class="mt-2 break-all font-mono text-[12px] text-ink">{{ $apiBase }}</p>
    </div>
  </div>

  <div class="grid gap-5 xl:grid-cols-[220px_minmax(0,1fr)]">
    <aside class="hidden xl:block">
      <div class="card sticky top-24 p-3">
        <p class="px-2 text-[10px] font-semibold uppercase tracking-[0.11em] text-muted">On this page</p>
        <nav class="mt-2 space-y-0.5" aria-label="Admin guide sections">
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#overview">How the admin works</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#settings">Settings reference</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#oauth">Google &amp; GitHub login</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#billing">Payments &amp; billing</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#backups">Backups &amp; database reset</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#cron">Cron &amp; maintenance</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#updates">Pushing an update</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#troubleshooting">Troubleshooting</a>
        </nav>
      </div>
    </aside>

    <div class="min-w-0 space-y-5">
      <section id="overview" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">How the admin works</h2>
            <p class="card-sub">The CMS is isolated from the public site and the customer dashboard.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p>The admin panel answers on <code class="inline-code">{{ $adminHost !== '' ? $adminHost : $publicUrl.'/'.config('mira.admin_path') }}</code>. In dedicated-host mode, requests to admin routes on any other host return 404, and public routes on the admin host return 404. Single-host mode keeps admin routes under <code class="inline-code">/{{ config('mira.admin_path') }}</code> and leaves the public site untouched. Both layouts share one document root.</p>
          <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Content</p>
              <p class="mt-1 text-[12px]">Pages, navigation, redirects, SEO audit and the audit log.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Platform</p>
              <p class="mt-1 text-[12px]">Projects, plans, payment gateways, payments, email templates, backups, cron and every runtime setting.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Security</p>
              <p class="mt-1 text-[12px]">Administrators and the audit log. Only super administrators can manage admins or reset the database.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Access</p>
              <p class="mt-1 text-[12px]">Separate guard, idle timeout and optional IP allowlist configured with <code class="inline-code">ADMIN_ALLOWED_IPS</code>.</p>
            </div>
          </div>
          <div class="rounded-lg border border-info/30 bg-info-soft px-3.5 py-3">
            <p class="flex items-start gap-2 text-[12px] leading-relaxed"><i data-lucide="info" class="mt-0.5 size-3.5 shrink-0 text-info"></i><span><span class="font-semibold text-ink">The installer replaces the bundled administrator.</span> The account you create in the web installer becomes the only super administrator. If you imported the database by hand, change the seeded password immediately under Administrators.</span></p>
          </div>
        </div>
      </section>

      <section id="settings" class="scroll-mt-24 space-y-4">
        <div class="card">
          <div class="card-header">
            <div>
              <h2 class="card-title">Settings reference</h2>
              <p class="card-sub">Every key currently stored in the settings table, grouped exactly as it appears in the editor.</p>
            </div>
            <span class="badge badge-neutral">{{ $groups->flatten()->count() }} keys</span>
          </div>
          <div class="card-body">
            <p class="text-[12.5px] leading-relaxed text-sub">Settings are cached for five minutes and flushed on save. Secret values are write-only: leave the field blank to keep the stored value. Use <span class="font-mono text-[11px]">Add a custom setting</span> for application-specific flags.</p>
          </div>
        </div>

        @foreach ($groups as $group => $settings)
          <div class="card scroll-mt-24" id="group-{{ $group }}">
            <div class="card-header">
              <div>
                <h2 class="card-title">{{ ucfirst($group) }}</h2>
                <p class="card-sub">{{ $groupNotes[$group] ?? 'Custom settings created for this installation.' }}</p>
              </div>
              <a href="{{ route('admin.settings.index', ['group' => $group]) }}" class="btn btn-secondary btn-sm"><i data-lucide="pencil" class="size-3.5"></i>Edit</a>
            </div>
            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th scope="col">Setting</th>
                    <th scope="col">Type</th>
                    <th scope="col">Current value</th>
                    <th scope="col">Guidance</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($settings as $setting)
                    <tr>
                      <td>
                        <p class="text-[12.5px] font-medium text-ink">{{ $setting->label }}</p>
                        <p class="mt-0.5 font-mono text-[10.5px] text-muted">{{ $setting->key }}</p>
                      </td>
                      <td><span class="badge badge-outline font-mono">{{ $setting->type }}</span></td>
                      <td class="max-w-[180px] break-words font-mono text-[11px] text-sub">{{ $formatValue($setting) }}</td>
                      <td class="max-w-sm text-[11.5px] leading-relaxed text-muted">{{ $setting->description ?: '—' }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </div>
        @endforeach
      </section>

      <section id="oauth" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Google &amp; GitHub sign-in</h2>
            <p class="card-sub">Credentials are managed from Settings → OAuth and take effect immediately.</p>
          </div>
          <span class="badge badge-neutral">OAuth</span>
        </div>
        <div class="card-body space-y-5 text-[13px] leading-relaxed text-sub">
          <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-lg border border-line p-4">
              <p class="font-semibold text-ink">Google</p>
              <ol class="mt-2 list-decimal space-y-1.5 pl-5 text-[12px]">
                <li>Create an OAuth 2.0 Client ID of type <span class="font-medium text-ink">Web application</span> in Google Cloud Console.</li>
                <li>Add the authorized redirect URI below. It must match scheme, host, port and path exactly.</li>
                <li>Paste the <span class="font-medium text-ink">Client ID</span> (ends with <code class="inline-code">.apps.googleusercontent.com</code>) and <span class="font-medium text-ink">Client secret</span> (starts with <code class="inline-code">GOCSPX-</code>) into Settings → OAuth.</li>
                <li>Enable “Google sign-in” and save the group.</li>
              </ol>
              <p class="mt-3 text-[10px] font-semibold uppercase tracking-wider text-muted">Redirect URI</p>
              <div class="mt-1 flex items-start gap-2">
                <code id="docs-google-callback" class="inline-code min-w-0 flex-1 break-all">{{ $publicUrl }}/auth/google/callback</code>
                <button type="button" class="btn btn-ghost btn-icon !size-7 shrink-0" data-copy-target="#docs-google-callback" aria-label="Copy Google callback URL"><i data-lucide="copy" class="size-3.5"></i></button>
              </div>
              <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener" class="link mt-2 inline-block text-[12px]">Open Google credentials</a>
            </div>
            <div class="rounded-lg border border-line p-4">
              <p class="font-semibold text-ink">GitHub</p>
              <ol class="mt-2 list-decimal space-y-1.5 pl-5 text-[12px]">
                <li>Create an OAuth App under GitHub → Settings → Developer settings.</li>
                <li>Set the authorization callback URL below exactly.</li>
                <li>Paste the client ID and client secret into Settings → OAuth.</li>
                <li>Enable “GitHub sign-in” and save the group.</li>
              </ol>
              <p class="mt-3 text-[10px] font-semibold uppercase tracking-wider text-muted">Callback URL</p>
              <div class="mt-1 flex items-start gap-2">
                <code id="docs-github-callback" class="inline-code min-w-0 flex-1 break-all">{{ $publicUrl }}/auth/github/callback</code>
                <button type="button" class="btn btn-ghost btn-icon !size-7 shrink-0" data-copy-target="#docs-github-callback" aria-label="Copy GitHub callback URL"><i data-lucide="copy" class="size-3.5"></i></button>
              </div>
              <a href="https://github.com/settings/developers" target="_blank" rel="noopener" class="link mt-2 inline-block text-[12px]">Open GitHub OAuth Apps</a>
            </div>
          </div>

          <div class="rounded-lg border border-warning/30 bg-warning-soft px-3.5 py-3 text-[12px] leading-relaxed">
            <p class="flex items-start gap-2"><i data-lucide="triangle-alert" class="mt-0.5 size-3.5 shrink-0 text-warning"></i><span><span class="font-semibold text-ink">Local testing.</span> Google only accepts plain HTTP for <code class="inline-code">localhost</code> and <code class="inline-code">127.0.0.1</code>. A custom name such as <code class="inline-code">mira.localhost</code> or <code class="inline-code">mira.test</code> is rejected by Google. Browse Mira at <code class="inline-code">http://localhost/mira</code> (or <code class="inline-code">http://127.0.0.1/mira</code>), set <code class="inline-code">APP_URL</code> to that same URL, and register that exact callback. GitHub accepts custom local hosts but still needs an exact callback match.</span></p>
          </div>

          <div class="rounded-lg border border-line bg-sunken/40 px-3.5 py-3 text-[12px]">
            <p><span class="font-medium text-ink">How the buttons behave.</span> “Continue with Google” and “Continue with GitHub” always appear on login and register. If a provider has no credentials or is disabled, clicking it returns a notice on the login page instead of a broken redirect or a 404. Mira also checks the credential shape and the callback host before contacting the provider, so obvious copy/paste mistakes produce a readable message.</p>
            <p class="mt-2"><span class="font-medium text-ink">Environment fallback.</span> <code class="inline-code">GOOGLE_CLIENT_ID</code>, <code class="inline-code">GOOGLE_CLIENT_SECRET</code>, <code class="inline-code">GITHUB_CLIENT_ID</code> and <code class="inline-code">GITHUB_CLIENT_SECRET</code> are used only when the matching database values are empty. Values saved in the admin panel always win.</p>
          </div>

          <div class="overflow-x-auto">
            <p class="mb-2 text-[10px] font-semibold uppercase tracking-wider text-muted">Common provider errors</p>
            <table class="w-full text-left text-[12px]">
              <thead class="border-b border-line text-[10px] uppercase tracking-[0.1em] text-muted">
                <tr><th class="py-2 pr-3">Error</th><th class="py-2 pr-3">Usually means</th><th class="py-2">Fix</th></tr>
              </thead>
              <tbody class="divide-y divide-line">
                <tr><td class="py-2 pr-3 font-mono text-[10.5px] text-ink">invalid_client</td><td class="py-2 pr-3">The client ID is wrong, often because the secret was pasted into the ID field.</td><td class="py-2">Google IDs end with <code class="inline-code">.apps.googleusercontent.com</code>; secrets start with <code class="inline-code">GOCSPX-</code>.</td></tr>
                <tr><td class="py-2 pr-3 font-mono text-[10.5px] text-ink">redirect_uri_mismatch</td><td class="py-2 pr-3">The callback in the provider console differs from the callback above.</td><td class="py-2">Match scheme, host, port and path exactly. Use the copy button.</td></tr>
                <tr><td class="py-2 pr-3 font-mono text-[10.5px] text-ink">invalid_request</td><td class="py-2 pr-3">Google rejected a non-public host such as <code class="inline-code">mira.localhost</code> or <code class="inline-code">mira.test</code>.</td><td class="py-2">Use <code class="inline-code">localhost</code> / <code class="inline-code">127.0.0.1</code> locally, or a real HTTPS domain.</td></tr>
                <tr><td class="py-2 pr-3 font-mono text-[10.5px] text-ink">Not configured yet</td><td class="py-2 pr-3">The client ID or secret is missing, or the provider is switched off.</td><td class="py-2">Save both values and enable the provider.</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <section id="billing" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Payments &amp; billing</h2>
            <p class="card-sub">Plans, seven hosted-checkout gateways, verified webhooks, invoices, refunds and reconciliation.</p>
          </div>
          <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.billing.plans.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="layers" class="size-3.5"></i>Plans</a>
            <a href="{{ route('admin.billing.gateways.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="credit-card" class="size-3.5"></i>Gateways</a>
            <a href="{{ route('admin.billing.payments.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="receipt" class="size-3.5"></i>Payments</a>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Plans</p>
              <p class="mt-1 text-[12px]">Each plan has its own currency, monthly price, optional yearly price, daily delivery limit and feature list. Prices are stored in integer minor units. Three plans ship enabled: Free, Growth and Scale. The default fallback plan must stay free and active; it is applied when a subscription lapses or is fully refunded. Disable a plan with history instead of deleting it.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Gateways</p>
              <p class="mt-1 text-[12px]">Stripe, PayPal, Razorpay, Paystack, SSLCommerz, bKash and Nagad. All ship disabled in sandbox mode with no credentials. Each gateway has a supported charge currency, an exchange rate used to convert the plan price (use <code class="inline-code">1</code> when currencies match), sandbox/live mode and write-only secret fields. Stripe credentials are shape-checked on save: API keys must match the selected mode and the webhook signing secret must start with <code class="inline-code">whsec_</code> (paste the signing secret, not the webhook URL). Credentials are encrypted with <code class="inline-code">APP_KEY</code>; changing <code class="inline-code">APP_KEY</code> requires re-entering them.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Checkout &amp; entitlements</p>
              <p class="mt-1 text-[12px]">Customers upgrade from <code class="inline-code">/app/usage</code> by choosing a project, plan, cycle and enabled gateway. Mira creates a pending payment with an idempotency key, redirects to the hosted checkout, verifies the return server-to-server, activates the project plan, creates an invoice (<code class="inline-code">INV-YYYY-000123</code>) and sends the receipt/invoice emails on the first verified paid state. Renewals extend the current expiry; paid payments are never downgraded by late failure events.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Refunds</p>
              <p class="mt-1 text-[12px]">Issue a partial or full refund from the payment detail page. Pending refunds reserve the refundable balance; provider webhooks settle asynchronous refunds. A full refund cancels the subscription, downgrades the project to the default plan and emails the customer. External refunds reported by webhooks are recorded automatically.</p>
            </div>
          </div>

          <div class="rounded-lg border border-line bg-sunken/40 px-3.5 py-3 text-[12px]">
            <p class="font-medium text-ink">Webhook and return URLs</p>
            <p class="mt-1">Mira builds both URLs from <code class="inline-code">APP_URL</code> on the public host (include any subfolder). Return URLs (<code class="inline-code">/payments/return/{code}</code>) are sent to the gateway automatically. Register the webhook URL shown in each gateway editor with the provider for the events it needs:</p>
            <code class="inline-code mt-2 block break-all">{{ $publicUrl }}/payments/webhook/{code}</code>
            <p class="mt-2">Stripe, PayPal, Razorpay, Paystack and SSLCommerz use signed or server-validated webhooks. Invalid signatures return <code class="inline-code">400</code>, unknown or disabled gateways return <code class="inline-code">404</code>, and duplicate deliveries are acknowledged as duplicates. Stripe refund events for the same refund are deduplicated by refund ID/UUID and cumulative amount. For local testing Stripe cannot reach private LAN URLs, so run <code class="inline-code">stripe listen --forward-to http://localhost:8000/payments/webhook/stripe</code> with the needed events and paste the active listener's <code class="inline-code">whsec_...</code> secret. bKash and Nagad have no webhooks: Mira verifies returns by querying the provider and reconciles pending payments with the <code class="inline-code">billing</code> task.</p>
          </div>

          <div class="rounded-lg border border-info/30 bg-info-soft px-3.5 py-3 text-[12px] leading-relaxed">
            <p class="flex items-start gap-2"><i data-lucide="info" class="mt-0.5 size-3.5 shrink-0 text-info"></i><span><span class="font-semibold text-ink">Before going live:</span> run a full sandbox payment, invoice check, webhook delivery and full refund for each gateway. Then set <code class="inline-code">APP_URL</code> to the public HTTPS origin, enter live credentials, register the live webhook if the provider separates environments, switch the gateway to Live and enable it. Keep the <code class="inline-code">billing</code> task running every 15 minutes.</span></p>
          </div>
        </div>
      </section>

      <section id="backups" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Backups &amp; database reset</h2>
            <p class="card-sub">Export before any destructive change. Reset is available to super administrators only.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Configuration JSON</p>
              <p class="mt-1 text-[12px]">Settings, pages, menus, redirects and email templates. Download it, then import it on another install. Import merges by key and never deletes. Billing records (plans, gateways, payments, subscriptions, refunds, invoices) are not included.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Database snapshot</p>
              <p class="mt-1 text-[12px]">SQLite downloads the live file. MySQL/MariaDB downloads a portable SQL dump. Stored snapshots are pruned by the backup task. The database includes payments and gateway credentials encrypted with <code class="inline-code">APP_KEY</code>; keep a copy of <code class="inline-code">APP_KEY</code> with the backup.</p>
            </div>
          </div>

          <div class="rounded-lg border border-danger/30 bg-danger-soft px-3.5 py-3 text-[12px]">
            <p class="flex items-start gap-2"><i data-lucide="triangle-alert" class="mt-0.5 size-4 shrink-0 text-danger"></i><span><span class="font-semibold text-ink">Reset database.</span> Clears every table except <code class="inline-code">migrations</code>, <code class="inline-code">admins</code> and <code class="inline-code">sessions</code>, then reseeds the default pages, settings, menus, email templates, three plans and seven disabled sandbox gateways. Customer accounts, projects, subscribers, notifications, deliveries, keys, webhooks, payments, subscriptions, refunds, invoices, gateway credentials, audit history and OAuth credentials are permanently removed. Administrator accounts and the current session survive.</span></p>
            <p class="mt-2 text-[11.5px]">Use it when handing over a demo, recovering from stale seed data, or starting a fresh production install. Always download a backup first.</p>
          </div>

          <div>
            <p class="font-medium text-ink">What survives a reset</p>
            <ul class="mt-1.5 list-disc space-y-1 pl-5 text-[12px]">
              <li>The database schema and migration history.</li>
              <li>All administrator accounts, their passwords and roles.</li>
              <li>The current browser session, so you stay signed in.</li>
            </ul>
          </div>
        </div>
      </section>

      <section id="cron" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Cron &amp; maintenance</h2>
            <p class="card-sub">Run scheduled work from a VPS crontab or a token-protected URL on shared hosting.</p>
          </div>
          <a href="{{ route('admin.system.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="timer" class="size-3.5"></i>Open tasks</a>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <div class="grid gap-4 lg:grid-cols-2">
            <div>
              <p class="font-medium text-ink">VPS / terminal</p>
              <pre class="mt-2 overflow-x-auto rounded-lg border border-line bg-surface/70 px-3.5 py-3 font-mono text-[11px] leading-[1.8] text-ink shadow-card backdrop-blur"><code>* * * * * cd /path/to/mira && php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code></pre>
              <p class="mt-2 text-[11.5px]">The scheduler registers the maintenance, backup, billing (every 15 minutes) and cache rebuild tasks defined in <code class="inline-code">routes/console.php</code>. The billing task expires stale checkouts, reconciles recent pending payments with the gateway and downgrades lapsed subscriptions.</p>
            </div>
            <div>
              <p class="font-medium text-ink">Shared hosting</p>
              <p class="mt-2 text-[12px]">Call the web cron URL every five minutes from cPanel or your panel’s URL scheduler. The token is stored under Settings → Cron and can be rotated from Cron &amp; tasks.</p>
              <p class="mt-2 break-all rounded-md bg-sunken/60 px-2 py-1.5 font-mono text-[10.5px] text-ink">{{ $publicUrl }}/cron/&lt;token&gt;?task=all</p>
            </div>
          </div>
          <p class="text-[12px]">If you sell plans, also call <code class="inline-code">{{ $publicUrl }}/cron/&lt;token&gt;?task=billing</code> every 15 minutes when the host allows sub-hour jobs, or at least daily. You can also run <code class="inline-code">php artisan mira:run-task billing</code>, or press <strong>Reconcile</strong> on a pending payment.</p>
          <p class="text-[12px]">Every run is recorded with its task, result, duration and trigger source under Cron &amp; tasks. A failed run never blocks later runs.</p>
        </div>
      </section>

      <section id="updates" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Pushing an update</h2>
            <p class="card-sub">The release checklist for a Git-based or shared-hosting deployment.</p>
          </div>
          <span class="badge badge-primary">Developers</span>
        </div>
        <div class="card-body space-y-5 text-[13px] leading-relaxed text-sub">
          <div class="rounded-lg border border-warning/30 bg-warning-soft px-3.5 py-3 text-[12px]">
            <p class="flex items-start gap-2"><i data-lucide="shield-alert" class="mt-0.5 size-4 shrink-0 text-warning"></i><span><span class="font-semibold text-ink">Before you start.</span> Download the database and configuration from Backups. Deploy the release on staging first when possible, and never commit <code class="inline-code">.env</code>, <code class="inline-code">vendor/</code>, <code class="inline-code">node_modules/</code> or <code class="inline-code">storage/</code>.</span></p>
          </div>

          <div>
            <p class="font-semibold text-ink">1. Put the site in maintenance mode</p>
            <pre class="mt-2 overflow-x-auto rounded-lg border border-line bg-surface/70 px-3.5 py-3 font-mono text-[11px] leading-[1.8] text-ink shadow-card backdrop-blur"><code>php artisan down --retry=60</code></pre>
          </div>

          <div>
            <p class="font-semibold text-ink">2. Pull the release</p>
            <pre class="mt-2 overflow-x-auto rounded-lg border border-line bg-surface/70 px-3.5 py-3 font-mono text-[11px] leading-[1.8] text-ink shadow-card backdrop-blur"><code>git fetch --all
git checkout main
git pull --ff-only</code></pre>
            <p class="mt-2 text-[12px]">For an FTP-only host, upload the changed files but keep the production <code class="inline-code">.env</code>, <code class="inline-code">storage/</code> and database files untouched.</p>
          </div>

          <div>
            <p class="font-semibold text-ink">3. Install PHP dependencies</p>
            <pre class="mt-2 overflow-x-auto rounded-lg border border-line bg-surface/70 px-3.5 py-3 font-mono text-[11px] leading-[1.8] text-ink shadow-card backdrop-blur"><code>composer install --no-dev --optimize-autoloader</code></pre>
          </div>

          <div>
            <p class="font-semibold text-ink">4. Run migrations</p>
            <pre class="mt-2 overflow-x-auto rounded-lg border border-line bg-surface/70 px-3.5 py-3 font-mono text-[11px] leading-[1.8] text-ink shadow-card backdrop-blur"><code>php artisan migrate --force</code></pre>
            <p class="mt-2 text-[12px]">Never run <code class="inline-code">migrate:fresh</code> on a live install: it drops every table. If a release changes seeded content, run the installer seeder only when you intend to merge defaults: <code class="inline-code">php artisan db:seed --class=InstallSeeder --force</code>.</p>
          </div>

          <div>
            <p class="font-semibold text-ink">5. Build front-end assets</p>
            <pre class="mt-2 overflow-x-auto rounded-lg border border-line bg-surface/70 px-3.5 py-3 font-mono text-[11px] leading-[1.8] text-ink shadow-card backdrop-blur"><code>npm ci
npm run build</code></pre>
            <p class="mt-2 text-[12px]">If the server has no Node.js, build locally and upload the generated <code class="inline-code">public/assets/css/app.css</code> and <code class="inline-code">public/assets/js/</code>.</p>
          </div>

          <div>
            <p class="font-semibold text-ink">6. Refresh caches and restart workers</p>
            <pre class="mt-2 overflow-x-auto rounded-lg border border-line bg-surface/70 px-3.5 py-3 font-mono text-[11px] leading-[1.8] text-ink shadow-card backdrop-blur"><code>php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart</code></pre>
            <p class="mt-2 text-[12px]">Run <code class="inline-code">php artisan mira:run-task all</code> once to rebuild caches and verify the scheduled tasks.</p>
          </div>

          <div>
            <p class="font-semibold text-ink">7. Verify and go live</p>
            <pre class="mt-2 overflow-x-auto rounded-lg border border-line bg-surface/70 px-3.5 py-3 font-mono text-[11px] leading-[1.8] text-ink shadow-card backdrop-blur"><code>php artisan up</code></pre>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-[12px]">
              <li>Open <code class="inline-code">{{ $publicUrl }}/</code>, <code class="inline-code">{{ $publicUrl }}/docs</code>, <code class="inline-code">{{ $publicUrl }}/sitemap.xml</code> and <code class="inline-code">{{ $publicUrl }}/robots.txt</code>.</li>
              <li>Sign in on <code class="inline-code">{{ $adminHost }}</code> and check Backups, Cron &amp; tasks and the audit log.</li>
              <li>Send a test email from Email templates and a test webhook from the dashboard.</li>
              <li>Confirm OAuth still works if Google or GitHub sign-in is enabled, and check that the <code class="inline-code">billing</code> task runs if you sell plans.</li>
            </ul>
          </div>

          <div class="rounded-lg border border-line bg-sunken/40 px-3.5 py-3 text-[12px]">
            <p class="font-medium text-ink">Rolling back</p>
            <p class="mt-1">Keep the previous release tag or a copy of the previous files. Check out the tag, reinstall dependencies, rebuild assets and run <code class="inline-code">php artisan optimize:clear</code>. Restore the database backup only if the failed release changed data.</p>
          </div>
        </div>
      </section>

      <section id="troubleshooting" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Troubleshooting</h2>
            <p class="card-sub">Common operational issues and where to look first.</p>
          </div>
        </div>
        <div class="card-body">
          <div class="divide-y divide-line">
            <details class="group py-3">
              <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-[13px] font-medium text-ink [&::-webkit-details-marker]:hidden">The admin host returns 404<i data-lucide="plus" class="size-4 shrink-0 text-muted transition-transform group-open:rotate-45"></i></summary>
              <p class="mt-2 pr-6 text-[12px] leading-relaxed text-sub">Check <code class="inline-code">ADMIN_HOST</code> in <code class="inline-code">.env</code>, the hosts file or DNS record, and clear the config cache with <code class="inline-code">php artisan optimize:clear</code>. The admin panel must be visited on the configured host, not by IP.</p>
            </details>
            <details class="group py-3">
              <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-[13px] font-medium text-ink [&::-webkit-details-marker]:hidden">Google or GitHub sign-in says it is not configured<i data-lucide="plus" class="size-4 shrink-0 text-muted transition-transform group-open:rotate-45"></i></summary>
              <p class="mt-2 pr-6 text-[12px] leading-relaxed text-sub">Add the client ID and secret under Settings → OAuth, enable the provider and save. Confirm the redirect URI matches the public site exactly, including the scheme and host.</p>
            </details>
            <details class="group py-3">
              <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-[13px] font-medium text-ink [&::-webkit-details-marker]:hidden">Old settings or pages still appear<i data-lucide="plus" class="size-4 shrink-0 text-muted transition-transform group-open:rotate-45"></i></summary>
              <p class="mt-2 pr-6 text-[12px] leading-relaxed text-sub">Settings and pages are cached for up to five minutes. Save the record again or run the cache task from Cron &amp; tasks. In production also run <code class="inline-code">php artisan optimize:clear</code> after a deploy.</p>
            </details>
            <details class="group py-3">
              <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-[13px] font-medium text-ink [&::-webkit-details-marker]:hidden">Sitemap or robots.txt returns 404<i data-lucide="plus" class="size-4 shrink-0 text-muted transition-transform group-open:rotate-45"></i></summary>
              <p class="mt-2 pr-6 text-[12px] leading-relaxed text-sub">Both routes are registered globally and should answer on the public site and the admin host. If they 404, re-run <code class="inline-code">php artisan route:cache</code> and confirm the web server rewrite rules match the bundled <code class="inline-code">.htaccess</code> or <code class="inline-code">web.config</code>.</p>
            </details>
            <details class="group py-3">
              <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-[13px] font-medium text-ink [&::-webkit-details-marker]:hidden">A deployment breaks with a 500 error<i data-lucide="plus" class="size-4 shrink-0 text-muted transition-transform group-open:rotate-45"></i></summary>
              <p class="mt-2 pr-6 text-[12px] leading-relaxed text-sub">Read <code class="inline-code">storage/logs/laravel.log</code>. The most common causes are stale config cache, a missing <code class="inline-code">vendor/</code> directory, incorrect file permissions on <code class="inline-code">storage/</code> and <code class="inline-code">bootstrap/cache/</code>, or an unapplied migration.</p>
            </details>
            <details class="group py-3">
              <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-[13px] font-medium text-ink [&::-webkit-details-marker]:hidden">A gateway cannot be enabled or checkout says it is unavailable<i data-lucide="plus" class="size-4 shrink-0 text-muted transition-transform group-open:rotate-45"></i></summary>
              <p class="mt-2 pr-6 text-[12px] leading-relaxed text-sub">Complete every required credential field and save; blank secret fields keep the stored value. A gateway must be enabled and configured, and the plan must be paid and active. Nagad also requires valid PEM RSA keys.</p>
            </details>
            <details class="group py-3">
              <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-[13px] font-medium text-ink [&::-webkit-details-marker]:hidden">A payment webhook returns 400/404 or a payment stays pending<i data-lucide="plus" class="size-4 shrink-0 text-muted transition-transform group-open:rotate-45"></i></summary>
              <p class="mt-2 pr-6 text-[12px] leading-relaxed text-sub">Check the signing secret/webhook ID and the exact public-host URL <code class="inline-code">{{ $publicUrl }}/payments/webhook/{code}</code>. For Stripe the signing secret starts with <code class="inline-code">whsec_</code>; a webhook URL or API key in that field will fail. A 404 means an unknown or disabled gateway. If the customer abandoned checkout or the return was interrupted, press Reconcile on the payment or run <code class="inline-code">php artisan mira:run-task billing</code>; check <code class="inline-code">payment_events</code> for ignored or rejected events. On a local/LAN install Stripe needs <code class="inline-code">stripe listen</code> forwarding to localhost and the active listener secret. If credentials stopped working after a move, <code class="inline-code">APP_KEY</code> changed: restore it or re-enter the gateway credentials.</p>
            </details>
            <details class="group py-3">
              <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-[13px] font-medium text-ink [&::-webkit-details-marker]:hidden">Checkout fails with cURL error 60 or an SSL certificate error<i data-lucide="plus" class="size-4 shrink-0 text-muted transition-transform group-open:rotate-45"></i></summary>
              <p class="mt-2 pr-6 text-[12px] leading-relaxed text-sub">PHP has no CA trust store configured, common on Windows/XAMPP. Set <code class="inline-code">MIRA_CA_BUNDLE</code> in <code class="inline-code">.env</code> to a readable CA bundle such as <code class="inline-code">C:\xampp\apache\bin\curl-ca-bundle.crt</code>, or configure <code class="inline-code">curl.cainfo</code> and <code class="inline-code">openssl.cafile</code> in <code class="inline-code">php.ini</code>. Mira also auto-detects common OS trust stores and falls back to the bundled <code class="inline-code">resources/certs/cacert.pem</code>. Never disable TLS verification. Clear cached config with <code class="inline-code">php artisan config:clear</code> after editing <code class="inline-code">.env</code>.</p>
            </details>
          </div>
        </div>
      </section>

      <div class="flex items-start gap-2.5 rounded-lg border border-line bg-surface px-4 py-3 text-[12px] leading-relaxed text-sub">
        <i data-lucide="life-buoy" class="mt-0.5 size-4 shrink-0 text-muted"></i>
        <p><span class="font-semibold text-ink">Need help?</span> Contact <a href="mailto:{{ $supportEmail }}" class="link">{{ $supportEmail }}</a> with the page URL, the exact error and the time it occurred. Include the <code class="inline-code">request_id</code> from any failing API response.</p>
      </div>
    </div>
  </div>
@endsection
