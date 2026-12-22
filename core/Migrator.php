<?php
declare(strict_types=1);

namespace Lite;

/** Applies migrations/NNN_name.sql of the core and of every enabled plugin, once each, in order. */
final class Migrator
{
    /** @return list<string> applied now */
    public static function run(): array
    {
        $db = App::db();
        $db->pdo()->query('PRAGMA journal_mode=WAL')->fetchAll();
        $db->pdo()->exec('CREATE TABLE IF NOT EXISTS migrations (name TEXT PRIMARY KEY, at INTEGER NOT NULL)');
        $done = [];
        foreach (self::pending() as $name => $file) {
            $db->tx(static function (DB $db) use ($name, $file): void {
                $db->pdo()->exec(self::sql((string)file_get_contents($file)));
                $db->run('INSERT INTO migrations(name, at) VALUES(?, ?)', [$name, time()]);
            });
            $done[] = $name;
        }
        return $done;
    }

    /** STRICT tables need SQLite 3.37; older hosts get the same tables without the type checks. */
    private static function sql(string $sql): string
    {
        return version_compare((string)App::db()->val('SELECT sqlite_version()'), '3.37', '>=') ? $sql
            : (string)preg_replace(['/\)\s*STRICT,\s*WITHOUT ROWID;/', '/\)\s*STRICT;/'], [') WITHOUT ROWID;', ');'], $sql);
    }

    /** @return array<string,string> name => file */
    public static function pending(): array
    {
        $have = array_flip(App::db()->col("SELECT name FROM sqlite_master WHERE name = 'migrations'"))
            ? array_flip(App::db()->col('SELECT name FROM migrations')) : [];
        $dirs = ['core' => LITE_ROOT];
        foreach (array_keys((array)App::cfg('plugins', [])) as $key) {
            $dirs[$key] = App::pluginDir($key);
        }
        $out = [];
        foreach ($dirs as $key => $dir) {
            foreach (glob("$dir/migrations/*.sql") ?: [] as $f) {
                $name = $key . '/' . basename($f, '.sql');
                if (!isset($have[$name])) {
                    $out[$name] = $f;
                }
            }
        }
        return $out;
    }
}
