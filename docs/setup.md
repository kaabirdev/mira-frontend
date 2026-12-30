# Setup and deployment

## 1. Requirements

| Tool | Version |
| --- | --- |
| PHP | 8.2 or newer |
| Composer | 2.x |
| Node.js | 20+ (tested on 26) |
| Database | SQLite (default) or MySQL 8 / MariaDB 10.4+ |
| Web server | Apache 2.4 with `mod_rewrite`, or Nginx |

Required PHP extensions: `pdo_sqlite` (or `pdo_mysql`), `mbstring`, `openssl`,
`fileinfo`, `tokenizer`, `xml`, `ctype`, `json`, `zip`.

On Windows, enable `zip` in `php.ini` before running Composer:

```ini
extension=zip
```

## 2. Install

```bash
composer install
cp .env.example .env          # Windows: copy .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
```

`php artisan migrate --seed` creates the demo content and accounts. Use
`php artisan migrate:fresh --seed` whenever you want a clean demo database. On an existing
local install, `php artisan db:seed --class=DemoSeeder` adds a populated demo workspace
(demo customer, projects, subscribers, notifications, delivery logs, analytics, API keys,
webhooks and sample payment history) without touching the clean installer database. The
demo seeder never creates fake gateway credentials or a simulated checkout page: add real
Stripe test keys via `STRIPE_TEST_SECRET_KEY`, `STRIPE_TEST_PUBLISHABLE_KEY` and
`STRIPE_TEST_WEBHOOK_SECRET` to enable Stripe sandbox checkout with test card
`4242 4242 4242 4242`; without keys gateways stay disabled. `STRIPE_TEST_SECRET_KEY` must
be a `sk_test_...` API secret key and `STRIPE_TEST_WEBHOOK_SECRET` must be the `whsec_...`
signing secret (never the webhook URL). For a local or LAN install, Stripe cannot deliver
webhooks to a private IP directly: run `stripe listen --forward-to
http://localhost:8000/payments/webhook/stripe` with the Stripe events listed in
[docs/billing.md](billing.md) and paste the listener's active `whsec_...` secret.

If `database/database.sqlite` is missing, create an empty file before migrating
(`touch database/database.sqlite`, or `type nul > database\database.sqlite` on Windows).

### Install without a terminal (shared hosting)

Every shared hosting account can run Mira without shell access:

