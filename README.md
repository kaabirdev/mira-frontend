# Mira

Mira is a production-oriented push notification SaaS built on Laravel 12. It ships a
marketing site, a customer dashboard, a real REST API, and a separately-hosted admin CMS
that can rename any public page, manage navigation, redirects and SEO metadata without a
deploy.

The interface keeps the original Swiss/minimal design: light by default, dark and system
themes, Lucide icons, responsive from 375px up, and accessible focus/motion behaviour.

## Features

- **Dynamic marketing site** — every public page is a database record with its own URL
  handle, template, content and SEO fields.
- **Editable handles** — rename `/pricing` to `/pricing-list` in the admin panel. The old
  handle becomes a permanent 301 automatically.
- **Separate admin host** — the CMS only answers on `ADMIN_HOST`, with its own guard,
  idle timeout, optional IP allowlist, audit log and rate limiting. Hosts that cannot create
  a subdomain can set `ADMIN_HOST=` empty to mount the panel at `/admin` on the public host.
- **Real dashboard backend** — projects, subscribers, notifications, deliveries, API keys,
  webhooks, usage and profile/password changes all persist in the database.
- **Payments and billing** — plans with monthly/yearly prices, seven hosted-checkout gateways
  (Stripe, PayPal, Razorpay, Paystack, SSLCommerz, bKash, Nagad), verified webhooks,
  idempotent payment processing, invoices, refunds and subscription reconciliation. Gateway
  credentials are encrypted at rest and configured under **Admin → Billing**.
- **Delivery engine** — quota reservation before queueing, synchronous demo transport,
  delivery attempts, statuses and HMAC-SHA256 signed webhooks.
- **SEO controls** — per-page titles, descriptions, keywords, canonicals, robots, Open
  Graph, Twitter cards, JSON-LD, verification codes, generated `sitemap.xml` and
  `robots.txt`.
- **Configurable settings** — site identity, marketing copy, announcements, social links,
  analytics, email sender and SEO defaults are editable at runtime.
- **Social sign-in** — Google and GitHub buttons always appear on login and register.
  Credentials live in the admin panel, with `.env` values as a fallback. Clicking a
  provider that has not been configured returns a friendly notice instead of hiding it.
- **Email templates** — 30 ready-made transactional emails, every one editable. Add your own,
  preview with sample data, send a test, disable without breaking the flow. Sends are logged.
- **Configuration and database backups** — export editable settings, pages, menus, redirects
  and templates as one JSON file, merge it into another install, and download the database.
  A super-admin-only reset returns the site to a clean install while preserving administrators.
- **Built-in guides** — **Admin → Admin guide** documents every setting, the OAuth workflow,
  backups, reset and the deployment checklist. **Admin → Developer guide**, visible to super
  administrators only, covers the web installer, document roots, local hosts, shared hosting,
  DNS, `admin.`/`api.` subdomains, HTTPS, cron and troubleshooting.
- **Cron without a terminal** - scheduled maintenance, backups, billing reconciliation and
  cache rebuilds run from a VPS crontab or a token-protected URL on shared hosting. Every run
  is recorded.
- **Shared hosting or VPS** — ships a root `index.php`, `.htaccess` and `web.config`, a
  bundled importable SQLite database and a self-deleting web installer that needs no shell.
- **Hardened defaults** — CSP and security headers, hashed API keys, CSRF on every form,
  throttled auth endpoints, hashed passwords and no exposed `.php` URLs.

## Requirements

- PHP 8.2+ with `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `zip`
- Composer 2
- Node.js 20+ (tested on Node 26)
- A web server with rewrites enabled (Apache/XAMPP or Nginx)

SQLite is the default database. MySQL/MariaDB works by changing `DB_*` in `.env`.

## Quick start

```bash
composer install
cp .env.example .env          # Windows: copy .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
```

If `database/database.sqlite` does not exist, create an empty file first (`touch
database/database.sqlite`, or `type nul > database\database.sqlite` on Windows). Laravel
also offers to create it during `migrate`.

Then point a virtual host at `public/` and map the two local hostnames:

```
127.0.0.1  mira.localhost
127.0.0.1  admin.mira.localhost
```

On Windows, run the helper from an elevated PowerShell:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/setup-hosts.ps1
```

Restart Apache and open:

