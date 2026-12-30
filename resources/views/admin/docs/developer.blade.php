@extends('layouts.admin', ['adminTitle' => 'Developer guide'])

@section('content')
  <div class="page-header">
    <div>
      <div class="flex flex-wrap items-center gap-2.5">
        <h1 class="text-[24px] font-semibold leading-tight tracking-[-0.03em]">Developer guide</h1>
        <span class="badge badge-outline">Super administrators only</span>
      </div>
      <p class="mt-1.5 max-w-3xl text-[13.5px] text-muted">Installation, document roots, domains, DNS, SSL, cron and deployment for Mira. Everything here is deliberately copy-pasteable.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="{{ route('admin.docs.index') }}" class="btn btn-secondary btn-sm"><i data-lucide="book-open-text" class="size-3.5"></i>Admin guide</a>
      <a href="{{ $publicUrl }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><i data-lucide="external-link" class="size-3.5"></i>Open site</a>
    </div>
  </div>

  <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="stat-card">
      <p class="stat-label">Application URL</p>
      <p class="mt-2 break-all font-mono text-[11.5px] text-ink">{{ $publicUrl }}</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Admin panel</p>
      <p class="mt-2 break-all font-mono text-[11.5px] text-ink">{{ $adminUrl }}</p>
      <p class="mt-1 text-[11px] text-muted">{{ $adminOnPath ? 'Single-host path mode' : 'Dedicated admin subdomain' }}</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Installer</p>
      <p class="mt-2 text-[13px] text-ink">{{ $installerPresent ? 'Still present' : 'Removed' }}</p>
      <p class="mt-0.5 text-[11px] text-muted">{{ $installedAt ? 'Installed '.\Illuminate\Support\Carbon::parse($installedAt)->diffForHumans() : 'No installation lock found' }}</p>
    </div>
    <div class="stat-card">
      <p class="stat-label">Runtime</p>
      <p class="mt-2 text-[13px] text-ink">PHP {{ $phpVersion }}</p>
      <p class="mt-0.5 text-[11px] text-muted">{{ $driver }} · document root {{ $documentRoot ?: 'unknown' }}</p>
    </div>
  </div>

  <div class="grid gap-5 xl:grid-cols-[230px_minmax(0,1fr)]">
    <aside class="hidden xl:block">
      <div class="card sticky top-24 p-3">
        <p class="px-2 text-[10px] font-semibold uppercase tracking-[0.11em] text-muted">On this page</p>
        <nav class="mt-2 space-y-0.5" aria-label="Developer guide sections">
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#installer">Web installer</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#local">Local XAMPP</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#shared">Shared hosting</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#domains">Domains &amp; DNS</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#ssl">HTTPS</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#oauth">OAuth &amp; social login</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#api">api. subdomain</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#payments">Payments &amp; webhooks</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#cron">Cron</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#updates">Updates</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#troubleshooting">Troubleshooting</a>
          <a class="sidebar-link !py-1.5 !text-[12px]" href="#security">Security checklist</a>
        </nav>
      </div>
    </aside>

    <div class="min-w-0 space-y-5">
      <section id="installer" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">The web installer</h2>
            <p class="card-sub">First visit, one form, self-deleting.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p>Any fresh upload is redirected to <code class="inline-code">{{ $publicUrl }}/install/</code> on the first HTML request. The installer writes <code class="inline-code">.env</code>, provisions SQLite or MySQL, creates the first super administrator, writes <code class="inline-code">storage/installed.lock</code> and then removes <code class="inline-code">install/</code> and <code class="inline-code">public/install/</code>.</p>
          <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Fresh install</p>
              <p class="mt-1 text-[12px]">No <code class="inline-code">.env</code> and no lock. The redirect happens before Laravel boots, so a missing APP_KEY is not a problem.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Existing install</p>
              <p class="mt-1 text-[12px]">A lock file means installed. Re-running the installer is safe for SQLite data but replaces the administrator account with the one you enter.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">No shell needed</p>
              <p class="mt-1 text-[12px]">Upload over FTP, make the root, <code class="inline-code">storage/</code> and <code class="inline-code">database/</code> writable, open the site.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Production defaults</p>
              <p class="mt-1 text-[12px]">The installer writes <code class="inline-code">APP_ENV=production</code>, <code class="inline-code">APP_DEBUG=false</code> and a random APP_KEY.</p>
            </div>
          </div>
          @if ($installerPresent)
            <div class="rounded-lg border border-warning/30 bg-warning-soft px-3.5 py-3 text-[12px] leading-relaxed">
              <p class="flex items-start gap-2"><i data-lucide="triangle-alert" class="mt-0.5 size-3.5 shrink-0 text-warning"></i><span><span class="font-semibold text-ink">The installer directory is still present.</span> Delete <code class="inline-code">{{ $basePath }}/install</code> and <code class="inline-code">{{ $publicPath }}/install</code>, or revisit the installer so it can retry. Nobody should be able to reinstall a live site.</span></p>
            </div>
          @endif
          <details class="rounded-lg border border-line bg-sunken/30 p-3">
            <summary class="cursor-pointer text-[12.5px] font-semibold text-ink">If your host refuses to delete the installer</summary>
            <p class="mt-2">Use FTP or the file manager to remove both directories. The application never needs them after the lock exists. To confirm, check that <code class="inline-code">storage/installed.lock</code> exists and contains <code class="inline-code">installed_at</code>.</p>
          </details>
        </div>
      </section>

      <section id="local" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Local XAMPP</h2>
            <p class="card-sub">Works from a subfolder or a dedicated vhost.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p><span class="font-semibold text-ink">Option A — subfolder (fastest).</span> Keep the project at <code class="inline-code">C:\xampp\htdocs\mira</code> and open <code class="inline-code">http://localhost/mira/</code>. The root <code class="inline-code">.htaccess</code> and <code class="inline-code">index.php</code> serve <code class="inline-code">public/</code> assets and route every request. Admin lives at <code class="inline-code">http://localhost/mira/admin</code> in single-host mode.</p>
          <div class="rounded-lg border border-line bg-sunken/40 p-3.5 text-[12px]">
            <p class="font-medium text-ink">Relevant .env values</p>
