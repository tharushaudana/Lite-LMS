<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, DB};

/**
 * Who was in the class. During the class from Zoom's events ("webhook"), afterwards from Zoom's report. The report wins for the
 * time it covers; events outside that time stay, because Zoom sometimes has no report for one of several runs.
 */
final class Attendance
{
    /**
     * Load Zoom's report. A meeting that stopped and was started again has one report per run: all runs near the class count.
     *
     * @return bool true when every run of the class has its report
     */
    public static function load(array $k): bool
    {
        $api = Zoom::api($k);
        $from = $k['starts_at'] - 3 * 3600;
        $to = $k['starts_at'] + $k['minutes'] * 60 + 3 * 3600;
        $runs = array_values(array_filter($api->runs($k['meeting_id']), static fn($r) => $r['at'] >= $from && $r['at'] <= $to));
        $known = array_column($runs, 'uuid');
        $rows = [];
        $missing = 0;
        foreach (array_unique([...$known, ...($k['uuid'] !== '' ? [$k['uuid']] : []), $k['meeting_id']]) as $id) { // the plain id is the latest run
            $list = $api->participants((string)$id);
            if ($list === null) {
                $missing += in_array($id, $known, true) ? 1 : 0;
                continue;
            }
            foreach ($list as $p) { // the same run can come twice: one row per stay
                if ($p['joined_at'] < $from || $p['joined_at'] > $to) {
                    continue; // the meeting was opened on another day
                }
                $rows["{$p['name']}|{$p['email']}|{$p['joined_at']}|{$p['left_at']}"] = $p;
            }
        }
        if ($rows === []) {
            return false;
        }
        $match = self::matcher($k);
        App::db()->tx(static function (DB $db) use ($k, $rows, $match, $missing): void {
            $db->run("DELETE FROM zoom_session WHERE class_id = ? AND source = 'report'", [$k['id']]);
            foreach ($rows as $p) {
                $db->insert('zoom_session', ['class_id' => $k['id'], 'user_id' => $match($p['registrant_id'], $p['email'], $p['name']), 'source' => 'report'] + self::cut($p));
            }
            $set = $missing ? [] : ['report_state' => 1];
            if (!$db->val("SELECT 1 FROM zoom_session WHERE class_id = ? AND source = 'webhook' LIMIT 1", [$k['id']])) {
                // Zoom sent no events, so start and end were guesses: take them from the report.
                $set += ['started_at' => min(array_column($rows, 'joined_at')), 'ended_at' => max(array_column($rows, 'left_at'))];
            }
            $set && $db->update('zoom_class', $set, ['id' => $k['id']]);
        });
        App::fire('zoom.attendance', $k);
        return $missing === 0;
    }

    public static function cut(array $p): array
    {
        foreach (['name', 'email', 'registrant_id', 'participant_id'] as $f) {
            $p[$f] = mb_substr((string)$p[$f], 0, 200);
        }
        return $p;
    }

    /** Which student is this? fn(registrant id, email, name in Zoom): ?int. A guest is never a student, whatever name they typed. */
    public static function matcher(array $k): callable
    {
        $db = App::db();
        $regs = $db->map('SELECT registrant_id, user_id FROM zoom_reg WHERE class_id = ?', [$k['id']]);
        $guests = $db->map('SELECT registrant_id, id FROM zoom_guest WHERE class_id = ?', [$k['id']]);
        $students = $db->map('SELECT u.student_id, u.id FROM enrolments e JOIN users u ON u.id = e.user_id WHERE e.course_id = ? AND u.student_id IS NOT NULL', [$k['course_id']]);
        $known = array_flip([...array_values($regs), ...array_values($students)]);
        $rx = '/^' . preg_quote(Links::prefix(), '/') . '(\d{1,12})(?:\.\d+)?@example\.invalid$/i';
        return static function (string $reg, string $email, string $name) use ($regs, $guests, $students, $known, $rx): ?int {
            if (isset($guests[$reg]) || self::isGuestEmail($email)) {
                return null;
            }
            if ($reg !== '' && isset($regs[$reg])) {
                return (int)$regs[$reg];
            }
            if (preg_match($rx, $email, $m) && isset($known[(int)$m[1]])) {
                return (int)$m[1];
            }
            $first = strtoupper(preg_split('/[\s,:|]+/u', trim($name))[0] ?? '');
            return isset($students[$first]) ? (int)$students[$first] : null;
        };
    }

