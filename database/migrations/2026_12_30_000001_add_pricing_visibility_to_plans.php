<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->boolean('show_on_landing')->default(true)->after('sort');
            $table->boolean('show_on_pricing')->default(true)->after('show_on_landing');
        });

        // Move the bundled pricing page onto the dynamic plans template and
        // clear the old hardcoded price cards.
        DB::table('pages')
            ->where('key', 'pricing')
            ->update([
                'template' => 'pricing',
                'content' => '',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['show_on_landing', 'show_on_pricing']);
        });
    }
};
