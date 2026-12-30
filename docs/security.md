# Security model

Mira assumes the public site and the admin CMS are different trust zones. The code enforces
that separation rather than relying on obscurity.

## Two origins

| Host | Serves | Guard |
| --- | --- | --- |
| `APP_URL` (e.g. `mira.localhost`) | Marketing site, auth, dashboard, `/v1` API | `web` |
| `ADMIN_HOST` (e.g. `admin.mira.localhost`) | Admin CMS only | `admin` |

- Admin routes are registered with `Route::domain(config('mira.admin_host'))` and the
  `admin.host` middleware aborts 404 when the requested host does not match.
- Every public, dashboard and API route is inside `public.host`, which aborts 404 when the
  request *is* on the admin host. The two route sets cannot bleed into each other.
- Admin routes are registered before customer routes so `/login` on the admin host is not
  captured by the customer login route.
- Sessions are stored server-side; the admin and customer guards use different providers
  (`admins` vs `users`).

Run both hosts from the same application root. If your proxy can also route them to
different backends, do that as defence in depth.

## Admin protection

- **Dedicated guard** — `auth:admin`, backed by the `admins` table.
- **Super administrator gate** — admin-user management is wrapped in `admin.super`; only
  admins with `role = super` can create, edit or delete other admins.
- **Idle timeout** — `admin.timeout` compares `admin_last_activity` with
  `ADMIN_SESSION_TIMEOUT` (minutes). Expired sessions are logged out, invalidated and
  redirected to the admin login with a message.
- **IP allowlist** — `admin.ip` runs before every admin request, including login. Set
  `ADMIN_ALLOWED_IPS` to a comma-separated list of addresses or IPv4 CIDR ranges. An empty
  value allows all addresses.
- **Login throttling** — 10 attempts per minute per client.
- **Password policy** — new admin passwords require at least 12 characters and confirmation.
  Existing passwords can be rotated without being logged.
- **Audit trail** — page, redirect, menu, setting, project, admin, plan, gateway and refund
  changes are stored with the actor, IP, user agent and relevant before/after values.

## Customer protection

- Login is throttled at 10 requests/minute; registration and password-reset requests at
  5 requests/minute.
- The dashboard API is throttled at 120 requests/minute and requires an authenticated
  session plus a valid CSRF token.
- Password confirmation and hashing use Laravel's `Hash` facade (bcrypt, cost 12 by
  default). Passwords are never written to logs or audit records.
- Project-scoped authorization is checked on every project, subscriber, key and webhook
  mutation (`project.user_id === auth()->id()`).
- Social sign-in is customer-only. It never authenticates the admin guard, requires a
  verified provider email, links to an existing customer by email, and is rate limited to
  30 requests/minute. The redirect and callback routes return 404 unless the provider is
  both enabled and fully configured.

## API keys

- Secret keys use `mira_sk_{env}_` and publishable keys use `mira_pk_{env}_`.
- The plaintext key is returned exactly once. Only a SHA-256 hash is stored; the displayed
  prefix is a masked label for the UI.
- Keys carry explicit scopes such as `notifications:send`, `notifications:read`,
  `subscribers:read`, `subscribers:write` and `usage:read`.
- Publishable keys are forced to `subscribers:write` only. They can never read data or send
  notifications.
- Keys can expire, be revoked, and record `last_used_at`. Revoked or expired keys and keys
  belonging to an inactive project are rejected.
- Send the key as `Authorization: Bearer <key>` or `X-Api-Key: <key>`.

API keys are high-entropy random tokens, so a fast hash is appropriate. Do not reuse that
pattern for user passwords.

## Webhooks

Each delivery includes:

- `X-Mira-Event` — event name.
- `X-Mira-Timestamp` — Unix seconds.
- `X-Mira-Signature` — `sha256=` + HMAC-SHA256 of `timestamp + "." + rawBody` using the
  webhook secret.

Verify by recomputing the HMAC with the raw request body, comparing in constant time, and
rejecting timestamps older than `config('mira.webhook_tolerance')` (300 seconds) to limit
replay. Webhook secrets are hidden from JSON serialization and shown only when a webhook is
created.

