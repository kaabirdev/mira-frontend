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
}