<pre class="mt-2 overflow-x-auto font-mono text-[11px] leading-relaxed">APP_URL=http://localhost/mira
ADMIN_HOST=
ADMIN_PATH=admin</pre>
          </div>
          <p><span class="font-semibold text-ink">Option B — virtual hosts.</span> Point a vhost at <code class="inline-code">public/</code> so the URL has no subfolder. This is closer to production and is what <code class="inline-code">scripts/setup-hosts.ps1</code> prepares.</p>
<pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[10.5px] leading-relaxed text-sub"># C:\xampp\apache\conf\extra\httpd-vhosts.conf
&lt;VirtualHost *:80&gt;
    ServerName mira.localhost
    DocumentRoot "C:/xampp/htdocs/mira/public"
    &lt;Directory "C:/xampp/htdocs/mira/public"&gt;
        AllowOverride All
        Require all granted
    &lt;/Directory&gt;
&lt;/VirtualHost&gt;

&lt;VirtualHost *:80&gt;
    ServerName admin.mira.localhost
    DocumentRoot "C:/xampp/htdocs/mira/public"
    &lt;Directory "C:/xampp/htdocs/mira/public"&gt;
        AllowOverride All
        Require all granted
    &lt;/Directory&gt;
&lt;/VirtualHost&gt;</pre>
          <p>Add both names to <code class="inline-code">C:\Windows\System32\drivers\etc\hosts</code>, restart Apache, then set:</p>
<pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[10.5px] leading-relaxed text-sub">127.0.0.1  mira.localhost
127.0.0.1  admin.mira.localhost

