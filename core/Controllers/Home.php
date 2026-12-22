<?php
declare(strict_types=1);

namespace Lite\Controllers;

use Lite\{App, Auth, Request, Response, View};

final class Home
{
    public static function health(Request $r): Response
    {
        return Response::text(App::db()->val('SELECT 1') === 1 ? 'ok' : 'error');
    }

    public static function index(Request $r): Response
    {
        $u = Auth::user();
        $courses = Courses::mine();
        $open = array_values(array_filter($courses, static fn($c) => $c['my_status'] !== 'revoked'));
        $ids = array_map(static fn($c) => (int)$c['id'], $open);
        // Plugins add classes here: [at, until, live, title, course_id, code, url, manage_url]
        $classes = App::filter('upcoming', [], $u, $ids);
        usort($classes, static fn($a, $b) => [$b['live'], $a['at']] <=> [$a['live'], $b['at']]);
        return View::page('home', [
            'u' => $u, 'courses' => $courses, 'next' => $classes[0] ?? null, 'later' => array_slice($classes, 1, 5),
            'feed' => self::feed($u, $open), 'todo' => Auth::isStaff() ? App::filter('staff.todo', []) : [],
        ], ['title' => t('nav.home'), 'nav' => 'home']);
    }

    /** Newest things across the user's courses: news, files, and what plugins add (recordings). */
    private static function feed(array $u, array $courses): array
    {
        if ($courses === []) {
            return [];
        }
        $ids = array_map(static fn($c) => (int)$c['id'], $courses);
        $in = \Lite\DB::marks($ids);
        $rows = App::db()->all("SELECT * FROM (SELECT 'news' AS icon, a.created_at AS at, a.title, a.course_id, '/courses/' || a.course_id || '/news#n' || a.id AS path
                FROM announcements a WHERE a.course_id IN ($in) ORDER BY a.created_at DESC LIMIT 6)
            UNION ALL SELECT * FROM (SELECT r.kind, r.created_at, r.title, r.course_id, '/open/' || r.id
                FROM resources r JOIN sections s ON s.id = r.section_id WHERE r.course_id IN ($in) AND r.visible = 1 AND s.visible = 1
                ORDER BY r.created_at DESC LIMIT 6)", [...$ids, ...$ids]);
        $rows = App::filter('feed', $rows, $u, $ids);
        usort($rows, static fn($a, $b) => $b['at'] <=> $a['at']);
        $codes = array_column($courses, 'code', 'id');
        return array_map(static fn($f) => $f + ['code' => $codes[$f['course_id']] ?? ''], array_slice($rows, 0, 7));
    }
}
