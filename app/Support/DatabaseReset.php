<?php

namespace App\Support;

use Database\Seeders\InstallSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clear all application data and rebuild a clean site while keeping the
 * administrator accounts and the current session alive.
 *
 * The schema and migration history are never dropped, so the operation works
 * on both SQLite and MySQL/MariaDB.
 */
class DatabaseReset
{
    /**
     * Tables that must survive a reset.
     */
    public const KEEP = ['migrations', 'admins', 'sessions'];

    /**
     * @return array{tables: array<int, string>, pages: int, settings: int}
     */
    public static function run(): array
    {
        $cleared = [];

        Schema::disableForeignKeyConstraints();

        try {
            foreach (Schema::getTables() as $table) {
                $name = is_array($table) ? ($table['name'] ?? null) : ($table->name ?? null);

                if (! is_string($name) || $name === '' || $name === 'sqlite_sequence') {
                    continue;
                }

                if (in_array($name, self::KEEP, true)) {
                    continue;
                }

                DB::table($name)->truncate();
                $cleared[] = $name;
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        // Drop in-memory and cached copies before the seeders run.
        Settings::flush();
        PageRepository::flush();
        Cache::flush();

        Artisan::call('db:seed', [
            '--class' => InstallSeeder::class,
            '--force' => true,
        ]);

        Settings::flush();
        PageRepository::flush();
        Cache::flush();

        return [
            'tables' => $cleared,
            'pages' => (int) DB::table('pages')->count(),
            'settings' => (int) DB::table('settings')->count(),
        ];
    }
}