1. Upload the project, including `vendor/` (or use your panel's Composer tool). Node.js is
   only needed if you change CSS or JavaScript; built assets are included.
2. Make the project root, `storage/`, `bootstrap/cache/` and `database/` writable (usually
   `755` or `775`, and the root only during installation).
3. Open the site. With no `storage/installed.lock`, the first HTML request redirects to
   `<site>/install/` — for example `http://localhost/mira/install/` — before Laravel boots,
   so a missing `APP_KEY` is not a problem.
4. Complete the six-step wizard:

   | Step | What it asks for |
   | --- | --- |
   | Welcome | Environment checks and what the installer will do |
   | Site | Site name and the full application URL: `https://example.com`, `http://localhost/mira`, … |
   | Administrator | Name, email and password for the first super administrator |
   | Admin panel | Dedicated subdomain (default for real domains) or `/admin` path (default for localhost/IPs) |
   | Database | SQLite (copies the bundled clean file) or MySQL (creates the database and runs migrations) |
   | Review | A summary of every choice, with an edit link back to each step |

   In path mode the final step explains that the administrator is created as both an
   administrator and a customer, so the same email and password also open `/app`.

5. The installer writes `.env` with `APP_ENV=production`, `APP_DEBUG=false` and a random
   `APP_KEY`, provisions the database, replaces the bundled placeholder administrator, writes
   `storage/installed.lock`, then deletes `install/` and `public/install/`. It streams each
   stage to the browser and shows the sign-in URL when it finishes. A normal request also
   removes any installer folder a Windows host kept locked during the run.

The bundled database is a clean install (1 placeholder admin, 11 pages, menus, settings, 30
email templates, 3 subscription plans, 7 disabled sandbox payment gateways, no demo
customers). The terminal seeder remains available as an alternative and also loads demo
data.

If the installer cannot delete itself, opening it after a successful install shows the
installation summary and does not overwrite the site. Remove `install/` and
`public/install/` over FTP anyway; the application never needs them again. Installer
failures are appended to `storage/logs/installer.log`.


### Root document root (no `public/` targeting)

Some hosts will not let you point a domain at `public/`. Mira includes a root `index.php`,
`.htaccess` (Apache) and `web.config` (IIS) for that case:

- `index.php` serves built assets from `public/` and boots the Laravel front controller.
- `.htaccess` blocks `app/`, `config/`, `database/`, `storage/`, `vendor/`, dotfiles,
  archives and `.php` source, then maps requests into `public/`.
- `public/.htaccess` redirects any direct `/public/...` URL to its clean equivalent, so
  `/public/index.php` becomes `/`.
- URLs never expose `.php`: `/index.php` redirects to `/`.

When possible, prefer pointing the document root at `public/`; the root mode exists for
hosts that cannot.

### Environment

`.env.example` documents every Mira-specific key:

| Key | Purpose | Default |
| --- | --- | --- |
| `APP_URL` | Canonical public origin | `http://mira.localhost` |
| `ADMIN_HOST` | Hostname that serves the admin CMS; empty means single-host mode | `admin.mira.localhost` |
| `ADMIN_PATH` | Path used for admin routes in single-host mode | `admin` |
| `ADMIN_ALLOWED_IPS` | Comma-separated IPs/CIDRs allowed to reach admin; empty means all | empty |
| `ADMIN_SESSION_TIMEOUT` | Admin idle timeout in minutes | `60` |
| `MIRA_DAILY_FREE_UNITS` | Daily quota per project | `1000` |
| `MIRA_PAGE_CACHE_TTL` | Page/settings cache seconds | `300` |
| `MIRA_CA_BUNDLE` | Optional path to a CA bundle for outbound HTTPS (payment gateways, webhooks). Empty auto-detects the PHP/OS trust store, then falls back to the bundled `resources/certs/cacert.pem` | empty |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` | Google OAuth fallback when the admin values are empty | empty |
| `GITHUB_CLIENT_ID` / `GITHUB_CLIENT_SECRET` | GitHub OAuth fallback when the admin values are empty | empty |

`ADMIN_HOST` must exactly match the host the browser requests. Use a dedicated subdomain
in production, for example `admin.example.com`. If a host cannot create subdomains, leave
`ADMIN_HOST=` empty: admin routes then mount at `ADMIN_PATH` (`/admin` by default) on the
application host, still protected by the admin guard, idle timeout and optional IP allowlist.

### Outbound HTTPS and CA bundles

Outbound API calls to payment gateways (Stripe, PayPal, Razorpay, Paystack, SSLCommerz,
bKash, Nagad) use normal TLS certificate verification. On Windows/XAMPP, PHP often has
`curl.cainfo` and `openssl.cafile` unset, which produces `cURL error 60: SSL certificate
problem: unable to get local issuer certificate`. Set `MIRA_CA_BUNDLE` in `.env` to a
readable CA bundle path, for example:

```dotenv
MIRA_CA_BUNDLE=C:\xampp\apache\bin\curl-ca-bundle.crt
```

You can also configure `curl.cainfo` and `openssl.cafile` in `php.ini`. When
`MIRA_CA_BUNDLE` is empty, Mira checks the PHP ini values and common OS/web-stack trust
stores, then falls back to the bundled Mozilla CA bundle at `resources/certs/cacert.pem`.
Never disable TLS verification. Clear cached configuration (`php artisan config:clear`)
after changing `.env`.

OAuth credentials are normally stored in the database through **Admin → Settings → OAuth**,
so they can be changed without editing files or restarting PHP. The `GOOGLE_*` and
`GITHUB_*` values above are only a fallback for terminal deployments. Callback URLs:

```text
https://example.com/auth/google/callback
https://example.com/auth/github/callback
```

The two fields have different shapes:

- Google **Client ID**: ends with `.apps.googleusercontent.com`.
- Google **Client secret**: starts with `GOCSPX-` (Google shows it only once).
- GitHub **Client ID** and **Client secret**: copy each from the OAuth App page.

A secret pasted into the client ID field produces Google `invalid_client`; a mismatched
callback produces `redirect_uri_mismatch`. The settings page prints the exact callback URL
and warns before the handshake when it can detect one of these mistakes.

For local Google testing use the literal loopback names, not a custom `.localhost` or
`.test` host:

```text
http://localhost/mira/auth/google/callback
http://127.0.0.1/mira/auth/google/callback
```

Google rejects `http://mira.localhost/...` with `invalid_request` because `.localhost`
subdomains are not public suffixes. Browse Mira at the same URL you register and set
`APP_URL` to it. GitHub accepts custom local hosts, but its callback must still match
exactly. Both buttons always render on login and register. A provider only completes the
handshake when it is enabled and both credentials exist; otherwise the click returns to
the login page with a friendly notice instead of a 404. Mira also checks the credential
shape and callback host before contacting the provider.

### MySQL instead of SQLite

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=mira
DB_USERNAME=mira
DB_PASSWORD=secret
```

Then run `php artisan migrate --seed`.

## 3. Local hostnames

Local installs default to single-host mode, so `http://localhost/mira/admin` works with no
hosts-file changes. To exercise the production-style dedicated admin host, add two names.

For the dedicated-host layout, add to `C:\Windows\System32\drivers\etc\hosts` (Administrator):

```
127.0.0.1  mira.localhost
127.0.0.1  admin.mira.localhost
```

Or run the included helper from an elevated PowerShell:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/setup-hosts.ps1
```

On macOS/Linux edit `/etc/hosts` with the same two lines. Then set
`ADMIN_HOST=admin.mira.localhost`; the public site returns 404 for admin routes and the panel
only answers on the admin host.

## 4. Web server

### Apache (XAMPP)

Enable the vhost include in `httpd.conf`:

```apache
Include conf/extra/httpd-vhosts.conf
```

Then point both hosts at `public/`:

```apache
<VirtualHost *:80>
    ServerName mira.localhost
    DocumentRoot "C:/xampp/htdocs/mira/public"
    <Directory "C:/xampp/htdocs/mira/public">
        Options FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.php
    </Directory>
</VirtualHost>

<VirtualHost *:80>
    ServerName admin.mira.localhost
    DocumentRoot "C:/xampp/htdocs/mira/public"
    <Directory "C:/xampp/htdocs/mira/public">
        Options FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.php
    </Directory>
</VirtualHost>
```

The repository's `public/.htaccess` sends everything to `index.php`, so URLs never expose
`.php` and unknown paths fall through to the CMS router.

Run `httpd -t` before restarting Apache.

### Nginx

```nginx
server {
    listen 80;
    server_name mira.localhost admin.mira.localhost;
    root /var/www/mira/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }

    location ~ /\.(?!well-known).* { deny all; }
}
```

### Single-host option

The dedicated admin host is the strongest layout, but it is not required. With
`ADMIN_HOST=` empty, the panel answers at `/<ADMIN_PATH>` (`/admin` by default) on the
application host. Local installs default to this mode; the installer picks it automatically
for `localhost`, `127.0.0.1`, `*.localhost` and `*.test`.

```dotenv
APP_URL=http://localhost/mira
ADMIN_HOST=
ADMIN_PATH=admin
```

In this mode the public site and the admin panel share one hostname. The admin guard,
session timeout, rate limiting and `ADMIN_ALLOWED_IPS` still apply. Do not remove the host
middleware in dedicated-host mode to work around DNS; doing so weakens the security
separation.

`php artisan serve` works in single-host mode without hosts entries. To exercise the
dedicated-host layout locally, use the hosts entries above and `ADMIN_HOST=admin.mira.localhost`.

## 5. Assets

The project uses Tailwind CLI, not Vite:

```bash
npm install
npm run build     # production CSS + JS copy
npm run dev       # watch mode
```

Rebuild after changing Blade classes, `resources/css/app.css` or `resources/js/*.js`.
`public/assets/css/app.css` and `public/assets/js/*.js` are build outputs.

## 6. Accounts

The terminal seeder creates:

- Admin: `admin@mira.local` / `Admin!Mira2026`
- Customer: `kabir@acme.dev` / `password`

The bundled importable database (`database/install/mira.sqlite`) contains the same admin,
pages, settings, menus and templates but no demo customer or delivery history. The web
installer replaces the bundled administrator with the account entered in the form, so a fresh
upload never keeps the placeholder password. The sign-in and registration screens do not
print demo credentials.

After signing into the admin host you can create additional admins under **Admins**
(super administrators only), change your password, and manage pages, menus, redirects,
settings and the audit log. New customers can self-register on the public site.

## 7. Payments and billing

Mira ships with plans and seven payment gateway drivers: Stripe, PayPal, Razorpay, Paystack,
SSLCommerz, bKash and Nagad. The full provider reference, event lists, refund rules and
reconciliation details are in [docs/billing.md](billing.md).

- **Admin → Billing → Plans** manages plan prices, currencies, yearly prices, daily delivery
  limits, features and **Landing page / Pricing page** visibility. Free, Growth and Scale are
  seeded; the default fallback plan must stay free and active. The public landing and pricing
  pages load active plans dynamically, so price cards stay centered and always match the admin
  settings.
- **Admin → Billing → Payment gateways** configures each provider. Gateways start disabled in
  sandbox mode with no credentials. Credentials are stored encrypted with `APP_KEY`; secret
  fields are write-only. Each gateway has a supported charge currency and an exchange rate
  used to convert the plan price (use `1` when both currencies match).
- **Admin → Billing → Payments** lists transactions, gateway events, invoices and refunds,
  and provides the **Reconcile** and **Issue refund** actions.
- Customers upgrade from **/app/usage**. Checkout goes to the hosted gateway and the result
  is verified server-to-server on return; webhooks confirm status and refunds.