    private static function isGuestEmail(string $e): bool
    {
        return preg_match('/^guest-[0-9a-f]+@example\.invalid$/i', $e) === 1;
    }

    /** Start and end used for the sums. */
    private static function span(array $k): array
    {
        $start = (int)($k['started_at'] ?: $k['starts_at']);
        $end = (int)($k['ended_at'] ?: ($k['status'] === 'live' ? time() : $k['starts_at'] + $k['minutes'] * 60));
        return [$start, max($end, $start + 60)];
    }

    /**
     * Present, late, partial or absent, from the stays of one student. Stays that overlap (two devices) count once.
     *
     * @param list<array{joined_at:int,left_at:int}> $stays
     * @return array{status:string,first:int,last:int,seconds:int,stays:int,online:bool}
     */
    public static function judge(array $k, array $stays): array
    {
        [$start, $end] = self::span($k);
        $live = $k['status'] === 'live';
        $stays = array_values(array_filter($stays, static fn($s) => $s['joined_at'] > 0));
        usort($stays, static fn($a, $b) => $a['joined_at'] <=> $b['joined_at']);
        $secs = $until = 0;
        $online = false;
        foreach ($stays as $s) {
            $leave = max($s['joined_at'], $s['left_at'] ?: ($live ? time() : $end));
            $online = $online || ($live && !$s['left_at']);
            $secs += max(0, $leave - max($s['joined_at'], $until));
            $until = max($until, $leave);
        }
        $first = $stays[0]['joined_at'] ?? 0;
        // A host who opens the room early makes nobody late: count from the planned time then.
        $from = $k['starts_at'] > $start && $k['starts_at'] < $end ? $k['starts_at'] : $start;
        $status = match (true) {
            !$stays => 'absent',
            // Of the planned length at most: a room left open for hours after the class counts against nobody.
            !$online && $secs * 100 < min($end - $start, $k['minutes'] * 60) * (int)App::setting('zoom.present_percent') => 'partial',
            $first > $from + 60 * (int)App::setting('zoom.late_minutes') => 'late',
            default => 'present',
        };
        return ['status' => $status, 'first' => $first, 'last' => $online ? 0 : $until, 'seconds' => $secs, 'stays' => count($stays), 'online' => $online];
    }

    /**
     * Report rows, plus events from times that no report row covers.
     *
     * @param list<array> $report every report row of the class
     * @param list<array> $events
     */
    private static function merge(array $report, array $events): array
    {
        if ($report === []) {
            return $events;
        }
        usort($report, static fn($a, $b) => $a['joined_at'] <=> $b['joined_at']);
        $covered = [];
        foreach ($report as $s) {
            $n = count($covered) - 1;
            if ($n >= 0 && $s['joined_at'] <= $covered[$n][1] + 60) {
                $covered[$n][1] = max($covered[$n][1], $s['left_at']);
            } else {
                $covered[] = [$s['joined_at'], $s['left_at']];
            }
        }
        return array_values(array_filter($events, static function (array $s) use ($covered): bool {
            foreach ($covered as [$a, $b]) {
                if (!$s['joined_at'] || !$s['left_at'] || ($s['joined_at'] < $b + 60 && $s['left_at'] > $a - 60)) {
                    return false;
                }
            }
            return true;
        }));
    }

