<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\App;

/** Practice mode: believable answers from our own tables. No request ever leaves this server. Ids start with "P" or "p". */
final class PracticeZoom implements Meetings
{
    public function create(array $m): array
    {
        $id = 'P' . random_int(10000000000, 99999999999);
        return ['id' => $id, 'uuid' => "$id#1"];
    }

    public function update(string $id, array $m): void
    {
    }

    public function delete(string $id): void
    {
    }

    public function running(string $id): bool
    {
        return (self::meeting($id)['status'] ?? '') === 'live';
    }

    public function startUrl(string $id): string
    {
        return '/zoom/practice/host/' . (int)App::db()->val('SELECT id FROM zoom_class WHERE meeting_id = ? ORDER BY id DESC', [$id]);
    }

    public function register(string $id, string $email, string $first, string $last): array
    {
        $key = 'p' . substr(App::hmac("zoom-practice|$id|$email"), 0, 24);
        return ['id' => $key, 'url' => "/zoom/practice/join/$key"];
    }

    public function setRegistrants(string $id, string $action, array $registrants): void
    {
    }

    /** Two runs, as when the host's connection drops in the middle. */
    public function runs(string $id): array
    {
        $c = self::meeting($id);
        return $c && $c['ended_at'] ? [['uuid' => "$id#1", 'at' => self::span($c)[0]], ['uuid' => "$id#2", 'at' => self::span($c)[1]]] : [];
    }

    public function participants(string $idOrUuid): ?array
    {
        [$id, $run] = explode('#', $idOrUuid) + [1 => '2']; // the meeting id alone means the latest run
        $c = self::meeting($id); // an imported real class is never overwritten with made-up people
        if (!$c || !$c['ended_at']) {
            return null;
        }
        [$start, $cut, $end] = self::span($c);
        $db = App::db();
        $people = [['name' => 'Host', 'email' => '', 'registrant_id' => '', 'from' => $start, 'to' => $end]];
        foreach ($db->all("SELECT r.registrant_id, r.name, 'u' || r.user_id AS who FROM zoom_reg r WHERE r.class_id = ? AND r.status = 'active'
                UNION ALL SELECT registrant_id, name, 'g' FROM zoom_guest WHERE class_id = ? AND status = 'active'", [$c['id'], $c['id']]) as $p) {
            $kind = hexdec(substr($p['registrant_id'], 1, 4)) % 10;
            if ($kind === 0 && $p['who'] !== 'g') {
                continue; // absent
            }
            $people[] = ['name' => $p['name'], 'email' => $p['who'] === 'g' ? '' : Links::email((int)substr($p['who'], 1), 0), 'registrant_id' => $p['registrant_id'],
                'from' => $start + ($kind === 1 ? intdiv($end - $start, 4) : $kind * 20), 'to' => $kind === 2 ? $start + intdiv($end - $start, 5) : $end];
        }
        $out = [];
        foreach ($people as $p) {
            $a = $run === '1' ? $p['from'] : max($p['from'], $cut + 60);
            $b = $run === '1' ? min($p['to'], $cut) : $p['to'];
            if ($a < $b) {
                $out[] = ['name' => $p['name'], 'email' => $p['email'], 'registrant_id' => $p['registrant_id'], 'participant_id' => $p['registrant_id'] ?: 'host',
                    'joined_at' => $a, 'left_at' => $b];
            }
        }
        return $out;
    }

    public function recordings(int $from, int $to): array
    {
        return array_map(static function (array $c): array {
            [$a, , $b] = self::span($c);
            return ['meeting_id' => $c['meeting_id'], 'uuid' => $c['meeting_id'] . '#1', 'share_url' => '/zoom/practice/recording', 'passcode' => '', 'seconds' => $b - $a,
                'started_at' => $a, 'size' => ($b - $a) * 45000];
        }, App::db()->all("SELECT * FROM zoom_class WHERE meeting_id LIKE 'P%' AND status = 'ended' AND ended_at BETWEEN ? AND ?", [$from, $to]));
    }

    public function lockRecording(string $uuid): void
    {
    }

    public function recordingFiles(string $uuid): array
    {
        return array_map(static fn($t) => ['id' => strtolower($t[0]), 'type' => $t[0], 'size' => $t[1], 'ext' => $t[2], 'url' => '/zoom/practice/file'],
            [['MP4', 310000000, 'mp4'], ['M4A', 52000000, 'm4a'], ['CHAT', 2400, 'txt']]);
    }

    public function fileUrl(string $url): string
    {
        return '/zoom/practice/file';
    }

    private static function meeting(string $id): ?array
    {
        return str_starts_with($id, 'P') ? App::db()->one('SELECT * FROM zoom_class WHERE meeting_id = ?', [$id]) : null;
    }

    /** Start, cut and end. A class that was only clicked through (under 5 minutes) counts as if it ran its planned length. */
    private static function span(array $c): array
    {
        $end = (int)$c['ended_at'];
        $start = (int)($c['started_at'] ?: $c['starts_at']);
        $start = $end - $start < 300 ? $end - $c['minutes'] * 60 : $start;
        return [$start, $start + intdiv(($end - $start) * 3, 5), $end];
    }
}