Webhook URLs are derived from `APP_URL` (`https://example.com/payments/webhook/{code}`) for
Stripe, PayPal, Razorpay, Paystack and SSLCommerz. Register them on the public host in each
provider dashboard with the events listed in [docs/billing.md](billing.md). bKash and Nagad
have no signed webhook; Mira verifies returns by querying the provider and reconciles pending
payments with the `billing` task. Return URLs are generated per checkout and need no provider
configuration.

Before switching a gateway to **Live**:

1. Serve the site over HTTPS with `APP_URL` set to the exact public origin (including any
   subfolder).
2. Complete an end-to-end sandbox payment, invoice check, webhook delivery and full refund.
3. Replace test credentials with live credentials, register the live webhook if the provider
   separates sandbox and live endpoints, then switch Mode to Live and enable the gateway.
4. Run the scheduler (see [docs/billing.md](billing.md) and [docs/operations.md](operations.md))
   so `billing` reconciles pending payments and expires lapsed plans every 15 minutes.

## 8. Production checklist

1. Set `APP_ENV=production` and `APP_DEBUG=false` (the installer already does).
2. Generate a fresh `APP_KEY`; never reuse the demo key (the installer already does).
3. Set `APP_URL=https://example.com` and either `ADMIN_HOST=admin.example.com` or, for a
   single-host install, `ADMIN_HOST=` with `ADMIN_PATH=admin`.
