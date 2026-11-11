<?php

namespace App\Support;

use App\Models\EmailTemplate;
use App\Models\Menu;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class BackupService
{
    public const CONFIG_FORMAT = 'mira-config';

    public const CONFIG_VERSION = 1;

    /**
     * Everything an administrator can move between installations.
     */
    public static function configPayload(): array
    {
        return [
            'format' => self::CONFIG_FORMAT,
            'version' => self::CONFIG_VERSION,
            'generated_at' => now()->toIso8601String(),
            'app' => [
                'name' => config('app.name'),
                'url' => config('app.url'),
                'admin_host' => config('mira.admin_host'),
            ],
            'settings' => Setting::query()->orderBy('key')->get()->map(fn (Setting $setting) => [
                'key' => $setting->key,
                'value' => $setting->value,
                'group' => $setting->group,
                'type' => $setting->type,
                'label' => $setting->label,
                'description' => $setting->description,
                'is_public' => (bool) $setting->is_public,
                'sort' => (int) $setting->sort,
            ])->all(),
            'pages' => Page::query()->orderBy('sort')->orderBy('id')->get()->map(fn (Page $page) => [
                'key' => $page->key,
                'name' => $page->name,
                'path' => $page->path,
                'template' => $page->template,
                'title' => $page->title,
                'eyebrow' => $page->eyebrow,
                'excerpt' => $page->excerpt,
                'content' => $page->content,
                'blocks' => $page->blocks,
                'is_published' => (bool) $page->is_published,
                'is_home' => (bool) $page->is_home,
                'is_system' => (bool) $page->is_system,
                'in_sitemap' => (bool) $page->in_sitemap,
                'sort' => (int) $page->sort,
                'seo_title' => $page->seo_title,
                'seo_description' => $page->seo_description,
                'seo_keywords' => $page->seo_keywords,
                'focus_keyword' => $page->focus_keyword,
                'canonical_url' => $page->canonical_url,
                'robots' => $page->robots,
                'og_title' => $page->og_title,
                'og_description' => $page->og_description,
                'og_image' => $page->og_image,
                'twitter_card' => $page->twitter_card,
                'schema_json' => $page->schema_json,
            ])->all(),
            'menus' => Menu::query()->orderBy('id')->get()->map(fn (Menu $menu) => [
                'key' => $menu->key,
                'name' => $menu->name,
                'location' => $menu->location,
                'items' => $menu->items,
                'is_active' => (bool) $menu->is_active,
            ])->all(),
            'redirects' => Redirect::query()->orderBy('from_path')->get()->map(fn (Redirect $redirect) => [
                'from_path' => $redirect->from_path,
                'to_path' => $redirect->to_path,
                'status_code' => (int) $redirect->status_code,
                'is_active' => (bool) $redirect->is_active,
                'note' => $redirect->note,
            ])->all(),
            'email_templates' => EmailTemplate::query()->orderBy('key')->get()->map(fn (EmailTemplate $template) => [
                'key' => $template->key,
                'name' => $template->name,
                'category' => $template->category,
                'locale' => $template->locale,
                'description' => $template->description,
                'subject' => $template->subject,
                'body' => $template->body,
                'variables' => $template->variables,
                'is_enabled' => (bool) $template->is_enabled,
                'is_system' => (bool) $template->is_system,
            ])->all(),
        ];
    }

    public static function exportConfig(): string
    {
        return (string) json_encode(
            self::configPayload(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    public static function configFilename(): string
    {
        return 'mira-config-'.now()->format('Y-m-d-His').'.json';
    }

    /**
     * Merge a configuration file into the current installation. Existing records
     * are updated by their stable key; nothing is deleted.
     *
     * @return array<string, int>
     *
     * @throws RuntimeException
     */
    public static function importConfig(string $json): array
    {
        $payload = json_decode($json, true);

        if (! is_array($payload) || ($payload['format'] ?? null) !== self::CONFIG_FORMAT) {
            throw new RuntimeException('This is not a Mira configuration file.');
        }

        if ((int) ($payload['version'] ?? 0) > self::CONFIG_VERSION) {
            throw new RuntimeException('This configuration file was created by a newer Mira version.');
        }

        $counts = ['settings' => 0, 'pages' => 0, 'menus' => 0, 'redirects' => 0, 'email_templates' => 0];

        DB::transaction(function () use ($payload, &$counts) {
            foreach ((array) ($payload['settings'] ?? []) as $row) {
                if (empty($row['key'])) {
                    continue;
                }

                $type = in_array($row['type'] ?? 'text', ['text', 'textarea', 'boolean', 'integer', 'json', 'secret'], true)
                    ? $row['type'] : 'text';

                Setting::query()->updateOrCreate(['key' => $row['key']], [
                    'value' => isset($row['value']) ? (string) $row['value'] : null,
                    'group' => $row['group'] ?? 'general',
                    'type' => $type,
                    'label' => $row['label'] ?? $row['key'],
                    'description' => $row['description'] ?? null,
                    'is_public' => (bool) ($row['is_public'] ?? false),
                    'sort' => (int) ($row['sort'] ?? 0),
                ]);
                $counts['settings']++;
            }

            foreach ((array) ($payload['pages'] ?? []) as $row) {
                if (empty($row['key']) || ! array_key_exists('path', $row)) {
                    continue;
                }

                Page::query()->updateOrCreate(['key' => $row['key']], [
                    'name' => $row['name'] ?? $row['key'],
                    'path' => trim((string) $row['path'], '/'),
                    'template' => $row['template'] ?? 'default',
                    'title' => $row['title'] ?? $row['key'],
                    'eyebrow' => $row['eyebrow'] ?? null,
                    'excerpt' => $row['excerpt'] ?? null,
                    'content' => $row['content'] ?? null,
                    'blocks' => $row['blocks'] ?? null,
                    'is_published' => (bool) ($row['is_published'] ?? true),
                    'is_home' => (bool) ($row['is_home'] ?? false),
                    'is_system' => (bool) ($row['is_system'] ?? false),
                    'in_sitemap' => (bool) ($row['in_sitemap'] ?? true),
                    'sort' => (int) ($row['sort'] ?? 0),
                    'seo_title' => $row['seo_title'] ?? null,
                    'seo_description' => $row['seo_description'] ?? null,
                    'seo_keywords' => $row['seo_keywords'] ?? null,
                    'focus_keyword' => $row['focus_keyword'] ?? null,
                    'canonical_url' => $row['canonical_url'] ?? null,
                    'robots' => $row['robots'] ?? 'index,follow',
                    'og_title' => $row['og_title'] ?? null,
                    'og_description' => $row['og_description'] ?? null,
                    'og_image' => $row['og_image'] ?? null,
                    'twitter_card' => $row['twitter_card'] ?? 'summary_large_image',
                    'schema_json' => $row['schema_json'] ?? null,
                    'updated_by' => auth('admin')->id(),
                ]);
                $counts['pages']++;
            }

            foreach ((array) ($payload['menus'] ?? []) as $row) {
                if (empty($row['key'])) {
                    continue;
                }

                Menu::query()->updateOrCreate(['key' => $row['key']], [
                    'name' => $row['name'] ?? $row['key'],
                    'location' => $row['location'] ?? 'header',
                    'items' => $row['items'] ?? [],
                    'is_active' => (bool) ($row['is_active'] ?? true),
                ]);
                $counts['menus']++;
            }

            foreach ((array) ($payload['redirects'] ?? []) as $row) {
                $from = trim((string) ($row['from_path'] ?? ''), '/');
                if ($from === '' || empty($row['to_path'])) {
                    continue;
                }

                Redirect::query()->updateOrCreate(['from_path' => $from], [
                    'to_path' => (string) $row['to_path'],
                    'status_code' => in_array((int) ($row['status_code'] ?? 301), [301, 302, 307, 308], true)
                        ? (int) $row['status_code'] : 301,
                    'is_active' => (bool) ($row['is_active'] ?? true),
                    'note' => $row['note'] ?? null,
                ]);
                $counts['redirects']++;
            }

            foreach ((array) ($payload['email_templates'] ?? []) as $row) {
                if (empty($row['key']) || ! isset($row['subject'], $row['body'])) {
                    continue;
                }

                EmailTemplate::query()->updateOrCreate(['key' => $row['key']], [
                    'name' => $row['name'] ?? $row['key'],
                    'category' => $row['category'] ?? 'account',
                    'locale' => $row['locale'] ?? 'en',
                    'description' => $row['description'] ?? null,
                    'subject' => $row['subject'],
                    'body' => $row['body'],
                    'variables' => $row['variables'] ?? [],
                    'is_enabled' => (bool) ($row['is_enabled'] ?? true),
                    'is_system' => (bool) ($row['is_system'] ?? false),
                    'updated_by' => auth('admin')->id(),
                ]);
                $counts['email_templates']++;
            }
        });

        Settings::flush();
        PageRepository::flush();

        return $counts;
    }

    /**
     * Return the database as a downloadable file. SQLite installations stream the
     * actual database; MySQL/MariaDB installations get a portable SQL dump.
     *
     * @return array{filename: string, contents: string, mime: string}
     */
    public static function exportDatabase(): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if ($driver === 'sqlite') {
            $path = $connection->getDatabaseName();

            if ($path === ':memory:' || ! is_file($path)) {
                throw new RuntimeException('The SQLite database file is not available on disk.');
            }

            return [
                'filename' => 'mira-database-'.now()->format('Y-m-d-His').'.sqlite',
                'contents' => (string) file_get_contents($path),
                'mime' => 'application/vnd.sqlite3',
            ];
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return [
                'filename' => 'mira-database-'.now()->format('Y-m-d-His').'.sql',
                'contents' => static::mysqlDump($connection),
                'mime' => 'application/sql',
            ];
        }

        throw new RuntimeException('Database downloads support SQLite and MySQL/MariaDB. Use your hosting panel for this driver.');
    }

    /**
     * Persist a database backup in storage/app/backups and prune old copies.
     */
    public static function writeDatabaseBackup(): string
    {
        $directory = static::backupDirectory();
        File::ensureDirectoryExists($directory);

        $export = static::exportDatabase();
        $path = $directory.DIRECTORY_SEPARATOR.$export['filename'];

        File::put($path, $export['contents']);
        static::pruneDatabaseBackups();

        return $path;
    }

    public static function backupDirectory(): string
    {
        return storage_path('app'.DIRECTORY_SEPARATOR.'backups');
    }

    /**
     * @return array<int, array{name: string, size: int, modified: int}>
     */
    public static function storedBackups(): array
    {
        $directory = static::backupDirectory();

        if (! File::isDirectory($directory)) {
            return [];
        }

        return collect(File::files($directory))
            ->filter(fn ($file) => preg_match('/^mira-(?:database|config)-.*\.(?:sqlite|sql|json)$/', $file->getFilename()) === 1)
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->map(fn ($file) => [
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'modified' => $file->getMTime(),
            ])
            ->values()
            ->all();
    }

    public static function pruneDatabaseBackups(): int
    {
        $days = max(1, (int) mira_setting('backup.retention_days', 7));
        $cutoff = now()->subDays($days)->getTimestamp();
        $deleted = 0;

        foreach (File::glob(static::backupDirectory().DIRECTORY_SEPARATOR.'mira-database-*') ?: [] as $path) {
            if (is_file($path) && filemtime($path) < $cutoff) {
                File::delete($path);
                $deleted++;
            }
        }

        return $deleted;
    }

    protected static function mysqlDump($connection): string
    {
        $pdo = $connection->getPdo();
        $database = $connection->getDatabaseName();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);

        $sql = "-- Mira database backup\n";
        $sql .= '-- Generated '.now()->toIso8601String()."\n";
        $sql .= '-- Database: '.$database."\n\n";
        $sql .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tables as $table) {
            $quotedTable = '`'.str_replace('`', '``', $table).'`';
            $create = $pdo->query('SHOW CREATE TABLE '.$quotedTable)->fetch(\PDO::FETCH_NUM);

            $sql .= 'DROP TABLE IF EXISTS '.$quotedTable.";\n";
            $sql .= ($create[1] ?? '').";\n\n";

            $rows = $pdo->query('SELECT * FROM '.$quotedTable)->fetchAll(\PDO::FETCH_ASSOC);

            if ($rows === []) {
                continue;
            }

            $columns = array_map(fn ($column) => '`'.str_replace('`', '``', $column).'`', array_keys($rows[0]));
            $columnList = implode(', ', $columns);

            foreach (array_chunk($rows, 250) as $chunk) {
                $values = [];

                foreach ($chunk as $row) {
                    $cells = [];
                    foreach ($row as $value) {
                        if ($value === null) {
                            $cells[] = 'NULL';
                        } elseif (is_int($value) || is_float($value)) {
                            $cells[] = (string) $value;
                        } else {
                            $cells[] = $pdo->quote((string) $value);
                        }
                    }
                    $values[] = '('.implode(', ', $cells).')';
                }

                $sql .= 'INSERT INTO '.$quotedTable.' ('.$columnList.') VALUES '.implode(",\n", $values).";\n";
            }

            $sql .= "\n";
        }

        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        return $sql;
    }
}