APP_URL=http://mira.localhost
ADMIN_HOST=admin.mira.localhost</pre>
          <p class="text-[12px] text-muted">The helper script in <code class="inline-code">scripts\setup-hosts.ps1</code> edits the hosts file for you. It needs an elevated PowerShell window.</p>
          <div class="rounded-lg border border-info/30 bg-info-soft px-3.5 py-3 text-[12px] leading-relaxed">
            <p class="flex items-start gap-2"><i data-lucide="info" class="mt-0.5 size-3.5 shrink-0 text-info"></i><span><span class="font-semibold text-ink">APP_URL is canonical.</span> Use the URL you actually browse. A mismatch between <code class="inline-code">APP_URL</code> and the site you visit produces wrong canonical links, sitemap entries and OAuth redirects, even when CSS still loads.</span></p>
          </div>
        </div>
      </section>

      <section id="shared" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Shared hosting</h2>
            <p class="card-sub">Two supported document-root layouts.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p><span class="font-semibold text-ink">Layout A — document root points at public/ (recommended).</span> Upload the whole project above the web root, or set the domain's document root to <code class="inline-code">/mira/public</code>. The <code class="inline-code">public/.htaccess</code> handles rewrites. Only <code class="inline-code">public/</code> is web-visible.</p>
          <p><span class="font-semibold text-ink">Layout B — document root is the project root.</span> Upload the full project into <code class="inline-code">public_html</code>. The root <code class="inline-code">.htaccess</code> blocks application folders and streams assets from <code class="inline-code">public/</code>. This is the fallback for hosts that cannot move the document root.</p>
          <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5 text-[12px]">
              <p class="font-medium text-ink">Required</p>
              <ul class="mt-1 list-disc space-y-1 pl-4">
                <li>PHP 8.2+ with PDO, mbstring, openssl, fileinfo, curl</li>
                <li><code class="inline-code">vendor/</code> uploaded (or Composer in the panel)</li>
                <li>Writable <code class="inline-code">storage/</code> and <code class="inline-code">bootstrap/cache/</code></li>
                <li>Writable root and <code class="inline-code">database/</code> during installation</li>
              </ul>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5 text-[12px]">
              <p class="font-medium text-ink">After installation</p>
              <ul class="mt-1 list-disc space-y-1 pl-4">
                <li>Delete <code class="inline-code">install/</code> and <code class="inline-code">public/install/</code> if they remain</li>
                <li>Keep <code class="inline-code">.env</code> outside the web root when possible</li>
                <li>Run the installer over HTTPS when the certificate is ready</li>
                <li>Schedule the daily cron (below), plus 15-minute billing if you sell plans</li>
              </ul>
            </div>
          </div>
          <p>Permissions that work on most panels:</p>
<pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[10.5px] leading-relaxed text-sub"># directories 755, files 644 — only writable where Mira writes
chmod -R 755 storage bootstrap/cache
chmod 755 database
chmod 644 .env

# root .htaccess layout only
# ensure AllowOverride All is enabled for the domain</pre>
          <div class="rounded-lg border border-warning/30 bg-warning-soft px-3.5 py-3 text-[12px] leading-relaxed">
            <p class="flex items-start gap-2"><i data-lucide="triangle-alert" class="mt-0.5 size-3.5 shrink-0 text-warning"></i><span><span class="font-semibold text-ink">Do not share a database.</span> Use one database per Mira installation. The reset tool truncates application tables and is intentionally restricted to super administrators.</span></p>
          </div>
        </div>
      </section>

      <section id="domains" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Domains, subdomains and DNS</h2>
            <p class="card-sub">Public site, admin panel and API on separate hostnames.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p>All three hostnames can point at the same document root. Mira separates them in application code; no extra copy of the site is needed.</p>
          <div class="overflow-x-auto">
            <table class="w-full text-left text-[12px]">
              <thead class="border-b border-line text-[10px] uppercase tracking-[0.1em] text-muted">
                <tr><th class="py-2 pr-3">Hostname</th><th class="py-2 pr-3">DNS</th><th class="py-2">Purpose</th></tr>
              </thead>
              <tbody class="divide-y divide-line">
                <tr><td class="py-2 pr-3 font-mono text-ink">{{ $publicHost ?: 'example.com' }}</td><td class="py-2 pr-3">A / AAAA → server IP</td><td class="py-2">Public site, dashboard and <code class="inline-code">/v1</code> API fallback</td></tr>
                <tr><td class="py-2 pr-3 font-mono text-ink">admin.{{ $publicHost ?: 'example.com' }}</td><td class="py-2 pr-3">A / CNAME → same target</td><td class="py-2">Admin panel, isolated by <code class="inline-code">ADMIN_HOST</code></td></tr>
                <tr><td class="py-2 pr-3 font-mono text-ink">api.{{ $publicHost ?: 'example.com' }}</td><td class="py-2 pr-3">A / CNAME → same target</td><td class="py-2">Optional, developer-friendly API base URL</td></tr>
              </tbody>
            </table>
          </div>
          <p><span class="font-semibold text-ink">Apache.</span> Add one vhost per hostname, all with the same document root. <code class="inline-code">ServerAlias</code> works when only the certificate needs separate names. <span class="font-semibold text-ink">Nginx.</span> Use one <code class="inline-code">server</code> block with <code class="inline-code">server_name example.com admin.example.com api.example.com;</code> and the usual <code class="inline-code">try_files $uri $uri/ /index.php?$query_string;</code>.</p>
<pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[10.5px] leading-relaxed text-sub"># .env — dedicated admin host (recommended in production)
APP_URL=https://example.com
ADMIN_HOST=admin.example.com
ADMIN_PATH=admin

# .env — single host, panel at /admin
APP_URL=https://example.com
ADMIN_HOST=
ADMIN_PATH=admin</pre>
          <p class="text-[12px] text-muted">Changing <code class="inline-code">ADMIN_HOST</code> changes which hostname answers admin routes. Clear the config cache after editing <code class="inline-code">.env</code> if the panel reports 404: <code class="inline-code">php artisan optimize:clear</code>.</p>

          <div class="rounded-lg border border-line bg-sunken/40 p-3.5 text-[12px]">
            @php($liveAdminHost = $adminHost !== '' ? $adminHost : 'admin.'.($publicHost ?: 'example.com'))
            <p class="font-medium text-ink">Taking {{ $liveAdminHost }} live</p>
            <ol class="mt-1 list-decimal space-y-1 pl-4">
              <li>Create the DNS record for <code class="inline-code">{{ $liveAdminHost }}</code> pointing at the same server as the public site (A/AAAA, or CNAME).</li>
              <li>Add a vhost/server block with the same <code class="inline-code">public/</code> document root and <code class="inline-code">ServerName {{ $liveAdminHost }}</code>.</li>
              <li>Include the admin hostname on the TLS certificate (a wildcard certificate is easiest), then enable HTTPS.</li>
              <li>Set <code class="inline-code">APP_URL=https://{{ $publicHost ?: 'example.com' }}</code> and <code class="inline-code">ADMIN_HOST={{ $liveAdminHost }}</code>, then run <code class="inline-code">php artisan optimize:clear</code>.</li>
              <li>Open <code class="inline-code">https://{{ $liveAdminHost }}/login</code>. The public host should return 404 for the same admin path, which confirms isolation.</li>
            </ol>
            <p class="mt-2 text-[11px] text-muted">If your host cannot create subdomains, use single-host mode instead: <code class="inline-code">ADMIN_HOST=</code> and <code class="inline-code">ADMIN_PATH=admin</code>. The panel then answers at <code class="inline-code">{{ $publicUrl }}/admin</code> with the same guard, timeout and IP allowlist.</p>
          </div>

          <details class="rounded-lg border border-line bg-sunken/30 p-3">
            <summary class="cursor-pointer text-[12.5px] font-semibold text-ink">Local hosts-file testing without DNS</summary>
            <p class="mt-2">On a developer machine, map the production-style names to loopback before changing <code class="inline-code">ADMIN_HOST</code>:</p>
<pre class="mt-2 overflow-x-auto font-mono text-[11px] leading-relaxed">127.0.0.1  mira.localhost
127.0.0.1  admin.mira.localhost
127.0.0.1  api.mira.localhost</pre>
          </details>
        </div>
      </section>

      <section id="ssl" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">HTTPS and cookies</h2>
            <p class="card-sub">Do this before pointing real users at the site.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p>Use your host's free certificate (cPanel AutoSSL, Let's Encrypt or Cloudflare). Then set the canonical URL to HTTPS and force secure cookies:</p>
<pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[10.5px] leading-relaxed text-sub">APP_URL=https://example.com
SESSION_SECURE_COOKIE=true