- Site: <http://mira.localhost>
- Dashboard: <http://mira.localhost/app>
- Admin: <http://admin.mira.localhost>

See [docs/setup.md](docs/setup.md) for Apache/Nginx examples, MySQL configuration and a
production deployment checklist.

## Install without a terminal

Shared hosting usually gives you FTP and a control panel, not a shell. Mira ships a guided
web installer for exactly that case:

1. Upload the whole project, including `vendor/` (or install Composer from your panel), and
   make the project root, `storage/`, `bootstrap/cache/` and `database/` writable.
2. Open the site. Without `storage/installed.lock`, the first HTML request redirects to
   `<site>/install/` — for example `http://localhost/mira/install/`.
3. Complete the six-step wizard: site name and application URL, administrator account,
   admin layout, SQLite or MySQL, then a review. No commands and no manual `.env` editing.
4. The installer writes `.env` with production defaults and a random `APP_KEY`, provisions
   the database (copying the bundled clean SQLite file or creating the MySQL schema),
   replaces the bundled administrator with the account you entered, writes
   `storage/installed.lock`, and then deletes `install/` and `public/install/`. It streams
   progress to the browser as each stage finishes.
5. You land on the success screen with the admin URL for your chosen layout.

In path mode the same administrator account also becomes a customer, so one login opens
both `/admin` and `/app`.

```text
Fresh install:  https://example.com/install/
Admin (host):   https://admin.example.com/login
Admin (path):   https://example.com/admin/login
```

There are no demo credentials on the login screen. The bundled database is a clean install —
1 placeholder administrator, 11 CMS pages, navigation, all settings, 30 email templates,
3 subscription plans (Free, Growth, Scale) and 7 disabled sandbox payment gateways — and no
demo customers, payments or delivery history.

The installer is also safe if it cannot delete itself: opening it when a lock already exists
shows the installation summary instead of overwriting the site. An existing install that
already has a valid `.env` and database is recognised automatically, so updating the code
never sends a live site back to the installer. Terminal installs keep working as before with
`php artisan migrate --seed` (the seeder adds demo data). Both paths produce the same schema.

To add a populated demo workspace to an existing local install (demo customer, projects,
subscribers, notifications, delivery logs, analytics, API keys, webhooks and sample payment
history), run `php artisan db:seed --class=DemoSeeder`. Add real Stripe test keys to `.env`
(`STRIPE_TEST_SECRET_KEY`, `STRIPE_TEST_PUBLISHABLE_KEY`, `STRIPE_TEST_WEBHOOK_SECRET`) to
enable a real Stripe sandbox checkout; test with card `4242 4242 4242 4242`. The secret key
starts with `sk_test_` and the webhook field takes the `whsec_` signing secret (never the
webhook URL). For local/LAN webhook testing forward Stripe events with `stripe listen` (see
[docs/billing.md](docs/billing.md)). If a gateway call fails with `cURL error 60` on
Windows/XAMPP, set `MIRA_CA_BUNDLE` to a readable CA bundle or let Mira use its bundled
`resources/certs/cacert.pem`; never disable TLS verification. Without keys, gateways stay
disabled rather than falling back to a simulated checkout. The bundled installer database
stays clean and contains no demo customers or delivery history.

Full instructions for XAMPP, shared hosting, root-document-root layouts, DNS, subdomains and
updates are in [docs/setup.md](docs/setup.md) and [INSTALL.txt](INSTALL.txt), and inside the
panel at **Admin → Developer guide**.

## Payments and billing

Billing is managed under **Admin → Billing**: **Plans**, **Payment gateways** and **Payments**.
Customers upgrade on **Usage & billing** (`/app/usage`) by choosing a project, plan, monthly
or yearly cycle and an enabled gateway. See [docs/billing.md](docs/billing.md) for the full
provider reference and operational checklist.

- **Plans** carry their own currency, monthly price, optional yearly price, daily delivery
  limit and feature list. Prices are stored in integer minor units. Free, Growth and Scale
  ship enabled; the default fallback plan must stay free and active. Each plan has **Landing
  page** and **Pricing page** visibility controls, and both public pricing sections render the
  active plans dynamically with centered cards.
- **Gateways** are seeded disabled in sandbox mode with no credentials. Each gateway has a
  charge currency and an admin exchange rate used to convert the plan price. Credentials are
  stored encrypted with `APP_KEY`; secret fields are write-only and never returned to the
  browser.
