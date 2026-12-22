<?php
declare(strict_types=1);

namespace Lite;

/**
 * The kernel: configuration, plugins, hooks, routing. Everything is static because one PHP process serves one request.
 *
 * Plugins, routes and hooks are read once and written to <data>/cache/<build>/manifest.php, so a request loads one
 * OPcached array and only the classes it uses.
 */
final class App
{
    private static ?array $cfg = null;
    private static ?array $manifest = null;
    private static ?DB $db = null;
    private static ?array $settings = null;
    /** @var array<string,array<string,string>> */
    private static array $lang = [];
    private static string $locale = '';
    /** @var list<callable> */
    private static array $after = [];
    private static ?\DateTimeZone $tz = null;
    private static ?string $base = null;

    // ---- configuration -------------------------------------------------------------------------------------------

    /** The site directory: config.php, brand, views, lang and plugins of one installation (never in this repo). */
    public static function siteDir(): string
    {
        static $dir = null;
        if ($dir === null) {
            $dir = getenv('LITE_SITE') ?: (is_file(LITE_ROOT . '/site.php') ? require LITE_ROOT . '/site.php' : LITE_ROOT . '/site');
            $dir = rtrim(strtr((string)$dir, '\\', '/'), '/');
        }
        return $dir;
    }

    public static function installed(): bool
    {
        return is_file(self::siteDir() . '/config.php');
    }

    /** cfg('zoom.x') style lookup in site/config.php. */
    public static function cfg(string $key, mixed $default = null): mixed
    {
        self::$cfg ??= (require self::siteDir() . '/config.php') + (require LITE_ROOT . '/config/defaults.php');
        $v = self::$cfg;
        foreach (explode('.', $key) as $k) {
            if (!is_array($v) || !array_key_exists($k, $v)) {
                return $default;
            }
            $v = $v[$k];
        }
        return $v;
    }

    /** Tests and the installer may set the configuration directly. */
    public static function configure(array $cfg): void
    {
        self::$cfg = $cfg + (require LITE_ROOT . '/config/defaults.php');
        self::$manifest = self::$db = self::$settings = self::$tz = self::$base = null;
    }

    public static function dataDir(): string
    {
        return rtrim(strtr((string)self::cfg('data'), '\\', '/'), '/');
    }

    /** Changes on every deploy, so old compiled files are never used with new code. */
    public static function build(): string
    {
        static $b = null;
        return $b ??= is_file(LITE_ROOT . '/build.txt') ? trim((string)file_get_contents(LITE_ROOT . '/build.txt')) : 'dev';
    }

    public static function cacheDir(): string
    {
        return self::dataDir() . '/cache/' . self::build();
    }

    public static function basePath(): string
    {
        return self::$base ??= rtrim((string)parse_url((string)self::cfg('url'), PHP_URL_PATH), '/');
    }

    public static function https(): bool
    {
        return str_starts_with((string)self::cfg('url'), 'https://');
    }

    public static function tz(): \DateTimeZone
    {
        return self::$tz ??= new \DateTimeZone((string)self::cfg('timezone', 'UTC'));
    }

    /** Secret of this installation (signing), created by "lite install" in <data>/app.key. */
    public static function key(): string
    {
        static $k = null;
        return $k ??= (string)file_get_contents(self::dataDir() . '/app.key');
    }

    public static function hmac(string $data): string
    {
        return hash_hmac('sha256', $data, self::key());
    }

    public static function db(): DB
    {
        return self::$db ??= new DB(self::dataDir() . '/lite.sqlite', (bool)self::cfg('debug'));
    }

    // ---- settings ------------------------------------------------------------------------------------------------

    /**
     * A setting: the value saved in the admin page, else site config ("plugins.<plugin>.<key>" or "settings.<key>"),
     * else the default in the plugin manifest.
     */
    public static function setting(string $key, mixed $default = null): mixed
    {
        self::$settings ??= self::db()->map('SELECT key, value FROM settings');
        if (array_key_exists($key, self::$settings)) {
            return json_decode((string)self::$settings[$key], true);
        }
        [$a, $b] = explode('.', $key, 2) + [1 => ''];
        $v = $b !== '' ? self::cfg("plugins.$a.$b") : self::cfg("settings.$a");
        return $v ?? self::manifest()['settings'][$key]['default'] ?? $default;
    }