4. Serve exclusively over HTTPS and set `SESSION_SECURE_COOKIE=true`.
5. Set `ADMIN_ALLOWED_IPS` to your office/VPN ranges when practical.
6. Confirm the web installer created your administrator, then remove any seeded demo accounts
   and customer passwords that remain from a terminal seeder run.
7. Configure backups; the database holds all pages, settings and delivery history. Use
   **Admin → Backups** or the daily `backup` task.
8. Run `php artisan optimize` (config/route/view cache) and `npm run build`.
9. Ensure `storage/` and `bootstrap/cache/` are writable, `storage/installed.lock` exists and
   `install/` / `public/install/` are gone. The web root is `public/` when possible, or the
   project root with the bundled `index.php` and `.htaccess`.
10. Keep `.env`, `storage/`, `vendor/` and `node_modules/` outside the served directory.
11. Point the same document root at both hosts; isolate them at the DNS/proxy layer if
    your infrastructure supports it.
12. Configure `MAIL_*`, then send a test from **Admin → Email templates**.
13. Add the scheduler (`schedule:run` or the web cron URL) and confirm a run appears under
    **Admin → Cron & tasks**. Keep the 15-minute `billing` task running if you sell plans.
14. Configure plans, gateway credentials and webhook URLs, complete a sandbox payment and
    refund, then switch enabled gateways to Live. Back up `APP_KEY` with the database because
    gateway credentials are encrypted with it.