- **Checkout** creates a pending payment with an idempotency key, redirects to the hosted
  gateway, then verifies the result server-to-server on return. Returning does not trust
  query parameters and never downgrades an already-paid payment.
- **Webhooks** are received at `/payments/webhook/{code}` for Stripe, PayPal, Razorpay,
  Paystack and SSLCommerz. Signatures are verified, events are stored in `payment_events` and
  deduplicated by gateway event id, amounts and currencies are checked, and invalid
  signatures return `400`. bKash and Nagad use server verification and reconciliation only
  and reject webhook callbacks.
- **Entitlements** activate on the first verified paid state: the project joins the plan,
  a subscription is created (renewals extend the current expiry), a sequential invoice
  (`INV-YYYY-000123`) is issued, and `payment-receipt` / `invoice-ready` emails are sent.
- **Refunds** are issued from the admin payment page, reserve the refundable balance while
  pending, settle from provider webhooks, and cancel the subscription and downgrade the
  project on a full refund.
- **Reconciliation** runs through the `billing` cron task every 15 minutes: it expires stale
  checkouts, reconciles recent pending payments with the gateway and downgrades lapsed
  subscriptions.

Webhook and return URLs are derived from `APP_URL`; register
`https://example.com/payments/webhook/{code}` in the provider dashboard. bKash and Nagad
need no webhook URL. Switch a gateway to **Live** only after a successful sandbox payment
and refund.

## Social sign-in

Google and GitHub are configured in **Admin → Settings → OAuth**; no restart is required.
The settings page shows the exact callback URL, the current status and a copy button.
Register these callback URLs with the provider:

```text
https://example.com/auth/google/callback
https://example.com/auth/github/callback
```

The values have distinct shapes: Google client IDs end with
`.apps.googleusercontent.com`, Google client secrets start with `GOCSPX-`, and GitHub
gives you a separate client ID and secret. Pasting a secret into the client ID field
produces `invalid_client`; a callback that differs by scheme, host, port or path produces
`redirect_uri_mismatch`.

For local Google testing use `http://localhost/mira/auth/google/callback` or
`http://127.0.0.1/mira/auth/google/callback`. Google rejects custom names such as
`mira.localhost` and `mira.test` with `invalid_request`. Browse the same URL you register
and keep `APP_URL` equal to it. GitHub accepts custom local hosts but still requires an
exact callback match.

Both buttons are always rendered so visitors can discover the feature. A provider only
completes the OAuth handshake when it is enabled *and* has both a client ID and secret;
otherwise the click returns a friendly message on the login page. `GOOGLE_*` / `GITHUB_*`
in `.env` are a fallback for terminal-based deployments and are overridden by the admin
values. Mira also checks the credential shape and callback host before contacting the
provider, so common copy/paste mistakes produce a readable notice instead of a provider
error page.

The public documentation page is a CMS page. Edit its HTML under **Admin → Pages →
Documentation**; the sidebar, mobile contents menu and filter are generated from the
`<section id="…" data-doc-section>` headings. The API base URL and “updated” label come
from **Settings → Developers**.

## Email templates

**Admin → Email templates** lists 30 ready-made messages covering account, security,
billing, usage, notifications and system mail. Every template is editable, previewable and
test-sendable. Templates use `{{ variable }}` placeholders; values are HTML-escaped and the
branded layout wraps bodies that do not include their own `<html>` tag. Sending a test with
`MAIL_MAILER=log` writes the message to `storage/logs/laravel.log`.

## Backups and cron

**Admin → Backups** downloads a JSON configuration file (settings, pages, menus, redirects,
email templates), imports one back by merging by key, and downloads or stores database
snapshots. Plans, gateways, payments, subscriptions and refunds are only in the database
backup; gateway credentials are encrypted with `APP_KEY`. A super administrator can also
**reset the database** there: it clears every data table except migrations, administrators
and sessions, then rebuilds the site with the default pages, settings, menus, templates,
plans and gateways. **Admin → Cron & tasks** runs maintenance, backup, billing and cache
tasks, shows the run log and provides a token-protected `/cron/{token}` URL for panels
without a shell.

```bash
php artisan mira:run-task all        # maintenance + backup + billing + cache
php artisan mira:run-task billing    # reconcile payments and lapsed plans
php artisan mira:run-task backup      # single task
```

