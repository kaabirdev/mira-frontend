<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Support\Facades\Hash;

/**
 * Content for the bundled importable database (database/install/mira.sqlite).
 *
 * It seeds the administrator, the CMS pages, settings, navigation, email
 * templates and platform defaults, but no demo customer, subscribers,
 * notifications or fake delivery history.
 */
class InstallSeeder extends DatabaseSeeder
{
    public function run(): void
    {
        Admin::query()->firstOrCreate(
            ['email' => 'admin@mira.local'],
            [
                'name' => 'Mira Admin',
                'password' => Hash::make('Admin!Mira2026'),
                'role' => 'super',
                'is_active' => true,
            ]
        );

        $this->seedPages();
        $this->seedSettings();
        $this->seedMenus();
        $this->call(PlatformSeeder::class);
    }
}
