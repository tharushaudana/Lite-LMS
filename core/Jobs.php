<?php
declare(strict_types=1);

namespace Lite;

/**
 * Background work: a queue (Jobs::push) and repeating jobs from plugin manifests. Run by "lite cron" and, between cron
 * runs, in small bites after a response has been sent. One runner at a time (file lock).
 */
final class Jobs
{
    /** Queue Class::method(...$args). $key makes it unique while it waits. $delay in seconds. */
    public static function push(string $key, array $to, array $args = [], int $delay = 0): void
    {
        App::db()->run('INSERT INTO jobs(key, handler, args, run_at) VALUES(?, ?, ?, ?) ON CONFLICT(key) DO UPDATE SET args = excluded.args, tries = 0,
            run_at = MIN(run_at, excluded.run_at)', [$key, implode('::', $to), json_encode($args, JSON_THROW_ON_ERROR), time() + $delay]);
    }

    /** After a page: at most one look every 20 seconds, 5 seconds of work. */
    public static function piggyback(): void
    {
        $f = App::dataDir() . '/cache/last-look';
        if (is_file($f) && time() - filemtime($f) < 20) {
            return;
        }
        @touch($f);
        ignore_user_abort(true);
        self::work(5.0);
    }

    /** @return int jobs run */
    public static function work(float $seconds): int
    {
        $lock = fopen(App::dataDir() . '/cache/jobs.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return 0;
        }
        $end = microtime(true) + $seconds;
        $n = 0;
        while (microtime(true) < $end && ($j = App::db()->one('SELECT * FROM jobs WHERE run_at <= ? ORDER BY run_at LIMIT 1', [time()]))) {
            // Move it on first, so a crash or a time-out cannot run it in a tight loop.
            App::db()->run('UPDATE jobs SET tries = tries + 1, run_at = ? WHERE id = ?', [time() + min(21600, 60 * 4 ** $j['tries']), $j['id']]);
            try {
                [$c, $m] = explode('::', $j['handler']);
                $c::$m(...json_decode($j['args'], true));
                App::db()->run('DELETE FROM jobs WHERE id = ? AND tries = ?', [$j['id'], $j['tries'] + 1]);
            } catch (\Throwable $e) {
                Log::error($e, "job {$j['handler']}");
                $j['tries'] >= 6 ? App::db()->run('DELETE FROM jobs WHERE id = ?', [$j['id']])
                    : App::db()->run('UPDATE jobs SET error = ? WHERE id = ?', [mb_substr($e->getMessage(), 0, 300), $j['id']]);
            }
            $n++;
        }
        $last = App::db()->map('SELECT key, last_at FROM schedule');
        foreach (App::manifest()['jobs'] as $key => $job) {
            if (microtime(true) >= $end) {
                break;
            }
            if (!self::due($job, (int)($last[$key] ?? 0))) {
                continue;
            }
            $t = microtime(true);
            $err = '';
            App::db()->run('INSERT INTO schedule(key, last_at) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET last_at = excluded.last_at', [$key, time()]);
            try {
                ($job['run'])();
            } catch (\Throwable $e) {
                Log::error($e, "schedule $key");
                $err = mb_substr($e->getMessage(), 0, 300);
            }
            App::db()->run('UPDATE schedule SET ms = ?, error = ? WHERE key = ?', [(int)((microtime(true) - $t) * 1000), $err, $key]);
            $n++;
        }
        flock($lock, LOCK_UN);
        return $n;
    }

    /** "every" => seconds, or "at" => "HH:MM" local time once a day. */
    private static function due(array $job, int $last): bool
    {
        if (isset($job['at'])) {
            $at = (new \DateTimeImmutable('now', App::tz()))->modify($job['at'])->getTimestamp();
            return time() >= $at && $last < $at;
        }
        return time() - $last >= $job['every'];
    }

    /** Scheduled daily: housekeeping of the core tables. */
    public static function housekeeping(): void
    {
        $db = App::db();
        $db->run('DELETE FROM sessions WHERE expires_at < ?', [time()]);
        $db->run('DELETE FROM throttle WHERE reset_at < ?', [time()]);
        $db->pdo()->exec('PRAGMA optimize');
        foreach (glob(App::dataDir() . '/log/*.log') ?: [] as $f) {
            if (filemtime($f) < time() - 120 * 86400) {
                @unlink($f);
            }
        }
    }
}