# Apache: redirect plain HTTP once the certificate is validated
RewriteEngine On
RewriteCond %{HTTPS} off
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]</pre>
          <p>If you terminate TLS at a proxy, forward <code class="inline-code">X-Forwarded-Proto: https</code> and trust the proxy, otherwise Laravel generates <code class="inline-code">http://</code> asset and redirect URLs.</p>
        </div>
      </section>

      <section id="oauth" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">OAuth and social login</h2>
            <p class="card-sub">Configure Google and GitHub from the admin panel, then register the exact callback.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p>Open <a class="link" href="{{ route('admin.settings.index', ['group' => 'oauth']) }}">Settings → OAuth</a>. The page shows the exact callback URL, the current status and a copy button for each provider. Database values override the <code class="inline-code">GOOGLE_*</code> / <code class="inline-code">GITHUB_*</code> environment fallback, and no restart is needed.</p>
          <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">Google callback</p>
              <p class="mt-1 break-all font-mono text-[10.5px] text-ink">{{ $publicUrl }}/auth/google/callback</p>
              <p class="mt-2 text-[12px]">Client ID ends with <code class="inline-code">.apps.googleusercontent.com</code>. Client secret starts with <code class="inline-code">GOCSPX-</code>.</p>
            </div>
            <div class="rounded-lg border border-line bg-sunken/40 p-3.5">
              <p class="font-medium text-ink">GitHub callback</p>
              <p class="mt-1 break-all font-mono text-[10.5px] text-ink">{{ $publicUrl }}/auth/github/callback</p>
              <p class="mt-2 text-[12px]">Create the OAuth App under GitHub → Settings → Developer settings. Homepage URL is the public site.</p>
            </div>
          </div>
          <div class="rounded-lg border border-warning/30 bg-warning-soft px-3.5 py-3 text-[12px] leading-relaxed">
            <p class="flex items-start gap-2"><i data-lucide="triangle-alert" class="mt-0.5 size-3.5 shrink-0 text-warning"></i><span><span class="font-semibold text-ink">Google and local hostnames.</span> Google only accepts plain HTTP for <code class="inline-code">localhost</code> and <code class="inline-code">127.0.0.1</code>. A custom name such as <code class="inline-code">mira.localhost</code> or <code class="inline-code">mira.test</code> produces an <code class="inline-code">invalid_request</code> at Google. For local OAuth, browse <code class="inline-code">http://localhost/mira</code> (or <code class="inline-code">http://127.0.0.1/mira</code>), set <code class="inline-code">APP_URL</code> to that exact URL, and register that callback. GitHub accepts custom local hosts but still requires an exact match.</span></p>
          </div>
          <p>The most common failures are <code class="inline-code">invalid_client</code> (the secret was pasted into the client ID field), <code class="inline-code">redirect_uri_mismatch</code> (scheme, host, port or path differs), and <code class="inline-code">invalid_request</code> for a <code class="inline-code">.localhost</code> or <code class="inline-code">.test</code> host. The full error table is in <a class="link" href="{{ route('admin.docs.index') }}#oauth">Admin guide → Google &amp; GitHub sign-in</a>.</p>
        </div>
      </section>

      <section id="api" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Enabling api.example.com</h2>
            <p class="card-sub">Optional, but nicer for developers than a path.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p>There is no separate API admin panel. API keys, usage, webhooks and the API reference live in the customer dashboard on the public site. The <code class="inline-code">api.</code> hostname is an optional alias for the same <code class="inline-code">/v1</code> routes, so developers can use <code class="inline-code">https://api.example.com/v1</code> instead of a path on the marketing domain.</p>
          <p>The API routes are registered under <code class="inline-code">/v1</code> for every public host. Point the <code class="inline-code">api.</code> hostname at the same document root and it works as soon as DNS and the vhost exist. The admin host stays excluded.</p>
          <ol class="list-decimal space-y-1 pl-5">
            <li>Create the DNS record: <code class="inline-code">api</code> → same A/CNAME as the public site.</li>
            <li>Add the hostname to the certificate (or issue a wildcard).</li>
            <li>Add a vhost/server block with the same <code class="inline-code">public/</code> document root.</li>
            <li>In <span class="font-semibold text-ink">Admin → Settings → Developers</span>, set <span class="font-semibold text-ink">API base URL</span> to <code class="inline-code">https://api.example.com/v1</code>.</li>
            <li>Smoke test: <code class="inline-code">curl https://api.example.com/v1/health</code>. The same endpoint must keep working at <code class="inline-code">{{ $publicUrl }}/v1/health</code>.</li>
          </ol>
          <div class="rounded-lg border border-info/30 bg-info-soft px-3.5 py-3 text-[12px] leading-relaxed">
            <p class="flex items-start gap-2"><i data-lucide="info" class="mt-0.5 size-3.5 shrink-0 text-info"></i><span>The browser dashboard calls the API through the app URL, not the public API base. Changing this setting only updates documentation, code samples and the public API identity. You do not need <code class="inline-code">api.</code> to use the API; it is a convenience hostname.</span></p>
          </div>
        </div>
      </section>

      <section id="payments" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Payments and webhooks</h2>
            <p class="card-sub">Hosted checkout drivers, inbound webhooks and billing reconciliation.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p>Billing lives under <strong>Admin &rarr; Billing</strong> and in <code class="inline-code">app/Support/Payments</code>. <code class="inline-code">GatewayManager</code> resolves a <code class="inline-code">PaymentGateway</code> to one of seven drivers (Stripe, PayPal, Razorpay, Paystack, SSLCommerz, bKash, Nagad); <code class="inline-code">PaymentService</code> owns checkout, verified returns, webhook processing, entitlements, invoices and refunds. Credentials are stored encrypted with <code class="inline-code">APP_KEY</code>, so back up <code class="inline-code">APP_KEY</code> with the database.</p>
          <div class="rounded-lg border border-line bg-sunken/40 p-3.5 text-[12px] leading-relaxed">
            <p class="font-medium text-ink">Inbound endpoint (public host)</p>
            <code class="inline-code mt-2 block break-all">{{ $publicUrl }}/payments/webhook/{code}</code>
            <p class="mt-2">The path is excluded from CSRF in <code class="inline-code">bootstrap/app.php</code>; each driver verifies the provider signature (or SSLCommerz server validation) on the raw body. Verified events are stored in <code class="inline-code">payment_events</code> and deduplicated by gateway event id. Invalid signatures return <code class="inline-code">400</code>, unknown/disabled gateways return <code class="inline-code">404</code>, and bKash/Nagad reject inbound webhooks. Return URLs use <code class="inline-code">/payments/return/{code}?payment={reference}</code> and are verified server-to-server.</p>
          </div>
          <ul class="list-disc space-y-1.5 pl-5">
            <li>The webhook endpoint must reach the public host, not the admin panel. If Mira is in a subfolder, include it in <code class="inline-code">APP_URL</code>.</li>
            <li>Stripe verifies <code class="inline-code">t</code>/<code class="inline-code">v1</code> signatures with the webhook secret and replay tolerance; PayPal verifies via its API using the stored webhook ID; Razorpay and Paystack use HMAC signatures; SSLCommerz validates through <code class="inline-code">validationserverAPI.php</code>.</li>
            <li>A verified paid webhook can promote a cancelled or failed payment, but a late failure event never downgrades a paid payment. Amount and currency must match the stored payment before activation.</li>
            <li>bKash and Nagad are verified by querying the provider on return and by the <code class="inline-code">billing</code> task, which reconciles recent pending payments.</li>
            <li>Refunds are issued from the payment detail page; pending refunds reserve the refundable balance, and webhook refunds settle pending refunds or record external refunds. A full refund cancels the subscription and downgrades the project to the default plan.</li>
          </ul>
        </div>
      </section>

      <section id="cron" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Cron and scheduled tasks</h2>
            <p class="card-sub">Maintenance, backups, billing reconciliation and cache rebuilds.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p><span class="font-semibold text-ink">VPS or dedicated server.</span> One crontab entry runs everything via the Laravel scheduler, including the <code class="inline-code">billing</code> task every 15 minutes:</p>
<pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[10.5px] leading-relaxed text-sub">* * * * * cd /var/www/mira &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</pre>
          <p><span class="font-semibold text-ink">Shared hosting without SSH.</span> Generate or rotate the token under <a class="link" href="{{ route('admin.system.index') }}">Cron &amp; tasks</a> and call the URL once a day from the panel's Cron Jobs screen:</p>
          @if ($cronToken !== '')
<pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[10.5px] leading-relaxed text-sub">{{ $publicUrl }}/cron/{{ $cronToken }}</pre>
<p>If you sell plans and the panel allows sub-hour jobs, also call <code class="inline-code">{{ $publicUrl }}/cron/{{ $cronToken }}?task=billing</code> every 15 minutes, or at least once a day.</p>
          @else
            <p class="text-[12px] text-muted">No cron token exists yet. Open <a class="link" href="{{ route('admin.system.index') }}">Cron &amp; tasks</a> and generate one, then return here for the exact URL.</p>
          @endif
          <p>The tasks are maintenance, database backup, billing reconciliation and cache rebuild. The <code class="inline-code">billing</code> task expires stale checkouts, reconciles up to 50 recent pending payments per gateway, expires lapsed subscriptions and downgrades projects to the default plan. You can also run <code class="inline-code">php artisan mira:run-task billing</code> manually. A JSON response containing <code class="inline-code">"ok":true</code> confirms a web cron run.</p>
        </div>
      </section>

      <section id="updates" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Shipping an update</h2>
            <p class="card-sub">Safe order for code, dependencies and schema.</p>
          </div>
        </div>
        <div class="card-body space-y-4 text-[13px] leading-relaxed text-sub">
          <p>Back up first from <a class="link" href="{{ route('admin.backups.index') }}">Backups</a>, then run:</p>