    /** Stays per class, from the report when there is one. @return array<int,list<array>> */
    private static function stays(array $ids): array
    {
        $all = [];
        foreach (App::db()->all('SELECT class_id, user_id, registrant_id, name, email, joined_at, left_at, source FROM zoom_session
                WHERE class_id IN (' . DB::marks($ids) . ') ORDER BY joined_at', $ids) as $s) {
            $all[$s['class_id']][$s['source']][] = $s;
        }
        return array_map(static fn($x) => isset($x['report']) ? [...$x['report'], ...self::merge($x['report'], $x['webhook'] ?? [])] : $x['webhook'], $all);
    }

    /** Could this student have come? Not when they joined the course after the class or were not on its list: then they are not absent. */
    private static function expected(array $k, array $u, array $lists): bool
    {
        return $u['since'] <= self::span($k)[1] && (!isset($lists[$k['id']]) || isset($lists[$k['id']][$u['id']]));
    }

    /** Students of the courses. Somebody who joined the course after a class is not absent from it. */
    private static function students(array $courseIds): array
    {
        $out = [];
        foreach (App::db()->all("SELECT e.course_id, e.status AS access, e.created_at AS since, u.id, u.student_id, u.name FROM enrolments e JOIN users u ON u.id = e.user_id
                WHERE u.role = 'student' AND e.course_id IN (" . DB::marks($courseIds) . ') ORDER BY u.student_id, u.name', $courseIds) as $u) {
            $out[$u['course_id']][$u['id']] = $u;
        }
        return $out;
    }

    /**
     * Everything for one class. Other plugins may use it too: students in "rows", everybody else in "others".
     *
     * @return array{rows:list<array>,others:list<array>,counts:array<string,int>,online:int,source:string}
     */
    public static function table(array $k): array
    {
        $regs = array_column(App::db()->all('SELECT user_id, status, clicks, last_click FROM zoom_reg WHERE class_id = ?', [$k['id']]), null, 'user_id');
        $guests = App::db()->map('SELECT registrant_id, id FROM zoom_guest WHERE class_id = ?', [$k['id']]);
        $students = self::students([(int)$k['course_id']])[$k['course_id']] ?? [];
        $lists = Audience::lists([$k]);
        $mine = $others = [];
        $source = 'webhook';
        foreach (self::stays([(int)$k['id']])[$k['id']] ?? [] as $s) {
            $source = $source === 'report' ? $source : $s['source'];
            if ($s['user_id'] !== null && isset($students[$s['user_id']])) {
                $mine[$s['user_id']][] = $s;
            } else {
                $others["{$s['name']}|{$s['email']}"][] = $s;
            }
        }
        $rows = [];
        $counts = ['present' => 0, 'late' => 0, 'partial' => 0, 'absent' => 0];
        foreach ($students as $id => $u) {
            if (!isset($mine[$id]) && !self::expected($k, $u, $lists)) {
                continue;
            }
            $rows[] = $r = $u + self::judge($k, $mine[$id] ?? []) + ['reg' => $regs[$id] ?? null];
            $counts[$r['status']]++;
        }
        return ['rows' => $rows, 'counts' => $counts, 'online' => count(array_filter($rows, static fn($r) => $r['online'])), 'source' => $source,
            'others' => array_map(static fn($list) => ['name' => $list[0]['name'], 'guest' => isset($guests[$list[0]['registrant_id']]) || self::isGuestEmail($list[0]['email']),
                'email' => str_ends_with($list[0]['email'], '.invalid') ? '' : $list[0]['email']] + self::judge($k, $list), array_values($others))];
    }

    /** "n of m present" for a page of classes, in two queries. @return array<int,array{present:int,all:int}> */
    public static function counts(array $classes): array
    {
        $classes = array_filter($classes, static fn($k) => $k['status'] === 'ended');
        if ($classes === []) {
            return [];
        }
        $stays = self::stays(array_map('intval', array_column($classes, 'id')));
        $students = self::students(array_values(array_unique(array_map('intval', array_column($classes, 'course_id')))));
        $lists = Audience::lists($classes);
        $out = [];
        foreach ($classes as $k) {
            $mine = [];
            foreach ($stays[$k['id']] ?? [] as $s) {
                $s['user_id'] !== null && $mine[$s['user_id']][] = $s;
            }
            $n = ['present' => 0, 'all' => 0];
            foreach ($students[$k['course_id']] ?? [] as $id => $u) {
                if (isset($mine[$id]) || self::expected($k, $u, $lists)) {
                    $n['all']++;
                    $n['present'] += isset($mine[$id]) && in_array(self::judge($k, $mine[$id])['status'], ['present', 'late'], true) ? 1 : 0;
                }
            }
            $out[$k['id']] = $n;
        }
        return $out;
    }

    /**
     * Results of all classes of a course, for other plugins (filter "attendance.table").
     *
     * @return array{classes:list<array>,marks:array<int,array<string,string>>}
     */
    public static function course(int $courseId): array
    {
        $classes = App::db()->all("SELECT * FROM zoom_class WHERE course_id = ? AND status IN ('ended', 'live') ORDER BY starts_at", [$courseId]);
        $stays = self::stays(array_map('intval', array_column($classes, 'id')));
        $students = self::students([$courseId])[$courseId] ?? [];
        $lists = Audience::lists($classes);
        $out = ['classes' => [], 'marks' => []];
        foreach ($classes as $k) {
            if ($k['status'] === 'ended' && empty($stays[$k['id']])) {
                continue; // nobody came, not even the host: it was not held
            }
            $out['classes'][] = ['id' => "zoom-{$k['id']}", 'at' => $k['starts_at'], 'title' => $k['title'], 'live' => $k['status'] === 'live'];
            $mine = [];
            foreach ($stays[$k['id']] ?? [] as $s) {
                $s['user_id'] !== null && $mine[$s['user_id']][] = $s;
            }
            foreach ($students as $id => $u) {
                if (!isset($mine[$id]) && !self::expected($k, $u, $lists)) {
                    $out['marks'][$id]["zoom-{$k['id']}"] = 'none';
                }
            }
            foreach ($mine as $id => $list) {
                $out['marks'][$id]["zoom-{$k['id']}"] = self::judge($k, $list)['status'];
            }
        }
        return $out;
    }

    /** The last classes of one student with the result, newest first. */
    public static function ofStudent(int $userId, int $limit = 20): array
    {
        $db = App::db();
        $list = $db->all("SELECT k.*, c.code, COALESCE(r.clicks, 0) AS clicks, EXISTS (SELECT 1 FROM zoom_session x WHERE x.class_id = k.id AND x.source = 'report') AS final
            FROM enrolments e JOIN zoom_class k ON k.course_id = e.course_id JOIN courses c ON c.id = k.course_id LEFT JOIN zoom_reg r ON r.class_id = k.id AND r.user_id = e.user_id
            WHERE e.user_id = ? AND k.status IN ('ended', 'live') AND (k.starts_at + k.minutes * 60 >= e.created_at OR r.id IS NOT NULL)
            AND (k.audience = '' OR EXISTS (SELECT 1 FROM zoom_invite i WHERE i.class_id = k.id AND i.user_id = e.user_id AND i.late = 0) OR EXISTS (SELECT 1 FROM zoom_session x WHERE x.class_id = k.id AND x.user_id = e.user_id)) ORDER BY k.starts_at DESC LIMIT ?", [$userId, $limit]);
        $mine = [];
        foreach ($db->all('SELECT class_id, source, joined_at, left_at FROM zoom_session WHERE user_id = ?', [$userId]) as $s) {
            $mine[$s['class_id']][$s['source']][] = $s;
        }
        $covered = [];
        $ids = array_map('intval', array_column(array_filter($list, static fn($k) => $k['final']), 'id'));
        foreach ($ids ? $db->all("SELECT class_id, joined_at, left_at FROM zoom_session WHERE source = 'report' AND class_id IN (" . DB::marks($ids) . ')', $ids) : [] as $s) {
            $covered[$s['class_id']][] = $s;
        }
        return array_map(static fn($k) => $k + ['result' => self::judge($k, [...($mine[$k['id']]['report'] ?? []),
            ...self::merge($covered[$k['id']] ?? [], $mine[$k['id']]['webhook'] ?? [])])], $list);
    }
}
