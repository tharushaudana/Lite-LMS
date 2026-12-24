<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, Cli, Log};

/** Background work. Every step can run twice without harm; one failing class never stops the others. */
final class Tasks
{
    public static function cli(): int
    {
        self::sync();
        return Cli::say('Zoom classes are up to date');
    }

    public static function sync(): void
    {
        if (!Zoom::ready()) {
            return;
        }
        $db = App::db();
        $now = time();
        // 1. Classes whose time has come. Zoom's events normally set the state; this is for events that never arrived.
        foreach ($db->all("SELECT * FROM zoom_class WHERE (status = 'scheduled' AND starts_at <= ?) OR (status = 'live' AND starts_at + minutes * 60 + 3600 < ?)", [$now, $now]) as $k) {
            self::each($k, static function () use ($db, $k, $now): void {
                $over = $k['starts_at'] + $k['minutes'] * 60;
                if (Zoom::api($k)->running($k['meeting_id'])) {
                    $k['status'] === 'live' || $db->run("UPDATE zoom_class SET status = 'live', started_at = CASE started_at WHEN 0 THEN ? ELSE started_at END, updated_at = ?
                        WHERE id = ? AND status = 'scheduled'", [max($k['starts_at'], $now - 300), $now, $k['id']]);
                } elseif ($over + 3600 < $now) {
                    $db->run("UPDATE zoom_class SET status = 'ended', ended_at = CASE ended_at WHEN 0 THEN ? ELSE ended_at END, updated_at = ? WHERE id = ? AND status = ?",
                        [max($over, (int)$k['started_at']), $now, $k['id'], $k['status']]);
                }
            });
        }
        // 2. Attendance reports: ready some minutes after the end. Tried less often as time passes, for 2 days.
        foreach ($db->all("SELECT * FROM zoom_class WHERE status = 'ended' AND report_state = 0 AND ended_at BETWEEN 1 AND ? AND report_next <= ? ORDER BY ended_at DESC LIMIT 5", [$now - 300, $now]) as $k) {
            self::each($k, static function () use ($db, $k, $now): void {
                $db->update('zoom_class', $k['ended_at'] < $now - 172800 ? ['report_state' => 2] : ['report_next' => $now + max(300, min(21600, intdiv($now - $k['ended_at'], 4)))], ['id' => $k['id']]);
                Attendance::load($k);
            });
        }
        // 3. Recordings: Zoom needs minutes to hours. Look for 3 days after each class.
        if ($db->val("SELECT 1 FROM zoom_class WHERE status = 'ended' AND ended_at BETWEEN ? AND ? LIMIT 1", [$now - 259200, $now - 300])) {
            self::each(null, static fn() => Recordings::find(5));
        }
        // 4. Links that a lost job or a changed setting left behind.
        Audience::refreshAll();
        Links::repair();
        $db->run('DELETE FROM zoom_event WHERE at < ?', [$now - 604800]);
    }

    private static function each(?array $k, callable $fn): void
    {
        try {
            $fn();
        } catch (ZoomError $e) {
            Log::write('WARN', 'zoom sync' . ($k ? " class {$k['id']}" : '') . ': ' . $e->getMessage());
        }
    }

    /** A student was deleted: their registrations are cancelled in Zoom (the rows are gone already). @param list<string> $registrants */
    public static function dropRegistrants(string $meetingId, array $registrants): void
    {
        Zoom::api(['meeting_id' => $meetingId])->setRegistrants($meetingId, 'cancel', $registrants);
    }

    /** A course was deleted with its classes: delete the open meetings too. */
    public static function dropMeeting(string $meetingId): void
    {
        Zoom::api(['meeting_id' => $meetingId])->delete($meetingId);
    }
}
