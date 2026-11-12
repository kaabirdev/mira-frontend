<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Models\Page;
use App\Models\Setting;
use App\Models\SocialAccount;
use App\Support\AuditLogger;
use App\Support\BackupService;
use App\Support\DatabaseReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class BackupController extends Controller
{
    public function index()
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $databasePath = $driver === 'sqlite' ? (string) $connection->getDatabaseName() : null;

        return view('admin.backup.index', [
            'driver' => $driver,
            'databasePath' => $databasePath,
            'databaseSize' => $databasePath && is_file($databasePath) ? filesize($databasePath) : null,
            'counts' => [
                'settings' => Setting::query()->count(),
                'pages' => Page::query()->count(),
                'email_templates' => EmailTemplate::query()->count(),
                'social_accounts' => SocialAccount::query()->count(),
            ],
            'backups' => BackupService::storedBackups(),
            'retention' => (int) mira_setting('backup.retention_days', 7),
        ]);
    }

    public function downloadConfig()
    {
        $contents = BackupService::exportConfig();
        $filename = BackupService::configFilename();

        AuditLogger::log('backup.config.downloaded', 'Downloaded a configuration backup');

        return response()->streamDownload(function () use ($contents) {
            echo $contents;
        }, $filename, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    public function importConfig(Request $request)
    {
        $request->validate([
            'config' => ['required', 'file', 'max:8192'],
        ]);

        $file = $request->file('config');
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($extension, ['json', 'txt'], true)) {
            return back()->withErrors(['config' => 'Upload a .json configuration file exported from Mira.']);
        }

        try {
            $counts = BackupService::importConfig((string) File::get($file->getRealPath()));
        } catch (RuntimeException $e) {
            return back()->withErrors(['config' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['config' => 'The configuration could not be imported. Check the file and try again.']);
        }

        AuditLogger::log('backup.config.imported', 'Imported a configuration backup', null, $counts);

        return redirect()->route('admin.backups.index')
            ->with('status', sprintf(
                'Configuration imported: %d settings, %d pages, %d menus, %d redirects, %d email templates.',
                $counts['settings'],
                $counts['pages'],
                $counts['menus'],
                $counts['redirects'],
                $counts['email_templates']
            ));
    }

    public function createDatabase()
    {
        try {
            $path = BackupService::writeDatabaseBackup();
        } catch (RuntimeException $e) {
            return back()->withErrors(['database' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['database' => 'The database backup could not be created.']);
        }

        AuditLogger::log('backup.database.created', 'Created a database backup', null, ['file' => basename($path)]);

        return redirect()->route('admin.backups.index')
            ->with('status', 'Database backup created: '.basename($path));
    }

    public function downloadDatabase()
    {
        try {
            $export = BackupService::exportDatabase();
        } catch (RuntimeException $e) {
            return back()->withErrors(['database' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['database' => 'The database backup could not be generated.']);
        }

        AuditLogger::log('backup.database.downloaded', 'Downloaded a database backup');

        return response()->streamDownload(function () use ($export) {
            echo $export['contents'];
        }, $export['filename'], ['Content-Type' => $export['mime']]);
    }

    /**
     * Reset all application data and reseed a clean site. Administrator
     * accounts and the current session are preserved.
     */
    public function reset(Request $request)
    {
        $request->validate([
            'confirm' => ['required', 'string', 'in:RESET'],
        ], [
            'confirm.in' => 'Type RESET in capitals to confirm the database reset.',
        ]);

        try {
            $summary = DatabaseReset::run();
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['reset' => 'The database could not be reset: '.$e->getMessage()]);
        }

        AuditLogger::log('database.reset', 'Reset the database to a clean install', null, [
            'tables' => count($summary['tables']),
            'pages' => $summary['pages'],
            'settings' => $summary['settings'],
        ]);

        return redirect()->route('admin.backups.index')
            ->with('status', sprintf(
                'Database reset complete. %d data tables cleared and the site was rebuilt with %d pages and %d settings. Administrator accounts were preserved.',
                count($summary['tables']),
                $summary['pages'],
                $summary['settings']
            ));
    }

    public function downloadStored(string $file)
    {
        $safe = basename($file);

        if ($safe !== $file || preg_match('/^mira-(?:database|config)-[A-Za-z0-9.\-]+\.(?:sqlite|sql|json)$/', $safe) !== 1) {
            abort(404);
        }

        $path = BackupService::backupDirectory().DIRECTORY_SEPARATOR.$safe;

        if (! is_file($path)) {
            abort(404);
        }

        AuditLogger::log('backup.file.downloaded', 'Downloaded a stored backup', null, ['file' => $safe]);

        return response()->download($path, $safe);
    }
}
