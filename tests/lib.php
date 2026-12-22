<?php
// Tiny test helper: a fresh site in the temp folder, requests without a web server, simple checks.
declare(strict_types=1);

use Lite\{App, Auth, DB, Request, Response};

ini_set('zend.assertions', '1');
$GLOBALS['t_dir'] = strtr(sys_get_temp_dir(), '\\', '/') . '/lite-test-' . bin2hex(random_bytes(5));
mkdir($GLOBALS['t_dir'] . '/site', 0700, true);
putenv('LITE_SITE=' . $GLOBALS['t_dir'] . '/site');
require_once dirname(__DIR__) . '/core/bootstrap.php';

/** @param array $cfg extra configuration, e.g. ['plugins' => ['zoom' => []]] */
function site(array $cfg = []): void
{
    $d = $GLOBALS['t_dir'];
    $cfg += ['name' => 'Test', 'footer' => ['owner' => 'Test & Co', 'links' => ['Help' => ['Me' => '/account', 'Out' => 'https://example.com/a', 'Bad' => 'javascript:alert(1)']]], 'url' => 'https://learn.example.com/lms', 'data' => "$d/data", 'debug' => true, 'langs' => ['en' => 'English', 'si' => 'S'],
        'timezone' => 'Asia/Colombo', 'student_id' => 'T{yy}-{n:4}', 'phone' => ['country' => '94', 'national' => '7\d{8}', 'international' => false]];
    file_put_contents("$d/site/config.php", '<?php return ' . var_export($cfg, true) . ';');
    foreach (['cache', 'log', 'media', 'tickets', 'banner', 'backup'] as $x) {
        @mkdir("$d/data/$x", 0700, true);
    }
    file_put_contents("$d/data/app.key", bin2hex(random_bytes(32)));
    App::configure($cfg);
    Lite\Migrator::run();
}

function user(string $role = 'student', array $x = []): array
{
    static $n = 0;
    $n++;
    [$u, $pw] = Lite\Users::create($x + ['username' => "$role$n", 'name' => "Test Person$n", 'role' => $role, 'phone' => $role === 'student' ? sprintf('+9477%07d', $n) : null]);
    App::db()->update('users', ['must_change_password' => 0], ['id' => $u['id']]);
    return Lite\Users::find($u['id']) + ['pw' => $pw];
}

function course(string $code, array $x = []): array
{
    $id = App::db()->insert('courses', $x + ['code' => $code, 'title' => "Course $code", 'created_at' => time(), 'updated_at' => time()]);
    App::db()->insert('sections', ['course_id' => $id, 'title' => 'First']);
    return App::db()->one('SELECT * FROM courses WHERE id = ?', [$id]);
}

/** Sign in (null = visitor) and remember the cookie for call(). */
function as_user(?array $u): void
{
    $_COOKIE = [];
    Auth::actAs(null);
    if ($u) {
        Auth::start($u, new Response());
    }
    fresh();
}

function fresh(): void
{
    (new ReflectionProperty(Auth::class, 'user'))->setValue(null, false);
    (new ReflectionProperty(Auth::class, 'token'))->setValue(null, null);
    (new ReflectionProperty(App::class, 'after'))->setValue(null, []);
}

/** One request through the real kernel. POST gets a valid form token unless $x['raw']. */
function call(string $method, string $path, array $data = [], array $x = []): Response
{
    fresh();
    [$p, $q] = explode('?', $path, 2) + [1 => ''];
    parse_str($q, $query);
    $server = ['REMOTE_ADDR' => $x['ip'] ?? '203.0.113.5', 'HTTP_USER_AGENT' => 'test'] + ($x['server'] ?? []);
    if ($method === 'POST' && empty($x['raw'])) {
        $data['_csrf'] = Lite\Csrf::token();
        $server += ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ORIGIN' => 'https://learn.example.com'];
    }
    $r = new Request($method, $p, $query, $data, $server, $_COOKIE, $x['files'] ?? []);
    if (isset($x['body'])) {
        (new ReflectionProperty(Request::class, 'body'))->setValue($r, $x['body']);
    }
    $q0 = App::db()->queries;
    $res = App::handle($r);
    $GLOBALS['t_queries'] = App::db()->queries - $q0;
    if (empty($x['no_after'])) {
        foreach ((new ReflectionProperty(App::class, 'after'))->getValue() as $fn) {
            $fn();
        }
    }
    return $res;
}

function check(string $what, bool $ok, mixed $got = null): void
{
    static $n = 0;
    if ($ok) {
        $n++;
        $GLOBALS['t_ok'] = $n;
        return;
    }
    $GLOBALS['t_bad'] = ($GLOBALS['t_bad'] ?? 0) + 1;
    echo "FAIL $what", $got === null ? '' : ' (got ' . mb_substr(var_export($got, true), 0, 400) . ')', "\n";
}

register_shutdown_function(static function (): void {
    $bad = $GLOBALS['t_bad'] ?? 0;
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        $bad++;
    }
    echo basename($_SERVER['argv'][0]), ': ', $GLOBALS['t_ok'] ?? 0, ' ok, ', $bad, " failed\n";
    (new ReflectionProperty(App::class, 'db'))->setValue(null, null);
    gc_collect_cycles();
    $rm = static function (string $d) use (&$rm): void {
        foreach (new FilesystemIterator($d) as $f) {
            $f->isDir() && !$f->isLink() ? $rm($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($d);
    };
    $rm($GLOBALS['t_dir']);
    if ($bad) {
        exit(1);
    }
});
