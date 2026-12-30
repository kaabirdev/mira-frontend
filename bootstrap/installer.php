<?php

/*
|--------------------------------------------------------------------------
| First-request bootstrap and installer helpers
|--------------------------------------------------------------------------
|
| Shared hosting often gives you FTP and a control panel but no shell. These
| helpers detect the URL base path (including /mira style subdirectories),
| create the runtime folders and send a fresh upload to the installer.
|
| The web installer lives in install/ (with a public/install wrapper for
| hosts whose document root is public/). It removes both copies after a
| successful installation.
|
*/

if (! defined('MIRA_BASE_PATH')) {
    define('MIRA_BASE_PATH', dirname(__DIR__));
}

if (! function_exists('mira_base_path')) {
    /**
     * URL path the application is mounted on, for example "" or "/mira".
     */
    function mira_base_path(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));

        if ($script === '') {
            $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
            $script = '/index.php';
        }

        $directory = str_ends_with($script, '/index.php')
            ? substr($script, 0, -strlen('/index.php'))
            : rtrim(str_replace('\\', '/', dirname($script)), '/');

        // When the installer itself is executing, strip its own directory.
        $directory = preg_replace('#/install$#', '', $directory) ?? $directory;

        // Normalise "", "/", "//" and "." to an empty mount path. A domain-root
        // install must not return "/" here, or links become protocol-relative
        // ("//assets/...") and resolve to the wrong host.
        $directory = trim(str_replace('\\', '/', $directory), '/');

        if ($directory === '' || $directory === '.') {
            return '';
        }

        return '/'.$directory;
    }
}

