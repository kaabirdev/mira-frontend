@php echo '<?xml version="1.0" encoding="UTF-8"?>'; @endphp
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($pages as $page)
  <url>
    <loc>{{ $base }}{{ $page->route_path === '' ? '/' : '/'.ltrim($page->route_path, '/') }}</loc>
    <lastmod>{{ $page->updated_at?->toAtomString() }}</lastmod>
    <changefreq>{{ $page->is_home ? 'weekly' : 'monthly' }}</changefreq>
    <priority>{{ $page->is_home ? '1.0' : '0.7' }}</priority>
  </url>
@endforeach
</urlset>