<pre class="overflow-x-auto rounded-lg border border-line bg-sunken/60 p-3 font-mono text-[10.5px] leading-relaxed text-sub">php artisan down --retry=60
git pull --ff-only
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci &amp;&amp; npm run build        # only when assets changed
php artisan optimize:clear
php artisan optimize
php artisan up</pre>
          <p>On shared hosting, upload changed files, run the database migrations from the host's terminal if available, or import the SQL from your local database. Never upload a local <code class="inline-code">.env</code>, <code class="inline-code">database/database.sqlite</code> or <code class="inline-code">storage/installed.lock</code> from another environment.</p>
          <div class="rounded-lg border border-warning/30 bg-warning-soft px-3.5 py-3 text-[12px] leading-relaxed">
            <p class="flex items-start gap-2"><i data-lucide="triangle-alert" class="mt-0.5 size-3.5 shrink-0 text-warning"></i><span><span class="font-semibold text-ink">The installer is not an update tool.</span> Keep <code class="inline-code">storage/installed.lock</code> in place. An existing install with a valid <code class="inline-code">.env</code> and database is recognised automatically and writes the lock on its next request, but a fresh upload without them is sent to the installer. Never submit the installer form on a live database unless you intend to replace the administrator.</span></p>
          </div>
        </div>
      </section>

      <section id="troubleshooting" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Troubleshooting</h2>
            <p class="card-sub">The failures that account for almost every report.</p>
          </div>
        </div>
        <div class="card-body space-y-3 text-[13px] leading-relaxed text-sub">
          <div class="divide-y divide-line rounded-lg border border-line">
            @foreach ([
                ['Site loads without CSS or JavaScript', 'Check the generated asset URLs in the page source, then APP_URL and the .htaccess layout. Subfolder installs must not hard-code /assets. Clear the view cache with php artisan optimize:clear.'],
                ['Admin URL returns 404', 'ADMIN_HOST must exactly match the hostname in the browser, including www. In single-host mode leave ADMIN_HOST empty and use /admin. Clear the config cache after editing .env.'],
                ['Redirect loop back to /install/', 'The lock file is missing or storage/ is not writable. Confirm storage/installed.lock exists. If an .env and database are present the app recreates the lock automatically; if storage/install-in-progress exists from a failed attempt, fix the reported problem and submit the installer again.'],
                ['500 after upload, no styles either', 'APP_KEY is missing. Delete the incomplete .env and reopen the site so the installer can run, or run php artisan key:generate.'],
                ['OAuth redirects to the wrong host', 'The callback is generated from the public host the visitor uses. Keep APP_URL equal to the canonical public URL, register that exact callback, and do not mix localhost with 127.0.0.1.'],
                ['Google shows invalid_client or redirect_uri_mismatch', 'The client ID and secret are swapped or the callback is not registered exactly. Google IDs end with .apps.googleusercontent.com; secrets start with GOCSPX-. Register the exact callback shown under Settings → OAuth.'],
                ['Google shows invalid_request for mira.localhost', 'Google rejects *.localhost and *.test redirect hosts. Test OAuth at http://localhost/mira or http://127.0.0.1/mira, or use a real HTTPS domain.'],
                ['Mixed content warnings', 'APP_URL must use https after TLS is enabled. Set SESSION_SECURE_COOKIE=true. If a proxy terminates TLS, forward X-Forwarded-Proto.'],
                ['Cron URL returns 403/404', 'The token is wrong or the route is throttled. Rotate the token and use the exact URL shown under Cron & tasks.'],
                ['Payment webhook returns 400/404', 'A 400 means signature or payload verification failed: confirm the webhook secret/ID and exact public-host URL. For Stripe the signing secret starts with whsec_ and is not the webhook URL. A 404 means the gateway code is unknown or disabled. Check payment_events under Billing -> Payments.'],
                ['Checkout fails with cURL error 60 / SSL certificate error', 'PHP has no CA trust store configured. Set MIRA_CA_BUNDLE in .env to a readable bundle such as C:\\xampp\\apache\\bin\\curl-ca-bundle.crt, or configure curl.cainfo/openssl.cafile in php.ini. Mira also auto-detects common OS stores and the bundled resources/certs/cacert.pem. Never disable TLS verification; clear config cache after editing .env.'],
                ['Pending payments or lapsed plans do not update', 'Schedule the billing task every 15 minutes via the scheduler or ?task=billing, or press Reconcile on the payment. Check Cron & tasks for the latest billing run.'],
                ['Gateway credentials stopped working after moving hosts', 'APP_KEY changed, so encrypted credentials cannot be decrypted. Restore the original APP_KEY or re-enter credentials under Billing -> Payment gateways.'],
            ] as [$problem, $fix])
              <div class="p-3.5">
                <p class="font-semibold text-ink">{{ $problem }}</p>
                <p class="mt-1 text-[12px]">{{ $fix }}</p>
              </div>
            @endforeach
          </div>
          <p class="text-[12px]">Logs live in <code class="inline-code">storage/logs/laravel.log</code>. Installer failures are appended to <code class="inline-code">storage/logs/installer.log</code>. Set <code class="inline-code">APP_DEBUG=true</code> only temporarily, and never on a public host.</p>
        </div>
      </section>

      <section id="security" class="card scroll-mt-24">
        <div class="card-header">
          <div>
            <h2 class="card-title">Security checklist</h2>
            <p class="card-sub">Before you announce the site.</p>
          </div>
        </div>
        <div class="card-body text-[13px] leading-relaxed text-sub">
          <ul class="list-disc space-y-1.5 pl-5">
            <li>The installer directories are gone and <code class="inline-code">storage/installed.lock</code> exists.</li>
            <li>The seeded administrator password has been replaced by the account created in the installer.</li>
            <li><code class="inline-code">APP_DEBUG=false</code> and <code class="inline-code">APP_ENV=production</code>.</li>
            <li>HTTPS is active and <code class="inline-code">SESSION_SECURE_COOKIE=true</code>.</li>
            <li>The admin host (or <code class="inline-code">/admin</code> path) is protected by a strong password; optionally restrict it with <code class="inline-code">ADMIN_ALLOWED_IPS</code>.</li>
            <li>Google and GitHub OAuth secrets are set only in the admin Settings screen, never committed to the repository. Payment gateway credentials are stored encrypted with <code class="inline-code">APP_KEY</code> and secret fields are write-only.</li>
            <li>The <code class="inline-code">APP_KEY</code> is backed up securely with database snapshots; there is no way to recover encrypted gateway credentials without it.</li>
            <li>Payment webhooks are registered on the public host (<code class="inline-code">/payments/webhook/{code}</code>) and never on the admin host; the <code class="inline-code">billing</code> task runs every 15 minutes if plans are sold.</li>
            <li>Backups run daily and are stored outside the web root when possible.</li>
            <li>Only <code class="inline-code">public/</code>, or the root with the supplied <code class="inline-code">.htaccess</code>, is web-visible. <code class="inline-code">.env</code>, <code class="inline-code">database/</code> and <code class="inline-code">storage/</code> are not downloadable.</li>
          </ul>
        </div>
      </section>
    </div>
  </div>
@endsection
