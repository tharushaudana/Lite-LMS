<?php
// Global helpers available in templates and PHP code.
declare(strict_types=1);

use Lite\App;

/** Escape for HTML text and quoted attributes. */
function e(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Translate a key from lang/<lang>.php (plugins: "zoom.join"). {name} placeholders are filled from $a, unescaped. */
function t(string $key, array $a = []): string
{
    $s = App::lang($key);
    if ($a === []) {
        return $s;
    }
    $r = [];
    foreach ($a as $k => $v) {
        $r['{' . $k . '}'] = (string)$v;
    }
    return strtr($s, $r);
}

/** Site path with the base path in front: url('/courses/2', ['tab' => 'x']). */
function url(string $path = '/', array $query = []): string
{
    return App::basePath() . $path . ($query ? '?' . http_build_query($query) : '');
}

/** Absolute URL, for messages that leave the site. */
function full_url(string $path = '/', array $query = []): string
{
    return rtrim((string)App::cfg('url'), '/') . $path . ($query ? '?' . http_build_query($query) : '');
}

/** Only http(s), mailto, tel and site-relative links; anything else becomes "#". */
function safe_url(?string $u): string
{
    $u = trim((string)$u);
    return preg_match('#^(https?://|mailto:|tel:|/(?!/)|\#)#i', $u) ? $u : '#';
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Lite\Csrf::token()) . '">';
}

/** Inline SVG icon from core/icons.php. Decorative: put real text or aria-label next to it. */
function icon(string $name, string $class = ''): string
{
    static $icons = null;
    $icons ??= require LITE_ROOT . '/core/icons.php';
    return '<svg class="icon' . ($class ? ' ' . e($class) : '') . '" viewBox="0 0 24 24" aria-hidden="true">'
        . ($icons[$name] ?? '') . '</svg>';
}

/** Local date from a unix time. Formats: date, day, time, datetime, short, iso, or any PHP date format. */
function when(int|string|null $ts, string $f = 'datetime'): string
{
    if (!$ts) {
        return '';
    }
    $f = ['date' => 'j M Y', 'day' => 'D, j M', 'time' => 'g:i A', 'datetime' => 'j M Y, g:i A', 'short' => 'j M, g:i A',
        'iso' => 'c'][$f] ?? $f;
    return (new DateTimeImmutable('@' . (int)$ts))->setTimezone(App::tz())->format($f);
}

/** "Today", "Tomorrow", "Yesterday" or "Tue, 15 Dec". */
function day_label(int $ts): string
{
    $d = when($ts, 'Y-m-d');
    foreach (['today' => 0, 'tomorrow' => 86400, 'yesterday' => -86400] as $k => $off) {
        if ($d === when(time() + $off, 'Y-m-d')) {
            return t("day.$k");
        }
    }
    return when($ts, 'day');
}

function bytes(int $n): string
{
    $u = 0;
    $v = (float)$n;
    while ($v >= 1000 && $u < 3) {
        $v /= 1024;
        $u++;
    }
    return ($u > 0 && $v < 10 ? round($v, 1) : (int)round($v)) . ' ' . ['B', 'KB', 'MB', 'GB'][$u];
}

/** Write a file so readers never see half of it. */
function write_atomic(string $file, string $data, int $mode = 0640): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $tmp = $file . '.' . bin2hex(random_bytes(6));
    if (file_put_contents($tmp, $data) === false) {
        throw new RuntimeException('Cannot write ' . basename($file));
    }
    @chmod($tmp, $mode);
    if (!@rename($tmp, $file)) { // Windows refuses while another process reads it
        @unlink($file);
        @rename($tmp, $file);
    }
    if (function_exists('opcache_invalidate') && str_ends_with($file, '.php')) {
        @opcache_invalidate($file, true);
    }
}

/**
 * Long text for a small screen: the first paragraph, and the rest to fold away. Short text comes back whole.
 *
 * @return array{0:string,1:string} cleaned HTML in, cleaned HTML out
 */
function split_lead(string $html, int $limit = 320): array
{
    if (mb_strlen(strip_tags($html)) <= $limit) {
        return [$html, ''];
    }
    if (!preg_match('#^\s*(<p\b[^>]*>.*?</p>)\s*(.*)$#isuD', $html, $m)) {
        return ['', $html];
    }
    return [$m[1], $m[2]]; // one long paragraph stays open
}

function str_random(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}
