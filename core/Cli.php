<?php
declare(strict_types=1);

namespace Lite;

/** Commands of bin/lite. Plugins add theirs under "commands" in plugin.php. */
final class Cli
{
    private const HELP = [
        'install' => 'create folders, key and database; safe to run again',
        'links' => 'print the commands that link the course files into the web root',
        'build' => 'build CSS/JS, .htaccess and caches (run after every change on a live site)',
        'migrate' => 'apply new database migrations (makes a backup first)',
        'cron' => 'run due background jobs (put it in crontab every 5 to 15 minutes)',
        'doctor' => 'check PHP, SQLite, folders, web server rules and headers',
        'user:add <username> <name> <admin|organiser>' => 'create a staff account; prints a temporary password',
        'user:password <username>' => 'set a new temporary password',
        'deck:publish <course code> <title> <folder> [section title]' => 'add or replace a slide deck from a folder with index.html',
        'file:publish <course code> <title> <file> [section title]' => 'add or replace a file',
        'import:moodle <moodle folder> [--dry]' => 'copy users, courses, files and announcements from a Moodle 4/5 site (read only there)',
        'backup' => 'copy the database to <data>/backup',
        'dev:session <username>' => 'print a session cookie for tests (only when debug is on)',
        'plugin:check' => 'check the manifests and templates of enabled plugins',
    ];

    public static function main(array $a): int
    {
        $cmd = array_shift($a) ?? '';
        $plugin = [];
        if (is_file(App::dataDir() . '/app.key')) {
            foreach (array_keys((array)App::cfg('plugins', [])) as $k) {
                if ($d = App::pluginDir($k)) {
                    $plugin += (require "$d/plugin.php")['commands'] ?? [];
                }
            }
        }
        try {
            if (isset($plugin[$cmd])) {
                return (int)($plugin[$cmd]['run'])($a);
            }
            return match ($cmd) {
                'install' => self::install(), 'build' => self::build(), 'links' => self::links(), 'migrate' => self::migrate(), 'cron' => self::cron(),
                'doctor' => Doctor::run(), 'user:add' => self::userAdd($a), 'user:password' => self::userPassword($a),
                'deck:publish' => self::publish('deck', $a), 'file:publish' => self::publish('file', $a), 'import:moodle' => MoodleImport::cli($a),
                'backup' => self::say(basename(Backup::database())), 'plugin:check' => Doctor::plugins(),
                'dev:session' => self::devSession($a),
                default => self::help($plugin),
            };
        } catch (\Throwable $e) {
            fwrite(STDERR, 'Error: ' . $e->getMessage() . (App::cfg('debug') ? "\n$e" : '') . "\n");
            return 1;
        }
    }

    public static function say(string $s): int
    {
        echo $s, "\n";
        return 0;
    }

    private static function help(array $plugin): int
    {
        echo 'Lite-LMS ', LITE_VERSION, "\n\n";
        foreach (self::HELP + array_map(static fn($c) => $c['about'], $plugin) as $k => $v) {
            echo "  php bin/lite $k\n      $v\n";
        }
        return 1;
    }

    private static function install(): int
    {
        $d = App::dataDir();
        foreach (['', '/cache', '/log', '/media', '/tickets', '/banner', '/backup'] as $x) {
            is_dir($d . $x) || mkdir($d . $x, 0700, true);
            chmod($d . $x, in_array($x, ['/media', '/tickets', ''], true) ? 0711 : 0700); // the web server must pass through these three
        }
        if (!is_file("$d/app.key")) {
            file_put_contents("$d/app.key", str_random(32));
            chmod("$d/app.key", 0600);
        }
        // Defence in depth when a web server can reach this folder by mistake.
        file_put_contents("$d/.htaccess", "Require all denied\n");
        file_put_contents("$d/tickets/.htaccess", "Require all denied\n");
        chmod("$d/tickets/.htaccess", 0644);
        chmod("$d/.htaccess", 0644);
        foreach (['media', 'tickets'] as $from) {
            $link = LITE_ROOT . '/public/' . Media::link($from);
            if (!is_link($link) && !is_dir($link) && !(function_exists('symlink') && @symlink("$d/$from", $link))) {
                echo "Create this link by hand (PHP may not): ln -s $d/$from $link\n  Without it files still work, but PHP sends them.\n";
            }
        }
        $done = Migrator::run();
        chmod("$d/lite.sqlite", 0600);
        echo 'Database ready', $done ? ': ' . implode(', ', $done) : ' (no new migrations)', "\n";
        return self::build();
    }

    private static function links(): int
    {
        $q = static fn(string $s): string => "'" . str_replace("'", "'\\''", $s) . "'"; // some hosts turn off escapeshellarg()
        foreach (['media', 'tickets'] as $x) {
            echo 'ln -sfn ', $q(App::dataDir() . "/$x"), ' ', $q(LITE_ROOT . '/public/' . Media::link($x)), "\n";
        }
        return 0;
    }

    private static function migrate(): int
    {
        $p = Migrator::pending();
        if ($p === []) {
            return self::say('No new migrations');
        }
        if (App::db()->val("SELECT 1 FROM sqlite_master WHERE name = 'users'")) {
            echo 'Backup: ', basename(Backup::database()), "\n";
        }
        return self::say('Applied: ' . implode(', ', Migrator::run()));
    }

