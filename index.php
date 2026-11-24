<?php

/*
|--------------------------------------------------------------------------
| Root front controller (shared hosting support)
|--------------------------------------------------------------------------
|
| Point the document root here when your host does not let you target public/.
| Requests are either served from public/ or handed to the Laravel front
| controller. The companion .htaccess performs the same mapping on Apache.
|
*/

require __DIR__.'/bootstrap/installer.php';
mira_bootstrap_install();
mira_redirect_to_installer();

if (! is_file(__DIR__.'/vendor/autoload.php')) {
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');

    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Mira is not installed</title>'
        .'<style>body{font:15px/1.6 system-ui,sans-serif;max-width:640px;margin:12vh auto;padding:0 24px;color:#0f172a}'
        .'code{background:#f1f5f9;padding:2px 5px;border-radius:4px}</style></head><body>'
        .'<h1>Mira is not installed yet</h1>'
        .'<p>The <code>vendor/</code> directory is missing. Run <code>composer install</code> locally, then upload the '
        .'<code>vendor/</code> folder. Some hosting panels include a Composer tool that can do this for you.</p>'
        .'<p>Also confirm <code>storage/</code> and <code>bootstrap/cache/</code> are writable.</p>'
        .'</body></html>';
    exit;
}

$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$requestPath = is_string($requestPath) ? rawurldecode($requestPath) : '/';
$publicRoot = realpath(__DIR__.'/public');

// The guided installer is a physical directory, so it also has to work when
// mod_rewrite is unavailable or the application lives in a subdirectory.
$basePath = mira_base_path();
$relativePath = $requestPath;

if ($basePath !== '') {
    if ($requestPath === $basePath) {
        $relativePath = '/';
    } elseif (str_starts_with($requestPath, $basePath.'/')) {
        $relativePath = substr($requestPath, strlen($basePath)) ?: '/';
    }
}

if (($relativePath === '/install' || $relativePath === '/install/' || str_starts_with($relativePath, '/install/'))
    && is_file(__DIR__.'/install/index.php')) {
    require __DIR__.'/install/index.php';
    exit;
}

// Serve built assets directly when the server has no rewrite rule. Strip the
// application base path first so /mira/assets/... maps to public/assets/....
if ($relativePath !== '/' && strpos($relativePath, "\0") === false && strpos($relativePath, '..') === false && $publicRoot) {
    $candidate = realpath(__DIR__.'/public'.$relativePath);

    if ($candidate
        && str_starts_with($candidate, $publicRoot.DIRECTORY_SEPARATOR)
        && is_file($candidate)
        && strtolower((string) pathinfo($candidate, PATHINFO_EXTENSION)) !== 'php') {
        $mimes = [
            'css' => 'text/css; charset=UTF-8',
            'js' => 'text/javascript; charset=UTF-8',
            'mjs' => 'text/javascript; charset=UTF-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'ico' => 'image/x-icon',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            'txt' => 'text/plain; charset=UTF-8',
            'xml' => 'application/xml; charset=UTF-8',
            'json' => 'application/json; charset=UTF-8',
            'map' => 'application/json; charset=UTF-8',
            'webmanifest' => 'application/manifest+json',
            'pdf' => 'application/pdf',
        ];

        $extension = strtolower((string) pathinfo($candidate, PATHINFO_EXTENSION));
        $immutable = in_array($extension, ['css', 'js', 'woff', 'woff2', 'svg', 'png', 'jpg', 'jpeg', 'webp'], true);

        header('Content-Type: '.($mimes[$extension] ?? 'application/octet-stream'));
        header('Content-Length: '.(string) filesize($candidate));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: '.($immutable ? 'public, max-age=604800' : 'public, max-age=3600'));

        readfile($candidate);
        exit;
    }
}

require __DIR__.'/public/index.php';