if (! function_exists('mira_base_url')) {
    /**
     * Absolute URL of the application root, including any subdirectory.
     */
    function mira_base_url(): string
    {
        $https = (! empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

        $host = preg_replace('/[^A-Za-z0-9\.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));

        return ($https ? 'https' : 'http').'://'.($host ?: 'localhost').mira_base_path();
    }
}

if (! function_exists('mira_installer_dir')) {
    function mira_installer_dir(): string
    {
        return MIRA_BASE_PATH.DIRECTORY_SEPARATOR.'install';
    }
}

if (! function_exists('mira_installer_exists')) {
    function mira_installer_exists(): bool
    {
        return is_file(mira_installer_dir().DIRECTORY_SEPARATOR.'index.php');
    }
}

if (! function_exists('mira_installed_marker')) {
    function mira_installed_marker(): string
    {
        return MIRA_BASE_PATH.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'installed.lock';
    }
}

if (! function_exists('mira_env_value')) {
    function mira_env_value(string $key, ?string $contents = null): ?string
    {
        $contents ??= is_file(MIRA_BASE_PATH.'/.env')
            ? (string) file_get_contents(MIRA_BASE_PATH.'/.env')
            : '';

        if ($contents === '' || ! preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', $contents, $match)) {
            return null;
        }

        return trim($match[1], "\"' \t\n\r\0\x0B");
    }
}

if (! function_exists('mira_is_installed')) {
    /**
     * A lock file wins. Existing terminal installs are recognised from a
     * populated .env and, for SQLite, an existing database file.
     */
    function mira_is_installed(): bool
    {
        if (is_file(mira_installed_marker())) {
            return true;
        }

        $installerExists = mira_installer_exists();

        // A run that started but did not finish must return to the installer.
        // The marker is removed only after the lock and administrator are
        // written, so a half-provisioned upload is never treated as live.
        if ($installerExists && is_file(MIRA_BASE_PATH.'/storage/install-in-progress')) {
            return false;
        }

        if (! is_file(MIRA_BASE_PATH.'/.env')) {
            return false;
        }

        $env = (string) file_get_contents(MIRA_BASE_PATH.'/.env');
        $key = (string) mira_env_value('APP_KEY', $env);

        if ($key === '' || $key === 'base64:') {
            return false;
        }

        $connection = strtolower((string) (mira_env_value('DB_CONNECTION', $env) ?: 'sqlite'));

        if ($connection === 'sqlite' && ! is_file(MIRA_BASE_PATH.'/database/database.sqlite')) {
            return false;
        }

        if ($installerExists) {
            // Terminal installs made before the guided installer existed have
            // no lock file. Record one on the first request after an update so
            // a live site is never redirected back to the installer.
            $appUrl = rtrim((string) (mira_env_value('APP_URL', $env) ?: mira_base_url()), '/');
            $adminHost = strtolower((string) mira_env_value('ADMIN_HOST', $env));
            $adminPath = trim((string) (mira_env_value('ADMIN_PATH', $env) ?: 'admin'), '/');
            $scheme = (string) (parse_url($appUrl, PHP_URL_SCHEME) ?: 'https');
            $lock = [
                'installed_at' => date(DATE_ATOM),
                'app_url' => $appUrl,
                'admin_url' => $adminHost !== '' ? $scheme.'://'.$adminHost : $appUrl.'/'.$adminPath,
                'admin_host' => $adminHost,
                'admin_path' => $adminPath,
                'db_connection' => $connection,
                'source' => 'existing-install',
            ];

            @file_put_contents(mira_installed_marker(), json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        return true;
    }
}

if (! function_exists('mira_remove_path')) {
    function mira_remove_path(string $path): bool
    {
        if (is_link($path) || is_file($path)) {
            return @unlink($path);
        }

        if (! is_dir($path)) {
            return true;
        }

        foreach ((array) @scandir($path) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            mira_remove_path($path.DIRECTORY_SEPARATOR.$entry);
        }

        return @rmdir($path);
    }
}

if (! function_exists('mira_cleanup_installer_files')) {
    /**
     * The installer deletes itself, but a locked install/ folder can survive on
     * Windows when the public/install wrapper is the script that handled the
     * request. Finish the clean-up on the first normal application request.
     */
    function mira_cleanup_installer_files(): void
    {
        if (PHP_SAPI === 'cli' || ! is_file(mira_installed_marker())) {
            return;
        }

        foreach ([
            MIRA_BASE_PATH.DIRECTORY_SEPARATOR.'install',
            MIRA_BASE_PATH.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'install',
        ] as $path) {
            if (is_dir($path) || is_file($path)) {
                mira_remove_path($path);
            }
        }
    }
}

if (! function_exists('mira_should_redirect_to_installer')) {
    function mira_should_redirect_to_installer(): bool
    {
        if (PHP_SAPI === 'cli' || ! mira_installer_exists() || mira_is_installed()) {
            return false;
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
            return false;
        }

        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = mira_base_path();

        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base)) ?: '/';
        }

        if (str_starts_with($path, '/install')) {
            return false;
        }

        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $wantsHtml = $accept === ''
            || str_contains($accept, 'text/html')
            || str_contains($accept, '*/*')
            || ! str_contains($accept, 'application/json');

        if (! $wantsHtml || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
            return false;
        }

        // Static files have an extension; never answer them with an HTML redirect.
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

        return $extension === '' || $extension === 'php';
    }
}

if (! function_exists('mira_installer_url')) {
    function mira_installer_url(): string
    {
        return mira_base_path().'/install/';
    }
}

if (! function_exists('mira_redirect_to_installer')) {
    function mira_redirect_to_installer(): void
    {
        if (! mira_should_redirect_to_installer()) {
            return;
        }

        $target = mira_installer_url();

        if (! headers_sent()) {
            header('Location: '.$target, true, 302);
            header('Cache-Control: no-store');
        }

        exit;
    }
}

if (! function_exists('mira_ensure_runtime_directories')) {
    function mira_ensure_runtime_directories(): void
    {
        foreach ([
            'storage/app/backups',
            'storage/framework/cache/data',
            'storage/framework/sessions',
            'storage/framework/views',
            'storage/logs',
            'bootstrap/cache',
        ] as $directory) {
            $path = MIRA_BASE_PATH.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $directory);

            if (! is_dir($path)) {
                @mkdir($path, 0775, true);
            }
        }
    }
}

if (! function_exists('mira_bootstrap_install')) {
    /**
     * Backwards-compatible bootstrap. It no longer writes .env silently: a
     * fresh upload is sent to the guided web installer instead.
     */
    function mira_bootstrap_install(): void
    {
        if (defined('MIRA_BOOTSTRAP_INSTALLED')) {
            return;
        }

        define('MIRA_BOOTSTRAP_INSTALLED', true);

        mira_ensure_runtime_directories();
    }
}
