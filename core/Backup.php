<?php
declare(strict_types=1);

namespace Lite;

/** Consistent database copies while the site runs, and a check that course files still exist. */
final class Backup
{
    /** @return string path of <data>/backup/lite-YYYYmmdd-HHMM.sqlite.gz */
    public static function database(): string
    {
        $dir = App::dataDir() . '/backup';
        is_dir($dir) || mkdir($dir, 0700, true);
        $tmp = "$dir/tmp-" . bin2hex(random_bytes(4)) . '.sqlite';
        App::db()->run('VACUUM INTO ?', [$tmp]);
        try {
            $ok = (new \PDO("sqlite:$tmp"))->query('PRAGMA quick_check')->fetchColumn();
            if ($ok !== 'ok') {
                throw new \RuntimeException('Backup check failed: ' . $ok);
            }
            $out = "$dir/lite-" . when(time(), 'Ymd-Hi') . '.sqlite.gz';
            $in = fopen($tmp, 'rb');
            $gz = gzopen($out, 'wb6');
            while (!feof($in)) {
                gzwrite($gz, (string)fread($in, 1 << 18));
            }
            fclose($in);
            gzclose($gz);
            chmod($out, 0600);
            return $out;
        } finally {
            @unlink($tmp);
        }
    }

    /** Daily copy: keeps 14 days. Also counts missing files for the System page. */
    public static function nightly(): void
    {
        self::database();
        $all = glob(App::dataDir() . '/backup/lite-*.sqlite.gz') ?: [];
        rsort($all);
        foreach (array_slice($all, 14) as $f) {
            unlink($f);
        }
        App::setSetting('core.missing_files', count(self::missingFiles()));
    }

    /** @return list<int> media ids whose entry file is gone (some hosts "clean" files at night) */
    public static function missingFiles(): array
    {
        $out = [];
        foreach (App::db()->all('SELECT id, entry FROM media') as $m) {
            if (!is_file(Media::dir((int)$m['id']) . '/' . $m['entry'])) {
                $out[] = (int)$m['id'];
            }
        }
        return $out;
    }
}