    public static function setSetting(string $key, mixed $value): void
    {
        self::db()->run('INSERT INTO settings(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
            [$key, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        self::$settings = null;
    }

    // ---- plugins and hooks ---------------------------------------------------------------------------------------

    /** Folder of an enabled plugin; the site's own plugins win over the bundled ones. */
    public static function pluginDir(string $key): ?string
    {
        if (!preg_match('/^[a-z][a-z0-9-]*$/', $key) || !array_key_exists($key, (array)self::cfg('plugins', []))) {
            return null;
        }
        foreach ([self::siteDir() . '/plugins/', LITE_ROOT . '/plugins/'] as $d) {
            if (is_file($d . $key . '/plugin.php')) {
                return $d . $key;
            }
        }
        return null;
    }

    public static function manifest(): array
    {
        if (self::$manifest !== null) {
            return self::$manifest;
        }
        $file = self::cacheDir() . '/manifest.php';
        if (!self::cfg('debug') && is_file($file)) {
            return self::$manifest = require $file;
        }
        $m = Manifest::build();
        if (!self::cfg('debug')) {
            write_atomic($file, '<?php return ' . var_export($m, true) . ';');
        }
        return self::$manifest = $m;
    }

    /** Tell plugins that something happened. A failing listener is logged and never breaks the action. */
    public static function fire(string $hook, mixed ...$args): void
    {
        foreach (self::manifest()['hooks'][$hook] ?? [] as $fn) {
            try {
                $fn(...$args);
            } catch (\Throwable $e) {
                Log::error($e, "hook $hook");
            }
        }
    }

    /** Let plugins change a value: each listener gets (value, ...args) and returns the new value. */
    public static function filter(string $hook, mixed $value, mixed ...$args): mixed
    {
        foreach (self::manifest()['hooks'][$hook] ?? [] as $fn) {
            try {
                $value = $fn($value, ...$args);
            } catch (\Throwable $e) {
                Log::error($e, "filter $hook");
            }
        }
        return $value;
    }

    /** HTML from plugins for a named place in a template. Listeners get $data and return safe HTML (View::render). */
    public static function slot(string $name, array $data = []): string
    {
        $out = '';
        foreach (self::manifest()['hooks']["slot:$name"] ?? [] as $fn) {
            try {
                $out .= (string)$fn($data);
            } catch (\Throwable $e) {
                Log::error($e, "slot $name");
            }
        }
        return $out;
    }

    // ---- language ------------------------------------------------------------------------------------------------

    public static function locale(): string
    {
        if (self::$locale === '') {
            $l = Auth::user()['lang'] ?? ($_COOKIE[Auth::cookieName('l')] ?? '');
            self::$locale = is_string($l) && isset(self::cfg('langs')[$l]) ? $l : (string)self::cfg('lang', 'en');
        }
        return self::$locale;
    }

    public static function setLocale(string $l): void
    {
        self::$locale = $l;
    }

    public static function lang(string $key): string
    {
        $l = self::locale();
        return self::strings($l)[$key] ?? self::strings('en')[$key] ?? $key;
    }

    private static function strings(string $l): array
    {
        if (isset(self::$lang[$l])) {
            return self::$lang[$l];
        }
        $file = self::cacheDir() . "/lang-$l.php";
        if (!self::cfg('debug') && is_file($file)) {
            return self::$lang[$l] = require $file;
        }
        $s = Manifest::strings($l);
        if (!self::cfg('debug')) {
            write_atomic($file, '<?php return ' . var_export($s, true) . ';');
        }
        return self::$lang[$l] = $s;
    }

    // ---- request -------------------------------------------------------------------------------------------------

    /** Run $fn after the response has gone out (slow or unimportant work: last seen, audit, sync). */
    public static function after(callable $fn): void
    {
        self::$after[] = $fn;
    }

    public static function run(): void
    {
        ini_set('display_errors', '0');
        date_default_timezone_set('UTC');
        $req = Request::capture();
        $res = self::handle($req);
        if ($res->status === 200 && $req->method !== 'POST' && self::cfg('debug')) {
            $res->header('Server-Timing', sprintf('app;dur=%.1f, db;dur=%.1f;desc="%d queries"',
                (hrtime(true) - LITE_START) / 1e6, self::db()->ms, self::db()->queries));
        }
        $res->send($req->method === 'HEAD');
        self::finish($req);
    }

    public static function handle(Request $req): Response
    {
        try {
            return self::dispatch($req);
        } catch (HttpError $e) {
            return self::errorPage($req, $e->status, $e->getMessage());
        } catch (\Throwable $e) {
            $ref = Log::error($e, $req->method . ' ' . Log::path($req->path));
            return self::errorPage($req, 500, '', $ref);
        }
    }

    private static function finish(Request $req): void
    {
        $detached = false;
        if (function_exists('litespeed_finish_request')) {
            $detached = \litespeed_finish_request();
        } elseif (function_exists('fastcgi_finish_request')) {
            $detached = \fastcgi_finish_request();
        }
        Log::slow($req, (hrtime(true) - LITE_START) / 1e6);
        foreach (self::$after as $fn) {
            try {
                $fn();
            } catch (\Throwable $e) {
                Log::error($e, 'after response');
            }
        }
        if ($detached) {
            Jobs::piggyback();
        }
    }

    private static function dispatch(Request $req): Response
    {
        $route = Router::match($req);
        $need = $route['auth'];
        $user = null;
        if ($need !== 'none') { // "none" = webhooks and health: no session lookup at all
            $user = Auth::user();
        }
        if (!in_array($req->method, ['GET', 'HEAD'], true) && ($route['csrf'] ?? true)) {
            Csrf::check($req);
        }
        if (in_array($need, ['user', 'organiser', 'admin'], true)) {
            if ($user === null) {
                if ($req->wantsJson() || $req->isPost()) {
                    throw new HttpError(401, t('error.signed_out'));
                }
                $to = $req->path . ($req->query ? '?' . http_build_query($req->query) : '');
                return Response::redirect('/login' . ($to !== '/' ? '?to=' . rawurlencode($to) : ''));
            }
            if (!Auth::atLeast($need)) {
                throw new HttpError(403);
            }
            if ($user['must_change_password'] && !($route['allow_temp_password'] ?? false)) {
                return Response::redirect('/account/password' . ($req->isPost() || $req->path === '/' ? '' : '?to=' . rawurlencode($req->path)));
            }
        }
        [$class, $method] = $route['to'];
        return $class::$method($req);
    }

    private static function errorPage(Request $req, int $status, string $message, string $ref = ''): Response
    {
        if ($req->wantsJson()) {
            return Response::json(['error' => $message ?: t("error.$status")], $status);
        }
        try {
            $res = View::page('error', ['status' => $status, 'message' => $message, 'ref' => $ref],
                ['title' => t("error.$status"), 'layout' => Auth::user() ? 'layout' : 'layout-plain']);
        } catch (\Throwable $e) {
            Log::error($e, 'error page');
            $res = Response::text("Something went wrong. Please try again in a minute.\nReference: $ref");
        }
        $res->status = $status;
        return $res;
    }
}
