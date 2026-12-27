<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, Audit, Auth, Log};

/** Cloud recordings: found by the sync job, download switched off in Zoom, shown to students only after "Publish". */
final class Recordings
{
    /** Look for finished recordings of the last $days days. @return int new or changed */
    public static function find(int $days): int
    {
        $n = 0;
        $api = Zoom::api();
        foreach ($api->recordings(time() - 86400 * max(1, min(30, $days)), time() + 86400) as $m) {
            $n += self::store($api, $m) ? 1 : 0;
        }
        return $n;
    }

    private static function store(Meetings $api, array $m): bool
    {
        $db = App::db();
        $class = $db->val('SELECT id FROM zoom_class WHERE meeting_id = ? ORDER BY starts_at DESC', [$m['meeting_id']]);
        if (!$class) {
            return false; // another meeting of the host
        }
        $d = ['share_url' => $m['share_url'], 'passcode' => $m['passcode'], 'seconds' => $m['seconds'], 'started_at' => $m['started_at'], 'size' => $m['size']];
        $old = $db->one('SELECT id, share_url, passcode, seconds, started_at, size FROM zoom_rec WHERE class_id = ? AND uuid = ?', [$class, $m['uuid']]);
        if ($old) {
            $id = array_shift($old);
            return $old !== $d && $db->update('zoom_rec', $d + ['updated_at' => time()], ['id' => $id]) > 0;
        }
        self::lock($api, $m['uuid']);
        $db->insert('zoom_rec', $d + ['class_id' => $class, 'uuid' => $m['uuid'], 'created_at' => time(), 'updated_at' => time()]);
        return true;
    }

    private static function lock(Meetings $api, string $uuid): void
    {
        try {
            $api->lockRecording($uuid);
        } catch (ZoomError $e) {
            Log::write('WARN', 'zoom recording settings: ' . $e->getMessage());
        }
    }

    public static function publish(array $k, array $rec, bool $on): void
    {
        if ($on) {
            self::lock(Zoom::api($k), $rec['uuid']); // again, in case somebody changed it in Zoom
        }
        App::db()->update('zoom_rec', ['published_at' => $on ? time() : 0, 'published_by' => $on ? Auth::user()['id'] : null, 'updated_at' => time()], ['id' => $rec['id']]);
        Audit::add($on ? 'zoom.publish' : 'zoom.unpublish', null, (int)$k['course_id'], '', $k['title']);
    }

    /** Address for the player frame, '' when nothing can be played (practice mode). Config "practice_player" => true still plays real, imported recordings. */
    public static function player(array $rec, string $agent = ''): string
    {
        if (!Zoom::isZoomUrl($rec['share_url']) || (!Zoom::live() && !App::cfg('plugins.zoom.practice_player', false))) {
            return '';
        }
        return $rec['share_url'] . ($rec['passcode'] !== '' ? (str_contains($rec['share_url'], '?') ? '&' : '?') . 'pwd=' . rawurlencode($rec['passcode']) : '')
            . (self::startsAlone($agent) ? (str_contains($rec['share_url'], '?') || $rec['passcode'] !== '' ? '&' : '?') . 'autoplay=1' : '');
    }

    /**
     * Zoom's phone player starts by itself with autoplay=1, but never on Apple phones: there the page says where to tap.
     * When the browser blocks it (page opened from another app), Zoom shows its play button.
     */
    public static function startsAlone(string $agent): bool
    {
        return self::phonePlayer($agent) && preg_match('/iPhone|iPod|iPad/i', $agent) !== 1;
    }

    /**
     * Zoom sends phones and Android tablets another player: the video at the very top (16:9), no header, title and chat below it.
     * It decides by the browser's name, not by the width of the window, so we do the same.
     */
    public static function phonePlayer(string $agent): bool
    {
        return preg_match('/Android|iPhone|iPod|Mobile/i', $agent) === 1;
    }

    public static function length(int $seconds): string
    {
        return Classes::length(max(1, (int)round($seconds / 60)));
    }
}
