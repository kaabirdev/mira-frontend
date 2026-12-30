# Email, backups, social sign-in and cron

This guide covers the operational features that do not need a deploy: transactional email
templates, configuration and database backups, Google/GitHub sign-in, scheduled tasks and
payment reconciliation. Everything here works on shared hosting without a terminal. Payment
gateway configuration, webhooks and refunds are covered in [billing.md](billing.md).

## 1. Email templates

### Where it lives

**Admin → Email templates** (`/emails` on the admin host). The seeder installs 30 templates
across six categories:

| Category | Examples |
| --- | --- |
| `account` | welcome, verify email, invitation, project created, account deleted, contact confirmation |
| `security` | password reset, password changed, email changed, new sign-in, API key created/revoked, security alert |
| `billing` | payment receipt, invoice ready, subscription cancelled, trial ending |
| `usage` | quota warning at 80%, daily quota reached |
| `notifications` | notification completed/failed, subscriber unsubscribed, webhook failing, weekly digest, monthly report |
| `system` | backup completed, scheduled task failed, account locked, admin invitation, admin password reset |

All seeded templates are **system templates**: editable, previewable, enable/disableable,
but not deletable. Custom templates are fully deletable. Disabling a system template makes
the caller fall back to its built-in behaviour where one exists (for example the password
reset flow falls back to Laravel's own notification).

### Editing

Each template has:

- **Key** — stable identifier used in code (`welcome`, `password-reset`, …).
- **Subject** — supports variables.
- **HTML body** — stored HTML. If it has no `<html>` tag, Mira wraps it in the branded
  layout automatically. Inline styles are recommended for email clients.
- **Variables** — comma or newline separated, listed in the editor for reference.
- **Locale** — informational; one row per key.
- **Enabled** — disabled templates are skipped.

Variables use `{{ name }}` syntax. Values are HTML-escaped before insertion, so user names
cannot inject markup. These variables are always available:

`app_name`, `company`, `support_email`, `app_url`, `dashboard_url`, `docs_url`, `year`

The admin editor pre-fills a preview with realistic sample data. **Preview** opens the
rendered HTML in a new tab; **Send a test** sends to any address using the current transport.

### Wiring

Sending goes through `App\Support\MailTemplates`:

```php
use App\Support\MailTemplates;

MailTemplates::send('welcome', $user->email, [
    'name' => $user->name,
    'email' => $user->email,
    'limit' => '1,000',
    'dashboard_url' => route('dashboard'),
]);
```

`send()` never throws. A missing, disabled or failed template returns `false`, and the
attempt is recorded in `email_logs`, visible under **Email templates → Recent sends**.

Currently wired flows: welcome (email and social registration), password reset, password
changed, and social account creation. Other templates are ready to call from the same API.

### Transport

Set `MAIL_*` in `.env` (SMTP, Mailgun, Postmark, SES, …). The sender address and name come
from **Admin → Settings → Email**, falling back to Laravel's defaults. With
`MAIL_MAILER=log`, test messages land in `storage/logs/laravel.log`.

## 2. Configuration backup and restore

**Admin → Backups → Configuration file** exports a JSON document containing:

- settings (including OAuth credentials — treat the file as a secret)
- pages, including content, blocks, SEO and structured data
- menus and their items
- redirects
- email templates and their HTML

Import merges by stable key: existing records are updated, new records are created, and
nothing is deleted. That makes it safe to promote configuration from staging to production
or to restore after an accidental edit. The import is wrapped in a database transaction and
returns per-section counts, which are also written to the audit log.

Format identifier: `mira-config`, version `1`. Files from a newer version are rejected rather
than partially applied. Billing records — plans, gateways, payments, subscriptions, refunds
and invoices — are not part of the configuration file; use a database backup to move or
restore them.

The file is also useful in version control — review the diff between environments before
importing.

## 3. Database backup and restore

**Admin → Backups → Database**:

- **Download database** — SQLite streams the live `.sqlite` file; MySQL/MariaDB generates a
  portable SQL dump with `SHOW CREATE TABLE` and batched inserts.
- **Store a snapshot** — writes the same export to `storage/app/backups` for later download.
  Old snapshots are pruned by the `backup` task according to `backup.retention_days`.

Restore:

- SQLite: stop writes, replace `database/database.sqlite` with the downloaded file (or upload
  it through your panel's file manager), then clear caches.
- MySQL/MariaDB: import the `.sql` file through phpMyAdmin or your panel.

The database contains password hashes, API key hashes, customer data and encrypted payment
gateway credentials. Gateway credentials can only be decrypted with the same `APP_KEY`, so
keep `APP_KEY` backed up with the database; changing it means re-entering gateway credentials.
Store downloads securely and delete them when finished.

### Reset to a clean install

Super administrators can use **Admin → Backups → Reset database**. It truncates every table
except `migrations`, `admins` and `sessions`, then runs `InstallSeeder`, so the site is rebuilt
with the default pages, settings, menus, email templates, three plans and seven disabled
sandbox gateways. Administrator accounts, their passwords and the current session survive;
customers, projects, subscribers, notifications, deliveries, API keys, webhooks, payments,
subscriptions, refunds, invoices, gateway credentials, audit history and OAuth credentials do
not. The confirmation field requires typing `RESET`.

Always download the database and configuration first. On the command line the equivalent
destructive reset is `php artisan migrate:fresh --seed`, but that also removes administrators
and should never run against production.

## 4. Google and GitHub sign-in

### Google

1. Open <https://console.cloud.google.com/apis/credentials>.
2. Create an **OAuth client ID** of type *Web application*.
3. Authorized redirect URI: `https://your-domain/auth/google/callback`.
4. Copy the client ID and secret into **Admin → Settings → OAuth** and enable Google.

### GitHub

1. Open <https://github.com/settings/developers> → **New OAuth App**.
2. Authorization callback URL: `https://your-domain/auth/github/callback`.
3. Copy the client ID and secret into **Admin → Settings → OAuth** and enable GitHub.

### Behaviour

- Both buttons always appear on `/login` and `/register` so visitors can discover the feature.
  A provider only completes the OAuth handshake when it is enabled and both credentials exist;
  otherwise the click redirects back to the login page with a friendly notice instead of a 404.
- An existing account with the same verified email is linked automatically; otherwise a new
  customer, project and welcome email are created.
- Admin accounts cannot sign in with a social provider — the admin panel keeps its own guard.
- Secrets are write-only in the settings form: leaving the field blank keeps the stored value.
- Environment fallback: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GITHUB_CLIENT_ID`,
  `GITHUB_CLIENT_SECRET`. Database values take precedence.
- Requests are rate limited to 30 per minute per IP.

## 5. Scheduled tasks

Four whitelisted tasks run through `App\Support\CronRunner`:

| Task | Default schedule | Purpose |
| --- | --- | --- |
| `maintenance` | daily 02:15 | prune deliveries, webhook attempts, audit rows, email logs and reset tokens |
| `backup` | daily 02:45 | write a database snapshot and prune old ones |
| `billing` | every 15 minutes | expire stale checkouts, reconcile pending gateway payments and downgrade lapsed subscriptions |
| `cache` | Mondays 03:15 | flush page, settings and navigation caches |

Retention is configurable under **Settings → Backup** and **Settings → Maintenance**.
Reconciliation details are in [billing.md](billing.md).

### Terminal / VPS

`routes/console.php` registers the tasks with Laravel's scheduler. Add one crontab entry:

```cron
* * * * * cd /var/www/mira && php artisan schedule:run >> /dev/null 2>&1
```

Run a task directly when needed:

```bash
php artisan mira:run-task all
php artisan mira:run-task maintenance
php artisan mira:run-task billing
```

### Shared hosting

Copy the URL from **Admin → Cron & tasks**:

```text
https://your-domain/cron/TOKEN
https://your-domain/cron/TOKEN?task=backup
https://your-domain/cron/TOKEN?task=billing
```

Add it as a daily cron job in cPanel/Plesk, either as a URL job or with:

```bash
wget -q -O /dev/null "https://your-domain/cron/TOKEN"
```

If you sell plans, also schedule `?task=billing` every 15 minutes when the panel allows
sub-hour schedules; otherwise run it at least daily. The response is JSON with `ok`,
`ran_at` and per-task status/duration/output. An invalid token returns 404; the route is
throttled to 20 requests per minute. Rotate the token from the same page if it is exposed.
Only the four whitelisted task names (`maintenance`, `backup`, `billing`, `cache`) are
accepted — the endpoint cannot run arbitrary Artisan commands.

### Windows

Task Scheduler → Create Basic Task → daily → start a program:

```text
C:\xampp\php\php.exe C:\xampp\htdocs\mira\artisan mira:run-task all
```

Every run, from any trigger, is stored in `cron_runs` and shown under **Cron & tasks**.

## 6. Pushing an update

The same checklist is built into the panel at **Admin → Admin guide → Pushing an update**,
with the deployment URLs for this installation already filled in.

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

- Download the database and configuration from **Admin → Backups** before deploying.
- Never run `migrate:fresh` on a live installation; it drops every table.
- When the host has no Node.js, build locally and upload `public/assets/css/` and
  `public/assets/js/`.
- After the deploy, check `/`, `/docs`, `/sitemap.xml`, `/robots.txt` and the admin host.
  Send a test email and a test webhook, and confirm OAuth still works if it is enabled.
- To roll back, check out the previous tag, reinstall dependencies, rebuild assets and run
  `php artisan optimize:clear`. Restore the database backup only if the failed release
  changed data.

## 7. Troubleshooting

| Symptom | Fix |
| --- | --- |
| Social sign-in says it is not configured | Add the client ID and secret under Settings → OAuth, enable the provider and save. Buttons are always visible; the notice is expected until it is configured. |
| OAuth callback error | The redirect URI registered with the provider must match `/auth/{provider}/callback` exactly, including scheme and host. |
| Test email says failed | Check `storage/logs/laravel.log`, the `email_logs` table and `MAIL_*` values. |
| Config import rejected | The file must be exported by Mira (`"format": "mira-config"`) and not from a newer version. |
| Database download unavailable | Only SQLite and MySQL/MariaDB are supported; use the hosting panel for other drivers. |
| Cron returns 404 | Token mismatch. Copy the URL again or rotate the token. |
| Backup task fails on SQLite | `storage/app/backups` must be writable and the database file must exist on disk. |
| Pending payments or lapsed plans are not updating | Schedule the `billing` task every 15 minutes (or click **Reconcile** on the payment). Check `payment_events` and the webhook configuration in [billing.md](billing.md). |
| Gateway credentials stopped working after moving hosts | `APP_KEY` changed. Restore the original key or re-enter the gateway credentials under **Billing → Payment gateways**. |
