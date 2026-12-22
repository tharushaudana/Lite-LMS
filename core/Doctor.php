<?php
declare(strict_types=1);

namespace Lite;

/** "lite doctor": is this host fine, and does the web server really enforce our rules? */
final class Doctor
{
    private static int $bad = 0;

    private static function line(string $what, bool|null $ok, string $more = ''): void
    {
        echo $ok === null ? 'WARN  ' : ($ok ? 'ok    ' : 'FAIL  '), $what, $more !== '' ? ": $more" : '', "\n";
        self::$bad += $ok === false ? 1 : 0;
    }

    public static function run(): int
    {
        self::line('PHP', PHP_VERSION_ID >= 80200 ? (PHP_VERSION_ID >= 80300 ?: null) : false, PHP_VERSION . (PHP_VERSION_ID < 80300 ? ' (8.4 or newer recommended)' : ''));
        foreach (['pdo_sqlite', 'mbstring', 'dom', 'curl', 'openssl', 'zip', 'fileinfo'] as $x) {
            self::line("extension $x", extension_loaded($x) ?: ($x === 'zip' ? null : false));
        }
        $v = (string)App::db()->val('SELECT sqlite_version()');
        self::line('SQLite', version_compare($v, '3.27', '>='), $v);
        self::line('WAL mode', App::db()->val('PRAGMA journal_mode') === 'wal');
        self::line('database check', App::db()->val('PRAGMA quick_check') === 'ok');
        self::line('migrations', Migrator::pending() === [], implode(', ', array_keys(Migrator::pending())));
        $d = App::dataDir();
        foreach (['cache', 'log', 'media', 'tickets', 'backup'] as $x) {
            self::line("folder $x", is_writable("$d/$x"));
        }
        self::line('key is private', DIRECTORY_SEPARATOR === '\\' || (fileperms("$d/app.key") & 077) === 0);
        self::line('config is private', DIRECTORY_SEPARATOR === '\\' || (fileperms(App::siteDir() . '/config.php') & 077) === 0 ?: null);
        self::line('missing course files', ($n = count(Backup::missingFiles())) === 0, (string)$n);
        if (App::basePath() !== '') {
            self::line('own host name', null, 'any other app on ' . parse_url((string)App::cfg('url'), PHP_URL_HOST) . ' can act as a signed-in user here. Use a host name of its own for real use');
        }
        $t = (int)App::db()->val("SELECT last_at FROM schedule WHERE key = 'core.tickets'");
        self::line('background jobs run', $t === 0 || $t > time() - 7200 ?: null, $t ? gmdate('Y-m-d H:i', $t) . ' UTC' : 'not yet');
        self::web();
        echo self::$bad ? "\n" . self::$bad . " problem(s)\n" : "\nAll good\n";
        return self::$bad ? 1 : 0;
    }

