# SEO and structured data

Every public page has its own SEO record. Site-wide defaults live in Admin → Settings →
SEO; per-page overrides live in Admin → Pages → SEO.

## Output tags

The public layout renders these tags from `App\Support\Seo`:

| Tag | Source | Fallback |
| --- | --- | --- |
| `<title>` | `seo_title` + `seo.title_suffix` | Page title + "· Mira" |
| `meta description` | `seo_description` | Page excerpt, then `seo.default_description` |
| `link rel=canonical` | `canonical_url` | Current URL (or page route path) |
| `meta robots` | `robots` | `index,follow` |
| `og:type/title/description/site_name/url` | Page OG fields | Page title, description, canonical |
| `og:image` | `og_image` | `seo.og_image` |
| `twitter:card/title/description/site/site` | Page fields | `summary_large_image`, `seo.twitter_handle` |
| `twitter:image` | `og_image` | `seo.og_image` |
| `google-site-verification` | `seo.google_verification` | omitted |
| `msvalidate.01` | `seo.bing_verification` | omitted |
| `application/ld+json` | `schema_json` | Generated `WebPage` schema |

`seo_keywords` and `focus_keyword` are editorial tools. The public layout intentionally does
not emit `<meta name="keywords">` because search engines ignore it.

## Per-page fields

Admin → Pages → edit → **SEO**:

- **SEO title** — aim for 30–60 characters before the suffix.
- **Meta description** — aim for 70–160 characters; used for search snippets and social
  cards when no OG override exists.
- **Keywords** — comma-separated topics for editorial reference.
- **Focus keyword** — the phrase the page should rank for. The audit checks it appears in the
  title, description or handle.
- **Canonical URL** — optional absolute override; leave empty for automatic.
- **Robots** — `index,follow`, `noindex,follow`, `index,nofollow` or `noindex,nofollow`.
- **OG title / description / image** — social overrides. Images should be absolute URLs,
  ideally 1200×630.
- **Twitter card** — `summary` or `summary_large_image`.
- **Structured data** — optional JSON-LD object. Invalid JSON is rejected on save. If
  present it replaces the generated `WebPage` schema; Organization and WebSite schemas are
  still emitted globally.
- **Include in sitemap** — combined with publish state and robots to decide indexability.

## Sitemap

`GET /sitemap.xml` lists every page where:

- `is_published = true`
- `in_sitemap = true`
- `robots` does not contain `noindex`

Each entry includes `loc`, `lastmod` (updated timestamp), `changefreq` (weekly for home,
monthly otherwise) and `priority` (1.0 for home, 0.7 otherwise). Sitemap output is an XML
view with the correct content type.

## robots.txt

`GET /robots.txt` is generated from settings:

```
User-agent: *
Allow: /
Disallow: /app
Disallow: /login
Disallow: /register
Disallow: /v1
Sitemap: https://your-domain/sitemap.xml
```

Add extra lines with **Settings → SEO → Extra robots.txt lines**, for example a
`Disallow: /staging` rule or a `Crawl-delay`. The sitemap URL is always appended.

## Handle changes and canonicalization

Renaming a page handle creates a 301 from the old path to the new one automatically, so
inbound links and rankings transfer instead of 404ing. Canonicals use the current route by
default, so they stay correct after a rename. Update any hard-coded external links to use
the new handle, or rely on the redirect.

Do not point two published pages at the same content; Google will choose its own canonical.
Use the page-level canonical field only when content is intentionally duplicated.

## Structured data

The layout always emits (when `config('mira.structured_data')` is true):

- `Organization` — company name, URL, logo and social profiles.
- `WebSite` — site name, URL and a `SearchAction` target.

Pages can provide a more specific object, for example:

```json
{
  "@context": "https://schema.org",
  "@type": "TechArticle",
  "headline": "Mira API documentation",
  "about": "Push notification API"
}
```

The seeded home page uses `SoftwareApplication`; docs use `TechArticle`.

## Analytics and verification

- **Search Console / Bing** — paste the verification content values in Settings → SEO. The
  meta tags appear on every public page.
- **GA4 / GTM / Plausible** — add IDs in Settings → Integrations. GTM takes precedence over
  GA4. Empty values emit no tracking scripts.
- The admin host never includes public analytics snippets.

## Admin SEO audit

Admin → **SEO audit** scores each page from 0–100 across seven checks:

1. SEO title length 30–60 characters.
2. Meta description length 70–160 characters.
3. Focus keyword present in title, description or handle.
4. Indexable robots directive.
5. Included in the sitemap.
6. Social share image (page or site default).
7. Canonical URL defined or auto-generated.

The dashboard shows the average score, per-page checks and direct links to edit each page.
Use it as a checklist, not a guarantee of rankings.

**Rebuild cache** flushes page, settings and navigation caches after bulk content or
settings changes.

## Checklist before launch

1. Set `APP_URL` to the production HTTPS origin.
2. Fill the site title suffix, default description and social image.
3. Give every indexable page a unique 30–60 character title and 70–160 character
   description.
4. Add a focus keyword per page and work it into the copy naturally.
5. Add a 1200×630 OG image (absolute URL).
6. Add verification codes and submit `sitemap.xml` to Search Console and Bing.
7. Set `noindex,nofollow` on legal or duplicate pages you do not want indexed.
8. Check the audit for pages below 85 and fix title/description lengths first.
9. Confirm `robots.txt` allows the public site and blocks `/app`, `/login`, `/register`
   and `/v1`.
10. Re-run **Rebuild cache** after changing handles or settings.