Inbound payment gateway webhooks are separate from Mira's outgoing webhooks. They are served
on the public host at `/payments/webhook/{code}` with CSRF excluded; each driver verifies the
provider signature (or server-side validation for SSLCommerz) before reading the event.
Events are stored in `payment_events` and deduplicated by `(gateway_code, event_id)`;
invalid signatures return `400`, unknown or disabled gateways return `404`, and amount and
currency must match the payment before activation. bKash and Nagad reject inbound webhooks
and are verified through server-to-server queries. Gateway credentials are stored encrypted
with `APP_KEY`, secret fields are write-only, and audit entries record credential field names
rather than values. See [billing.md](billing.md).

## Security headers

`SecurityHeaders` is appended to every web request:

- `X-Content-Type-Options: nosniff`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `X-Frame-Options: DENY` on the admin host, `SAMEORIGIN` elsewhere
- `Permissions-Policy` disabling camera, microphone, geolocation, payment and USB
- `Cross-Origin-Opener-Policy: same-origin`
- `X-Permitted-Cross-Domain-Policies: none`
- `Strict-Transport-Security` when the request is HTTPS
- `Content-Security-Policy` with `frame-ancestors` set for each host

The CSP allows inline scripts and `unsafe-eval` because Alpine.js and the dashboard boot
script rely on them. If you remove Alpine or move to nonce-based bootstrapping, tighten
`script-src` accordingly.

## Scheduled endpoints and backups

- The shared-hosting cron endpoint is `GET|POST /cron/{token}`. The token is compared with
  `hash_equals`, an unknown token returns 404, the route is throttled to 20 requests/minute,
  and only the four whitelisted tasks can run. It cannot execute arbitrary Artisan commands.
- Rotate the token from **Admin → Cron & tasks** if it leaks. Every run is recorded.
- Configuration exports can contain OAuth client secrets; database exports contain password
  and API-key hashes, customer and payment data, and encrypted gateway credentials (which
  require the same `APP_KEY` to decrypt). Both are downloaded only over an authenticated
  admin session, are audited, and should be stored encrypted and deleted when no longer
  needed.
- Stored snapshots live in `storage/app/backups` (outside the web root) and are pruned by
  retention settings.

## URL and file safety

- The preferred web root is `public/`; application code, `.env`, `storage/` and `vendor/`
  are outside it.
- `public/.htaccess` rewrites all non-file requests to `index.php`. URLs never contain
  `.php`, and a direct `/public/...` request redirects to its clean equivalent.
- For hosts that force the project root as document root, the bundled `index.php`,
  `.htaccess` and `web.config` block `app/`, `bootstrap/`, `config/`, `database/`, `docs/`,
  `resources/`, `routes/`, `storage/`, `tests/`, `vendor/`, dotfiles, archives, SQLite files
  and Composer files. `/index.php` redirects to `/`.
- The first-request installer only creates missing files: it never overwrites an existing
  `.env`, `APP_KEY` or database.
- Unknown paths return 404 from the CMS catch-all.
- Directory listing is disabled in the shipped Apache configuration.
- Uploads are not part of the current feature set. If you add them, store them outside the
  web root or in `storage/` and serve through a controller with authorization.

## Data handling

- All persisted content and delivery history live in the database; back it up.
- Secrets (`APP_KEY`, database credentials, mail credentials, `ADMIN_ALLOWED_IPS`) belong in
  `.env`. OAuth client secrets and the cron token live in the settings table with the
  write-only `secret` type so they can be rotated without file access; they are never
  returned to templates or JSON. Payment gateway credentials are stored encrypted with
  `APP_KEY` in `payment_gateways.credentials` and secret fields are never rendered back into
  the form. Back up `APP_KEY` with the database; rotating it requires re-entering gateway
  credentials.
- The admin panel can edit HTML content. Treat admin access as equivalent to code access and
  keep the IP allowlist and strong passwords in place.
- Set `SESSION_SECURE_COOKIE=true` and serve HTTPS in production.
- Rotate the demo credentials before exposing the app.

## Reporting

If you find a vulnerability, do not open a public issue with exploit details. Contact the
maintainers privately with reproduction steps and affected versions.
