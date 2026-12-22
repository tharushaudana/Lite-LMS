<?php
declare(strict_types=1);

namespace Lite;

/** Counters in fixed windows. Keys are hashed, so names, numbers and IPs are not stored in clear. */
final class Throttle
{
    /** Count one hit; false when the limit is already used up. */
    public static function hit(string $key, int $limit, int $window): bool
    {
        $now = time();
        $k = self::key($key);
        App::db()->run('INSERT INTO throttle(key, hits, reset_at) VALUES(?, 1, ?)
            ON CONFLICT(key) DO UPDATE SET hits = CASE WHEN reset_at <= ? THEN 1 ELSE hits + 1 END,
            reset_at = CASE WHEN reset_at <= ? THEN excluded.reset_at ELSE reset_at END', [$k, $now + $window, $now, $now]);
        $hits = App::db()->val('SELECT hits FROM throttle WHERE key = ?', [$k]);
        return (int)$hits <= $limit;
    }

    /** Is the limit used up? Does not count. */
    public static function blocked(string $key, int $limit): bool
    {
        return (int)App::db()->val('SELECT hits FROM throttle WHERE key = ? AND reset_at > ?', [self::key($key), time()]) >= $limit;
    }

    public static function clear(string $key): void
    {
        App::db()->run('DELETE FROM throttle WHERE key = ?', [self::key($key)]);
    }

    private static function key(string $k): string
    {
        // One IPv6 customer owns a whole /64: count it as one address.
        $k = implode('|', array_map(static fn($p) => str_contains($p, ':') && ($b = @inet_pton($p)) !== false && strlen($b) === 16 ? bin2hex(substr($b, 0, 8)) : $p, explode('|', $k)));
        return substr(App::hmac('throttle|' . $k), 0, 32);
    }
}
