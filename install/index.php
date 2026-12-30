<?php

/*
|--------------------------------------------------------------------------
| Mira web installer
|--------------------------------------------------------------------------
|
| Reached automatically on the first request when storage/installed.lock does
| not exist. It needs no shell: it writes .env, provisions SQLite or MySQL,
| creates the first administrator, writes the lock file and then deletes both
| the install/ directory and the public/install wrapper.
|
| The interface is a six-step wizard. Progress is streamed as newline-delimited
| JSON while the installation runs, so the browser can show every stage. When
| JavaScript is unavailable the same form submits normally and the installer
| renders the result server-side.
|
| This file is intentionally framework-free until the installation step, so a
| fresh upload can show the form even before APP_KEY exists.
|
*/

require dirname(__DIR__).'/bootstrap/installer.php';

if (function_exists('mira_ensure_runtime_directories')) {
    mira_ensure_runtime_directories();
}

if (PHP_SAPI === 'cli') {
    fwrite(STDERR, "Run the installer in a browser.\n");
    exit(1);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Content-Type: text/html; charset=UTF-8');

if (! function_exists('mira_install_e')) {
    function mira_install_e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (! function_exists('mira_install_post')) {
    function mira_install_post(string $key, string $default = ''): string
    {
        return trim((string) ($_POST[$key] ?? $default));
    }
}

if (! function_exists('mira_install_env_quote')) {
    function mira_install_env_quote(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z0-9_.:\/@+-]+$/', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }
}

if (! function_exists('mira_install_write_env')) {
    /**
     * @param array<string, string> $values
     */
    function mira_install_write_env(array $values): void
    {
        $path = MIRA_BASE_PATH.'/.env';
        $template = is_file(MIRA_BASE_PATH.'/.env.example')
            ? (string) file_get_contents(MIRA_BASE_PATH.'/.env.example')
            : '';

        foreach ($values as $key => $value) {
            $line = $key.'='.mira_install_env_quote($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            if (preg_match($pattern, $template)) {
                $template = (string) preg_replace($pattern, $line, $template, 1);
            } else {
                $template = rtrim($template, "\r\n").PHP_EOL.$line.PHP_EOL;
            }
        }

        if (file_put_contents($path, $template, LOCK_EX) === false) {
            throw new RuntimeException('Could not write .env. Make sure the application directory is writable.');
        }

        @chmod($path, 0640);
    }
}

if (! function_exists('mira_install_can_write')) {
    /**
     * Windows ACLs can make is_writable() report false while the web server can
     * still write. Probe with a real file so the installer reflects reality.
     */
    function mira_install_can_write(string $directory): bool
    {
        if (! is_dir($directory)) {
            return false;
        }

        $probe = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.'.mira-write-test-'.bin2hex(random_bytes(4));
        $written = @file_put_contents($probe, 'test');

        if ($written !== false) {
            @unlink($probe);

            return true;
        }

        return false;
    }
}

if (! function_exists('mira_install_remove')) {
    function mira_install_remove(string $path): bool
    {
        if (is_link($path) || is_file($path)) {
            return @unlink($path);
        }

        if (! is_dir($path)) {
            return true;
        }

        $entries = @scandir($path) ?: [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            mira_install_remove($path.DIRECTORY_SEPARATOR.$entry);
        }

        return @rmdir($path);
    }
}

if (! function_exists('mira_install_delete_self')) {
    function mira_install_delete_self(): void
    {
        $installDir = MIRA_BASE_PATH.'/install';
        $self = realpath(__FILE__) ?: __FILE__;

        foreach (['/public/install'] as $relative) {
            mira_install_remove(MIRA_BASE_PATH.$relative);
        }

        if (is_dir($installDir)) {
            foreach ((array) @scandir($installDir) as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $path = $installDir.DIRECTORY_SEPARATOR.$entry;

                if (realpath($path) !== $self) {
                    mira_install_remove($path);
                }
            }
        }

        register_shutdown_function(function () use ($self, $installDir): void {
            @unlink($self);
            @rmdir($installDir);
        });
    }
}

if (! function_exists('mira_install_setting')) {
    function mira_install_setting(string $key, string $value, string $group = 'general', string $type = 'text'): void
    {
        $now = date('Y-m-d H:i:s');
        $exists = \Illuminate\Support\Facades\DB::table('settings')->where('key', $key)->exists();

        if ($exists) {
            \Illuminate\Support\Facades\DB::table('settings')->where('key', $key)->update(['value' => $value]);

            return;
        }

        \Illuminate\Support\Facades\DB::table('settings')->insert([
            'key' => $key,
            'value' => $value,
            'group' => $group,
            'type' => $type,
            'label' => str($key)->replace(['.', '_'], ' ')->title()->toString(),
            'description' => null,
            'is_public' => in_array($group, ['general', 'seo', 'marketing', 'social', 'integrations', 'developers'], true) ? 1 : 0,
            'sort' => 999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}

if (! function_exists('mira_install_normalize_host')) {
    function mira_install_normalize_host(string $host): string
    {
        $host = strtolower(trim($host));
        $host = (string) preg_replace('#^https?://#', '', $host);
        $host = (string) preg_replace('~[/?#].*$~', '', $host);
        $host = (string) preg_replace('#:\d+$#', '', $host);

        return rtrim($host, '.');
    }
}

if (! function_exists('mira_install_asset_base')) {
    /**
     * URL path that maps to public/assets, whether the document root is the
     * project root, its public/ folder, or a subdirectory of either.
     */
    function mira_install_asset_base(): string
    {
        $public = realpath(MIRA_BASE_PATH.'/public');
        $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));

        if ($public !== false && $documentRoot !== false) {
            $publicPath = rtrim(str_replace('\\', '/', $public), '/');
            $rootPath = rtrim(str_replace('\\', '/', $documentRoot), '/');

            if ($rootPath !== '' && str_starts_with(strtolower($publicPath), strtolower($rootPath))) {
                $relative = substr($publicPath, strlen($rootPath));

                if ($relative === '' || $relative[0] === '/') {
                    $relative = trim((string) $relative, '/');

                    return $relative === '' ? '' : '/'.$relative;
                }
            }
        }

        return mira_base_path().'/public';
    }
}

if (! function_exists('mira_install_stream_begin')) {
    function mira_install_stream_begin(): void
    {
        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', '0');
        @ini_set('implicit_flush', '1');
        @set_time_limit(300);
        @ignore_user_abort(true);

        while (ob_get_level() > 0) {
            @ob_end_flush();
        }

        header('Content-Type: application/x-ndjson; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('X-Accel-Buffering: no');
    }
}

if (! function_exists('mira_install_emit')) {
    /**
     * @param array<string, mixed> $payload
     */
    function mira_install_emit(array $payload): void
    {
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
        @flush();
    }
}

if (! function_exists('mira_install_validation_errors')) {
    /**
     * @param array<string, string> $form
     * @return list<array{field: string, message: string, step: int}>
     */
    function mira_install_validation_errors(array $form, string $password, string $confirmation): array
    {
        $errors = [];
        $add = static function (string $field, string $message, int $step) use (&$errors): void {
            $errors[] = ['field' => $field, 'message' => $message, 'step' => $step];
        };

        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            $add('system', 'PHP 8.2 or newer is required. This server runs PHP '.PHP_VERSION.'.', 1);
        }

        if (! is_file(MIRA_BASE_PATH.'/vendor/autoload.php')) {
            $add('system', 'The vendor/ directory is missing. Upload it (or run composer install) before installing.', 1);
        }

        foreach ([
            'the application directory' => MIRA_BASE_PATH,
            'the storage directory' => MIRA_BASE_PATH.'/storage',
            'the database directory' => MIRA_BASE_PATH.'/database',
        ] as $label => $path) {
            if (! is_dir($path) || ! mira_install_can_write($path)) {
                $add('system', 'The installer needs to write to '.$label.'. Fix the permissions and try again.', 1);
            }
        }

        if ($form['site_name'] === '') {
            $add('site_name', 'Enter a name for your site.', 2);
        } elseif (mb_strlen($form['site_name']) > 80) {
            $add('site_name', 'Keep the site name to 80 characters or fewer.', 2);
        }

        $parts = parse_url($form['app_url']);

        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host']) || ! in_array($parts['scheme'], ['http', 'https'], true)) {
            $add('app_url', 'Enter a full URL, for example https://mira.example.com or http://localhost/mira.', 2);
        }

        if ($form['admin_name'] === '') {
            $add('admin_name', 'Enter your name.', 3);
        }

        if (! filter_var($form['admin_email'], FILTER_VALIDATE_EMAIL)) {
            $add('admin_email', 'Enter a valid email address.', 3);
        }

        if (strlen($password) < 10) {
            $add('admin_password', 'Choose a password with at least 10 characters.', 3);
        }

        if (! hash_equals($password, $confirmation)) {
            $add('admin_password_confirmation', 'The passwords do not match.', 3);
        }

        if ($form['admin_mode'] === 'subdomain') {
            $host = $form['admin_host'];

            if ($host === '') {
                $add('admin_host', 'Enter the admin hostname, for example admin.example.com.', 4);
            } elseif (! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host)) {
                $add('admin_host', 'Enter a hostname only, for example admin.example.com.', 4);
            } elseif (isset($parts['host']) && strcasecmp($host, (string) $parts['host']) === 0) {
                $add('admin_host', 'The admin hostname must differ from the public hostname. Use path mode for a single host.', 4);
            }
        } else {
            if ($form['admin_path'] === '') {
                $add('admin_path', 'Enter the path for the admin panel, for example admin.', 4);
            } elseif (! preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $form['admin_path'])) {
                $add('admin_path', 'Use letters, numbers, dashes or underscores only.', 4);
            } elseif (in_array(strtolower($form['admin_path']), ['api', 'app', 'v1', 'login', 'register', 'install', 'docs', 'blog', 'storage'], true)) {
                $add('admin_path', 'That path is reserved. Choose another one, for example control or panel.', 4);
            }
        }

        if ($form['db_connection'] === 'mysql') {
            if ($form['db_host'] === '') {
                $add('db_host', 'Enter the database host.', 5);
            }

            if ($form['db_port'] === '' || ! ctype_digit($form['db_port']) || (int) $form['db_port'] < 1 || (int) $form['db_port'] > 65535) {
                $add('db_port', 'Enter a port between 1 and 65535.', 5);
            }

            if ($form['db_database'] === '') {
                $add('db_database', 'Enter the database name.', 5);
            }

            if ($form['db_username'] === '') {
                $add('db_username', 'Enter the database username.', 5);
            }
        } elseif ($form['db_connection'] === 'sqlite' && ! is_file(MIRA_BASE_PATH.'/database/install/mira.sqlite')) {
            $add('db_connection', 'The bundled database (database/install/mira.sqlite) is missing. Upload it or choose MySQL.', 5);
        }

        return $errors;
    }
}

if (! function_exists('mira_install_run')) {
    /**
     * Provision the application. Each stage reports to $report so the browser
     * can draw live progress while the request is still running.
     *
     * @param array<string, string> $form
     * @param callable(string, string, string, string=): void $report
     * @return array<string, mixed>
     */
    function mira_install_run(array $form, string $password, callable $report): array
    {
        $step = static function (string $key, string $status, string $title, string $detail = '') use ($report): void {
            $report($key, $status, $title, $detail);
        };

        $step('prepare', 'running', 'Preparing the installation');

        if (@file_put_contents(MIRA_BASE_PATH.'/storage/install-in-progress', date(DATE_ATOM)) === false) {
            throw new RuntimeException('Could not write to storage/. Check the folder permissions.');
        }

        $step('prepare', 'done', 'Write access confirmed');

        $step('env', 'running', 'Writing the environment file');

        $adminHost = $form['admin_mode'] === 'path' ? '' : $form['admin_host'];
        $environment = [
            'APP_NAME' => $form['site_name'],
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false',
            'APP_URL' => $form['app_url'],
            'APP_LOCALE' => 'en',
            'LOG_LEVEL' => 'warning',
            'DB_CONNECTION' => $form['db_connection'],
            'SESSION_DRIVER' => 'database',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'database',
            'FILESYSTEM_DISK' => 'local',
            'ADMIN_HOST' => $adminHost,
            'ADMIN_PATH' => $form['admin_path'],
            'ADMIN_ALLOWED_IPS' => '',
        ];

        if ($form['db_connection'] === 'mysql') {
            $environment['DB_HOST'] = $form['db_host'];
            $environment['DB_PORT'] = $form['db_port'];
            $environment['DB_DATABASE'] = $form['db_database'];
            $environment['DB_USERNAME'] = $form['db_username'];
            $environment['DB_PASSWORD'] = $form['db_password'];
        }

        mira_install_write_env($environment);

        // Never boot a stale configuration cache written with the old .env.
        @unlink(MIRA_BASE_PATH.'/bootstrap/cache/config.php');
        @unlink(MIRA_BASE_PATH.'/bootstrap/cache/routes-v7.php');

        $step('env', 'done', $adminHost !== '' ? 'Admin host set to '.$adminHost : 'Single-host admin at /'.$form['admin_path']);

        $step('database', 'running', 'Preparing the database');

        if ($form['db_connection'] === 'mysql') {
            try {
                $dsn = 'mysql:host='.$form['db_host'].';port='.$form['db_port'].';charset=utf8mb4';

                try {
                    new \PDO($dsn.';dbname='.$form['db_database'], $form['db_username'], $form['db_password'], [
                        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    ]);
                } catch (\PDOException $connectionError) {
                    // The account may create its own database. Try, then reconnect.
                    $server = new \PDO($dsn, $form['db_username'], $form['db_password'], [
                        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    ]);
                    $server->exec('CREATE DATABASE IF NOT EXISTS `'.str_replace('`', '', $form['db_database']).'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                }

                $step('database', 'done', 'Connected to '.$form['db_database']);
            } catch (\Throwable $e) {
                throw new RuntimeException('Could not connect to MySQL: '.$e->getMessage());
            }
        } else {
            $source = MIRA_BASE_PATH.'/database/install/mira.sqlite';
            $target = MIRA_BASE_PATH.'/database/database.sqlite';

            if (! is_file($target)) {
                if (! is_file($source)) {
                    throw new RuntimeException('The bundled database (database/install/mira.sqlite) is missing.');
                }

                if (! @copy($source, $target)) {
                    throw new RuntimeException('Could not copy the bundled database. Make sure database/ is writable.');
                }
            }

            $step('database', 'done', 'Bundled SQLite database ready');
        }

        $step('bootstrap', 'running', 'Booting Mira');

        require MIRA_BASE_PATH.'/vendor/autoload.php';
        $app = require MIRA_BASE_PATH.'/bootstrap/app.php';
        $kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
        $kernel->bootstrap();

        $step('bootstrap', 'done', 'Framework loaded');

        $step('migrate', 'running', 'Applying database migrations');

        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        $migrationOutput = trim(\Illuminate\Support\Facades\Artisan::output());

        $step('migrate', 'done', 'Schema is up to date');

        $step('seed', 'running', 'Installing platform content');

        if ($form['db_connection'] === 'mysql') {
            \Illuminate\Support\Facades\Artisan::call('db:seed', [
                '--class' => 'Database\\Seeders\\InstallSeeder',
                '--force' => true,
            ]);
        }

        $step('seed', 'done', $form['db_connection'] === 'mysql' ? 'Pages, settings and templates installed' : 'Bundled content verified');

        $step('admin', 'running', 'Creating the administrator account');

        $now = date('Y-m-d H:i:s');
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        if (! is_string($hash) || $hash === '') {
            throw new RuntimeException('Could not hash the administrator password.');
        }

        $adminId = \Illuminate\Support\Facades\DB::table('admins')->where('email', $form['admin_email'])->value('id')
            ?: \Illuminate\Support\Facades\DB::table('admins')->orderBy('id')->value('id');

        if ($adminId) {
            \Illuminate\Support\Facades\DB::table('admins')->where('id', $adminId)->update([
                'name' => $form['admin_name'],
                'email' => $form['admin_email'],
                'password' => $hash,
                'role' => 'super',
                'is_active' => 1,
                'updated_at' => $now,
            ]);
        } else {
            $adminId = \Illuminate\Support\Facades\DB::table('admins')->insertGetId([
                'name' => $form['admin_name'],
                'email' => $form['admin_email'],
                'password' => $hash,
                'role' => 'super',
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Remove bundled or stale administrators. Audit rows keep working when
        // the foreign key is nullable; skip cleanup if it is not.
        try {
            \Illuminate\Support\Facades\DB::table('admins')->where('id', '!=', $adminId)->delete();
        } catch (Throwable $e) {
            // Non-fatal: the signed-in administrator is still replaced.
        }

        $step('admin', 'done', $form['admin_email'].' can sign in');

        $step('customer', 'running', 'Linking the customer account');

        if ($form['admin_mode'] === 'path') {
            $userId = \Illuminate\Support\Facades\DB::table('users')->where('email', $form['admin_email'])->value('id');
            $user = [
                'name' => $form['admin_name'],
                'email' => $form['admin_email'],
                'password' => $hash,
                'email_verified_at' => $now,
                'updated_at' => $now,
            ];

            if ($userId) {
                \Illuminate\Support\Facades\DB::table('users')->where('id', $userId)->update($user);
            } else {
                \Illuminate\Support\Facades\DB::table('users')->insert($user + ['created_at' => $now]);
            }

            $step('customer', 'done', 'The same account also works at /app');
        } else {
            $step('customer', 'done', 'Not required with a dedicated admin host');
        }

        try {
            \Illuminate\Support\Facades\DB::table('sessions')->delete();
            \Illuminate\Support\Facades\DB::table('cache')->delete();
        } catch (Throwable $e) {
            // Optional tables.
        }

        $step('settings', 'running', 'Applying site settings');

        mira_install_setting('site.name', $form['site_name']);
        mira_install_setting('site.url', rtrim($form['app_url'], '/'));
        mira_install_setting('site.email', $form['admin_email']);
        mira_install_setting('email.from_address', $form['admin_email'], 'email');
        mira_install_setting('email.from_name', $form['site_name'], 'email');
        mira_install_setting('developers.api_base_url', rtrim($form['app_url'], '/').'/v1', 'developers');

        try {
            \Illuminate\Support\Facades\Artisan::call('optimize:clear');
        } catch (Throwable $e) {
            // Caches are disposable; the installer must still finish.
        }

        $step('settings', 'done', 'Site defaults saved');

        $step('lock', 'running', 'Finishing the installation');

        $parts = parse_url($form['app_url']);
        $scheme = (string) (($parts['scheme'] ?? '') ?: 'https');
        $adminUrl = $form['admin_mode'] === 'path'
            ? rtrim($form['app_url'], '/').'/'.$form['admin_path']
            : $scheme.'://'.$adminHost;

        $success = [
            'installed_at' => date(DATE_ATOM),
            'app_url' => rtrim($form['app_url'], '/'),
            'admin_url' => $adminUrl,
            'admin_host' => $adminHost,
            'admin_path' => $form['admin_path'],
            'admin_email' => $form['admin_email'],
            'admin_mode' => $form['admin_mode'],
            'customer_account' => $form['admin_mode'] === 'path',
            'db_connection' => $form['db_connection'],
            'installer_url' => mira_base_url().'/install/',
        ];

        if (file_put_contents(mira_installed_marker(), json_encode($success, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) {
            throw new RuntimeException('Could not write storage/installed.lock.');
        }

        @unlink(MIRA_BASE_PATH.'/storage/install-in-progress');

        if ($migrationOutput !== '') {
            @file_put_contents(MIRA_BASE_PATH.'/storage/logs/installer.log', '['.date(DATE_ATOM)."]\n".$migrationOutput."\n\n", FILE_APPEND);
        }

        $step('lock', 'done', 'Installation recorded');

        $step('cleanup', 'running', 'Removing the installer');
        mira_install_delete_self();
        $step('cleanup', 'done', 'Installer removed');

        return $success;
    }
}

$marker = mira_installed_marker();
$lock = is_file($marker) ? json_decode((string) file_get_contents($marker), true) : null;
$installed = false;
$success = null;
$errors = [];
$inProgress = is_file(MIRA_BASE_PATH.'/storage/install-in-progress');

$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
$hostOnly = preg_replace('/:\d+$/', '', $host) ?: 'localhost';
$isLocalHost = $hostOnly === 'localhost'
    || str_ends_with($hostOnly, '.localhost')
    || str_ends_with($hostOnly, '.test')
    || filter_var($hostOnly, FILTER_VALIDATE_IP) !== false;
$defaultAdminMode = $isLocalHost ? 'path' : 'subdomain';
$defaultAdminHost = $isLocalHost
    ? ''
    : 'admin.'.preg_replace('/^www\./i', '', $hostOnly);
$defaultAppUrl = mira_base_url();

$form = [
    'site_name' => (string) (mira_env_value('APP_NAME') ?: 'Mira'),
    'app_url' => $lock['app_url'] ?? (string) (mira_env_value('APP_URL') ?: $defaultAppUrl),
    'admin_mode' => (string) (mira_env_value('ADMIN_HOST') === '' ? 'path' : $defaultAdminMode),
    'admin_host' => (string) (mira_env_value('ADMIN_HOST') ?? $defaultAdminHost),
    'admin_path' => (string) (mira_env_value('ADMIN_PATH') ?: 'admin'),
    'admin_name' => 'Mira Admin',
    'admin_email' => '',
    'db_connection' => (string) (mira_env_value('DB_CONNECTION') ?: 'sqlite'),
    'db_host' => (string) (mira_env_value('DB_HOST') ?: '127.0.0.1'),
    'db_port' => (string) (mira_env_value('DB_PORT') ?: '3306'),
    'db_database' => (string) (mira_env_value('DB_DATABASE') ?: 'mira'),
    'db_username' => (string) (mira_env_value('DB_USERNAME') ?: 'root'),
    'db_password' => '',
];

if (is_array($lock) && ! empty($lock['installed_at'])) {
    $installed = true;
    $success = $lock;
}

$streamRequest = strtolower((string) ($_SERVER['HTTP_X_MIRA_INSTALL'] ?? '')) === 'stream';

if (! $installed && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = (string) ($_POST['_token'] ?? '');
    $sessionToken = (string) ($_SESSION['mira_install_token'] ?? '');

    if ($sessionToken === '' || ! hash_equals($sessionToken, $token)) {
        $errors[] = [
            'field' => 'system',
            'message' => 'Your session expired. Review the form and submit it again.',
            'step' => 1,
        ];
    } else {
        $form = array_merge($form, [
            'site_name' => mira_install_post('site_name', 'Mira'),
            'app_url' => rtrim(mira_install_post('app_url', $defaultAppUrl), '/'),
            'admin_mode' => mira_install_post('admin_mode', $defaultAdminMode) === 'subdomain' ? 'subdomain' : 'path',
            'admin_host' => mira_install_normalize_host(mira_install_post('admin_host', $defaultAdminHost)),
            'admin_path' => trim(mira_install_post('admin_path', 'admin'), '/'),
            'admin_name' => mira_install_post('admin_name', 'Mira Admin'),
            'admin_email' => strtolower(mira_install_post('admin_email')),
            'db_connection' => mira_install_post('db_connection', 'sqlite') === 'mysql' ? 'mysql' : 'sqlite',
            'db_host' => mira_install_post('db_host', '127.0.0.1'),
            'db_port' => mira_install_post('db_port', '3306'),
            'db_database' => mira_install_post('db_database', 'mira'),
            'db_username' => mira_install_post('db_username', 'root'),
            'db_password' => (string) ($_POST['db_password'] ?? ''),
        ]);

        $password = (string) ($_POST['admin_password'] ?? '');
        $confirmation = (string) ($_POST['admin_password_confirmation'] ?? '');

        $errors = mira_install_validation_errors($form, $password, $confirmation);
    }

    if ($streamRequest) {
        mira_install_stream_begin();

        if ($errors !== []) {
            mira_install_emit(['event' => 'validation', 'errors' => $errors]);
            exit;
        }

        try {
            $success = mira_install_run($form, $password, static function (string $key, string $status, string $title, string $detail = ''): void {
                mira_install_emit([
                    'event' => 'stage',
                    'key' => $key,
                    'status' => $status,
                    'title' => $title,
                    'detail' => $detail,
                ]);
            });

            mira_install_emit(['event' => 'complete', 'data' => $success]);
        } catch (Throwable $e) {
            @file_put_contents(
                MIRA_BASE_PATH.'/storage/logs/installer.log',
                '['.date(DATE_ATOM).'] '.$e->getMessage()."\n".$e->getTraceAsString()."\n\n",
                FILE_APPEND
            );

            mira_install_emit(['event' => 'error', 'message' => $e->getMessage()]);
        }

        exit;
    }

    if ($errors === []) {
        try {
            $success = mira_install_run($form, $password, static function (): void {
                // Server-rendered fallback: no live progress to report.
            });
            $installed = true;
        } catch (Throwable $e) {
            @file_put_contents(
                MIRA_BASE_PATH.'/storage/logs/installer.log',
                '['.date(DATE_ATOM).'] '.$e->getMessage()."\n".$e->getTraceAsString()."\n\n",
                FILE_APPEND
            );

            $errors[] = [
                'field' => 'system',
                'message' => 'Installation failed: '.$e->getMessage(),
                'step' => 6,
            ];
        }
    }
}

if (! isset($_SESSION['mira_install_token']) || ! is_string($_SESSION['mira_install_token'])) {
    $_SESSION['mira_install_token'] = bin2hex(random_bytes(24));
}

$token = $_SESSION['mira_install_token'];
$installerUrl = mira_base_url().'/install/';
$assetBase = mira_install_asset_base();
$checks = [
    'PHP '.PHP_VERSION => version_compare(PHP_VERSION, '8.2.0', '>='),
    'Dependencies uploaded' => is_file(MIRA_BASE_PATH.'/vendor/autoload.php'),
    'Application writable' => mira_install_can_write(MIRA_BASE_PATH),
    'storage/ writable' => mira_install_can_write(MIRA_BASE_PATH.'/storage'),
    'database/ writable' => mira_install_can_write(MIRA_BASE_PATH.'/database'),
    'Bundled SQLite database' => is_file(MIRA_BASE_PATH.'/database/install/mira.sqlite'),
];
$hardChecksOk = version_compare(PHP_VERSION, '8.2.0', '>=') && is_file(MIRA_BASE_PATH.'/vendor/autoload.php');

$initialStep = 1;
foreach ($errors as $error) {
    $initialStep = min($initialStep === 1 ? (int) $error['step'] : $initialStep, (int) $error['step']);
}
?><!doctype html>
<html lang="en" class="no-js">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= $installed ? 'Mira is installed' : 'Install Mira' ?></title>
<link rel="icon" href="<?= mira_install_e($assetBase) ?>/assets/favicon.svg" type="image/svg+xml">
<script>document.documentElement.classList.remove('no-js');</script>
<style>
@font-face{font-family:'Plus Jakarta Sans';src:url('<?= mira_install_e($assetBase) ?>/assets/fonts/plus-jakarta-sans-latin.woff2') format('woff2-variations');font-weight:200 800;font-style:normal;font-display:swap}
@font-face{font-family:'JetBrains Mono';src:url('<?= mira_install_e($assetBase) ?>/assets/fonts/jetbrains-mono-latin.woff2') format('woff2-variations');font-weight:100 800;font-style:normal;font-display:swap}

:root{
  color-scheme:light;
  --canvas:246 248 252;--surface:255 255 255;--sunken:242 245 250;
  --line:226 232 240;--line-strong:202 213 226;
  --ink:15 23 42;--sub:70 85 105;--muted:95 110 131;
  --primary:37 99 235;--primary-hover:29 78 216;--primary-soft:237 243 255;
  --on-primary:255 255 255;--accent:234 88 12;
  --success:21 128 61;--success-soft:236 253 243;
  --warning:180 83 9;--warning-soft:255 251 235;
  --danger:185 28 28;--danger-soft:254 242 242;
  --navy:#0a1220;--navy-soft:#111c2f;
  --ease:cubic-bezier(.2,.7,.3,1);
  --shadow:0 1px 2px rgb(15 23 42/.05),0 24px 60px -30px rgb(15 23 42/.3);
}
@media (prefers-color-scheme:dark){
  :root{
    color-scheme:dark;
    --canvas:8 13 23;--surface:15 23 42;--sunken:20 30 49;
    --line:31 43 63;--line-strong:51 65 85;
    --ink:229 236 246;--sub:160 174 192;--muted:128 143 163;
    --primary:59 130 246;--primary-hover:96 165 250;--primary-soft:22 37 64;
    --on-primary:255 255 255;--accent:251 146 60;
    --success:74 222 128;--success-soft:17 41 29;
    --warning:252 211 77;--warning-soft:43 33 12;
    --danger:252 165 165;--danger-soft:45 21 23;
    --shadow:0 24px 70px -34px rgb(0 0 0/.7);
  }
}
*{box-sizing:border-box}
html{-webkit-text-size-adjust:100%}
body{margin:0;min-height:100svh;background:rgb(var(--canvas));color:rgb(var(--ink));font:15px/1.55 'Plus Jakarta Sans',ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility}
h1,h2,h3,p,ul,ol,dl,dd{margin:0}
button,input,select{font:inherit;color:inherit}
a{color:rgb(var(--primary));text-decoration:none}
a:hover{text-decoration:underline}
::selection{background:rgb(var(--primary)/.18)}
:where(a,button,input,select,summary,[tabindex]):focus-visible{outline:2px solid rgb(var(--primary));outline-offset:2px}
.hidden{display:none !important}
.mono{font-family:'JetBrains Mono',ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}

.shell{min-height:100svh;display:grid;grid-template-columns:minmax(300px,392px) minmax(0,1fr)}
.aside{position:sticky;top:0;height:100svh;overflow:auto;background:var(--navy);color:#e8eef8;padding:34px 34px 28px;display:flex;flex-direction:column;isolation:isolate}
.aside::before{content:'';position:absolute;inset:0;z-index:-1;background:
  radial-gradient(760px 460px at 12% -8%,rgb(37 99 235/.36),transparent 62%),
  radial-gradient(560px 420px at 108% 24%,rgb(14 165 233/.16),transparent 60%),
  radial-gradient(520px 420px at 24% 112%,rgb(234 88 12/.1),transparent 60%)}
.aside::after{content:'';position:absolute;inset:0;z-index:-1;opacity:.35;background-image:linear-gradient(rgb(255 255 255/.045) 1px,transparent 1px),linear-gradient(90deg,rgb(255 255 255/.045) 1px,transparent 1px);background-size:34px 34px;mask-image:linear-gradient(180deg,#000 0%,rgb(0 0 0/.35) 55%,transparent 100%)}
.brand{display:flex;align-items:center;gap:11px;color:#fff;text-decoration:none;width:fit-content}
.brand:hover{text-decoration:none}
.brand-mark{display:grid;place-items:center;width:36px;height:36px;border-radius:10px;background:rgb(var(--primary));color:#fff;box-shadow:0 1px 2px rgb(0 0 0/.3),0 0 0 1px rgb(255 255 255/.08) inset}
.brand-mark svg{width:21px;height:21px}
.brand-text{display:flex;align-items:baseline;gap:8px}
.brand-name{font-size:20px;font-weight:700;letter-spacing:-.045em;line-height:1}
.brand-tag{font-family:'JetBrains Mono',monospace;font-size:9.5px;letter-spacing:.14em;text-transform:uppercase;color:#8fa6c2;border:1px solid rgb(255 255 255/.14);border-radius:4px;padding:2px 5px}
.aside-body{margin-top:clamp(34px,7vh,72px)}
.eyebrow{font-family:'JetBrains Mono',monospace;font-size:10.5px;font-weight:500;letter-spacing:.16em;text-transform:uppercase;color:rgb(var(--muted))}
.aside .eyebrow{color:#8fa6c2}
.aside h1{margin-top:12px;font-size:clamp(30px,3.2vw,38px);line-height:1.06;letter-spacing:-.045em;font-weight:600;color:#fff;text-wrap:balance}
.aside-lede{margin-top:14px;color:#a8bdd4;font-size:13.5px;line-height:1.65;max-width:30ch}
.aside-points{list-style:none;margin:26px 0 0;padding:0;display:grid;gap:10px}
.aside-points li{display:flex;align-items:flex-start;gap:9px;font-size:12.5px;color:#c3d2e4;line-height:1.45}
.aside-points svg{flex:none;width:15px;height:15px;margin-top:2px;color:#6ee7b7}
.terminal{margin-top:auto;border:1px solid rgb(255 255 255/.1);border-radius:12px;background:rgb(3 8 18/.72);overflow:hidden;box-shadow:0 20px 50px -30px #000;backdrop-filter:blur(6px)}
.terminal-bar{display:flex;align-items:center;gap:6px;padding:9px 12px;border-bottom:1px solid rgb(255 255 255/.08)}
.terminal-dot{width:7px;height:7px;border-radius:50%;background:#2b3a52}
.terminal-title{margin-left:6px;font-family:'JetBrains Mono',monospace;font-size:10.5px;color:#8ba0bb}
.terminal-badge{margin-left:auto;font-family:'JetBrains Mono',monospace;font-size:9px;letter-spacing:.06em;text-transform:uppercase;color:#86efac;background:rgb(16 40 27/.9);border-radius:4px;padding:2px 6px}
.terminal pre{margin:0;padding:12px 13px;font-family:'JetBrains Mono',monospace;font-size:10.5px;line-height:1.75;color:#93a9c4;white-space:pre-wrap}
.terminal .t-prompt{color:#6ee7b7}
.terminal .t-cmd{color:#e8eef8}
.terminal .t-ok{color:#86efac}
.terminal .t-dim{color:#5b6f8a}
.aside-foot{margin-top:14px;font-size:10.5px;line-height:1.6;color:#6f85a0}

.main{display:flex;justify-content:center;align-items:flex-start;padding:clamp(18px,3.4vw,46px) clamp(16px,3.2vw,44px) 54px;background:
  radial-gradient(900px 520px at 102% -10%,rgb(var(--primary)/.07),transparent 60%),
  radial-gradient(700px 500px at -12% 106%,rgb(var(--accent)/.05),transparent 60%)}
.main-inner{width:min(780px,100%);padding-top:clamp(0px,2vh,18px)}
.mobile-brand{display:none;align-items:center;gap:10px;margin-bottom:16px}
.mobile-brand .brand-name{color:rgb(var(--ink))}
.main-note{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:14px}
.status-pill{display:inline-flex;align-items:center;gap:7px;font-family:'JetBrains Mono',monospace;font-size:10px;letter-spacing:.05em;text-transform:uppercase;color:rgb(var(--sub));background:rgb(var(--surface));border:1px solid rgb(var(--line));border-radius:999px;padding:6px 10px;box-shadow:0 1px 2px rgb(15 23 42/.04)}
.status-pill .dot{width:6px;height:6px;border-radius:50%;background:rgb(var(--success));box-shadow:0 0 0 3px rgb(var(--success)/.14);animation:pulse 2.6s var(--ease) infinite}
.status-pill.warn .dot{background:rgb(var(--warning));box-shadow:0 0 0 3px rgb(var(--warning)/.16)}
.panel{position:relative;background:rgb(var(--surface));border:1px solid rgb(var(--line));border-radius:22px;box-shadow:var(--shadow);overflow:hidden}
.panel::before{content:'';position:absolute;inset:0 0 auto;height:1px;background:linear-gradient(90deg,transparent,rgb(255 255 255/.9),transparent);opacity:.6}
.rail{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:4px;padding:16px 18px 14px;border-bottom:1px solid rgb(var(--line));background:rgb(var(--sunken)/.55)}
.rail-item{appearance:none;border:0;background:none;padding:0;display:flex;flex-direction:column;align-items:center;gap:7px;color:rgb(var(--muted));cursor:default;font:inherit;border-radius:8px}
.rail-item.is-done{cursor:pointer;color:rgb(var(--sub))}
.rail-item.is-done:hover .rail-num{border-color:rgb(var(--primary)/.45);color:rgb(var(--primary))}
.rail-num{width:27px;height:27px;border-radius:50%;display:grid;place-items:center;border:1px solid rgb(var(--line-strong));background:rgb(var(--surface));font-size:11px;font-weight:700;transition:background .25s var(--ease),color .25s var(--ease),border-color .25s var(--ease),box-shadow .25s var(--ease),transform .25s var(--ease)}
.rail-item.is-current{color:rgb(var(--ink))}
.rail-item.is-current .rail-num{background:rgb(var(--primary));border-color:rgb(var(--primary));color:#fff;box-shadow:0 0 0 4px rgb(var(--primary)/.14);transform:translateY(-1px)}
.rail-item.is-done .rail-num{background:rgb(var(--success-soft));border-color:rgb(var(--success)/.35);color:rgb(var(--success))}
.rail-label{font-size:10px;font-weight:600;letter-spacing:.01em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%}
@media (max-width:620px){.rail-label{display:none}.rail{padding:13px 14px}.rail-num{width:25px;height:25px;font-size:10px}}

.steps{padding:clamp(22px,3.2vw,32px) clamp(20px,3.4vw,34px) 4px}
.step{display:none}
.step.is-active{display:block;animation:stepIn .36s var(--ease) both}
.no-js .step{display:block !important;padding-bottom:20px;margin-bottom:20px;border-bottom:1px dashed rgb(var(--line))}
.no-js .rail,.no-js .step-footer{display:none !important}
.step-head{display:flex;gap:14px;align-items:flex-start;margin-bottom:6px}
.step-index{flex:none;display:grid;place-items:center;width:31px;height:31px;border-radius:9px;background:rgb(var(--primary-soft));color:rgb(var(--primary));font-family:'JetBrains Mono',monospace;font-size:12px;font-weight:600;border:1px solid rgb(var(--primary)/.14)}
.step-head h2{font-size:clamp(21px,2.4vw,25px);line-height:1.12;letter-spacing:-.035em;font-weight:650}
.step-lead{margin:8px 0 0;color:rgb(var(--sub));font-size:13.5px;line-height:1.6;max-width:62ch;text-wrap:pretty}
.step-body{margin-top:20px}

.field{margin-top:18px}
.field:first-child{margin-top:0}
.label-row{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:7px}
.field label,.field .field-label{display:block;font-size:12.5px;font-weight:650;color:rgb(var(--ink));letter-spacing:-.005em}
.optional{font-weight:500;color:rgb(var(--muted));font-size:11px}
.input,select{width:100%;height:44px;padding:0 12px;border:1px solid rgb(var(--line-strong));border-radius:10px;background:rgb(var(--sunken)/.55);color:rgb(var(--ink));font-size:14px;transition:border-color .16s var(--ease),box-shadow .16s var(--ease),background .16s var(--ease)}
.input::placeholder{color:rgb(var(--muted)/.75)}
.input:hover,select:hover{border-color:rgb(var(--muted)/.55)}
.input:focus,select:focus{outline:none;border-color:rgb(var(--primary));background:rgb(var(--surface));box-shadow:0 0 0 3px rgb(var(--primary)/.14)}
select{appearance:none;background-image:linear-gradient(45deg,transparent 50%,rgb(var(--muted)) 50%),linear-gradient(135deg,rgb(var(--muted)) 50%,transparent 50%);background-position:calc(100% - 17px) 50%,calc(100% - 12px) 50%;background-size:5px 5px,5px 5px;background-repeat:no-repeat;padding-right:34px}
.field.has-error .input,.field.has-error select{border-color:rgb(var(--danger));background:rgb(var(--danger-soft)/.5)}
.field.has-error .input:focus{box-shadow:0 0 0 3px rgb(var(--danger)/.13)}
.field-error{display:none;margin:7px 0 0;font-size:12px;line-height:1.45;color:rgb(var(--danger));font-weight:550}
.field.has-error .field-error{display:flex;gap:5px;align-items:flex-start}
.field-error::before{content:'!';flex:none;display:grid;place-items:center;width:14px;height:14px;margin-top:1px;border-radius:50%;background:rgb(var(--danger));color:#fff;font-size:9px;font-weight:800}
.hint{margin:7px 0 0;font-size:11.5px;line-height:1.55;color:rgb(var(--muted))}
.hint code,.mono-chip{font-family:'JetBrains Mono',monospace;font-size:10.8px;background:rgb(var(--sunken));border:1px solid rgb(var(--line));border-radius:4px;padding:1px 5px;white-space:nowrap;overflow-wrap:anywhere}
.grid-2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.grid-2 .field{margin-top:0}
@media (max-width:620px){.grid-2{grid-template-columns:1fr}}
.input-group{display:flex;align-items:stretch}
.input-group .input{border-radius:10px 0 0 10px}
.input-addon{display:flex;align-items:center;padding:0 11px;border:1px solid rgb(var(--line-strong));border-left:0;border-radius:0 10px 10px 0;background:rgb(var(--sunken));font-family:'JetBrains Mono',monospace;font-size:11px;color:rgb(var(--muted));white-space:nowrap}
.inline-action{appearance:none;border:0;background:none;padding:0;color:rgb(var(--primary));font-size:11.5px;font-weight:600;cursor:pointer}
.inline-action:hover{text-decoration:underline}

.choice-grid{display:grid;gap:10px}
.choice{position:relative;display:flex;align-items:flex-start;gap:12px;padding:14px 15px;border:1px solid rgb(var(--line-strong));border-radius:12px;background:rgb(var(--surface));cursor:pointer;transition:border-color .18s var(--ease),background .18s var(--ease),box-shadow .18s var(--ease),transform .18s var(--ease)}
.choice:hover{border-color:rgb(var(--primary)/.4);background:rgb(var(--primary-soft)/.4)}
.choice input{position:absolute;width:1px;height:1px;opacity:0;pointer-events:none}
.choice-dot{flex:none;width:18px;height:18px;margin-top:1px;border-radius:50%;border:1.5px solid rgb(var(--line-strong));background:rgb(var(--surface));display:grid;place-items:center;transition:border-color .18s var(--ease),background .18s var(--ease)}
.choice-dot::after{content:'';width:6px;height:6px;border-radius:50%;background:#fff;transform:scale(0);transition:transform .2s var(--ease)}
.choice.is-selected{border-color:rgb(var(--primary));background:rgb(var(--primary-soft)/.7);box-shadow:0 0 0 3px rgb(var(--primary)/.12)}
.choice.is-selected .choice-dot{border-color:rgb(var(--primary));background:rgb(var(--primary))}
.choice.is-selected .choice-dot::after{transform:scale(1)}
.choice input:focus-visible ~ .choice-dot{outline:2px solid rgb(var(--primary));outline-offset:3px}
.choice-icon{flex:none;display:grid;place-items:center;width:34px;height:34px;border-radius:9px;background:rgb(var(--sunken));color:rgb(var(--sub));border:1px solid rgb(var(--line))}
.choice.is-selected .choice-icon{background:rgb(var(--primary));border-color:rgb(var(--primary));color:#fff}
.choice-icon svg{width:17px;height:17px}
.choice-body{min-width:0}
.choice-title{display:block;font-size:13px;font-weight:650;line-height:1.35}
.choice-desc{display:block;margin-top:3px;font-size:11.5px;line-height:1.5;color:rgb(var(--muted))}
.choice-badge{display:inline-block;margin-left:6px;font-family:'JetBrains Mono',monospace;font-size:8.5px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:rgb(var(--primary));background:rgb(var(--primary)/.09);border-radius:3px;padding:1px 4px;vertical-align:1px}

.check-list{list-style:none;margin:0;padding:0;display:grid;gap:0;border:1px solid rgb(var(--line));border-radius:12px;overflow:hidden;background:rgb(var(--surface))}
.check-list li{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px 14px;border-bottom:1px solid rgb(var(--line));font-size:12.5px}
.check-list li:last-child{border-bottom:0}
.check-list .check-name{color:rgb(var(--sub));display:flex;align-items:center;gap:9px;min-width:0}
.check-icon{flex:none;display:grid;place-items:center;width:18px;height:18px;border-radius:50%}
.check-icon.ok{background:rgb(var(--success-soft));color:rgb(var(--success))}
.check-icon.bad{background:rgb(var(--danger-soft));color:rgb(var(--danger))}
.check-icon svg{width:11px;height:11px}
.check-state{flex:none;font-family:'JetBrains Mono',monospace;font-size:9.5px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;padding:3px 7px;border-radius:999px}
.check-state.ok{color:rgb(var(--success));background:rgb(var(--success-soft))}
.check-state.bad{color:rgb(var(--danger));background:rgb(var(--danger-soft))}
@media (max-width:620px){.check-list .check-name{font-size:12px}.check-state{font-size:9px}}

.callout{display:flex;gap:11px;margin-top:18px;padding:12px 14px;border:1px solid rgb(var(--line));border-left-width:3px;border-radius:10px;background:rgb(var(--sunken)/.55);font-size:12px;line-height:1.55;color:rgb(var(--sub))}
.callout svg{flex:none;width:17px;height:17px;margin-top:1px}
.callout strong{color:rgb(var(--ink));font-weight:650}
.callout p+p{margin-top:6px}
.callout.info{border-left-color:rgb(var(--info,3 105 161));background:rgb(3 105 161/.06)}
.callout.info svg{color:rgb(3 105 161)}
.callout.note{border-left-color:rgb(var(--primary));background:rgb(var(--primary)/.055)}
.callout.note svg{color:rgb(var(--primary))}
.callout.warn{border-left-color:rgb(var(--warning));background:rgb(var(--warning)/.075)}
.callout.warn svg{color:rgb(var(--warning))}
.callout.ok{border-left-color:rgb(var(--success));background:rgb(var(--success)/.065)}
.callout.ok svg{color:rgb(var(--success))}
@media (prefers-color-scheme:dark){.callout.info{background:rgb(3 105 161/.14)}.callout.warn{background:rgb(180 83 9/.18)}.callout.ok{background:rgb(21 128 61/.16)}}

.seg{display:inline-flex;padding:3px;border-radius:9px;background:rgb(var(--sunken));border:1px solid rgb(var(--line))}
.seg button{appearance:none;border:0;background:none;padding:6px 11px;border-radius:6px;font-family:'JetBrains Mono',monospace;font-size:10.5px;font-weight:600;color:rgb(var(--muted));cursor:pointer;transition:background .16s,color .16s,box-shadow .16s}
.seg button[aria-pressed="true"]{background:rgb(var(--surface));color:rgb(var(--ink));box-shadow:0 1px 2px rgb(15 23 42/.12)}

.strength{display:flex;align-items:center;gap:8px;margin-top:8px}
.strength-bars{display:flex;gap:3px;flex:1}
.strength-bars span{height:4px;flex:1;border-radius:999px;background:rgb(var(--line-strong));transition:background .2s var(--ease)}
.strength[data-score="1"] .strength-bars span:nth-child(-n+1){background:rgb(var(--danger))}
.strength[data-score="2"] .strength-bars span:nth-child(-n+2){background:rgb(var(--warning))}
.strength[data-score="3"] .strength-bars span:nth-child(-n+3){background:#65a30d}
.strength[data-score="4"] .strength-bars span{background:rgb(var(--success))}
.strength-label{font-size:10px;font-family:'JetBrains Mono',monospace;color:rgb(var(--muted));min-width:46px;text-align:right}

.review{border:1px solid rgb(var(--line));border-radius:12px;overflow:hidden;background:rgb(var(--surface))}
.review-row{display:grid;grid-template-columns:132px minmax(0,1fr) auto;gap:12px;align-items:center;padding:11px 14px;border-bottom:1px solid rgb(var(--line));font-size:12.5px}
.review-row:last-child{border-bottom:0}
.review-key{color:rgb(var(--muted));font-size:11.5px}
.review-value{color:rgb(var(--ink));font-weight:600;overflow-wrap:anywhere;min-width:0}
.review-value .sub{display:block;margin-top:2px;font-weight:400;color:rgb(var(--muted));font-size:10.5px}
.review-edit{appearance:none;border:0;background:none;padding:2px 4px;color:rgb(var(--primary));font-size:11px;font-weight:600;cursor:pointer;border-radius:4px}
.review-edit:hover{text-decoration:underline}
@media (max-width:540px){.review-row{grid-template-columns:100px minmax(0,1fr) auto;font-size:12px}}

.step-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:18px clamp(20px,3.4vw,34px) 22px;border-top:1px solid rgb(var(--line));background:rgb(var(--sunken)/.35);margin-top:24px}
.footer-meta{font-family:'JetBrains Mono',monospace;font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:rgb(var(--muted));text-align:center}
@media (max-width:540px){.step-footer{flex-wrap:wrap}.footer-meta{order:-1;width:100%;margin-bottom:2px}.step-footer .btn{flex:1}}
.btn{appearance:none;display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:42px;padding:0 18px;border:1px solid transparent;border-radius:9px;font-size:13px;font-weight:650;line-height:1;cursor:pointer;text-decoration:none;transition:background .16s var(--ease),border-color .16s var(--ease),color .16s var(--ease),transform .12s var(--ease),box-shadow .16s var(--ease)}
.btn:hover{text-decoration:none}
.btn:active{transform:translateY(1px)}
.btn svg{width:15px;height:15px}
.btn-primary{background:rgb(var(--primary));color:rgb(var(--on-primary));box-shadow:0 1px 2px rgb(15 23 42/.14),0 8px 20px -12px rgb(var(--primary)/.8)}
.btn-primary:hover{background:rgb(var(--primary-hover))}
.btn-secondary{background:rgb(var(--surface));border-color:rgb(var(--line-strong));color:rgb(var(--ink))}
.btn-secondary:hover{background:rgb(var(--sunken))}
.btn-ghost{background:transparent;color:rgb(var(--sub));padding:0 10px}
.btn-ghost:hover{background:rgb(var(--sunken));color:rgb(var(--ink))}
.btn[disabled]{opacity:.55;cursor:not-allowed;transform:none}
.btn-block{width:100%}
.btn-lg{min-height:46px;padding:0 22px;font-size:13.5px}

.alert{display:flex;gap:10px;margin-bottom:18px;padding:12px 14px;border:1px solid rgb(var(--danger)/.32);border-radius:10px;background:rgb(var(--danger-soft));color:rgb(var(--danger));font-size:12.5px;line-height:1.55}
.alert svg{flex:none;width:17px;height:17px;margin-top:1px}
.alert ul{margin:6px 0 0;padding-left:16px}
.alert strong{font-weight:700}
.alert.warn{border-color:rgb(var(--warning)/.34);background:rgb(var(--warning-soft));color:rgb(var(--warning))}

/* Progress view */
.progress-view{padding:clamp(24px,3.4vw,38px) clamp(20px,3.4vw,36px) clamp(26px,3.4vw,36px);animation:stepIn .4s var(--ease) both}
.progress-top{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:18px}
.progress-top h2{font-size:clamp(22px,2.6vw,27px);letter-spacing:-.04em;line-height:1.1}
.progress-top p{margin-top:7px;font-size:13px;color:rgb(var(--sub));line-height:1.55;max-width:46ch}
.progress-pct{font-family:'JetBrains Mono',monospace;font-size:clamp(30px,5vw,42px);font-weight:600;letter-spacing:-.04em;color:rgb(var(--primary));line-height:1;white-space:nowrap}
.progress-pct small{font-size:.38em;color:rgb(var(--muted));font-weight:500;margin-left:2px}
.bar{height:8px;border-radius:999px;background:rgb(var(--sunken));border:1px solid rgb(var(--line));overflow:hidden}
.bar-fill{height:100%;width:0%;border-radius:999px;background:linear-gradient(90deg,rgb(var(--primary)),rgb(56 189 248));transition:width .5s var(--ease);position:relative;overflow:hidden}
.bar-fill::after{content:'';position:absolute;inset:0;background:linear-gradient(90deg,transparent,rgb(255 255 255/.35),transparent);animation:shimmer 1.6s linear infinite}
.stages{list-style:none;margin:22px 0 0;padding:0;display:grid;gap:2px}
.stage{display:flex;align-items:flex-start;gap:11px;padding:9px 2px;opacity:.45;transition:opacity .3s var(--ease)}
.stage.is-active,.stage.is-done,.stage.is-error{opacity:1}
.stage-icon{position:relative;flex:none;display:grid;place-items:center;width:19px;height:19px;margin-top:1px;border-radius:50%;border:1.5px solid rgb(var(--line-strong));color:rgb(var(--muted));background:rgb(var(--surface));transition:background .3s,border-color .3s,color .3s}
.stage-icon svg{width:10px;height:10px;opacity:0;transform:scale(.6);transition:opacity .2s,transform .2s}
.stage.is-active .stage-icon{border-color:rgb(var(--primary));color:rgb(var(--primary))}
.stage.is-active .stage-icon::after{content:'';position:absolute;width:19px;height:19px;border-radius:50%;border:1.5px solid rgb(var(--primary)/.25);border-top-color:rgb(var(--primary));animation:spin .8s linear infinite}
.stage.is-done .stage-icon{background:rgb(var(--success));border-color:rgb(var(--success));color:#fff}
.stage.is-done .stage-icon svg{opacity:1;transform:scale(1)}
.stage.is-error .stage-icon{background:rgb(var(--danger));border-color:rgb(var(--danger));color:#fff}
.stage-text{min-width:0;display:flex;align-items:baseline;justify-content:space-between;gap:12px;width:100%}
.stage-title{font-size:12.5px;font-weight:600;color:rgb(var(--ink))}
.stage-detail{font-size:10.5px;color:rgb(var(--muted));text-align:right;font-family:'JetBrains Mono',monospace;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:52%}
@media (max-width:560px){.stage-detail{display:none}.progress-top{flex-direction:column;align-items:flex-start}.progress-pct{align-self:flex-end;margin-top:-8px}}

/* Result view */
.result-view{padding:clamp(30px,4vw,46px) clamp(20px,3.8vw,40px) clamp(28px,4vw,40px);text-align:center;animation:stepIn .45s var(--ease) both}
.result-badge{display:inline-flex;align-items:center;gap:7px;margin-bottom:18px;padding:5px 11px;border-radius:999px;font-family:'JetBrains Mono',monospace;font-size:9.5px;letter-spacing:.09em;text-transform:uppercase;font-weight:600}
.result-badge.ok{color:rgb(var(--success));background:rgb(var(--success-soft))}
.result-badge.bad{color:rgb(var(--danger));background:rgb(var(--danger-soft))}
.result-check{display:grid;place-items:center;width:66px;height:66px;margin:0 auto 18px;border-radius:50%;background:rgb(var(--success-soft));color:rgb(var(--success));border:1px solid rgb(var(--success)/.25);box-shadow:0 0 0 9px rgb(var(--success)/.07)}
.result-check svg{width:30px;height:30px}
.result-check path{stroke-dasharray:26;stroke-dashoffset:26;animation:draw .55s .15s var(--ease) forwards}
.result-error-icon{display:grid;place-items:center;width:66px;height:66px;margin:0 auto 18px;border-radius:50%;background:rgb(var(--danger-soft));color:rgb(var(--danger));border:1px solid rgb(var(--danger)/.25)}
.result-error-icon svg{width:28px;height:28px}
.result-view h2{font-size:clamp(25px,3.2vw,32px);letter-spacing:-.045em;line-height:1.1}
.result-view .result-lede{margin:9px auto 0;max-width:50ch;color:rgb(var(--sub));font-size:13.5px;line-height:1.6}
.endpoints{display:grid;gap:9px;margin:22px auto 0;max-width:540px;text-align:left}
.endpoint{display:flex;align-items:center;gap:11px;padding:11px 13px;border:1px solid rgb(var(--line));border-radius:10px;background:rgb(var(--sunken)/.45)}
.endpoint-icon{flex:none;display:grid;place-items:center;width:30px;height:30px;border-radius:8px;background:rgb(var(--surface));border:1px solid rgb(var(--line));color:rgb(var(--sub))}
.endpoint-icon svg{width:15px;height:15px}
.endpoint-body{min-width:0;flex:1}
.endpoint-label{font-family:'JetBrains Mono',monospace;font-size:9px;letter-spacing:.08em;text-transform:uppercase;color:rgb(var(--muted))}
.endpoint-value{display:block;margin-top:2px;font-family:'JetBrains Mono',monospace;font-size:11.5px;color:rgb(var(--ink));overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.copy-btn{appearance:none;flex:none;display:grid;place-items:center;width:30px;height:30px;border-radius:7px;border:1px solid rgb(var(--line));background:rgb(var(--surface));color:rgb(var(--muted));cursor:pointer;transition:color .15s,background .15s}
.copy-btn:hover{color:rgb(var(--ink));background:rgb(var(--sunken))}
.copy-btn svg{width:14px;height:14px}
.copy-btn.is-copied{color:rgb(var(--success));border-color:rgb(var(--success)/.35)}
.result-actions{display:flex;justify-content:center;gap:10px;flex-wrap:wrap;margin-top:24px}
.result-note{margin:20px auto 0;max-width:520px;font-size:11.5px;line-height:1.6;color:rgb(var(--muted))}
.result-note code{font-family:'JetBrains Mono',monospace;font-size:10.5px}
.result-view .callout{max-width:540px;margin-left:auto;margin-right:auto;text-align:left}

@keyframes stepIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
@keyframes shimmer{from{transform:translateX(-100%)}to{transform:translateX(100%)}}
@keyframes spin{to{transform:rotate(360deg)}}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.45}}
@keyframes draw{to{stroke-dashoffset:0}}
@keyframes pop{0%{transform:scale(.92);opacity:0}60%{transform:scale(1.02)}100%{transform:scale(1);opacity:1}}

@media (max-width:980px){
  .shell{grid-template-columns:1fr}
  .aside{display:none}
  .main{padding:20px 16px 40px;min-height:100svh}
  .main-inner{padding-top:0}
  .mobile-brand{display:flex}
}
@media (max-width:600px){
  .panel{border-radius:16px}
  .steps{padding:20px 17px 2px}
  .step-footer{padding:15px 17px 18px}
  .step-index{width:28px;height:28px;font-size:11px}
  .result-view{padding:28px 18px}
}
@media (prefers-reduced-motion:reduce){
  *,*::before,*::after{animation-duration:.001ms !important;animation-iteration-count:1 !important;transition-duration:.001ms !important}
  .bar-fill::after{display:none}
}

</style>
</head>
<body>
<div class="shell">
  <aside class="aside">
    <a class="brand" href="<?= mira_install_e(mira_base_url()) ?>" aria-label="Mira home">
      <span class="brand-mark" aria-hidden="true"><svg><use href="#mira-mark"/></svg></span>
      <span class="brand-text"><span class="brand-name">Mira</span><span class="brand-tag">Setup</span></span>
    </a>

    <div class="aside-body">
      <p class="eyebrow">Fresh installation</p>
      <h1>Ship Mira<br>in a few minutes.</h1>
      <p class="aside-lede">One guided flow creates your configuration, database and first administrator.</p>
      <ul class="aside-points">
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>No terminal or manual SQL</span></li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>Clean database, no demo data</span></li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>Installer removes itself</span></li>
      </ul>
    </div>

    <div class="terminal" aria-hidden="true">
      <div class="terminal-bar">
        <span class="terminal-dot"></span><span class="terminal-dot"></span><span class="terminal-dot"></span>
        <span class="terminal-title">mira-install</span>
        <span class="terminal-badge">ready</span>
      </div>
      <pre><span class="t-prompt">$</span> <span class="t-cmd">mira install</span>
<span class="t-ok">&#10003;</span> environment verified
<span class="t-ok">&#10003;</span> database provisioned
<span class="t-ok">&#10003;</span> administrator created
<span class="t-dim">&#8594;</span> installer removed</pre>
    </div>

    <p class="aside-foot">Mira &mdash; push notifications and a CMS in one platform. Keep this page private until setup is complete.</p>
  </aside>

  <main class="main">
    <div class="main-inner">
      <div class="mobile-brand">
        <span class="brand-mark" aria-hidden="true"><svg><use href="#mira-mark"/></svg></span>
        <span class="brand-name">Mira</span>
        <span class="brand-tag">Setup</span>
      </div>

      <div class="main-note">
        <span class="status-pill <?= $hardChecksOk ? '' : 'warn' ?>"><span class="dot"></span><?= $hardChecksOk ? 'Environment ready' : 'Needs attention' ?></span>
        <span class="status-pill"><span class="dot" style="animation:none"></span>No shell required</span>
      </div>

      <?php
      $final = is_array($success) ? $success : [];
      $finalApp = (string) ($final['app_url'] ?? mira_base_url());
      $finalAdmin = (string) ($final['admin_url'] ?? '');
      $finalEmail = (string) ($final['admin_email'] ?? '');
      $finalCustomer = ! empty($final['customer_account']);
      ?>

      <div class="panel" id="install-panel">
        <?php if (! $installed): ?>
        <nav class="rail" aria-label="Installation steps">
          <?php foreach (['Welcome', 'Site', 'Administrator', 'Admin panel', 'Database', 'Review'] as $index => $label): ?>
            <button type="button" class="rail-item<?= $index === 0 ? ' is-current' : '' ?>" data-goto="<?= $index + 1 ?>" <?= $index === 0 ? 'aria-current="step"' : '' ?> <?= $index === 0 ? '' : 'tabindex="-1"' ?>>
              <span class="rail-num"><?= $index + 1 ?></span>
              <span class="rail-label"><?= mira_install_e($label) ?></span>
            </button>
          <?php endforeach; ?>
        </nav>

        <form id="installer-form" method="post" action="<?= mira_install_e($installerUrl) ?>" autocomplete="off" novalidate>
          <input type="hidden" name="_token" value="<?= mira_install_e($token) ?>">
          <input type="hidden" name="action" value="install">

          <div class="steps">
            <section class="step is-active" data-step="1" aria-labelledby="step-1-title">
              <div class="step-head">
                <span class="step-index">01</span>
                <div>
                  <h2 id="step-1-title">Welcome to Mira</h2>
                  <p class="step-lead">The installer checked the essentials before you start. Everything else is handled for you.</p>
                </div>
              </div>
              <div class="step-body">
                <?php if ($inProgress): ?>
                  <div class="alert warn" role="alert">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9 2.6 17a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                    <div><strong>A previous attempt did not finish.</strong> Your data is preserved. Complete the steps again to finish the installation. Details are in <code>storage/logs/installer.log</code>.</div>
                  </div>
                <?php endif; ?>

                <ul class="check-list">
                  <?php foreach ($checks as $label => $ok): ?>
                    <li>
                      <span class="check-name">
                        <?php if ($ok): ?>
                          <span class="check-icon ok"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg></span>
                        <?php else: ?>
                          <span class="check-icon bad"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></span>
                        <?php endif; ?>
                        <?= mira_install_e($label) ?>
                      </span>
                      <span class="check-state <?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? 'Ready' : 'Fix' ?></span>
                    </li>
                  <?php endforeach; ?>
                </ul>

                <div class="callout note">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v3M12 18v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M3 12h3M18 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/><circle cx="12" cy="12" r="4"/></svg>
                  <div><strong>Installs in production mode.</strong> Mira writes a fresh application key, disables debug output and removes <code>install/</code> and <code>public/install/</code> when it finishes.</div>
                </div>

                <?php if (! $hardChecksOk): ?>
                  <div class="callout warn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9 2.6 17a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                    <div>PHP 8.2+ and the bundled <code>vendor/</code> directory are required. Fix the failing checks before installing.</div>
                  </div>
                <?php endif; ?>
              </div>
            </section>

            <section class="step" data-step="2" aria-labelledby="step-2-title">
              <div class="step-head">
                <span class="step-index">02</span>
                <div>
                  <h2 id="step-2-title">Name your site</h2>
                  <p class="step-lead">This is the name visitors see, and the address Mira uses when it builds links and emails.</p>
                </div>
              </div>
              <div class="step-body">
                <div class="field" data-field="site_name">
                  <label for="site_name">Site name</label>
                  <input class="input" id="site_name" name="site_name" type="text" value="<?= mira_install_e($form['site_name']) ?>" maxlength="80" autocomplete="organization" placeholder="Mira">
                  <p class="field-error" data-error-for="site_name" role="alert"></p>
                </div>

                <div class="field" data-field="app_url">
                  <div class="label-row">
                    <label for="app_url">Application URL</label>
                    <button type="button" class="inline-action" data-use-detected>Use detected</button>
                  </div>
                  <input class="input" id="app_url" name="app_url" type="url" value="<?= mira_install_e($form['app_url']) ?>" autocomplete="url" spellcheck="false" placeholder="https://example.com">
                  <p class="hint">The public address, without a trailing slash. Detected: <span class="mono-chip"><?= mira_install_e($defaultAppUrl) ?></span></p>
                  <p class="field-error" data-error-for="app_url" role="alert"></p>
                </div>

                <div class="callout info">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                  <div>Use the address people actually type &mdash; for example <code>https://mira.example.com</code> or <code>http://localhost/mira</code>. You can change it later in <strong>Settings &rarr; General</strong>.</div>
                </div>
              </div>
            </section>

            <section class="step" data-step="3" aria-labelledby="step-3-title">
              <div class="step-head">
                <span class="step-index">03</span>
                <div>
                  <h2 id="step-3-title">Create the administrator</h2>
                  <p class="step-lead">This account replaces the bundled placeholder administrator. It is the only way into the admin panel.</p>
                </div>
              </div>
              <div class="step-body">
                <div class="grid-2">
                  <div class="field" data-field="admin_name">
                    <label for="admin_name">Your name</label>
                    <input class="input" id="admin_name" name="admin_name" type="text" value="<?= mira_install_e($form['admin_name']) ?>" autocomplete="name" placeholder="Alex Morgan">
                    <p class="field-error" data-error-for="admin_name" role="alert"></p>
                  </div>
                  <div class="field" data-field="admin_email">
                    <label for="admin_email">Email address</label>
                    <input class="input" id="admin_email" name="admin_email" type="email" value="<?= mira_install_e($form['admin_email']) ?>" autocomplete="email" spellcheck="false" placeholder="you@example.com">
                    <p class="field-error" data-error-for="admin_email" role="alert"></p>
                  </div>
                </div>

                <div class="field" data-field="admin_password">
                  <div class="label-row">
                    <label for="admin_password">Password</label>
                    <button type="button" class="inline-action" data-toggle-password aria-pressed="false">Show passwords</button>
                  </div>
                  <input class="input" id="admin_password" name="admin_password" type="password" minlength="10" autocomplete="new-password" placeholder="At least 10 characters">
                  <div class="strength" data-strength data-score="0" aria-live="polite">
                    <span class="strength-bars" aria-hidden="true"><span></span><span></span><span></span><span></span></span>
                    <span class="strength-label">Strength</span>
                  </div>
                  <p class="field-error" data-error-for="admin_password" role="alert"></p>
                </div>

                <div class="field" data-field="admin_password_confirmation">
                  <label for="admin_password_confirmation">Confirm password</label>
                  <input class="input" id="admin_password_confirmation" name="admin_password_confirmation" type="password" minlength="10" autocomplete="new-password">
                  <p class="field-error" data-error-for="admin_password_confirmation" role="alert"></p>
                </div>

                <div class="callout warn">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                  <div><strong>Store this password somewhere safe.</strong> There are no default credentials after installation, and password resets need working email.</div>
                </div>
              </div>
            </section>

            <section class="step" data-step="4" aria-labelledby="step-4-title">
              <div class="step-head">
                <span class="step-index">04</span>
                <div>
                  <h2 id="step-4-title">Choose where the admin lives</h2>
                  <p class="step-lead">The admin panel is always separate from the customer dashboard. Pick the layout your hosting supports.</p>
                </div>
              </div>
              <div class="step-body">
                <div class="choice-grid" data-admin-mode>
                  <label class="choice<?= $form['admin_mode'] === 'path' ? ' is-selected' : '' ?>">
                    <input type="radio" name="admin_mode" value="path" <?= $form['admin_mode'] === 'path' ? 'checked' : '' ?>>
                    <span class="choice-dot" aria-hidden="true"></span>
                    <span class="choice-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 5h16v14H4zM4 9h16M8 13h4"/></svg></span>
                    <span class="choice-body">
                      <span class="choice-title">Same domain, on a path<span class="choice-badge">Simplest</span></span>
                      <span class="choice-desc">Works on localhost, IP addresses and shared hosting without DNS changes. The panel answers at <span data-path-chip>/admin</span>.</span>
                    </span>
                  </label>
                  <label class="choice<?= $form['admin_mode'] === 'subdomain' ? ' is-selected' : '' ?>">
                    <input type="radio" name="admin_mode" value="subdomain" <?= $form['admin_mode'] === 'subdomain' ? 'checked' : '' ?>>
                    <span class="choice-dot" aria-hidden="true"></span>
                    <span class="choice-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/></svg></span>
                    <span class="choice-body">
                      <span class="choice-title">Dedicated subdomain<span class="choice-badge">Production</span></span>
                      <span class="choice-desc">Strongest separation. The public host never serves admin routes. Requires a DNS record and the same document root.</span>
                    </span>
                  </label>
                </div>

                <div data-admin-path-panel class="field" data-field="admin_path" <?= $form['admin_mode'] === 'subdomain' ? 'hidden' : '' ?>>
                  <label for="admin_path">Admin path</label>
                  <div class="input-group">
                    <input class="input" id="admin_path" name="admin_path" type="text" value="<?= mira_install_e($form['admin_path']) ?>" spellcheck="false" placeholder="admin">
                    <span class="input-addon" data-path-chip>/<?= mira_install_e($form['admin_path'] ?: 'admin') ?></span>
                  </div>
                  <p class="hint">A short word after your domain. Avoid <code>app</code>, <code>api</code> and <code>login</code>.</p>
                  <p class="field-error" data-error-for="admin_path" role="alert"></p>
                </div>

                <div data-admin-host-panel class="field" data-field="admin_host" <?= $form['admin_mode'] === 'path' ? 'hidden' : '' ?>>
                  <label for="admin_host">Admin hostname</label>
                  <input class="input" id="admin_host" name="admin_host" type="text" value="<?= mira_install_e($form['admin_host']) ?>" spellcheck="false" placeholder="admin.example.com">
                  <p class="hint">Hostname only. Point this DNS record at the same server and document root as the public site.</p>
                  <p class="field-error" data-error-for="admin_host" role="alert"></p>
                </div>

                <div class="field">
                  <span class="field-label">Result</span>
                  <p class="hint" style="margin-top:0">Your admin panel will open at <span class="mono-chip" data-admin-preview><?= mira_install_e($form['admin_mode'] === 'path' ? rtrim($form['app_url'], '/').'/'.$form['admin_path'] : 'https://'.$form['admin_host']) ?></span></p>
                </div>

                <div class="callout info">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                  <div>Not sure? Path mode is the safe default and can be switched later by changing <code>ADMIN_HOST</code> in <code>.env</code>. The bundled administrator guide explains both layouts.</div>
                </div>
              </div>
            </section>

            <section class="step" data-step="5" aria-labelledby="step-5-title">
              <div class="step-head">
                <span class="step-index">05</span>
                <div>
                  <h2 id="step-5-title">Pick your database</h2>
                  <p class="step-lead">SQLite needs no server and ships ready. MySQL is the right choice when your host already provides a database.</p>
                </div>
              </div>
              <div class="step-body">
                <div class="choice-grid" data-db-mode>
                  <label class="choice<?= $form['db_connection'] === 'sqlite' ? ' is-selected' : '' ?>">
                    <input type="radio" name="db_connection" value="sqlite" <?= $form['db_connection'] === 'sqlite' ? 'checked' : '' ?>>
                    <span class="choice-dot" aria-hidden="true"></span>
                    <span class="choice-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12v6c0 1.7 3.1 3 7 3s7-1.3 7-3v-6"/></svg></span>
                    <span class="choice-body">
                      <span class="choice-title">SQLite<span class="choice-badge">Recommended</span></span>
                      <span class="choice-desc">Uses the clean bundled database. Nothing to configure, and existing data is preserved on a retry.</span>
                    </span>
                  </label>
                  <label class="choice<?= $form['db_connection'] === 'mysql' ? ' is-selected' : '' ?>">
                    <input type="radio" name="db_connection" value="mysql" <?= $form['db_connection'] === 'mysql' ? 'checked' : '' ?>>
                    <span class="choice-dot" aria-hidden="true"></span>
                    <span class="choice-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3Z"/><path d="M4 7v10c0 1.7 3.6 3 8 3s8-1.3 8-3V7M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg></span>
                    <span class="choice-body">
                      <span class="choice-title">MySQL / MariaDB</span>
                      <span class="choice-desc">Connect to an existing database, or let the installer create one when the account has permission.</span>
                    </span>
                  </label>
                </div>

                <p class="field-error" data-error-for="db_connection" role="alert" style="margin-top:10px"></p>

                <div data-db-mysql <?= $form['db_connection'] === 'sqlite' ? 'hidden' : '' ?>>
                  <div class="grid-2" style="margin-top:16px">
                    <div class="field" data-field="db_host">
                      <label for="db_host">Host</label>
                      <input class="input" id="db_host" name="db_host" type="text" value="<?= mira_install_e($form['db_host']) ?>" spellcheck="false">
                      <p class="field-error" data-error-for="db_host" role="alert"></p>
                    </div>
                    <div class="field" data-field="db_port">
                      <label for="db_port">Port</label>
                      <input class="input" id="db_port" name="db_port" type="text" inputmode="numeric" value="<?= mira_install_e($form['db_port']) ?>">
                      <p class="field-error" data-error-for="db_port" role="alert"></p>
                    </div>
                  </div>
                  <div class="field" data-field="db_database">
                    <label for="db_database">Database name</label>
                    <input class="input" id="db_database" name="db_database" type="text" value="<?= mira_install_e($form['db_database']) ?>" spellcheck="false">
                    <p class="field-error" data-error-for="db_database" role="alert"></p>
                  </div>
                  <div class="grid-2">
                    <div class="field" data-field="db_username">
                      <label for="db_username">Username</label>
                      <input class="input" id="db_username" name="db_username" type="text" value="<?= mira_install_e($form['db_username']) ?>" autocomplete="username" spellcheck="false">
                      <p class="field-error" data-error-for="db_username" role="alert"></p>
                    </div>
                    <div class="field" data-field="db_password">
                      <label for="db_password">Password <span class="optional">optional</span></label>
                      <input class="input" id="db_password" name="db_password" type="password" value="" autocomplete="current-password">
                      <p class="field-error" data-error-for="db_password" role="alert"></p>
                    </div>
                  </div>
                </div>

                <div class="callout note">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 8 4v5c0 5-3.4 8.2-8 9-4.6-.8-8-4-8-9V7l8-4Z"/><path d="m9 12 2 2 4-4"/></svg>
                  <div><strong>No demo content.</strong> The clean database ships with pages, menus, settings and email templates only &mdash; no customers, notifications or delivery history.</div>
                </div>
              </div>
            </section>

            <section class="step" data-step="6" aria-labelledby="step-6-title">
              <div class="step-head">
                <span class="step-index">06</span>
                <div>
                  <h2 id="step-6-title">Review and install</h2>
                  <p class="step-lead">One last look. Pressing install writes your configuration and removes the installer.</p>
                </div>
              </div>
              <div class="step-body">
                <div class="review">
                  <div class="review-row"><span class="review-key">Site name</span><span class="review-value" data-review="site_name">&mdash;</span><button type="button" class="review-edit" data-edit="2">Edit</button></div>
                  <div class="review-row"><span class="review-key">Site URL</span><span class="review-value" data-review="app_url">&mdash;</span><button type="button" class="review-edit" data-edit="2">Edit</button></div>
                  <div class="review-row"><span class="review-key">Administrator</span><span class="review-value" data-review="admin">&mdash;</span><button type="button" class="review-edit" data-edit="3">Edit</button></div>
                  <div class="review-row"><span class="review-key">Admin panel</span><span class="review-value" data-review="admin_url">&mdash;</span><button type="button" class="review-edit" data-edit="4">Edit</button></div>
                  <div class="review-row"><span class="review-key">Database</span><span class="review-value" data-review="database">&mdash;</span><button type="button" class="review-edit" data-edit="5">Edit</button></div>
                </div>

                <div class="callout ok" data-path-final-note <?= $form['admin_mode'] === 'subdomain' ? 'hidden' : '' ?>>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/></svg>
                  <div><strong>Your administrator will be assigned as both a user and an admin.</strong> With path mode, the same email and password also sign you in to the customer dashboard at <code>/app</code>, so one account can manage the platform and use it as a customer.</div>
                </div>

                <div class="callout info" data-subdomain-final-note <?= $form['admin_mode'] === 'path' ? 'hidden' : '' ?>>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                  <div><strong>DNS first.</strong> The admin hostname must resolve before you can sign in. Create the <code>admin</code> record and point it at this server, using the same document root as the public site.</div>
                </div>

                <div class="callout note">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M4 21h16"/></svg>
                  <div>The installer deletes <code>install/</code> and <code>public/install/</code> when it finishes. Keep this tab open until the success screen appears.</div>
                </div>

                <noscript>
                  <div class="alert warn" role="alert" style="margin-top:18px">
                    <div><strong>JavaScript is disabled.</strong> All six sections are shown on this page. Complete every field and use the install button below.</div>
                  </div>
                </noscript>
              </div>
            </section>
          </div>

          <div class="step-footer">
            <button type="button" class="btn btn-secondary" data-back hidden>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
              Back
            </button>
            <span class="footer-meta" data-step-label>Step 1 of 6</span>
            <button type="button" class="btn btn-primary" data-next>
              Continue
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </button>
            <button type="submit" class="btn btn-primary" data-install hidden>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M4 21h16"/></svg>
              Install Mira
            </button>
          </div>

          <noscript>
            <div style="padding:0 22px 22px">
              <button type="submit" class="btn btn-primary btn-block btn-lg">Install Mira</button>
            </div>
          </noscript>
        </form>

        <div class="progress-view" id="progress-view" hidden>
          <div class="progress-top">
            <div>
              <p class="eyebrow">Installing</p>
              <h2 id="progress-title">Building your Mira instance</h2>
              <p id="progress-sub">This usually takes a few seconds. Keep this tab open.</p>
            </div>
            <div class="progress-pct"><span id="progress-pct">0</span><small>%</small></div>
          </div>
          <div class="bar" id="progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="Installation progress"><span class="bar-fill" id="bar-fill"></span></div>
          <ul class="stages" id="stages"></ul>
          <p class="result-note" id="progress-note">Do not refresh or close this page.</p>
        </div>

        <div class="result-view" id="result-view" <?= $installed ? '' : 'hidden' ?>>
          <div id="result-success" <?= $installed ? '' : 'hidden' ?>>
            <span class="result-badge ok"><?= $installed && $finalEmail === '' ? 'Already installed' : 'Installed successfully' ?></span>
            <div class="result-check" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.2 4.2L19 7"/></svg>
            </div>
            <h2><?= $installed && $finalEmail === '' ? 'Mira is already installed.' : 'Mira is ready.' ?></h2>
            <p class="result-lede">Your platform, admin panel and clean database are in place. The installer has removed itself.</p>

            <div class="endpoints">
              <div class="endpoint">
                <span class="endpoint-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/></svg></span>
                <span class="endpoint-body">
                  <span class="endpoint-label">Your site</span>
                  <a class="endpoint-value" data-out="app_url" data-out-link="app_url" href="<?= mira_install_e($finalApp) ?>"><?= mira_install_e($finalApp) ?></a>
                </span>
                <button type="button" class="copy-btn" data-copy="app_url" aria-label="Copy site URL"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg></button>
              </div>
              <div class="endpoint" data-admin-endpoint <?= $finalAdmin === '' ? 'hidden' : '' ?>>
                <span class="endpoint-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v14H4zM4 9h16M8 13h4"/></svg></span>
                <span class="endpoint-body">
                  <span class="endpoint-label">Admin panel</span>
                  <a class="endpoint-value" data-out="admin_url" data-out-link="admin_url" href="<?= mira_install_e($finalAdmin) ?>"><?= mira_install_e($finalAdmin) ?></a>
                </span>
                <button type="button" class="copy-btn" data-copy="admin_url" aria-label="Copy admin URL"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg></button>
              </div>
            </div>

            <p class="result-note" data-admin-hint>Sign in with <strong data-out="admin_email"><?= mira_install_e($finalEmail ?: 'your administrator account') ?></strong>.</p>

            <div class="callout ok" data-customer-note <?= $finalCustomer ? '' : 'hidden' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/></svg>
              <div><strong>One account, both surfaces.</strong> The same email and password work at the admin panel and at <code><?= mira_install_e($finalApp) ?>/app</code>.</div>
            </div>

            <div class="result-actions">
              <a class="btn btn-primary" href="<?= mira_install_e($finalApp.'/') ?>" data-out-link="site_button">Open the site</a>
              <a class="btn btn-secondary" href="<?= mira_install_e($finalAdmin) ?>" data-out-link="admin_button" <?= $finalAdmin === '' ? 'hidden' : '' ?>>Open the admin panel</a>
            </div>

            <p class="result-note">Next: open <strong>Admin &rarr; Developer guide</strong> for document roots, SSL, cron and subdomain setup. If any installer files remain, delete <code>install/</code> and <code>public/install/</code>.</p>
          </div>

          <div id="result-error" hidden>
            <span class="result-badge bad">Installation stopped</span>
            <div class="result-error-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 17h.01"/></svg>
            </div>
            <h2>Something needs attention.</h2>
            <p class="result-lede" id="error-message">The installation could not finish. Review the message below and try again.</p>
            <div class="callout warn" style="text-align:left">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9 2.6 17a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
              <div>Details are written to <code>storage/logs/installer.log</code>. Your existing database and settings are preserved, so you can correct the problem and run the installer again.</div>
            </div>
            <div class="result-actions">
              <button type="button" class="btn btn-primary" onclick="window.location.reload()">Try again</button>
            </div>
          </div>
        </div>
        <?php else: ?>
          <div class="result-view">
            <span class="result-badge ok">Already installed</span>
            <div class="result-check" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.2 4.2L19 7"/></svg>
            </div>
            <h2>Mira is ready.</h2>
            <p class="result-lede">This installation is complete. The installer has removed itself; delete any files listed below if your host refused to remove them.</p>
            <div class="endpoints">
              <div class="endpoint">
                <span class="endpoint-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/></svg></span>
                <span class="endpoint-body">
                  <span class="endpoint-label">Your site</span>
                  <a class="endpoint-value" href="<?= mira_install_e($finalApp) ?>"><?= mira_install_e($finalApp) ?></a>
                </span>
              </div>
              <?php if ($finalAdmin !== ''): ?>
              <div class="endpoint">
                <span class="endpoint-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v14H4zM4 9h16M8 13h4"/></svg></span>
                <span class="endpoint-body">
                  <span class="endpoint-label">Admin panel</span>
                  <a class="endpoint-value" href="<?= mira_install_e($finalAdmin) ?>"><?= mira_install_e($finalAdmin) ?></a>
                </span>
              </div>
              <?php endif; ?>
            </div>
            <div class="result-actions">
              <a class="btn btn-primary" href="<?= mira_install_e($finalApp.'/') ?>">Open the site</a>
              <?php if ($finalAdmin !== ''): ?>
                <a class="btn btn-secondary" href="<?= mira_install_e($finalAdmin) ?>">Open the admin panel</a>
              <?php endif; ?>
            </div>
            <p class="result-note">If <code>install/index.php</code> still exists, delete the whole <code>install/</code> folder and <code>public/install/</code>. They are safe to remove at any time.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </main>
</div>

<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
  <symbol id="mira-mark" viewBox="0 0 32 32">
    <g fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M10 21.5a8.5 8.5 0 0 1 8.5-8.5"/><path d="M10 26.5a13.5 13.5 0 0 1 13.5-13.5" opacity=".55"/><path d="M10 11.5a3.5 3.5 0 0 1 3.5-3.5" opacity=".3"/></g>
    <circle cx="10" cy="26.5" r="1.8" fill="currentColor"/>
  </symbol>
</svg>

<script>
window.MIRA_INSTALL = <?= json_encode([
    'initialStep' => $initialStep,
    'errors' => $errors,
    'detectedUrl' => $defaultAppUrl,
    'installed' => $installed,
    'endpoint' => $installerUrl,
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script>
(function () {
  'use strict';

  var config = window.MIRA_INSTALL || {};
  var copyButtons = Array.prototype.slice.call(document.querySelectorAll('[data-copy]'));

  copyButtons.forEach(function (button) {
    button.addEventListener('click', function () {
      var key = button.getAttribute('data-copy');
      var target = document.querySelector('[data-out="' + key + '"]');
      if (!target) return;
      var text = target.textContent;

      function done() {
        button.classList.add('is-copied');
        window.setTimeout(function () { button.classList.remove('is-copied'); }, 1600);
      }

      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(done).catch(fallback);
      } else {
        fallback();
      }

      function fallback() {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        try { document.execCommand('copy'); done(); } catch (e) {}
        document.body.removeChild(area);
      }
    });
  });

  var form = document.getElementById('installer-form');
  if (!form) return;

  var panel = document.getElementById('install-panel');
  var rail = panel.querySelector('.rail');
  var steps = Array.prototype.slice.call(panel.querySelectorAll('.step'));
  var railItems = Array.prototype.slice.call(panel.querySelectorAll('.rail-item'));
  var progressView = document.getElementById('progress-view');
  var resultView = document.getElementById('result-view');
  var resultSuccess = document.getElementById('result-success');
  var resultError = document.getElementById('result-error');
  var errorMessage = document.getElementById('error-message');
  var stagesList = document.getElementById('stages');
  var progressPct = document.getElementById('progress-pct');
  var progressBar = document.getElementById('progress-bar');
  var barFill = document.getElementById('bar-fill');
  var progressTitle = document.getElementById('progress-title');
  var progressSub = document.getElementById('progress-sub');
  var progressNote = document.getElementById('progress-note');
  var backBtn = form.querySelector('[data-back]');
  var nextBtn = form.querySelector('[data-next]');
  var installBtn = form.querySelector('[data-install]');
  var stepLabel = form.querySelector('[data-step-label]');
  var stepsWrap = form.querySelector('.steps');
  var TOTAL = 6;
  var current = 1;
  var maxVisited = 1;
  var installing = false;
  var copiedStageMarkup = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>';
  var failedStageMarkup = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';

  var STAGES = [
    ['prepare', 'Preparing the installation'],
    ['env', 'Writing the environment file'],
    ['database', 'Preparing the database'],
    ['bootstrap', 'Booting Mira'],
    ['migrate', 'Running migrations'],
    ['seed', 'Installing platform content'],
    ['admin', 'Creating the administrator'],
    ['customer', 'Linking the customer account'],
    ['settings', 'Applying site settings'],
    ['lock', 'Finishing the installation'],
    ['cleanup', 'Removing the installer']
  ];

  function field(name) {
    return form.elements[name];
  }

  function value(name) {
    var input = field(name);
    return input ? String(input.value || '').trim() : '';
  }

  function checked(name) {
    var input = field(name);
    if (!input) return '';
    if (typeof input.value === 'string' && input.length === undefined) return input.value;
    return input.value || '';
  }

  function fieldWrap(name) {
    return form.querySelector('[data-field="' + name + '"]');
  }

  function clearError(name) {
    var wrap = fieldWrap(name);
    if (!wrap) return;
    wrap.classList.remove('has-error');
    var slot = wrap.querySelector('[data-error-for="' + name + '"]');
    if (slot) slot.textContent = '';
  }

  function clearAllErrors() {
    Array.prototype.slice.call(form.querySelectorAll('.field.has-error')).forEach(function (wrap) {
      wrap.classList.remove('has-error');
    });
    Array.prototype.slice.call(form.querySelectorAll('[data-error-for]')).forEach(function (slot) {
      slot.textContent = '';
    });
    var alert = document.getElementById('step-alert');
    if (alert) alert.remove();
  }

  function showError(name, message) {
    var wrap = fieldWrap(name);
    if (wrap) {
      wrap.classList.add('has-error');
      var slot = wrap.querySelector('[data-error-for="' + name + '"]');
      if (slot) slot.textContent = message;
    }
  }

  function showStepAlert(message) {
    var existing = document.getElementById('step-alert');
    if (existing) existing.remove();
    var box = document.createElement('div');
    box.id = 'step-alert';
    box.className = 'alert';
    box.setAttribute('role', 'alert');
    box.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg><div><strong>' +
      (message || 'Please fix the highlighted fields.') + '</strong></div>';
    stepsWrap.insertBefore(box, stepsWrap.firstChild);
  }

  function adminMode() {
    return checked('admin_mode') === 'subdomain' ? 'subdomain' : 'path';
  }

  function dbMode() {
    return checked('db_connection') === 'mysql' ? 'mysql' : 'sqlite';
  }

  function appRoot() {
    var raw = value('app_url');
    try {
      var parsed = new URL(raw);
      var path = parsed.pathname.replace(/\/+$/, '');
      return parsed.origin + (path === '/' ? '' : path);
    } catch (e) {
      return raw.replace(/\/+$/, '');
    }
  }

  function appHost() {
    try { return new URL(value('app_url')).hostname; } catch (e) { return ''; }
  }

  function adminUrl() {
    if (adminMode() === 'path') {
      return appRoot() + '/' + (value('admin_path') || 'admin');
    }
    return 'https://' + (value('admin_host') || 'admin.example.com');
  }

  function paintChoices(container, selectedValue) {
    Array.prototype.slice.call(container.querySelectorAll('.choice')).forEach(function (choice) {
      var input = choice.querySelector('input');
      choice.classList.toggle('is-selected', !!input && input.value === selectedValue);
    });
  }

  function updateAdminUI() {
    var mode = adminMode();
    var pathPanel = form.querySelector('[data-admin-path-panel]');
    var hostPanel = form.querySelector('[data-admin-host-panel]');
    if (pathPanel) pathPanel.hidden = mode === 'subdomain';
    if (hostPanel) hostPanel.hidden = mode === 'path';

    var modeContainer = form.querySelector('[data-admin-mode]');
    if (modeContainer) paintChoices(modeContainer, mode);

    var path = value('admin_path') || 'admin';
    Array.prototype.slice.call(form.querySelectorAll('[data-path-chip]')).forEach(function (chip) {
      chip.textContent = '/' + path;
    });
    var preview = form.querySelector('[data-admin-preview]');
    if (preview) preview.textContent = adminUrl();

    var pathNote = form.querySelector('[data-path-final-note]');
    var hostNote = form.querySelector('[data-subdomain-final-note]');
    if (pathNote) pathNote.hidden = mode === 'subdomain';
    if (hostNote) hostNote.hidden = mode === 'path';
  }

  function updateDbUI() {
    var mode = dbMode();
    var mysql = form.querySelector('[data-db-mysql]');
    if (mysql) mysql.hidden = mode === 'sqlite';
    var container = form.querySelector('[data-db-mode]');
    if (container) paintChoices(container, mode);
  }

  function scorePassword(password) {
    var score = 0;
    if (password.length >= 10) score += 1;
    if (password.length >= 14) score += 1;
    if (/[a-z]/.test(password) && /[A-Z]/.test(password)) score += 1;
    if (/[0-9]/.test(password) || /[^A-Za-z0-9]/.test(password)) score += 1;
    return Math.min(4, score);
  }

  function updateStrength() {
    var meter = form.querySelector('[data-strength]');
    if (!meter) return;
    var score = scorePassword(String(field('admin_password') ? field('admin_password').value : ''));
    var labels = ['Strength', 'Weak', 'Fair', 'Good', 'Strong'];
    meter.setAttribute('data-score', String(score));
    var label = meter.querySelector('.strength-label');
    if (label) label.textContent = labels[score];
  }

  function setReview(key, main, sub) {
    var node = form.querySelector('[data-review="' + key + '"]');
    if (!node) return;
    node.textContent = main || '\u2014';
    if (sub) {
      var small = document.createElement('span');
      small.className = 'sub';
      small.textContent = sub;
      node.appendChild(small);
    }
  }

  function renderReview() {
    setReview('site_name', value('site_name'));
    setReview('app_url', value('app_url'));
    setReview('admin', value('admin_name'), value('admin_email'));
    setReview('admin_url', adminUrl(), adminMode() === 'path' ? 'Path mode on the public host' : 'Dedicated admin host');
    setReview('database', dbMode() === 'sqlite' ? 'SQLite (bundled clean database)' : 'MySQL / MariaDB', dbMode() === 'mysql' ? value('db_database') + ' @ ' + value('db_host') : 'No server required');
    updateAdminUI();
  }

  function setStep(next, options) {
    options = options || {};
    current = Math.min(TOTAL, Math.max(1, next));
    maxVisited = Math.max(maxVisited, current);

    steps.forEach(function (section) {
      section.classList.toggle('is-active', Number(section.getAttribute('data-step')) === current);
    });

    railItems.forEach(function (item) {
      var index = Number(item.getAttribute('data-goto'));
      item.classList.toggle('is-current', index === current);
      item.classList.toggle('is-done', index < current);
      item.disabled = index > maxVisited;
      item.tabIndex = index <= maxVisited ? 0 : -1;
      if (index === current) {
        item.setAttribute('aria-current', 'step');
      } else {
        item.removeAttribute('aria-current');
      }
    });

    if (backBtn) backBtn.hidden = current === 1;
    if (nextBtn) nextBtn.hidden = current === TOTAL;
    if (installBtn) installBtn.hidden = current !== TOTAL;
    if (stepLabel) stepLabel.textContent = 'Step ' + current + ' of ' + TOTAL;

    if (current === TOTAL) renderReview();

    if (options.focus !== false) {
      var section = steps[current - 1];
      var target = section ? section.querySelector('input:not([type="radio"]):not([type="hidden"]), select, button') : null;
      if (target && window.innerWidth > 720) {
        try { target.focus({ preventScroll: true }); } catch (e) { target.focus(); }
      }
      if (panel && panel.getBoundingClientRect().top < 0) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }
  }

  function urlError() {
    var raw = value('app_url');
    if (!raw) return 'Enter your application URL.';
    try {
      var parsed = new URL(raw);
      if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
        return 'Use http:// or https:// in the URL.';
      }
      if (!parsed.hostname) return 'Enter the full address, including the domain.';
    } catch (e) {
      return 'Enter a full URL, for example https://mira.example.com.';
    }
    return '';
  }

  function validateStep(step) {
    var errors = [];
    function add(name, message) { errors.push({ field: name, message: message, step: step }); }

    if (step === 2) {
      if (!value('site_name')) add('site_name', 'Enter a name for your site.');
      else if (value('site_name').length > 80) add('site_name', 'Keep the site name to 80 characters or fewer.');
      var urlProblem = urlError();
      if (urlProblem) add('app_url', urlProblem);
    }

    if (step === 3) {
      if (!value('admin_name')) add('admin_name', 'Enter your name.');
      var email = value('admin_email');
      if (!email) add('admin_email', 'Enter your email address.');
      else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) add('admin_email', 'Enter a valid email address.');
      var passwordInput = field('admin_password');
      var confirmationInput = field('admin_password_confirmation');
      var password = passwordInput ? String(passwordInput.value || '') : '';
      var confirmation = confirmationInput ? String(confirmationInput.value || '') : '';
      if (password.length < 10) add('admin_password', 'Choose a password with at least 10 characters.');
      if (password !== confirmation) add('admin_password_confirmation', 'The passwords do not match.');
    }

    if (step === 4) {
      if (adminMode() === 'subdomain') {
        var host = value('admin_host');
        if (!host) add('admin_host', 'Enter the admin hostname, for example admin.example.com.');
        else if (!/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i.test(host)) add('admin_host', 'Enter a hostname only, for example admin.example.com.');
        else if (appHost() && host.toLowerCase() === appHost().toLowerCase()) add('admin_host', 'Choose a hostname different from the public site, or use path mode.');
      } else {
        var path = value('admin_path');
        var reserved = ['api', 'app', 'v1', 'login', 'register', 'install', 'docs', 'blog', 'storage'];
        if (!path) add('admin_path', 'Enter the path for the admin panel.');
        else if (!/^[a-z0-9][a-z0-9_-]*$/i.test(path)) add('admin_path', 'Use letters, numbers, dashes or underscores only.');
        else if (reserved.indexOf(path.toLowerCase()) !== -1) add('admin_path', 'That path is reserved. Choose another one, for example control or panel.');
      }
    }

    if (step === 5 && dbMode() === 'mysql') {
      if (!value('db_host')) add('db_host', 'Enter the database host.');
      var port = value('db_port');
      if (!port || !/^\d+$/.test(port) || Number(port) < 1 || Number(port) > 65535) add('db_port', 'Enter a port between 1 and 65535.');
      if (!value('db_database')) add('db_database', 'Enter the database name.');
      if (!value('db_username')) add('db_username', 'Enter the database username.');
    }

    return errors;
  }

  function applyErrors(errors) {
    clearAllErrors();
    if (!errors || !errors.length) return;
    var firstStep = TOTAL;
    errors.forEach(function (issue) {
      showError(issue.field, issue.message);
      firstStep = Math.min(firstStep, Number(issue.step) || 1);
    });
    if (firstStep < current || firstStep > current) {
      setStep(firstStep, { focus: false });
    }
    showStepAlert(errors.length === 1 ? errors[0].message : 'Please fix the highlighted fields.');
    var first = form.querySelector('.field.has-error .input, .field.has-error select');
    if (first) {
      try { first.focus({ preventScroll: false }); } catch (e) { first.focus(); }
    }
  }

  function advance() {
    if (current === TOTAL) {
      startInstall();
      return;
    }
    var errors = validateStep(current);
    if (errors.length) {
      applyErrors(errors);
      return;
    }
    clearAllErrors();
    setStep(current + 1);
  }

  function goBack() {
    if (current > 1) setStep(current - 1);
  }

  function buildStages() {
    stagesList.innerHTML = '';
    STAGES.forEach(function (stage) {
      var item = document.createElement('li');
      item.className = 'stage';
      item.setAttribute('data-stage', stage[0]);
      item.innerHTML = '<span class="stage-icon" aria-hidden="true">' + copiedStageMarkup + '</span>' +
        '<span class="stage-text"><span class="stage-title">' + stage[1] + '</span><span class="stage-detail"></span></span>';
      stagesList.appendChild(item);
    });
  }

  function updateStage(key, status, detail) {
    var item = stagesList.querySelector('[data-stage="' + key + '"]');
    if (!item) return;
    item.classList.toggle('is-active', status === 'running');
    item.classList.toggle('is-done', status === 'done');
    item.classList.toggle('is-error', status === 'error');
    var icon = item.querySelector('.stage-icon');
    if (status === 'error' && icon) icon.innerHTML = failedStageMarkup;
    if (status === 'done' && icon) icon.innerHTML = copiedStageMarkup;
    var detailNode = item.querySelector('.stage-detail');
    if (detailNode) detailNode.textContent = detail || '';
    if (status === 'running') {
      progressNote.textContent = detail || item.querySelector('.stage-title').textContent + '\u2026';
    }
    var done = stagesList.querySelectorAll('.stage.is-done').length;
    setPercent(Math.round((done / STAGES.length) * 100));
  }

  function setPercent(value) {
    var safe = Math.max(0, Math.min(100, value));
    if (progressPct) progressPct.textContent = String(safe);
    if (barFill) barFill.style.width = safe + '%';
    if (progressBar) progressBar.setAttribute('aria-valuenow', String(safe));
  }

  function parseEvent(event) {
    if (!event || !event.event) return;
    if (event.event === 'stage') {
      updateStage(event.key, event.status, event.detail);
      return;
    }
    if (event.event === 'validation') {
      installing = false;
      progressView.hidden = true;
      form.hidden = false;
      if (rail) rail.style.display = '';
      resultView.hidden = true;
      applyErrors(event.errors || []);
      return;
    }
    if (event.event === 'complete') {
      finishSuccess(event.data || {});
      return;
    }
    if (event.event === 'error') {
      finishError(event.message || 'The installation could not finish.');
    }
  }

  function finishSuccess(data) {
    setPercent(100);
    progressTitle.textContent = 'Installation complete';
    progressSub.textContent = 'Handing over to your new site\u2026';
    progressNote.textContent = 'Done.';

    window.setTimeout(function () {
      progressView.hidden = true;
      resultView.hidden = false;
      resultError.hidden = true;
      resultSuccess.hidden = false;

      var app = data.app_url || appRoot();
      var admin = data.admin_url || '';
      var email = data.admin_email || '';

      setOut('app_url', app, app);
      setOut('admin_url', admin, admin);

      var adminEndpoint = resultView.querySelector('[data-admin-endpoint]');
      if (adminEndpoint) adminEndpoint.hidden = !admin;

      var adminHint = resultView.querySelector('[data-admin-hint]');
      if (adminHint) {
        adminHint.hidden = !email;
        var emailNode = adminHint.querySelector('[data-out="admin_email"]');
        if (emailNode) emailNode.textContent = email;
      }

      var customerNote = resultView.querySelector('[data-customer-note]');
      if (customerNote) customerNote.hidden = !data.customer_account;

      setHref(resultView.querySelector('[data-out-link="site_button"]'), app + '/');
      setHref(resultView.querySelector('[data-out-link="admin_button"]'), admin || null);

      if (copyButtons.length === 0) {
        Array.prototype.slice.call(resultView.querySelectorAll('[data-copy]')).forEach(function (button) {
          button.addEventListener('click', function () {
            var target = resultView.querySelector('[data-out="' + button.getAttribute('data-copy') + '"]');
            if (target && navigator.clipboard) navigator.clipboard.writeText(target.textContent);
          });
        });
      }

      document.title = 'Mira is ready';
      if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 420);
  }

  function setOut(key, text, href) {
    var node = resultView.querySelector('[data-out="' + key + '"]');
    if (node) {
      node.textContent = text;
      if (href !== undefined && href !== null) node.setAttribute('href', href);
    }
    setHref(resultView.querySelector('[data-out-link="' + key + '"]'), href);
  }

  function setHref(node, href) {
    if (!node) return;
    if (!href) {
      node.hidden = true;
      return;
    }
    node.hidden = false;
    node.setAttribute('href', href);
  }

  function finishError(message) {
    installing = false;
    progressView.hidden = true;
    resultView.hidden = false;
    resultSuccess.hidden = true;
    resultError.hidden = false;
    errorMessage.textContent = message;
    var active = stagesList.querySelector('.stage.is-active');
    if (active) {
      active.classList.remove('is-active');
      active.classList.add('is-error');
      var icon = active.querySelector('.stage-icon');
      if (icon) icon.innerHTML = failedStageMarkup;
    }
    document.title = 'Installation stopped';
    if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function startInstall() {
    if (installing) return;
    for (var step = 2; step <= 5; step += 1) {
      var errors = validateStep(step);
      if (errors.length) {
        setStep(step, { focus: false });
        applyErrors(errors);
        return;
      }
    }

    installing = true;
    clearAllErrors();
    var payload = new FormData(form);
    payload.set('action', 'install');

    form.hidden = true;
    if (rail) rail.style.display = 'none';
    resultView.hidden = true;
    progressView.hidden = false;
    progressTitle.textContent = 'Building your Mira instance';
    progressSub.textContent = 'This usually takes a few seconds. Keep this tab open.';
    progressNote.textContent = 'Starting\u2026';
    setPercent(0);
    buildStages();
    document.title = 'Installing Mira\u2026';
    if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });

    window.addEventListener('beforeunload', function (event) {
      if (!installing) return;
      event.preventDefault();
      event.returnValue = '';
    });

    fetch(config.endpoint, {
      method: 'POST',
      headers: {
        'X-Mira-Install': 'stream',
        'Accept': 'application/x-ndjson',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: payload,
      credentials: 'same-origin',
      cache: 'no-store'
    }).then(function (response) {
      var type = (response.headers.get('content-type') || '').toLowerCase();
      if (type.indexOf('ndjson') === -1) {
        return response.text().then(function (text) {
          throw new Error(response.status === 422 ? 'Please review the form and try again.' : 'The installer returned an unexpected response. Check storage/logs/installer.log.');
        });
      }
      return readStream(response.body);
    }).catch(function (error) {
      finishError(error && error.message ? error.message : 'The connection dropped before the installation finished.');
    });
  }

  function readStream(body) {
    if (!body || !body.getReader) {
      return body.text().then(function (text) {
        text.split('\n').forEach(function (line) {
          if (line.trim()) parseEvent(JSON.parse(line));
        });
      });
    }

    var reader = body.getReader();
    var decoder = new TextDecoder();
    var buffer = '';

    function pump() {
      return reader.read().then(function (chunk) {
        if (chunk.done) {
          buffer += decoder.decode();
          if (buffer.trim()) {
            buffer.split('\n').forEach(function (line) {
              if (line.trim()) parseEvent(JSON.parse(line));
            });
          }
          return;
        }
        buffer += decoder.decode(chunk.value, { stream: true });
        var lines = buffer.split('\n');
        buffer = lines.pop();
        lines.forEach(function (line) {
          if (line.trim()) parseEvent(JSON.parse(line));
        });
        return pump();
      });
    }

    return pump();
  }

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    if (current === TOTAL) startInstall();
    else advance();
  });

  if (nextBtn) nextBtn.addEventListener('click', advance);
  if (installBtn) installBtn.addEventListener('click', startInstall);
  if (backBtn) backBtn.addEventListener('click', goBack);

  railItems.forEach(function (item) {
    item.addEventListener('click', function () {
      var index = Number(item.getAttribute('data-goto'));
      if (index <= maxVisited) {
        clearAllErrors();
        setStep(index);
      }
    });
  });

  Array.prototype.slice.call(form.querySelectorAll('[data-edit]')).forEach(function (button) {
    button.addEventListener('click', function () {
      setStep(Number(button.getAttribute('data-edit')));
    });
  });

  form.addEventListener('input', function (event) {
    var name = event.target.name;
    if (!name) return;
    clearError(name);
    var alert = document.getElementById('step-alert');
    if (alert) alert.remove();
    if (name === 'admin_password') updateStrength();
    if (name === 'app_url' || name === 'admin_path' || name === 'admin_host') updateAdminUI();
  });

  form.addEventListener('change', function (event) {
    if (event.target.name === 'admin_mode') updateAdminUI();
    if (event.target.name === 'db_connection') updateDbUI();
    if (event.target.name === 'app_url') updateAdminUI();
  });

  var detected = form.querySelector('[data-use-detected]');
  if (detected) {
    detected.addEventListener('click', function () {
      var input = field('app_url');
      if (!input) return;
      input.value = config.detectedUrl || window.location.origin;
      clearError('app_url');
      updateAdminUI();
      input.focus();
    });
  }

  var togglePassword = form.querySelector('[data-toggle-password]');
  if (togglePassword) {
    togglePassword.addEventListener('click', function () {
      var showing = togglePassword.getAttribute('aria-pressed') === 'true';
      var nextType = showing ? 'password' : 'text';
      ['admin_password', 'admin_password_confirmation'].forEach(function (name) {
        var input = field(name);
        if (input) input.type = nextType;
      });
      togglePassword.setAttribute('aria-pressed', showing ? 'false' : 'true');
      togglePassword.textContent = showing ? 'Show passwords' : 'Hide passwords';
    });
  }

  var appUrlInput = field('app_url');
  if (appUrlInput) {
    appUrlInput.addEventListener('blur', function () {
      var hostInput = field('admin_host');
      if (!hostInput || adminMode() !== 'subdomain' || hostInput.value.trim()) return;
      var host = appHost();
      if (host) {
        hostInput.value = 'admin.' + host.replace(/^www\./i, '');
        updateAdminUI();
      }
    });
  }

  updateAdminUI();
  updateDbUI();
  updateStrength();
  setStep(Number(config.initialStep) || 1, { focus: false });

  if (config.errors && config.errors.length) {
    applyErrors(config.errors);
  }
})();
</script>
</body>
</html>