    private static function build(): int
    {
        // Views and manifests are compiled again on first use; old cache folders go.
        foreach (glob(App::dataDir() . '/cache/*', GLOB_ONLYDIR) ?: [] as $dir) {
            self::rmTree($dir);
        }
        App::manifest();
        $map = Assets::build();
        foreach (glob(App::dataDir() . '/banner/*') ?: [] as $f) {
            $to = LITE_ROOT . '/public/_build/' . basename($f);
            is_file($to) || copy($f, $to);
            chmod($to, 0644);
        }
        write_atomic(LITE_ROOT . '/public/_build/.htaccess', "<IfModule mod_headers.c>\nHeader set Cache-Control \"public, max-age=31536000, immutable\"\n</IfModule>\n", 0644);
        write_atomic(App::dataDir() . '/media/.htaccess', Media::rules(), 0644);
        $ht = strtr((string)file_get_contents(LITE_ROOT . '/config/htaccess.template'), ['{{base}}' => App::basePath(), '{{sandbox}}' => Media::SANDBOX, '{{active}}' => Media::ACTIVE,
            '{{https}}' => self::httpsRule(), '{{media}}' => Media::link('media'), '{{tickets}}' => Media::link('tickets')]);
        $own = App::siteDir() . '/htaccess.txt'; // extra lines of this host, for example the PHP version
        write_atomic(LITE_ROOT . '/public/.htaccess', $ht . (is_file($own) ? "\n# From htaccess.txt of the site folder\n" . file_get_contents($own) : ''), 0644);
        foreach (['cache', 'log'] as $x) {
            is_dir(App::dataDir() . "/$x") || mkdir(App::dataDir() . "/$x", 0700, true);
        }
        return self::say('Built ' . count($map) . ' assets, build ' . App::build());
    }

    /**
     * Send http:// visitors to https://. Only when a proxy in front says that the visitor came over http: without that
     * header we cannot know it, and a wrong guess would be an endless redirect.
     */
    private static function httpsRule(): string
    {
        $host = parse_url((string)App::cfg('url'), PHP_URL_HOST);
        return App::https() && $host ? "RewriteCond %{HTTP:X-Forwarded-Proto} ^http$ [NC]\nRewriteRule ^ https://$host%{REQUEST_URI} [R=301,L]\n" : '';
    }

    private static function rmTree(string $dir): void
    {
        foreach (new \FilesystemIterator($dir) as $f) {
            $f->isDir() && !$f->isLink() ? self::rmTree($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }

    private static function cron(): int
    {
        touch(App::dataDir() . '/cache/last-cron');
        $n = Jobs::work(50.0);
        return $n ? self::say("$n jobs") : 0;
    }

    private static function userAdd(array $a): int
    {
        [$username, $name, $role] = $a + ['', '', ''];
        if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username) || $name === '' || !in_array($role, ['admin', 'organiser'], true)) {
            throw new \InvalidArgumentException('Usage: user:add <username> <name> <admin|organiser>');
        }
        [, $pw] = Users::create(['username' => $username, 'name' => $name, 'role' => $role], 'command line');
        return self::say("Username: $username\nPassword: $pw");
    }

    private static function userPassword(array $a): int
    {
        $id = App::db()->val('SELECT id FROM users WHERE username = ?', [$a[0] ?? '']) ?? throw new \InvalidArgumentException('No such user');
        return self::say('Password: ' . Users::resetPassword((array)Users::find((int)$id), 'command line'));
    }

    private static function devSession(array $a): int
    {
        if (!App::cfg('debug')) {
            throw new \RuntimeException('Only with debug on');
        }
        $u = App::db()->one('SELECT id, role FROM users WHERE username = ? OR student_id = ?', [$a[0] ?? '', $a[0] ?? '']) ?? throw new \InvalidArgumentException('No such user');
        $r = new Response();
        Auth::start($u, $r, 'dev');
        return self::say($r->cookies[0][0] . '=' . $r->cookies[0][1]);
    }

    private static function publish(string $kind, array $a): int
    {
        [$code, $title, $path, $section] = $a + ['', '', '', ''];
        $c = App::db()->one('SELECT id FROM courses WHERE code = ?', [$code]) ?? throw new \InvalidArgumentException('No such course');
        if ($title === '' || ($kind === 'deck' ? !is_file("$path/index.html") : !is_file($path))) {
            throw new \InvalidArgumentException($kind === 'deck' ? 'The folder needs index.html' : 'File not found');
        }
        $old = App::db()->one('SELECT id, media_id, section_id FROM resources WHERE course_id = ? AND title = ? AND kind = ?', [$c['id'], $title, $kind]);
        $sid = App::db()->val('SELECT id FROM sections WHERE course_id = ? AND (? = \'\' OR title = ?) ORDER BY position LIMIT 1', [$c['id'], $section, $section])
            ?? throw new \InvalidArgumentException('No such section');
        if ($kind === 'deck') {
            $media = Media::storeDeck(self::folder($path), (int)$c['id']);
        } else {
            $tmp = tempnam(sys_get_temp_dir(), 'lite');
            copy($path, $tmp);
            $media = Media::storeFile($tmp, basename($path), (int)$c['id']);
        }
        if ($old) {
            App::db()->update('resources', ['media_id' => $media, 'updated_at' => time()], ['id' => $old['id']]);
            $old['media_id'] && Media::delete((int)$old['media_id']);
            return self::say("Replaced \"$title\" (/open/{$old['id']})");
        }
        $id = App::db()->insert('resources', ['course_id' => $c['id'], 'section_id' => $sid, 'kind' => $kind, 'title' => $title, 'media_id' => $media, 'visible' => 0,
            'position' => 1 + (int)App::db()->val('SELECT MAX(position) FROM resources WHERE section_id = ?', [$sid]), 'created_at' => time(), 'updated_at' => time()]);
        return self::say("Added \"$title\" as hidden (/open/$id). Make it visible on the course page.");
    }

    private static function folder(string $path): \Generator
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && !$f->isLink()) {
                yield strtr($it->getSubPathname(), '\\', '/') => static fn(string $to) => copy($f->getPathname(), $to);
            }
        }
    }
}
