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

`ADMIN_HOST` must exactly match the host the browser requests. Use a dedicated subdomain
in production, for example `admin.example.com`.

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

The seeder creates:

- Admin: `admin@mira.local` / `Admin!Mira2026`
- Customer: `kabir@acme.dev` / `password`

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
7. Configure MySQL backups; the database holds all pages, settings and delivery history.
8. Run `php artisan optimize` (config/route/view cache) and `npm run build`.
9. Ensure `storage/` and `bootstrap/cache/` are writable and the web root is `public/`.
10. Keep `.env`, `storage/`, `vendor/` and `node_modules/` outside the served directory.
11. Point the same document root at both hosts; isolate them at the DNS/proxy layer if
    your infrastructure supports it.
12. Review `docs/security.md` before going live.

## 8. Operations

- Page and settings caches are keyed in the configured cache store. Publishing, editing
  or rebuilding from the admin panel flushes the relevant keys.
- Queues: the demo transport processes sends synchronously. If you move delivery to a
  queue, run `php artisan queue:work` under a supervisor.
- The scheduler is available for future jobs; add `php artisan schedule:run` to cron only
  if you introduce scheduled tasks.
- Logs are written to `storage/logs/laravel.log` by default.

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