VPS crontab: `* * * * * cd /var/www/mira && php artisan schedule:run`. Shared hosting:
schedule the web cron URL once a day in cPanel → Cron Jobs. Both options are documented on
the Cron & tasks page and in [docs/setup.md](docs/setup.md).

## Updating a deployment

A full checklist ships inside the panel at **Admin → Admin guide → Pushing an update** and
**Admin → Developer guide → Shipping an update**, with
the public URL, admin host and API base URL for the current install filled in. The short
version:

```bash
php artisan down --retry=60
git pull --ff-only
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
php artisan up
```

Download the database and configuration from **Admin → Backups** first, and never run
`migrate:fresh` against a live install. [docs/operations.md](docs/operations.md#6-pushing-an-update)
covers rollback and FTP-only deploys.

## Seeded accounts

| Area | Email | Password |
| --- | --- | --- |
| Admin CMS (`admin.mira.localhost`) | `admin@mira.local` | `Admin!Mira2026` |
| Customer dashboard (`mira.localhost`) | `kabir@acme.dev` | `password` |

Change both before deploying. These accounts come from the terminal seeder
(`php artisan migrate --seed`), which also creates 3 projects, 11 pages, 318 subscribers, 12
notifications, delivery history, keys and webhooks. The bundled importable database is a clean
install: administrator only, no demo customer or delivery history. A web install replaces the
placeholder administrator entirely, and no credentials are printed on the login screen.

## Commands

```bash
php artisan migrate:fresh --seed   # local demo reset (drops all tables)
php artisan serve                  # simple PHP server (single host)
php artisan mira:run-task all      # maintenance, backup, billing and cache tasks
php artisan mira:run-task billing  # reconcile pending payments and lapsed plans
npm run build                      # copy JS + compile minified Tailwind CSS
npm run dev                        # same, with CSS watch
php artisan optimize:clear         # clear config/route/view/cache
```

The frontend has no Vite step. `npm run build` copies `resources/js/*.js` into
`public/assets/js` and compiles `resources/css/app.css` into
`public/assets/css/app.css`.

## Project structure

```
app/Http/Controllers/          site, auth, dashboard and admin controllers
app/Http/Controllers/Api/      dashboard JSON API
app/Http/Controllers/Api/V1/   public REST API (v1)
app/Http/Middleware/           host isolation, admin IP/timeout/super, security headers
app/Models/                    Page, Menu, Redirect, Setting, Project, Subscriber, ...
app/Support/                   Settings, PageRepository, SEO, DashboardData, dispatchers
app/Support/Payments/          gateway manager, drivers, money helpers and PaymentService
database/migrations/           schema
database/install/              bundled importable SQLite database
database/seeders/              demo content, platform defaults and email templates
bootstrap/installer.php        base path, install detection and redirect helpers
install/                       self-deleting web installer
resources/views/site/          marketing templates (home, docs, status, default)
resources/views/dashboard/     customer dashboard views
resources/views/admin/         admin CMS views
resources/js/                  dashboard UI, tables, dialogs, charts
resources/css/app.css          Tailwind entry and design tokens
routes/web.php                 admin-first routes, public site, dashboard
routes/api.php                 /v1 endpoints
_legacy/                       original static frontend (reference only)
```

## Documentation

- [Setup and deployment](docs/setup.md)
- [Payments and billing](docs/billing.md)
- [Email templates, backups and cron](docs/operations.md)
- [HTTP API](docs/api.md)
- [CMS and configuration](docs/cms.md)
- [Security model](docs/security.md)
- [SEO and structured data](docs/seo.md)

## Product rules

- Delivery statuses are `Pending`, `Queued`, `Processing`, `Accepted`, `Failed`, `Expired`.
- `Accepted` means the provider accepted the message — not that a device displayed it.
- Every project has 1,000 free delivery units per day by default
  (`MIRA_DAILY_FREE_UNITS`); units are reserved before queueing and warnings start at 80%.
- Secret API keys use `mira_sk_`, are shown once and stored hashed. Publishable keys use
  `mira_pk_` and can only call `subscribers:write`.
- Webhooks are signed with HMAC-SHA256 over `timestamp + "." + rawBody` in
  `X-Mira-Signature`, with `X-Mira-Timestamp` for replay protection.

## License

The application code is provided for the Mira project. Laravel itself is MIT licensed.
