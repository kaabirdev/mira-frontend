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
  idle timeout, optional IP allowlist, audit log and rate limiting.
- **Real dashboard backend** — projects, subscribers, notifications, deliveries, API keys,
  webhooks, usage and profile/password changes all persist in the database.
- **Delivery engine** — quota reservation before queueing, synchronous demo transport,
  delivery attempts, statuses and HMAC-SHA256 signed webhooks.
- **SEO controls** — per-page titles, descriptions, keywords, canonicals, robots, Open
  Graph, Twitter cards, JSON-LD, verification codes, generated `sitemap.xml` and
  `robots.txt`.
- **Configurable settings** — site identity, marketing copy, announcements, social links,
  analytics, email sender and SEO defaults are editable at runtime.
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

## Demo credentials

| Area | Email | Password |
| --- | --- | --- |
| Admin CMS (`admin.mira.localhost`) | `admin@mira.local` | `Admin!Mira2026` |
| Customer dashboard (`mira.localhost`) | `kabir@acme.dev` | `password` |

Change both before deploying. The seeder creates 3 projects, 11 pages, 318 subscribers,
12 notifications, delivery history, keys and webhooks.

## Commands

```bash
php artisan migrate:fresh --seed   # reset demo data
php artisan serve                  # simple PHP server (single host)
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
database/migrations/           schema
database/seeders/              demo content and accounts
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