15. Review `docs/security.md` and `docs/billing.md` before going live.

### Taking the admin panel live on admin.example.com

1. Create a DNS A/AAAA (or CNAME) record for `admin.example.com` pointing at the same
   server as the public site.
2. Add a vhost/server block with `ServerName admin.example.com` and the same `public/`
   document root. Include the name on the TLS certificate (a wildcard is easiest).
3. Set `APP_URL=https://example.com` and `ADMIN_HOST=admin.example.com` in `.env`, then
   run `php artisan optimize:clear`.
4. Open `https://admin.example.com/login`. Requesting `/admin` on the public host should
   return 404, which confirms the host isolation.
5. If the host cannot create subdomains, leave `ADMIN_HOST=` empty and use
   `https://example.com/admin` instead. The guard, idle timeout and `ADMIN_ALLOWED_IPS`
   apply in both modes.

### Optional api.example.com hostname

The API does not have a separate admin panel. API keys, usage, webhooks and the API
reference are in the customer dashboard on the public site. The API itself is always at
`/v1` on every public host.

1. Add `api.example.com` to DNS with the same target as the public site.
2. Add it to the certificate and to the same `public/` vhost/server block.
3. Set the **API base URL** to `https://api.example.com/v1` under
   **Admin → Settings → Developers**.
4. Confirm both `https://api.example.com/v1/health` and
   `https://example.com/v1/health` respond.

## 9. Operations

- Page and settings caches are keyed in the configured cache store. Publishing, editing
  or rebuilding from the admin panel flushes the relevant keys.
- Queues: the demo transport processes sends synchronously. If you move delivery to a
  queue, run `php artisan queue:work` under a supervisor.
- Logs are written to `storage/logs/laravel.log` by default.

### Scheduled tasks

`routes/console.php` registers four tasks:

| Task | Schedule | What it does |
| --- | --- | --- |
| `maintenance` | daily 02:15 | Prunes old deliveries, webhook attempts, audit rows, email logs and expired reset tokens |
| `backup` | daily 02:45 | Writes a database snapshot to `storage/app/backups` and applies retention |
| `billing` | every 15 minutes | Expires stale checkouts, reconciles pending gateway payments and downgrades lapsed subscriptions |
| `cache` | Mondays 03:15 | Flushes page, settings and navigation caches |

Every task is whitelisted in `App\Support\CronRunner`, records a row in `cron_runs`, and can
be run manually:

```bash
php artisan mira:run-task all
php artisan mira:run-task maintenance
php artisan mira:run-task backup
php artisan mira:run-task billing
php artisan mira:run-task cache
```

**VPS / dedicated server** — one crontab entry is enough:

```cron
* * * * * cd /var/www/mira && php artisan schedule:run >> /dev/null 2>&1
```

**Shared hosting without a shell** — copy the token-protected URL from
**Admin → Cron & tasks** and add it as a daily cron job (cPanel → Cron Jobs):

