<?php

/*
|--------------------------------------------------------------------------
| Zero-terminal installer
|--------------------------------------------------------------------------
|
| Shared hosting often gives you FTP and a control panel but no shell. On the
| first request this file creates .env from .env.example (with a random
| APP_KEY), copies the bundled SQLite database and creates the storage folders.
|
| It is safe to leave in place: once .env exists and the database is present
| every step becomes a no-op. Run the CLI installer instead if you prefer.
|
*/

if (! function_exists('mira_bootstrap_install')) {
    function mira_bootstrap_install(): void
    {
        if (defined('MIRA_BOOTSTRAP_INSTALLED')) {
            return;
        }

        define('MIRA_BOOTSTRAP_INSTALLED', true);

        $base = dirname(__DIR__);
        $envPath = $base.DIRECTORY_SEPARATOR.'.env';
        $examplePath = $base.DIRECTORY_SEPARATOR.'.env.example';

        if (! is_file($envPath) && is_file($examplePath)) {
            $env = (string) file_get_contents($examplePath);

            // Secure defaults for a fresh upload.
            $env = preg_replace('/^APP_ENV=.*$/m', 'APP_ENV=production', $env) ?? $env;
            $env = preg_replace('/^APP_DEBUG=.*$/m', 'APP_DEBUG=false', $env) ?? $env;
            $env = preg_replace('/^LOG_LEVEL=.*$/m', 'LOG_LEVEL=error', $env) ?? $env;

            if (PHP_SAPI !== 'cli' && ! empty($_SERVER['HTTP_HOST'])) {
                $https = ! empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
                $host = preg_replace('/[^A-Za-z0-9\.\-:\[\]]/', '', (string) $_SERVER['HTTP_HOST']);
                $url = ($https ? 'https' : 'http').'://'.$host;
                $env = preg_replace('/^APP_URL=.*$/m', 'APP_URL='.$url, $env) ?? $env;
            }

            @file_put_contents($envPath, $env);
        }

        $env = is_file($envPath) ? (string) file_get_contents($envPath) : '';

        if (is_file($envPath) && preg_match('/^APP_KEY=\s*$/m', $env)) {
            $env = preg_replace(
                '/^APP_KEY=\s*$/m',
                'APP_KEY=base64:'.base64_encode(random_bytes(32)),
                $env
            ) ?? $env;
            @file_put_contents($envPath, $env);
        }

        $driver = 'sqlite';
        if (preg_match('/^DB_CONNECTION=(.+)$/m', $env, $match)) {
            $driver = trim($match[1]);
        }

        if ($driver === 'sqlite') {
            $database = $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'database.sqlite';

            if (! is_file($database)) {
                $bundled = $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'install'.DIRECTORY_SEPARATOR.'mira.sqlite';

                if (is_file($bundled)) {
                    @copy($bundled, $database);
                } else {
                    @touch($database);
                }
            }
        }

        foreach ([
            'storage/app/backups',
            'storage/framework/cache/data',
            'storage/framework/sessions',
            'storage/framework/views',
            'storage/logs',
            'bootstrap/cache',
        ] as $directory) {
            $path = $base.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $directory);

            if (! is_dir($path)) {
                @mkdir($path, 0775, true);
            }
        }
    }
}