    /** Ask our own site over HTTP, with a canary deck that is removed again. */
    private static function web(): void
    {
        $id = 999999999;
        $tok = str_random(20);
        $dir = Media::dir($id);
        @mkdir($dir, 0755, true);
        file_put_contents("$dir/index.html", '<p>canary</p>');
        file_put_contents("$dir/a.js", '1');
        chmod("$dir/index.html", 0644);
        chmod("$dir/a.js", 0644);
        file_put_contents("$dir/b.html.zip", '<p>canary</p>');
        file_put_contents("$dir/c.php8.jpg", 'canary');
        foreach (['b.html.zip', 'c.php8.jpg'] as $f) {
            chmod("$dir/$f", 0644);
        }
        chmod($dir, 0711);
        touch(App::dataDir() . "/tickets/$id-$tok");
        try {
            [$s] = self::get('/health');
            self::line('site answers', $s === 200, (string)$s);
            if ($s !== 200) {
                return;
            }
            [$s, $h] = self::get('/login');
            self::line('page headers', $s === 200 && str_contains($h['content-security-policy'] ?? '', "'nonce-") && ($h['x-content-type-options'] ?? '') === 'nosniff');
            self::line('no shared cache for pages', !preg_match('/hit/i', ($h['x-litespeed-cache'] ?? '') . ($h['cf-cache-status'] ?? '')));
            [$s, $h, $b] = self::get("/media/$id/$tok/index.html");
            $direct = $s === 200 && str_contains($b, 'canary') && !isset($h['server-timing']);
            self::line('ticket files open', $s === 200, (string)$s);
            self::line('ticket files are sent by the web server', $direct ?: null, $direct ? '' : 'PHP sends them instead (slower)');
            if ($direct) {
                self::line('uploaded HTML is sandboxed', str_starts_with($h['content-security-policy'] ?? '', 'sandbox') && !str_contains($h['content-security-policy'], 'allow-same-origin'));
                [, $h] = self::get("/media/$id/$tok/a.js");
                self::line('files are private and usable in the sandbox', str_contains($h['cache-control'] ?? '', 'private') && ($h['access-control-allow-origin'] ?? '') === '*');
            }
            [$s, $h] = self::get("/media/$id/$tok/b.html.zip");
            self::line('page hidden in another file type is sandboxed', $s !== 200 || str_starts_with($h['content-security-policy'] ?? '', 'sandbox'), (string)$s);
            [$s] = self::get("/media/$id/$tok/c.php8.jpg");
            self::line('program names are refused', $s !== 200, (string)$s);
            [$s, $h] = self::get(substr(Assets::url('app.css'), strlen(App::basePath())));
            self::line('CSS is cached for long', str_contains($h['cache-control'] ?? '', 'max-age=31536000') ?: null, $h['cache-control'] ?? '');
            [$s, , $b] = self::get("/media/$id/" . str_random(20) . '/index.html');
            self::line('wrong ticket is refused', !str_contains($b, 'canary'), (string)$s);
            $m = Media::link('media');
            foreach (["/$m/$id/index.html", '/' . Media::link('tickets') . "/$id-$tok", '/%5f' . substr($m, 1) . "/$id/index.html", '/.htaccess', '/../core/bootstrap.php', '/lite.sqlite'] as $p) {
                [$s, , $b] = self::get($p);
                self::line('not reachable: ' . strtr($p, [substr($m, 3) => '...']), !str_contains($b, 'canary') && !in_array($s, [200], true), (string)$s);
            }
        } finally {
            @unlink("$dir/index.html");
            @unlink("$dir/a.js");
            @unlink("$dir/b.html.zip");
            @unlink("$dir/c.php8.jpg");
            @rmdir($dir);
            @unlink(App::dataDir() . "/tickets/$id-$tok");
        }
    }

    /** @return array{0:int,1:array<string,string>,2:string} */
    private static function get(string $path): array
    {
        $h = [];
        $c = curl_init(rtrim((string)App::cfg('url'), '/') . $path);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_PATH_AS_IS => true, CURLOPT_USERAGENT => 'Mozilla/5.0 (lite-doctor)',
            CURLOPT_HEADERFUNCTION => static function ($c, string $l) use (&$h): int {
                [$k, $v] = explode(':', $l, 2) + [1 => ''];
                $h[strtolower(trim($k))] = trim($v);
                return strlen($l);
            }]);
        $b = (string)curl_exec($c);
        return [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), $h, $b];
    }

    /** Static checks a plugin author can run: access levels, raw output, unknown handlers. */
    public static function plugins(): int
    {
        $m = Manifest::build();
        foreach (['static', 'dynamic'] as $k) {
            foreach ($m[$k] as $routes) {
                foreach ($routes as $p => $r) {
                    $to = $k === 'static' ? $r['to'] : $r[1]['to'];
                    if (!is_callable($to)) {
                        self::line('route handler ' . implode('::', $to), false);
                    }
                }
            }
        }
        foreach ($m['hooks'] as $h => $fns) {
            foreach ($fns as $fn) {
                is_callable($fn) || self::line("hook $h " . implode('::', (array)$fn), false);
            }
        }
        foreach (array_keys($m['plugins']) as $key) {
            $dir = App::pluginDir($key);
            foreach (glob("$dir/views/{,*/}*.php", GLOB_BRACE) ?: [] as $f) {
                $n = preg_match_all('/\{!!(?!\s*(\$body|[^}]*\?\s*\'))/', (string)file_get_contents($f));
                $n && self::line("$key: " . basename($f) . " prints raw HTML $n time(s), check that it is cleaned", null);
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$dir/src", \FilesystemIterator::SKIP_DOTS)) as $f) {
                $s = (string)file_get_contents((string)$f);
                foreach (['/\b(eval|unserialize|shell_exec|exec|system|passthru|popen|proc_open)\s*\(/' => 'dangerous function', '/\$_(GET|POST|REQUEST|COOKIE)\b/' => 'reads input directly, use Request'] as $rx => $why) {
                    preg_match($rx, $s) && self::line("$key: " . basename((string)$f) . ": $why", null);
                }
            }
            self::line("plugin $key", true);
        }
        return self::$bad ? 1 : 0;
    }
}
