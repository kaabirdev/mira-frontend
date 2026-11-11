<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CronRun;
use App\Models\Setting;
use App\Support\AuditLogger;
use App\Support\BackupService;
use App\Support\CronRunner;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SystemController extends Controller
{
    public function index()
    {
        $tasks = collect(CronRunner::TASKS)->map(function (array $meta, string $task) {
            return array_merge($meta, [
                'key' => $task,
                'last' => CronRunner::lastRun($task),
            ]);
        })->values();

        $token = (string) mira_setting('cron.token', '');

        return view('admin.system.index', [
            'tasks' => $tasks,
            'recent' => CronRun::query()->latest('id')->limit(25)->get(),
            'token' => $token,
            'webCronUrl' => $token !== '' ? url('/cron/'.$token) : null,
            'command' => 'php artisan mira:run-task all',
            'backups' => BackupService::storedBackups(),
            'checks' => $this->checks(),
        ]);
    }

    public function run(Request $request, string $task)
    {
        if ($task !== 'all' && ! array_key_exists($task, CronRunner::TASKS)) {
            abort(404);
        }

        $runs = $task === 'all' ? CronRunner::runAll() : [CronRunner::run($task)];

        AuditLogger::log('system.task.ran', 'Ran scheduled task "'.$task.'"', null, [
            'tasks' => collect($runs)->map(fn ($run) => $run->task.':'.$run->status)->all(),
        ]);

        $failed = collect($runs)->first(fn ($run) => $run->status !== 'success');

        if ($failed) {
            return back()->withErrors(['task' => 'Task "'.$failed->task.'" failed: '.$failed->output]);
        }

        return back()->with('status', 'Ran: '.collect($runs)->map(fn ($run) => $run->task.' ('.$run->duration_ms.' ms)')->implode(', '));
    }

    public function rotateToken()
    {
        Setting::query()->updateOrCreate(
            ['key' => 'cron.token'],
            [
                'value' => Str::random(48),
                'group' => 'cron',
                'type' => 'secret',
                'label' => 'Web cron token',
                'description' => 'Secret token used by the /cron/{token} endpoint. Rotate it if it leaks.',
                'is_public' => false,
                'sort' => 0,
            ]
        );

        Settings::flush();
        AuditLogger::log('system.cron_token.rotated', 'Rotated the web cron token');

        return back()->with('status', 'Cron token rotated. Update any external scheduler immediately.');
    }

    /**
     * @return array<int, array{label: string, ok: bool, detail: string}>
     */
    protected function checks(): array
    {
        $database = config('database.default');
        $sqlitePath = config('database.connections.sqlite.database');

        return [
            [
                'label' => 'PHP version',
                'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
                'detail' => PHP_VERSION,
            ],
            [
                'label' => 'Storage writable',
                'ok' => is_writable(storage_path()),
                'detail' => storage_path(),
            ],
            [
                'label' => 'Database',
                'ok' => true,
                'detail' => $database.($database === 'sqlite' ? ' · '.$sqlitePath : ' · '.config('database.connections.'.$database.'.database')),
            ],
            [
                'label' => 'Database file',
                'ok' => $database !== 'sqlite' || (is_string($sqlitePath) && is_file($sqlitePath)),
                'detail' => $database === 'sqlite' && is_string($sqlitePath) && is_file($sqlitePath)
                    ? number_format(filesize($sqlitePath) / 1024, 1).' KB'
                    : 'n/a',
            ],
            [
                'label' => 'Scheduler command',
                'ok' => true,
                'detail' => 'php artisan schedule:run',
            ],
            [
                'label' => 'App environment',
                'ok' => true,
                'detail' => app()->environment().' · debug '.((bool) config('app.debug') ? 'on' : 'off'),
            ],
        ];
    }
}
