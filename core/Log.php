<?php
declare(strict_types=1);

namespace Lite;

/** File log in <data>/log/YYYY-MM.log. Never put names, phone numbers, passwords, tokens or request bodies in it. */
final class Log
{
    public static function write(string $level, string $msg): void
    {
        $dir = App::dataDir() . '/log';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $msg = mb_substr(str_replace(["\r", "\n"], ' ', $msg), 0, 2000);
        @file_put_contents("$dir/" . gmdate('Y-m') . '.log', gmdate('Y-m-d\TH:i:s\Z') . " $level $msg\n", FILE_APPEND | LOCK_EX);
    }

    /** Logs the exception and returns a short reference that is safe to show to the user. */
    public static function error(\Throwable $e, string $where = ''): string
    {
        $ref = strtoupper(bin2hex(random_bytes(4)));
        $at = strtr($e->getFile(), '\\', '/') . ':' . $e->getLine();
        self::write('ERROR', "[$ref] $where " . get_class($e) . ': ' . $e->getMessage() . " at $at");
        if (App::cfg('debug')) {
            error_log((string)$e);
        }
        return $ref;
    }

    /** A path without secret tokens and ids. */
    public static function path(string $p): string
    {
        return (string)preg_replace(['#[0-9a-f]{16,}#i', '#\d+#'], ['*', 'N'], $p);
    }

    public static function slow(Request $r, float $ms): void
    {
        if ($ms > (float)App::cfg('slow_ms', 300)) {
            // Path pattern only: real paths can hold secret tokens.
            self::write('SLOW', sprintf('%s %s %.0f ms, %d queries', $r->method,
                self::path($r->path), $ms, App::db()->queries));
        }
    }
}
