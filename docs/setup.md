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
`php artisan migrate:fresh --seed` whenever you want a clean demo database.

If `database/database.sqlite` is missing, create an empty file before migrating
(`touch database/database.sqlite`, or `type nul > database\database.sqlite` on Windows).

### Install without a terminal (shared hosting)

Every shared hosting account can run Mira without shell access:

1. Upload the project, including `vendor/` (or use your panel's Composer tool). Node.js is
   only needed if you change CSS or JavaScript; built assets are included.
2. Make `storage/` and `bootstrap/cache/` writable (usually `755` or `775`).
3. Either upload `database/install/mira.sqlite` to `database/database.sqlite`, or just open
   the site: `bootstrap/installer.php` copies it on the first request.
4. Open the site once. The installer also creates `.env` from `.env.example`, writes a random
   `APP_KEY`, creates storage folders and retries safely on later requests.

The bundled database is a clean install (1 admin, 11 pages, menus, 46 settings, 30 email
templates, no demo customers). The terminal seeder remains available as an alternative and
also loads demo data.

The installer only creates missing files; it never overwrites an existing `.env` or
database. For extra safety, delete `bootstrap/installer.php` and `INSTALL.txt` after the
site is live, or leave them in place because every step becomes a no-op.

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
| `ADMIN_HOST` | Hostname that serves the admin CMS | `admin.mira.localhost` |
| `ADMIN_ALLOWED_IPS` | Comma-separated IPs/CIDRs allowed to reach admin; empty means all | empty |
| `ADMIN_SESSION_TIMEOUT` | Admin idle timeout in minutes | `60` |
| `MIRA_DAILY_FREE_UNITS` | Daily quota per project | `1000` |
| `MIRA_PAGE_CACHE_TTL` | Page/settings cache seconds | `300` |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` | Google OAuth fallback when the admin values are empty | empty |
| `GITHUB_CLIENT_ID` / `GITHUB_CLIENT_SECRET` | GitHub OAuth fallback when the admin values are empty | empty |

`ADMIN_HOST` must exactly match the host the browser requests. Use a dedicated subdomain
in production, for example `admin.example.com`.

OAuth credentials are normally stored in the database through **Admin → Settings → OAuth**,
so they can be changed without editing files or restarting PHP. The `GOOGLE_*` and
`GITHUB_*` values above are only a fallback for terminal deployments. Callback URLs:

```text
https://example.com/auth/google/callback
https://example.com/auth/github/callback
```

For local development use `http://mira.localhost/auth/google/callback` and the equivalent
GitHub URL. Both buttons always render on login and register. A provider only completes the
handshake when it is enabled and both credentials exist; otherwise the click returns to the
login page with a friendly notice instead of a 404.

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

The admin panel is intentionally invisible on the public host, so local development needs
two hostnames.

Add to `C:\Windows\System32\drivers\etc\hosts` (Administrator):

```
127.0.0.1  mira.localhost
127.0.0.1  admin.mira.localhost
```

Or run the included helper from an elevated PowerShell:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/setup-hosts.ps1
```

On macOS/Linux edit `/etc/hosts` with the same two lines.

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

The admin host requirement is enforced in code. For a quick local check you can run
`php artisan serve` and use curl with a `Host` header, but a browser needs the hosts entries
above. Do not remove the host middleware to work around DNS; doing so weakens the security
separation.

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
pages, settings, menus and templates but no demo customer or delivery history.

After signing into the admin host you can create additional admins under **Admins**
(super administrators only), change your password, and manage pages, menus, redirects,
settings and the audit log. New customers can self-register on the public site.

## 7. Production checklist

1. Set `APP_ENV=production` and `APP_DEBUG=false`.
2. Generate a fresh `APP_KEY`; never reuse the demo key.
3. Set `APP_URL=https://example.com` and `ADMIN_HOST=admin.example.com`.
4. Serve exclusively over HTTPS and set `SESSION_SECURE_COOKIE=true`.
5. Set `ADMIN_ALLOWED_IPS` to your office/VPN ranges when practical.
6. Replace the seeded admin and customer passwords, or remove the demo accounts.
7. Configure backups; the database holds all pages, settings and delivery history. Use
   **Admin → Backups** or the daily `backup` task.
8. Run `php artisan optimize` (config/route/view cache) and `npm run build`.
9. Ensure `storage/` and `bootstrap/cache/` are writable and the web root is `public/` when
   possible, or the project root with the bundled `index.php` and `.htaccess`.
10. Keep `.env`, `storage/`, `vendor/` and `node_modules/` outside the served directory.
11. Point the same document root at both hosts; isolate them at the DNS/proxy layer if
    your infrastructure supports it.
12. Configure `MAIL_*`, then send a test from **Admin → Email templates**.
13. Add the scheduler (`schedule:run` or the web cron URL) and confirm a run appears under
    **Admin → Cron & tasks**.
14. Review `docs/security.md` before going live.

## 8. Operations

- Page and settings caches are keyed in the configured cache store. Publishing, editing
  or rebuilding from the admin panel flushes the relevant keys.
- Queues: the demo transport processes sends synchronously. If you move delivery to a
  queue, run `php artisan queue:work` under a supervisor.
- Logs are written to `storage/logs/laravel.log` by default.

### Scheduled tasks

`routes/console.php` registers three tasks:

| Task | Schedule | What it does |
| --- | --- | --- |
| `maintenance` | daily 02:15 | Prunes old deliveries, webhook attempts, audit rows, email logs and expired reset tokens |
| `backup` | daily 02:45 | Writes a database snapshot to `storage/app/backups` and applies retention |
| `cache` | Mondays 03:15 | Flushes page, settings and navigation caches |

Every task is whitelisted in `App\Support\CronRunner`, records a row in `cron_runs`, and can
be run manually:

```bash
php artisan mira:run-task all
php artisan mira:run-task maintenance
php artisan mira:run-task backup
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
`wget -q -O /dev/null "https://example.com/cron/TOKEN"`.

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

## 9. Troubleshooting

| Symptom | Fix |
| --- | --- |
| Admin host returns 404 | Confirm `ADMIN_HOST` matches the requested host and the hosts entry exists |
| Admin returns 403 | `ADMIN_ALLOWED_IPS` does not include your IP |
| Site returns 404 for a page | Publish the page or check its handle under Admin → Pages |
| Old URL does not redirect | A redirect is created automatically on handle change; verify under Admin → Redirects |
| CSS changes missing | Run `npm run build`; `APP_ENV=production` caches views, so run `php artisan view:clear` |
| 500 after deploy | Check `storage/logs`, file permissions and `php artisan optimize:clear` |
| `mira.localhost` does not resolve | Hosts file not saved or DNS cache stale (`ipconfig /flushdns`) |
