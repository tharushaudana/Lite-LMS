<?php
declare(strict_types=1);

namespace Lite;

/**
 * Small template engine: Blade-like syntax compiled once to plain PHP (then cached by OPcache).
 *
 *   {{ $x }}      escaped output (always use this)
 *   {!! $x !!}    raw output: only for HTML that came from Html::clean() or another template
 *   {{-- note --}} comment
 *   @if(..) @elseif(..) @else @endif   @foreach(..) @endforeach   @php .. @endphp
 *   @include('partials/x', ['a' => 1])  @slot('course.top', ['course' => $c])  @csrf  @t('key', [..])  @icon('name')
 *
 * Names: 'home' = views/home.php, 'zoom::index' = plugins/zoom/views/index.php. A file with the same name in the
 * site directory (site/views/home.php, site/views/zoom/index.php) wins, so you never edit core templates.
 */
final class View
{
    public static function render(string $name, array $data = []): string
    {
        $__file = self::compiled($name);
        return (static function (array $__d) use ($__file): string {
            extract($__d, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }
            return (string)ob_get_clean();
        })($data);
    }

    /** A full page: the template inside the layout. $opt: title, nav (active nav key), layout, wide. */
    public static function page(string $name, array $data = [], array $opt = []): Response
    {
        $body = self::render($name, $data);
        return new Response(self::render($opt['layout'] ?? 'layout', ['body' => $body, 'opt' => $opt + ['title' => '', 'nav' => '']]));
    }

    private static function source(string $name): string
    {
        [$plugin, $view] = str_contains($name, '::') ? explode('::', $name, 2) : [null, $name];
        if (!preg_match('#^[a-z0-9_/-]+$#i', $view)) {
            throw new \LogicException("Bad view name $name");
        }
        $site = App::siteDir() . '/views/' . ($plugin ? "$plugin/" : '') . $view . '.php';
        if (is_file($site)) {
            return $site;
        }
        $dir = $plugin ? App::pluginDir($plugin) : LITE_ROOT;
        return "$dir/views/$view.php";
    }

    private static function compiled(string $name): string
    {
        $out = App::cacheDir() . '/views/' . strtr($name, ['::' => '--', '/' => '-']) . '.php';
        $debug = (bool)App::cfg('debug');
        if (!$debug && is_file($out)) {
            return $out;
        }
        $src = self::source($name);
        if (!is_file($src)) {
            throw new \LogicException("View not found: $name");
        }
        if (!is_file($out) || max(filemtime($src), filemtime(__FILE__)) > filemtime($out)) {
            write_atomic($out, self::compile((string)file_get_contents($src)));
        }
        return $out;
    }

    public static function compile(string $s): string
    {
        $s = preg_replace('/\{\{--.*?--\}\}/s', '', $s);
        $s = preg_replace('/\{!!\s*(.+?)\s*!!\}/s', '<?= $1 ?>', $s);
        $s = preg_replace('/\{\{\s*(.+?)\s*\}\}/s', '<?= e($1) ?>', $s);
        // Directives with arguments need "(" right after the name; the others stand alone.
        $args = '(?:if|elseif|foreach|include|slot|t|icon)(?=[ \t]*\()';
        $bare = '(?:else|endif|endforeach|csrf|php|endphp)\b';
        $s = preg_replace_callback('/(?<!@)@(' . $args . '|' . $bare . ')(?:(?<=if|elseif|foreach|include|slot|t|icon)[ \t]*(\((?:[^()\'"]++|\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|(?2))*\)))?/s',
            static function (array $m): string {
                $a = $m[2] ?? '';
                return match ($m[1]) {
                    'if' => "<?php if $a: ?>",
                    'elseif' => "<?php elseif $a: ?>",
                    'else' => '<?php else: ?>',
                    'endif' => '<?php endif; ?>',
                    'foreach' => "<?php foreach $a: ?>",
                    'endforeach' => '<?php endforeach; ?>',
                    'include' => "<?= \\Lite\\View::render$a ?>",
                    'slot' => "<?= \\Lite\\App::slot$a ?>",
                    'csrf' => '<?= csrf_field() ?>',
                    't' => "<?= e(t$a) ?>",
                    'icon' => "<?= icon$a ?>",
                    'php' => '<?php ',
                    'endphp' => ' ?>',
                };
            }, $s);
        return "<?php declare(strict_types=1); ?>" . $s;
    }
}
