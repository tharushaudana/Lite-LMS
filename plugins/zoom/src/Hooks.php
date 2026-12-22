<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, Auth, DB, Jobs, Users, View};

final class Hooks
{
    /** Classes that the page already shows large: the bar on top leaves them out. @var array<int,true> */
    private static array $shown = [];

    public static function upcoming(array $list, array $u, array $courseIds): array
    {
        $staff = $u['role'] !== 'student';
        foreach ($courseIds ? App::db()->all(Classes::SELECT . 'WHERE ' . Classes::CURRENT . ' AND k.course_id IN (' . DB::marks($courseIds) . ') ORDER BY k.starts_at', [time(), ...$courseIds]) : [] as $k) {
            self::$shown[$k['id']] = true;
            $list[] = ['at' => $k['starts_at'], 'until' => $k['starts_at'] + $k['minutes'] * 60, 'live' => $k['status'] === 'live', 'title' => $k['title'], 'course_id' => $k['course_id'],
                'code' => $k['code'], 'url' => !$staff && Classes::canJoin($k) ? url("/class/{$k['id']}") : '', 'opens' => Classes::opensAt($k)]
                + ($staff ? ['manage_url' => url("/zoom/{$k['id']}")] : []);
        }
        return $list;
    }

    public static function feed(array $list, array $u, array $courseIds): array
    {
        return [...$list, ...App::db()->all("SELECT 'play' AS icon, r.published_at AS at, k.title, k.course_id, '/zoom/watch/' || r.id AS path FROM zoom_rec r JOIN zoom_class k ON k.id = r.class_id
            WHERE r.published_at > 0 AND k.course_id IN (" . DB::marks($courseIds) . ') ORDER BY r.published_at DESC LIMIT 5', $courseIds)];
    }

    public static function todo(array $list): array
    {
        foreach (App::db()->all('SELECT k.id, k.title, c.code FROM zoom_rec r JOIN zoom_class k ON k.id = r.class_id JOIN courses c ON c.id = k.course_id
                WHERE r.published_at = 0 AND r.created_at > ? GROUP BY k.id ORDER BY r.started_at DESC LIMIT 5', [time() - 7 * 86400]) as $k) {
            $list[] = ['icon' => 'play', 'text' => t('zoom.todo_publish', ['title' => $k['title'], 'course' => $k['code']]), 'url' => url("/zoom/{$k['id']}", ['tab' => 'recordings'])];
        }
        return $list;
    }

    /** For the spreadsheet and other plugins: who was present in which class. */
    public static function attendanceTable(array $t, int $courseId): array
    {
        $a = Attendance::course($courseId);
        $t['classes'] = [...($t['classes'] ?? []), ...$a['classes']];
        foreach ($a['marks'] as $user => $marks) {
            $t['marks'][$user] = $marks + ($t['marks'][$user] ?? []);
        }
        return $t;
    }

    // ---- students and courses change -----------------------------------------------------------------------------------

    public static function accessChanged(array $u, array $course): void
    {
        self::repairCourse('course_id = ?', [$course['id']]);
    }

    public static function userUpdated(array $u): void
    {
        self::repairCourse('course_id IN (SELECT course_id FROM enrolments WHERE user_id = ?)', [$u['id']]);
    }

    private static function repairCourse(string $where, array $p): void
    {
        foreach (App::db()->col("SELECT id FROM zoom_class WHERE status IN ('scheduled', 'live') AND $where", $p) as $id) {
            Links::later((int)$id);
        }
    }

    /** The rows go with the account, so the ids for Zoom are taken along now. */
    public static function userDeleting(array $u): void
    {
        foreach (App::db()->all("SELECT k.id, k.meeting_id, r.registrant_id FROM zoom_reg r JOIN zoom_class k ON k.id = r.class_id
                WHERE r.user_id = ? AND r.status = 'active' AND k.status IN ('scheduled', 'live')", [$u['id']]) as $r) {
            Jobs::push("zoom.drop.{$r['id']}.{$u['id']}", [Tasks::class, 'dropRegistrants'], [$r['meeting_id'], [$r['registrant_id']]]);
        }
    }

    public static function courseDeleting(array $c): void
    {
        foreach (App::db()->col("SELECT meeting_id FROM zoom_class WHERE course_id = ? AND status IN ('scheduled', 'live')", [$c['id']]) as $m) {
            Jobs::push("zoom.dropmeeting.$m", [Tasks::class, 'dropMeeting'], [$m]);
        }
    }

    // ---- parts of pages -------------------------------------------------------------------------------------------------

    /** Live or starting soon, on every page that does not show the class itself. */
    public static function bar(array $d): string
    {
        $u = Auth::user();
        $shown = self::$shown;
        self::$shown = [];
        if (!$u || in_array($d['nav'] ?? '', ['home', 'zoom'], true)) {
            return '';
        }
        $staff = $u['role'] !== 'student';
        $rows = App::db()->all(Classes::SELECT . 'WHERE ' . Classes::CURRENT . " AND (k.status = 'live' OR k.starts_at < ?)" . ($staff ? '' : " AND c.visible = 1
            AND EXISTS (SELECT 1 FROM enrolments e WHERE e.course_id = k.course_id AND e.user_id = ? AND e.status = 'active')") . ' ORDER BY k.starts_at LIMIT 3',
            [time(), time() + 60 * (int)App::setting('zoom.join_minutes'), ...($staff ? [] : [$u['id']])]);
        $rows = array_filter($rows, static fn($k) => !isset($shown[$k['id']]));
        return $rows ? View::render('zoom::bar', ['rows' => $rows, 'staff' => $staff]) : '';
    }

    public static function courseSide(array $d): string
    {
        $rows = App::db()->all('SELECT r.id, r.seconds, r.started_at, k.title, COUNT(*) OVER () AS n FROM zoom_rec r JOIN zoom_class k ON k.id = r.class_id
            WHERE k.course_id = ? AND r.published_at > 0 ORDER BY r.started_at DESC LIMIT 3', [$d['course']['id']]);
        return $rows || $d['staff'] ? View::render('zoom::side', ['rows' => $rows, 'c' => $d['course'], 'staff' => $d['staff']]) : '';
    }

    public static function studentPanel(array $d): string
    {
        $rows = Attendance::ofStudent((int)$d['student']['id']);
        return $rows ? View::render('zoom::student', ['rows' => $rows]) : '';
    }

    public static function systemPanel(array $d): string
    {
        return View::render('zoom::system', ['live' => Zoom::live(), 'ready' => Zoom::ready(), 'webhook' => Zoom::cfg('webhook_secret') !== '']);
    }
}
