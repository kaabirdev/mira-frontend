# CMS and configuration

Everything the public site renders is stored in the database and editable on the admin
host. No deploy is needed to change page copy, handles, navigation or SEO metadata.

## How public routing works

1. `routes/web.php` registers the admin routes first, then every public route inside the
   `public.host` middleware.
2. The final catch-all `GET /{path}` asks `PageRepository` for a published page whose
   `path` matches the request.
3. If no page matches, `Redirect::findFor($path)` is checked before the 404. Active
   redirects increment `hits` and `last_hit_at` and return the stored status code.
4. Unknown paths return a 404. The home page (`path = ''`) is handled by the `/` route.
5. Page lookups are cached for `MIRA_PAGE_CACHE_TTL` seconds (default 300).

Because the CMS owns the catch-all, never create a static file with the same name as a
page handle.

## Pages

Admin → **Pages** lists every page with its handle, template, publish state and SEO score.
The form edits:

| Field | Behaviour |
| --- | --- |
| Key | Stable identifier used by `page_path('key')`, menus and code. Unique, letters/digits/dashes. |
| Name | Internal label in the admin list. |
| Path | Public handle without a leading slash, e.g. `pricing` or `legal/privacy`. Unique and lowercased. |
| Template | `home`, `pricing`, `default`, `docs` or `status`. Unknown values fall back to `default`. |
| Title / eyebrow / excerpt | Visible page header content. |
| Content | HTML rendered by the `default` template. The `pricing` template renders active plans from **Billing -> Plans** using each plan's public visibility flags. |
| Published | Unpublished pages return 404 but stay editable and previewable. |
| Home page | Moves the root `/` route to this page and forces its path to empty. |
| Include in sitemap | Adds the page to `sitemap.xml` when it is also indexable. |
| Sort | Ordering in listings and the sitemap. |
| SEO fields | See [seo.md](seo.md). |

### Handle rules

- Handles are unique; duplicates are rejected with a validation error.
- Only the home page may have an empty handle.
- Handles are trimmed and lowercased when saved, so `/Pricing/` becomes `pricing`.
- Characters are limited to letters, digits, dashes and slashes.
- Renaming a handle automatically creates an active 301 redirect from the old path to the
  new one. If a redirect for that path already exists it is updated instead of duplicated.
- Home and system pages (`docs`, `status`) cannot be deleted. Other pages can.

### Preview and publishing

The **Preview** action renders the page on the admin host without publishing it. Preview
uses the same template and SEO data as the public route. Toggling visibility from the list
publishes or unpublishes immediately and flushes the page cache.

## Menus

Admin → **Menus** edits header and footer navigation. Each menu has a key, name, location
(`header`/`footer`), active flag and an ordered list of items.

Item URLs support three forms:

- `page:pricing` — resolves to the current handle of the `pricing` page. Use this for any
  internal page so links survive handle changes.
- `/pricing` or `/legal/terms` — literal internal path.
- `#product` or `https://example.com` — anchor or external URL.

Items can be enabled/disabled individually. Header and footer partials resolve `page:`
prefixes at render time through `page_path()`.

The seeded menus are `header`, `footer-product`, `footer-developers` and `footer-company`.

## Redirects

Admin → **Redirects** manages manual rules.

- `from_path` is stored without a leading slash.
- `to_path` may be a relative path (`pricing-list`) or an absolute URL.
- Status codes are 301, 302, 307 or 308.
- Inactive redirects are kept but ignored.
- Automatic 301s created by handle changes appear in the same list and can be edited.
- A redirect is only consulted when no published page matches the path, so it cannot
  shadow a live page.

## Settings

Admin → **Settings** groups runtime configuration. Values are cached and exposed to
templates through `mira_setting('key', 'default')`.

| Group | Examples |
| --- | --- |
| `general` | Site name, tagline, company, contact email, locale, timezone |
| `seo` | Title suffix, default description/keywords, social image, verification codes, extra robots lines |
| `marketing` | Hero badge/title/subtitle, CTA label, free-tier note, announcement bar |
| `social` | Twitter/X, GitHub and LinkedIn URLs for structured data |
| `integrations` | GA4, GTM and Plausible identifiers |
| `email` | Transactional sender address and name |
| `security` | Guidance for `ADMIN_ALLOWED_IPS` (the allowlist itself is environment config) |

Super administrators can also add arbitrary settings (`settings/create`) and delete
non-essential ones. Settings marked `is_public` are safe to expose to templates. The only
secrets stored in the settings table are OAuth client secrets and the cron token; they use
the `secret` type, are write-only in the UI, and are never exposed to public templates.
Everything else that is sensitive (`APP_KEY`, database credentials) belongs in `.env`.

Secret fields render as an empty password input. Leaving the field blank keeps the stored
value, so an administrator can rotate one credential without retyping the others.

## Templates and content

Five Blade templates ship with the site:

- `site.home` — marketing landing page with product sections and dynamic pricing cards.
- `site.pricing` — public pricing page with centered cards loaded dynamically from active plans; control visibility per plan under **Billing -> Plans**.
- `site.default` — standard content page; renders the stored HTML content.
- `site.docs` — documentation layout with sidebar and scrollspy.
- `site.status` — operational status page with uptime bars.

To add a template, create `resources/views/site/{name}.blade.php` and add an option to
`PageController::templates()`. Pages whose template no longer exists fall back to
`default` instead of erroring.

Because content is HTML, only trusted administrators should edit it. The admin panel is
host-isolated and access-controlled for that reason.

## Caching

- `PageRepository::flush()` clears page and published-list keys on create, update, toggle
  and delete.
- The **Rebuild cache** action (`POST /seo/rebuild`) flushes page, settings and menu caches.
- In production, run `php artisan optimize` after deploys. If you change Blade templates
  and run with cached views, run `php artisan view:clear`.

## Email templates

Admin → **Email templates** is a full editor for every transactional email. Templates are
rows in `email_templates` with a stable `key`, subject, HTML body, variable list, locale and
an enabled flag. Seeded templates are `is_system`: editable and disableable, not deletable.
Custom templates are deletable.

- Rendering and sending live in `App\Support\MailTemplates`.
- Bodies without an `<html>` tag are wrapped in the branded layout.
- Values interpolated into `{{ variables }}` are HTML-escaped.
- Every attempt is recorded in `email_logs` and shown on the index page.
- Preview and test-send use sample data, so an editor can verify layout without sending real
  customer mail.

See [operations.md](operations.md) for the full variable list and examples.

## Backups

Admin → **Backups** exports settings, pages, menus, redirects and email templates as one
JSON file and imports it back by merging on stable keys. It also downloads or stores
database snapshots. The import runs in a transaction and is audited. Configuration files
can contain OAuth secrets, so handle them like credentials.

## Audit log

Admin → **Audit** records page, redirect, menu, setting, admin, project, email-template,
backup and task changes with the acting admin, IP address, user agent and before/after path
data where relevant. Password values and secret values are never logged.

## Adding a new public page

1. Create the page in Admin → Pages with a key, handle and template.
2. Add SEO title/description and structured data if needed.
3. Link it from a menu using `page:key` so the link follows future handle changes.
4. Publish it; confirm it appears in `sitemap.xml`.
5. Optionally add marketing copy through Settings rather than editing templates.