```text
https://example.com/cron/TOKEN
https://example.com/cron/TOKEN?task=backup
```

The endpoint accepts `GET` or `POST`, returns JSON, is rate limited, and returns 404 for an
unknown token. Rotate the token from the same page if it leaks. Hosting panels that only
accept commands can use
`wget -q -O /dev/null "https://example.com/cron/TOKEN"`. If you sell plans on shared hosting,
schedule `https://example.com/cron/TOKEN?task=billing` every 15 minutes as well as the daily
`all` run; if the panel only allows daily jobs, run `billing` at least once a day.

**Windows** — Task Scheduler can run
`C:\xampp\php\php.exe C:\xampp\htdocs\mira\artisan mira:run-task all` daily.

Retention windows are settings under the `backup` and `maintenance` groups, so they can be
changed without a deploy.

### Backups

**Admin → Backups** provides two independent backups:

- **Configuration (JSON)** — settings, pages, menus, redirects and email templates. Import
  merges by stable key and never deletes records. Useful for staging → production and for
  reviewing configuration in version control.
- **Database** — SQLite streams the live `.sqlite` file; MySQL/MariaDB generates a portable
  SQL dump. Snapshots can be stored in `storage/app/backups` and downloaded later.

Treat both as secrets: the configuration file can contain OAuth client secrets and the
database contains password hashes, API key hashes and customer data. See
[docs/operations.md](operations.md) for details.

### Email

All transactional email is rendered from database templates. With `MAIL_MAILER=log` (the
default for local development), messages are written to `storage/logs/laravel.log` instead
of being delivered. Configure `MAIL_*` in `.env` for SMTP or a transactional provider, and
set the from address under **Admin → Settings → Email**. See
[docs/operations.md](operations.md).

## 10. Troubleshooting

| Symptom | Fix |
| --- | --- |
| Redirected to `/install/` on every page | `storage/installed.lock` is missing or `storage/` is not writable. An existing `.env` plus database recreates the lock; a failed installer run leaves `storage/install-in-progress`, so fix the reported problem and submit the form again |
| Gateway webhook returns 400/404 | Verify the webhook signing secret/ID, copy the exact `/payments/webhook/{code}` URL and enable the gateway. Stripe's signing secret starts with `whsec_` and is not the webhook URL. See [docs/billing.md](billing.md) |
| Checkout fails with `cURL error 60` or `unable to get local issuer certificate` | Configure `MIRA_CA_BUNDLE` with a readable CA bundle such as `C:\xampp\apache\bin\curl-ca-bundle.crt`, or set `curl.cainfo`/`openssl.cafile` in `php.ini`. Mira also auto-detects common OS stores and the bundled `resources/certs/cacert.pem`. Never disable TLS verification |
| Stripe webhooks do not reach a local/LAN URL | Stripe cannot reach `192.168.x.x` or localhost directly. Forward them with `stripe listen --forward-to http://localhost:8000/payments/webhook/stripe` and save the active listener's `whsec_...` secret, or use a public HTTPS tunnel |
| Installer says a folder is not writable | Fix permissions on the project root, `storage/`, `bootstrap/cache/` or `database/` and reload |
| Admin host returns 404 | Confirm `ADMIN_HOST` matches the requested host and the hosts entry exists, or leave it empty and use `/ADMIN_PATH` |
| Admin returns 403 | `ADMIN_ALLOWED_IPS` does not include your IP |
| Site returns 404 for a page | Publish the page or check its handle under Admin → Pages |
| Old URL does not redirect | A redirect is created automatically on handle change; verify under Admin → Redirects |
| CSS changes missing | Run `npm run build`; `APP_ENV=production` caches views, so run `php artisan view:clear` |
| 500 after deploy | Check `storage/logs`, file permissions and `php artisan optimize:clear` |
| `mira.localhost` does not resolve | Hosts file not saved or DNS cache stale (`ipconfig /flushdns`) |
