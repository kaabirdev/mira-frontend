<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

class DocsController extends Controller
{
    public function index()
    {
        $groups = Setting::query()->orderBy('sort')->get()->groupBy('group');

        return view('admin.docs.index', [
            'groups' => $groups,
            'publicUrl' => rtrim((string) config('app.url'), '/'),
            'adminHost' => (string) config('mira.admin_host'),
            'driver' => DB::connection()->getDriverName(),
            'phpVersion' => PHP_VERSION,
            'laravelVersion' => app()->version(),
            'apiBase' => rtrim((string) mira_setting('developers.api_base_url', 'https://api.lazytown.dev/v1'), '/'),
            'supportEmail' => (string) mira_setting('developers.support_email', 'support@mira.local'),
        ]);
    }

    public function developerGuide()
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $scheme = (string) (parse_url($appUrl, PHP_URL_SCHEME) ?: 'https');
        $adminHost = strtolower(trim((string) config('mira.admin_host')));
        $appHost = strtolower((string) parse_url($appUrl, PHP_URL_HOST));
        $adminPath = trim((string) config('mira.admin_path', 'admin'), '/');
        $adminOnPath = $adminHost === '' || $adminHost === $appHost;
        $lockPath = storage_path('installed.lock');
        $lock = is_file($lockPath) ? json_decode((string) file_get_contents($lockPath), true) : null;

        return view('admin.docs.developer', [
            'publicUrl' => $appUrl,
            'publicHost' => $appHost,
            'adminUrl' => $adminOnPath ? $appUrl.'/'.$adminPath : $scheme.'://'.$adminHost,
            'adminHost' => $adminHost,
            'adminPath' => $adminPath,
            'adminOnPath' => $adminOnPath,
            'installerPresent' => is_file(base_path('install/index.php')),
            'installedAt' => is_array($lock) ? ($lock['installed_at'] ?? null) : null,
            'cronToken' => (string) Setting::query()->where('key', 'cron.token')->value('value'),
            'driver' => DB::connection()->getDriverName(),
            'phpVersion' => PHP_VERSION,
            'basePath' => base_path(),
            'publicPath' => public_path(),
            'documentRoot' => (string) ($_SERVER['DOCUMENT_ROOT'] ?? ''),
        ]);
    }
}
