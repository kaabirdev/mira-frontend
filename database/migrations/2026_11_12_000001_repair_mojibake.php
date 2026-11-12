<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repair double-encoded UTF-8 that older releases stored in CMS content.
 *
 * The replacements are intentionally conservative: they only target known
 * mojibake sequences so valid accented text is left untouched.
 */
return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    protected array $map = [
        "\u{00E2}\u{20AC}\u{00A6}" => '…',
        "\u{00E2}\u{20AC}\u{201D}" => '—',
        "\u{00E2}\u{20AC}\u{201C}" => '“',
        "\u{00E2}\u{20AC}\u{2122}" => '’',
        "\u{00E2}\u{20AC}\u{2013}" => '–',
        "\u{00C2}\u{00B7}" => '·',
        "\u{00C2}\u{00A0}" => ' ',
        "\u{00C3}\u{00A9}" => 'é',
        "\u{00C3}\u{00A8}" => 'è',
        "\u{00C3}\u{00A1}" => 'á',
        "\u{00C3}\u{00B3}" => 'ó',
        "\u{00C3}\u{00BC}" => 'ü',
        "\u{00C3}\u{00B1}" => 'ñ',
    ];

    /**
     * @var array<string, array<int, string>>
     */
    protected array $columns = [
        'pages' => ['title', 'eyebrow', 'excerpt', 'content', 'seo_title', 'seo_description', 'seo_keywords', 'focus_keyword', 'og_title', 'og_description'],
        'settings' => ['value', 'label', 'description'],
        'email_templates' => ['name', 'description', 'subject', 'body'],
        'menus' => ['name', 'items'],
    ];

    public function up(): void
    {
        foreach ($this->columns as $table => $columns) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'id')) {
                continue;
            }

            $available = array_values(array_filter(
                $columns,
                fn (string $column) => Schema::hasColumn($table, $column)
            ));

            if ($available === []) {
                continue;
            }

            DB::table($table)->orderBy('id')->chunkById(100, function ($rows) use ($table, $available) {
                foreach ($rows as $row) {
                    $changes = [];

                    foreach ($available as $column) {
                        $value = $row->{$column} ?? null;

                        if (! is_string($value) || $value === '') {
                            continue;
                        }

                        $fixed = str_replace(
                            array_keys($this->map),
                            array_values($this->map),
                            $value
                        );

                        if ($fixed !== $value) {
                            $changes[$column] = $fixed;
                        }
                    }

                    if ($changes !== []) {
                        DB::table($table)->where('id', $row->id)->update($changes);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Repairing display text is not safely reversible.
    }
};
