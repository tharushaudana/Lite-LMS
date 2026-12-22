<?php
declare(strict_types=1);

namespace Lite;

/**
 * Builds one CSS and one JS file from core + plugins + site brand into public/_build with a content hash in the name.
 * "lite build" runs it on deploy; in debug mode it runs when a source file is newer.
 */
final class Assets
{
    private static ?array $map = null;

    public static function url(string $name): string
    {
        self::$map ??= self::load();
        return App::basePath() . '/_build/' . (self::$map[$name] ?? 'missing');
    }

    public static function has(string $name): bool
    {
        self::$map ??= self::load();
        return isset(self::$map[$name]);
    }

    private static function load(): array
    {
        $file = App::cacheDir() . '/assets.php';
        if (is_file($file)) {
            if (!App::cfg('debug')) {
                return require $file;
            }
            $newest = max(array_map('filemtime', [...self::sources('css'), ...self::sources('js'), App::siteDir() . '/config.php', __FILE__]));
            if (filemtime($file) >= $newest) {
                return require $file;
            }
        }
        return self::build();
    }

    /** @return list<string> */
    private static function sources(string $type): array
    {
        $f = glob(LITE_ROOT . "/assets/$type/*.$type") ?: [];
        foreach (array_keys((array)App::cfg('plugins', [])) as $key) {
            if ($d = App::pluginDir($key)) {
                array_push($f, ...(glob("$d/assets/*.$type") ?: []));
            }
        }
        return [...$f, ...(glob(App::siteDir() . "/brand/*.$type") ?: [])];
    }

    public static function build(): array
    {
        $out = LITE_ROOT . '/public/_build';
        if (!is_dir($out)) {
            mkdir($out, 0755, true);
        }
        $map = [];
        $put = static function (string $name, string $data) use (&$map, $out): void {
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $file = pathinfo($name, PATHINFO_FILENAME) . '-' . substr(hash('sha256', $data), 0, 10) . ".$ext";
            if (!is_file("$out/$file")) {
                write_atomic("$out/$file", $data, 0644);
            }
            $map[$name] = $file;
        };
        foreach (glob(LITE_ROOT . '/assets/font/*.woff2') ?: [] as $f) {
            $put(basename($f), (string)file_get_contents($f));
        }
        foreach (glob(App::siteDir() . '/brand/*.{png,svg,jpg,webp,ico,woff2}', GLOB_BRACE) ?: [] as $f) {
            $put(basename($f), (string)file_get_contents($f));
        }
        $css = '';
        foreach (self::sources('css') as $f) {
            $css .= file_get_contents($f) . "\n";
        }
        $css = (string)preg_replace_callback('/asset\(([\w.-]+)\)/', static fn($m) => 'url(' . ($map[$m[1]] ?? 'missing') . ')', $css . self::theme());
        $put('app.css', self::minify($css));
        $js = '';
        foreach (self::sources('js') as $f) {
            $js .= "{\n" . file_get_contents($f) . "\n}\n"; // each file in its own scope
        }
        $put('app.js', $js);
        $base = App::basePath();
        $skip = ['selector_matches' => '[rel~=nofollow],[target],[download]'];
        $safe = [['href_matches' => "$base/*"], ['not' => ['href_matches' => ["$base/media/*", "$base/_build/*"]]], ['not' => $skip]];
        $rules = ['prefetch' => [
            ['where' => ['and' => [...$safe, ['selector_matches' => '.nav a,.tabbar a,[data-likely]']]], 'eagerness' => 'moderate'],
            ['where' => ['and' => $safe], 'eagerness' => 'conservative'],
        ]];
        $put('speculation.rules', (string)json_encode($rules, JSON_UNESCAPED_SLASHES));
        write_atomic(App::cacheDir() . '/assets.php', '<?php return ' . var_export($map, true) . ';');
        return self::$map = $map;
    }

    /** Colours from config "theme" become CSS variables. */
    private static function theme(): string
    {
        $css = '';
        foreach (['light', 'dark'] as $mode) {
            $vars = '';
            foreach ((array)App::cfg("theme.$mode", []) as $k => $v) {
                if (preg_match('/^[a-z0-9-]+$/', (string)$k) && preg_match('/^[#a-z0-9(),.%\s\/-]+$/i', (string)$v)) {
                    $vars .= "--$k:$v;";
                }
            }
            if ($vars !== '') {
                $css .= $mode === 'light' ? ":root{{$vars}}" : ":root[data-mode=dark]{{$vars}}@media(prefers-color-scheme:dark){:root[data-mode=auto]{{$vars}}}";
            }
        }
        return $css;
    }

    private static function minify(string $c): string
    {
        $c = (string)preg_replace('#/\*.*?\*/#s', '', $c);
        $c = (string)preg_replace('/\s+/', ' ', $c);
        return trim((string)preg_replace('/\s*([{};,])\s*/', '$1', $c));
    }
}
