<?php
declare(strict_types=1);

namespace Lite;

/** Collects core and plugin definitions into one array (cached by App::manifest()). */
final class Manifest
{
    public const LEVELS = ['none', 'public', 'user', 'organiser', 'admin'];

    public static function build(): array
    {
        $m = ['plugins' => [], 'static' => [], 'dynamic' => [], 'hooks' => [], 'nav' => [], 'tabs' => [], 'jobs' => [], 'settings' => []];
        self::add($m, 'core', require LITE_ROOT . '/core/routes.php');
        foreach (array_keys((array)App::cfg('plugins', [])) as $key) {
            // A broken or missing plugin is left out with a warning; the site keeps running.
            $dir = App::pluginDir($key);
            if ($dir === null) {
                Log::write('WARN', "Plugin '$key' is in config.php but its folder was not found: left out");
                continue;
            }
            try {
                $p = require $dir . '/plugin.php';
            } catch (\Throwable $e) {
                Log::error($e, "plugin $key left out");
                continue;
            }
            foreach ($p['needs'] ?? [] as $n) {
                if (App::pluginDir($n) === null) {
                    Log::write('WARN', "Plugin '$key' needs plugin '$n': left out");
                    continue 2;
                }
            }
            if (version_compare(LITE_VERSION, $p['requires'] ?? '1.0', '<')) {
                Log::write('WARN', "Plugin '$key' needs Lite-LMS {$p['requires']}: left out");
                continue;
            }
            $m['plugins'][$key] = ['title' => $p['title'], 'version' => $p['version'], 'about' => $p['about'] ?? ''];
            self::add($m, $key, $p);
        }
        usort($m['nav'], static fn($a, $b) => $a['order'] <=> $b['order']);
        uasort($m['tabs'], static fn($a, $b) => $a['order'] <=> $b['order']);
        return $m;
    }

    private static function add(array &$m, string $key, array $p): void
    {
        foreach ($p['routes'] ?? [] as $r) {
            [$methods, $path, $to, $auth] = $r + [3 => ''];
            if (!in_array($auth, self::LEVELS, true)) {
                throw new \LogicException("Route $path needs an access level");
            }
            $route = ['to' => $to, 'auth' => $auth] + ($r[4] ?? []);
            foreach (explode('|', $methods) as $method) {
                if (!str_contains($path, '{')) {
                    $m['static'][$method][$path] = $route;
                    continue;
                }
                // {id} = digits, {name:regex} = that pattern
                $rx = preg_replace_callback('/\{(\w+)(?::((?:[^{}]|\{[^{}]*\})+))?\}|([^{]+)/',
                    static fn(array $x): string => isset($x[3]) ? preg_quote($x[3], '#') : "(?<$x[1]>" . (($x[2] ?? '') ?: '\d{1,18}') . ')', $path);
                $m['dynamic'][$method][] = ["#^$rx$#D", $route];
            }
        }
        foreach ($p['hooks'] ?? [] as $hook => $fns) {
            foreach (is_string($fns[0]) ? [$fns] : $fns as $fn) {
                $m['hooks'][$hook][] = $fn;
            }
        }
        foreach ($p['nav'] ?? [] as $n) {
            $m['nav'][] = $n + ['order' => 50, 'role' => 'user', 'mobile' => false];
        }
        foreach ($p['tabs'] ?? [] as $n) {
            $m['tabs'][$n['key']] = $n + ['order' => 50];
        }
        foreach ($p['jobs'] ?? [] as $n) {
            $m['jobs'][$n['key']] = $n;
        }
        foreach ($p['settings'] ?? [] as $s) {
            $m['settings']["$key.{$s['key']}"] = $s + ['type' => 'text', 'default' => null, 'plugin' => $key];
        }
    }

    /** Strings of a language: core, then plugins (prefixed with the plugin key), then the site's own overrides. */
    public static function strings(string $l): array
    {
        $s = is_file($f = LITE_ROOT . "/lang/$l.php") ? require $f : [];
        foreach (array_keys((array)App::cfg('plugins', [])) as $key) {
            $dir = App::pluginDir($key);
            if ($dir !== null && is_file($f = "$dir/lang/$l.php")) {
                foreach (require $f as $k => $v) {
                    // Names of history actions: the log page asks for "log.<action>", and a plugin's actions start with its key.
                    $s[str_starts_with($k, 'log.') ? "log.$key." . substr($k, 4) : "$key.$k"] = $v;
                }
            }
        }
        return (is_file($f = App::siteDir() . "/lang/$l.php") ? require $f : []) + $s;
    }
}
