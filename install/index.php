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

$marker = mira_installed_marker();
$lock = is_file($marker) ? json_decode((string) file_get_contents($marker), true) : null;
$errors = [];
$notice = '';
$installed = false;
$success = null;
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
];

if (is_array($lock) && ! empty($lock['installed_at'])) {
    $installed = true;
    $success = $lock;
}

if (! $installed && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = (string) ($_POST['_token'] ?? '');
    $sessionToken = (string) ($_SESSION['mira_install_token'] ?? '');

    if ($sessionToken === '' || ! hash_equals($sessionToken, $token)) {
        $errors[] = 'Your session expired. Please review the form and submit it again.';
    }

    $form = array_merge($form, [
        'site_name' => mira_install_post('site_name', 'Mira'),
        'app_url' => rtrim(mira_install_post('app_url', $defaultAppUrl), '/'),
        'admin_mode' => mira_install_post('admin_mode', $defaultAdminMode) === 'subdomain' ? 'subdomain' : 'path',
        'admin_host' => strtolower(mira_install_post('admin_host', $defaultAdminHost)),
        'admin_path' => trim(mira_install_post('admin_path', 'admin'), '/'),
        'admin_name' => mira_install_post('admin_name', 'Mira Admin'),
        'admin_email' => strtolower(mira_install_post('admin_email')),
        'db_connection' => mira_install_post('db_connection', 'sqlite') === 'mysql' ? 'mysql' : 'sqlite',
        'db_host' => mira_install_post('db_host', '127.0.0.1'),
        'db_port' => mira_install_post('db_port', '3306'),
        'db_database' => mira_install_post('db_database', 'mira'),
        'db_username' => mira_install_post('db_username', 'root'),
    ]);

    $password = (string) ($_POST['admin_password'] ?? '');
    $confirmation = (string) ($_POST['admin_password_confirmation'] ?? '');

    if ($form['site_name'] === '') {
        $errors[] = 'Enter a site name.';
    }

    $parts = parse_url($form['app_url']);
    if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host']) || ! in_array($parts['scheme'], ['http', 'https'], true)) {
        $errors[] = 'Enter a full application URL, for example https://mira.example.com or http://localhost/mira.';
    }

    if (! filter_var($form['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid administrator email address.';
    }

    if (strlen($password) < 10) {
        $errors[] = 'Choose an administrator password with at least 10 characters.';
    } elseif (! hash_equals($password, $confirmation)) {
        $errors[] = 'The administrator passwords do not match.';
    }

    if ($form['admin_mode'] === 'subdomain' && $form['admin_host'] === '') {
        $errors[] = 'Enter the admin hostname, for example admin.example.com.';
    }

    if ($form['admin_mode'] === 'path' && $form['admin_path'] === '') {
        $errors[] = 'Enter the path for the admin panel, for example admin.';
    }

    if ($form['db_connection'] === 'mysql' && $form['db_database'] === '') {
        $errors[] = 'Enter the MySQL database name.';
    }

    foreach ([
        'the application directory' => MIRA_BASE_PATH,
        'the storage directory' => MIRA_BASE_PATH.'/storage',
        'the database directory' => MIRA_BASE_PATH.'/database',
    ] as $label => $path) {
        if (! is_dir($path) || ! mira_install_can_write($path)) {
            $errors[] = 'The installer needs to write to '.$label.'. Fix the permissions and try again.';
        }
    }

    if (! is_file(MIRA_BASE_PATH.'/vendor/autoload.php')) {
        $errors[] = 'The vendor/ directory is missing. Upload it (or run composer install) before installing.';
    }

    $mysql = null;

    if ($errors === [] && $form['db_connection'] === 'mysql') {
        try {
            $dsn = 'mysql:host='.$form['db_host'].';port='.$form['db_port'].';charset=utf8mb4';

            try {
                $mysql = new PDO($dsn.';dbname='.$form['db_database'], $form['db_username'], (string) ($_POST['db_password'] ?? ''), [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                ]);
            } catch (PDOException $connectionError) {
                // Try to create the database, then reconnect.
                $server = new PDO($dsn, $form['db_username'], (string) ($_POST['db_password'] ?? ''), [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                ]);
                $server->exec('CREATE DATABASE IF NOT EXISTS `'.str_replace('`', '', $form['db_database']).'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $mysql = new PDO($dsn.';dbname='.$form['db_database'], $form['db_username'], (string) ($_POST['db_password'] ?? ''), [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                ]);
            }
        } catch (Throwable $e) {
            $errors[] = 'Could not connect to MySQL: '.$e->getMessage();
        }
    }

    if ($errors === []) {
        file_put_contents(MIRA_BASE_PATH.'/storage/install-in-progress', date(DATE_ATOM));

        try {
            $appKey = 'base64:'.base64_encode(random_bytes(32));
            $adminHost = $form['admin_mode'] === 'path' ? '' : $form['admin_host'];
            $environment = [
                'APP_NAME' => $form['site_name'],
                'APP_ENV' => 'production',
                'APP_KEY' => $appKey,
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
                $environment['DB_PASSWORD'] = (string) ($_POST['db_password'] ?? '');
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
            }

            mira_install_write_env($environment);

            // Never boot a stale configuration cache written with the old .env.
            @unlink(MIRA_BASE_PATH.'/bootstrap/cache/config.php');
            @unlink(MIRA_BASE_PATH.'/bootstrap/cache/routes-v7.php');

            require MIRA_BASE_PATH.'/vendor/autoload.php';
            $app = require MIRA_BASE_PATH.'/bootstrap/app.php';
            $kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();

            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            $migrationOutput = trim(\Illuminate\Support\Facades\Artisan::output());

            if ($form['db_connection'] === 'mysql') {
                \Illuminate\Support\Facades\Artisan::call('db:seed', [
                    '--class' => 'Database\\Seeders\\InstallSeeder',
                    '--force' => true,
                ]);
            }

            $now = date('Y-m-d H:i:s');
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            $adminId = \Illuminate\Support\Facades\DB::table('admins')->orderBy('id')->value('id');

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

            // Remove bundled or stale administrators. Audit rows keep working
            // when the foreign key is nullable; skip cleanup if it is not.
            try {
                \Illuminate\Support\Facades\DB::table('admins')->where('id', '!=', $adminId)->delete();
            } catch (Throwable $e) {
                // Non-fatal: the signed-in administrator is still replaced.
            }

            try {
                \Illuminate\Support\Facades\DB::table('sessions')->delete();
                \Illuminate\Support\Facades\DB::table('cache')->delete();
            } catch (Throwable $e) {
                // Optional tables.
            }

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

            try {
                \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
                \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
            } catch (Throwable $e) {
                // Ignored.
            }

            $adminUrl = $form['admin_mode'] === 'path'
                ? rtrim($form['app_url'], '/').'/'.$form['admin_path']
                : $parts['scheme'].'://'.$form['admin_host'];

            $success = [
                'installed_at' => date(DATE_ATOM),
                'app_url' => rtrim($form['app_url'], '/'),
                'admin_url' => $adminUrl,
                'admin_host' => $adminHost,
                'admin_path' => $form['admin_path'],
                'admin_email' => $form['admin_email'],
                'db_connection' => $form['db_connection'],
                'installer_url' => mira_base_url().'/install/',
            ];

            file_put_contents($marker, json_encode($success, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            @unlink(MIRA_BASE_PATH.'/storage/install-in-progress');

            if ($migrationOutput !== '') {
                @file_put_contents(MIRA_BASE_PATH.'/storage/logs/installer.log', '['.date(DATE_ATOM)."]\n".$migrationOutput."\n\n", FILE_APPEND);
            }

            mira_install_delete_self();
            $installed = true;
        } catch (Throwable $e) {
            $errors[] = 'Installation failed: '.$e->getMessage();
            @file_put_contents(
                MIRA_BASE_PATH.'/storage/logs/installer.log',
                '['.date(DATE_ATOM).'] '.$e->getMessage()."\n".$e->getTraceAsString()."\n\n",
                FILE_APPEND
            );
        }
    }
}

if (! isset($_SESSION['mira_install_token']) || ! is_string($_SESSION['mira_install_token'])) {
    $_SESSION['mira_install_token'] = bin2hex(random_bytes(24));
}

$token = $_SESSION['mira_install_token'];
$installerUrl = mira_base_url().'/install/';
$checks = [
    'PHP '.PHP_VERSION => version_compare(PHP_VERSION, '8.2.0', '>='),
    'vendor/ uploaded' => is_file(MIRA_BASE_PATH.'/vendor/autoload.php'),
    'Application writable' => mira_install_can_write(MIRA_BASE_PATH),
    'storage/ writable' => mira_install_can_write(MIRA_BASE_PATH.'/storage'),
    'database/ writable' => mira_install_can_write(MIRA_BASE_PATH.'/database'),
    'Bundled SQLite database' => is_file(MIRA_BASE_PATH.'/database/install/mira.sqlite'),
];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= $installed ? 'Mira is installed' : 'Install Mira' ?></title>
<style>
:root{color-scheme:light dark;--bg:#f6f7fb;--panel:#fff;--ink:#0f172a;--sub:#475569;--muted:#7c8798;--line:#e2e8f0;--accent:#2563eb;--accent-ink:#fff;--ok:#15803d;--bad:#b91c1c;--soft:#eff6ff;--radius:14px;--mono:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
@media (prefers-color-scheme:dark){:root{--bg:#080d17;--panel:#0d1523;--ink:#e6edf7;--sub:#a8b7cc;--muted:#7d8ba1;--line:#1f2c40;--accent:#3b82f6;--ok:#4ade80;--bad:#f87171;--soft:#101d31}}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.55 ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
a{color:var(--accent)}
.wrap{max-width:960px;margin:0 auto;padding:40px 20px 64px}
.brand{display:flex;align-items:center;gap:11px;margin-bottom:26px;font-weight:700;letter-spacing:-.03em;font-size:20px}
.mark{display:grid;place-items:center;width:36px;height:36px;border-radius:10px;background:var(--ink);color:var(--bg);font-size:15px}
.grid{display:grid;gap:18px;grid-template-columns:minmax(0,1.55fr) minmax(0,1fr);align-items:start}
@media (max-width:820px){.grid{grid-template-columns:1fr}}
.card{background:var(--panel);border:1px solid var(--line);border-radius:var(--radius);padding:24px}
h1{margin:0 0 6px;font-size:29px;letter-spacing:-.035em;line-height:1.15}
h2{margin:0 0 4px;font-size:16px;letter-spacing:-.01em}
p.lead{margin:0;color:var(--sub);font-size:14px}
.eyebrow{font:600 10.5px/1 var(--mono);text-transform:uppercase;letter-spacing:.14em;color:var(--muted);margin-bottom:10px}
.field{margin-top:16px}
label{display:block;font-size:12.5px;font-weight:600;margin-bottom:6px}
.hint{margin-top:5px;font-size:11.5px;color:var(--muted)}
input[type=text],input[type=email],input[type=password],input[type=url],input[type=number],select{width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:9px;background:var(--bg);color:var(--ink);font:inherit;font-size:13.5px}
input:focus,select:focus{outline:2px solid color-mix(in srgb,var(--accent) 45%,transparent);outline-offset:1px;border-color:var(--accent)}
.row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
@media (max-width:560px){.row{grid-template-columns:1fr}}
fieldset{border:0;padding:0;margin:22px 0 0}
legend{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:var(--muted);padding:0;margin-bottom:2px}
.choice{display:flex;gap:9px;align-items:flex-start;border:1px solid var(--line);border-radius:10px;padding:10px 12px;margin-top:8px;cursor:pointer;background:var(--bg)}
.choice input{margin-top:2px}
.choice strong{display:block;font-size:13px}
.choice span{font-size:11.5px;color:var(--muted)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border-radius:9px;padding:11px 18px;font:600 13.5px/1 inherit;border:1px solid transparent;background:var(--accent);color:var(--accent-ink);cursor:pointer;text-decoration:none}
.btn:hover{filter:brightness(1.07)}
.btn.secondary{background:transparent;color:var(--ink);border-color:var(--line)}
.btn.ghost{background:transparent;color:var(--accent);border-color:transparent;padding-left:0}
.form-actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-top:24px}
.alert{border:1px solid color-mix(in srgb,var(--bad) 40%,var(--line));background:color-mix(in srgb,var(--bad) 8%,var(--panel));border-radius:10px;padding:12px 14px;margin:0 0 18px;font-size:12.8px}
.alert ul{margin:6px 0 0;padding-left:18px}
.ok{color:var(--ok);font-weight:600}
.bad{color:var(--bad);font-weight:600}
.checklist{list-style:none;margin:10px 0 0;padding:0;font-size:12.5px}
.checklist li{display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px dashed var(--line)}
.checklist li:last-child{border-bottom:0}
.mono{font-family:var(--mono);font-size:12px;word-break:break-all}
.url-box{margin-top:10px;padding:10px 12px;border:1px solid var(--line);border-radius:9px;background:var(--bg);font-family:var(--mono);font-size:12px;word-break:break-all}
.note{font-size:11.8px;color:var(--muted);margin-top:18px;line-height:1.6}
details{margin-top:14px;font-size:12px;color:var(--sub)}
summary{cursor:pointer;font-weight:600;color:var(--ink)}
details p{margin:8px 0 0}
.success-badge{display:inline-flex;align-items:center;gap:7px;border-radius:999px;background:color-mix(in srgb,var(--ok) 14%,transparent);color:var(--ok);padding:5px 11px;font-size:11.5px;font-weight:700;margin-bottom:14px}
</style>
</head>
<body>
<div class="wrap">
  <div class="brand"><span class="mark">M</span> Mira</div>

  <?php if ($installed): ?>
    <?php $final = is_array($success) ? $success : []; ?>
    <div class="card" style="max-width:760px">
      <span class="success-badge">Installed</span>
      <h1><?= $final ? 'Mira is ready.' : 'Mira is already installed.' ?></h1>
      <p class="lead">The installer has done its job. The <code>install/</code> and <code>public/install/</code> directories are removed automatically; delete any files listed below if your host refused to remove them.</p>

      <div class="field">
        <label>Your site</label>
        <div class="url-box"><a href="<?= mira_install_e((string) ($final['app_url'] ?? mira_base_url())) ?>"><?= mira_install_e((string) ($final['app_url'] ?? mira_base_url())) ?></a></div>
      </div>
      <?php if (! empty($final['admin_url'])): ?>
        <div class="field">
          <label>Admin panel</label>
          <div class="url-box"><a href="<?= mira_install_e((string) $final['admin_url']) ?>"><?= mira_install_e((string) $final['admin_url']) ?></a></div>
          <p class="hint">Sign in with <?= mira_install_e((string) ($final['admin_email'] ?? 'the administrator account')) ?>.</p>
        </div>
      <?php endif; ?>

      <div class="form-actions">
        <a class="btn" href="<?= mira_install_e((string) ($final['app_url'] ?? mira_base_url()).'/') ?>">Open the site</a>
        <?php if (! empty($final['admin_url'])): ?>
          <a class="btn secondary" href="<?= mira_install_e((string) $final['admin_url']) ?>">Open the admin panel</a>
        <?php endif; ?>
      </div>

      <details>
        <summary>Developer guide</summary>
        <p>After signing in as a super administrator, open <span class="mono">Admin → Developer guide</span>. It covers local XAMPP, public/ document roots, shared hosting, SSL, cron, <span class="mono">admin.</span> and <span class="mono">api.</span> subdomains, DNS and troubleshooting.</p>
      </details>

      <p class="note">If <code>install/index.php</code> still exists, delete the whole <code>install/</code> folder and <code>public/install/</code>. They are safe to remove at any time.</p>
    </div>
  <?php else: ?>
    <div style="margin-bottom:20px">
      <h1>Install Mira</h1>
      <p class="lead">One form. No terminal, no manual SQL. Mira creates its configuration, database and first administrator, then removes the installer.</p>
    </div>

    <div class="grid">
      <div class="card">
        <?php if ($inProgress): ?>
          <div class="alert">A previous attempt did not finish. Your data is preserved; submitting this form again completes the installation. Details are in <span class="mono">storage/logs/installer.log</span>.</div>
        <?php endif; ?>

        <?php if ($errors !== []): ?>
          <div class="alert" role="alert">
            <strong>Please fix the following:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?= mira_install_e($error) ?></li><?php endforeach; ?></ul>
          </div>
        <?php endif; ?>

        <form method="POST" action="<?= mira_install_e($installerUrl) ?>" autocomplete="off">
          <input type="hidden" name="_token" value="<?= mira_install_e($token) ?>">

          <fieldset>
            <legend>Site</legend>
            <div class="field">
              <label for="site_name">Site name</label>
              <input id="site_name" name="site_name" type="text" value="<?= mira_install_e($form['site_name']) ?>" required>
            </div>
            <div class="field">
              <label for="app_url">Application URL</label>
              <input id="app_url" name="app_url" type="url" value="<?= mira_install_e($form['app_url']) ?>" required>
              <p class="hint">Use the address people type in the browser, without a trailing slash. Detected: <span class="mono"><?= mira_install_e($defaultAppUrl) ?></span></p>
            </div>
          </fieldset>

          <fieldset>
            <legend>Administrator</legend>
            <div class="field">
              <label for="admin_name">Name</label>
              <input id="admin_name" name="admin_name" type="text" value="<?= mira_install_e($form['admin_name']) ?>" required>
            </div>
            <div class="field">
              <label for="admin_email">Email</label>
              <input id="admin_email" name="admin_email" type="email" value="<?= mira_install_e($form['admin_email']) ?>" required>
            </div>
            <div class="row" style="margin-top:16px">
              <div>
                <label for="admin_password">Password</label>
                <input id="admin_password" name="admin_password" type="password" minlength="10" required>
              </div>
              <div>
                <label for="admin_password_confirmation">Confirm password</label>
                <input id="admin_password_confirmation" name="admin_password_confirmation" type="password" minlength="10" required>
              </div>
            </div>
            <p class="hint">At least 10 characters. The bundled fallback administrator is replaced, so there are no default credentials after installation.</p>
          </fieldset>

          <fieldset>
            <legend>Admin panel location</legend>
            <label class="choice">
              <input type="radio" name="admin_mode" value="path" <?= $form['admin_mode'] === 'path' ? 'checked' : '' ?>>
              <span><strong>Same domain at /<?= mira_install_e($form['admin_path'] ?: 'admin') ?></strong><span>Simplest. Works on localhost, IP addresses and single-domain hosting.</span></span>
            </label>
            <label class="choice">
              <input type="radio" name="admin_mode" value="subdomain" <?= $form['admin_mode'] === 'subdomain' ? 'checked' : '' ?>>
              <span><strong>Dedicated subdomain (recommended for production)</strong><span>Requires a DNS record and the same document root. The public host never serves admin routes.</span></span>
            </label>
            <div class="row" style="margin-top:14px" data-admin-host>
              <div>
                <label for="admin_host">Admin hostname</label>
                <input id="admin_host" name="admin_host" type="text" value="<?= mira_install_e($form['admin_host']) ?>" placeholder="admin.example.com">
              </div>
              <div>
                <label for="admin_path">Admin path (single-host mode)</label>
                <input id="admin_path" name="admin_path" type="text" value="<?= mira_install_e($form['admin_path']) ?>" placeholder="admin">
              </div>
            </div>
          </fieldset>

          <fieldset>
            <legend>Database</legend>
            <div class="field">
              <label for="db_connection">Driver</label>
              <select id="db_connection" name="db_connection">
                <option value="sqlite" <?= $form['db_connection'] === 'sqlite' ? 'selected' : '' ?>>SQLite — bundled, no setup required (recommended)</option>
                <option value="mysql" <?= $form['db_connection'] === 'mysql' ? 'selected' : '' ?>>MySQL / MariaDB — existing database or create it</option>
              </select>
            </div>
            <div data-db-mysql style="display:<?= $form['db_connection'] === 'mysql' ? 'block' : 'none' ?>">
              <div class="row" style="margin-top:14px">
                <div>
                  <label for="db_host">Host</label>
                  <input id="db_host" name="db_host" type="text" value="<?= mira_install_e($form['db_host']) ?>">
                </div>
                <div>
                  <label for="db_port">Port</label>
                  <input id="db_port" name="db_port" type="number" value="<?= mira_install_e($form['db_port']) ?>">
                </div>
              </div>
              <div class="row" style="margin-top:14px">
                <div>
                  <label for="db_database">Database name</label>
                  <input id="db_database" name="db_database" type="text" value="<?= mira_install_e($form['db_database']) ?>">
                </div>
                <div>
                  <label for="db_username">Username</label>
                  <input id="db_username" name="db_username" type="text" value="<?= mira_install_e($form['db_username']) ?>">
                </div>
              </div>
              <div class="field">
                <label for="db_password">Password</label>
                <input id="db_password" name="db_password" type="password" value="">
                <p class="hint">The installer creates the database when the account has permission.</p>
              </div>
            </div>
          </fieldset>

          <div class="form-actions">
            <button class="btn" type="submit">Install Mira</button>
            <span class="hint">Takes a few seconds. Reloading after success is safe.</span>
          </div>
        </form>
      </div>

      <div class="card">
        <div class="eyebrow">Environment check</div>
        <h2>Before you continue</h2>
        <p class="hint" style="margin-top:4px">Installer URL: <span class="mono"><?= mira_install_e($installerUrl) ?></span></p>
        <ul class="checklist">
          <?php foreach ($checks as $label => $ok): ?>
            <li><span><?= mira_install_e($label) ?></span><span class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? 'Ready' : 'Needs attention' ?></span></li>
          <?php endforeach; ?>
        </ul>
        <p class="note">After installation the installer deletes <code>install/</code> and <code>public/install/</code> automatically. Keep the generated <code>.env</code> private.</p>
        <details>
          <summary>What gets installed?</summary>
          <p>Pages, settings, navigation, email templates and platform defaults from the bundled clean database. No demo customers, notifications or delivery history. Existing SQLite data is preserved when you re-run the installer.</p>
        </details>
        <details>
          <summary>Shared hosting without shell</summary>
          <p>Upload the project, make <code>storage/</code> and <code>bootstrap/cache/</code> writable, open this page in a browser and submit the form. Then read the developer guide in the admin panel for document-root, SSL and cron setup.</p>
        </details>
      </div>
    </div>
  <?php endif; ?>
</div>
<script>
(function () {
  var select = document.getElementById('db_connection');
  var mysql = document.querySelector('[data-db-mysql]');
  if (select && mysql) {
    var toggle = function () { mysql.style.display = select.value === 'mysql' ? 'block' : 'none'; };
    select.addEventListener('change', toggle);
    toggle();
  }

  var radios = document.querySelectorAll('input[name="admin_mode"]');
  var hostInput = document.getElementById('admin_host');
  var pathInput = document.getElementById('admin_path');
  if (hostInput && pathInput) {
    var update = function () {
      var mode = document.querySelector('input[name="admin_mode"]:checked');
      var subdomain = mode && mode.value === 'subdomain';
      hostInput.disabled = !subdomain;
      pathInput.disabled = subdomain;
    };
    radios.forEach(function (radio) { radio.addEventListener('change', update); });
    update();
  }
})();
</script>
</body>
</html>
