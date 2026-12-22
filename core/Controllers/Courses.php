<?php
declare(strict_types=1);

namespace Lite\Controllers;

use Lite\{Access, App, Auth, HttpError, Media, Request, Response, View};

final class Courses
{
    /** Courses on the user's list, most recently visited first. Staff see all. */
    public static function mine(): array
    {
        $u = Auth::user();
        $staff = Auth::isStaff();
        return App::db()->all('SELECT c.id, c.code, c.title, c.banner, c.visible, e.status AS my_status, COALESCE(e.visited_at, 0) AS visited_at
            FROM courses c ' . ($staff ? 'LEFT ' : '') . 'JOIN enrolments e ON e.course_id = c.id AND e.user_id = ?
            ' . ($staff ? '' : 'WHERE c.visible = 1 ') . 'ORDER BY visited_at DESC, c.position, c.id', [$u['id']]);
    }

    public static function index(Request $r): Response
    {
        return View::page('courses', ['courses' => self::mine()], ['title' => t('nav.courses'), 'nav' => 'courses']);
    }

    public static function show(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        $u = Auth::user();
        $staff = Auth::isStaff();
        $db = App::db();
        $sections = $db->all('SELECT * FROM sections WHERE course_id = ?' . ($staff ? '' : ' AND visible = 1') . ' ORDER BY position, id', [$c['id']]);
        $items = [];
        foreach ($db->all('SELECT r.id, r.section_id, r.kind, r.title, r.visible, m.size, m.entry, v.last_at AS seen_at
                FROM resources r LEFT JOIN media m ON m.id = r.media_id
                LEFT JOIN resource_views v ON v.resource_id = r.id AND v.user_id = ?
                WHERE r.course_id = ?' . ($staff ? '' : ' AND r.visible = 1') . ' ORDER BY r.position, r.id', [$u['id'], $c['id']]) as $i) {
            $items[$i['section_id']][] = $i;
        }
        if ($c['my_status'] === 'active' && !self::isPrefetch($r)) {
            App::after(static fn() => $db->run('UPDATE enrolments SET visited_at = ? WHERE user_id = ? AND course_id = ? AND visited_at < ?',
                [time(), $u['id'], $c['id'], time() - 300]));
        }
        $classes = App::filter('upcoming', [], $u, [(int)$c['id']]);
        usort($classes, static fn($a, $b) => [$b['live'], $a['at']] <=> [$a['live'], $b['at']]);
        return View::page('course', ['c' => $c, 'sections' => $sections, 'items' => $items, 'staff' => $staff, 'next' => $classes[0] ?? null,
            'news' => $db->all('SELECT id, title, created_at FROM announcements WHERE course_id = ? ORDER BY created_at DESC LIMIT 4', [$c['id']])],
            ['title' => $c['code'], 'nav' => 'courses']);
    }

    public static function news(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        return View::page('news', ['c' => $c, 'staff' => Auth::isStaff(),
            'news' => App::db()->all('SELECT a.*, u.name AS author FROM announcements a LEFT JOIN users u ON u.id = a.author_id
                WHERE a.course_id = ? ORDER BY a.created_at DESC LIMIT 100', [$c['id']])],
            ['title' => t('news.title') . ', ' . $c['code'], 'nav' => 'courses']);
    }

    /** Open a resource: slides in the player, a page in the site, a file or link directly. */
    public static function open(Request $r): Response
    {
        $u = Auth::user();
        $i = App::db()->one('SELECT r.*, s.visible AS section_visible, m.kind AS media_kind, m.entry FROM resources r JOIN sections s ON s.id = r.section_id
            LEFT JOIN media m ON m.id = r.media_id WHERE r.id = ?', [$r->int('id')]) ?? throw new HttpError(404);
        $c = Access::course((int)$i['course_id']);
        if (!Auth::isStaff() && (!$i['visible'] || !$i['section_visible'])) {
            throw new HttpError(404);
        }
        if (!self::isPrefetch($r)) {
            App::after(static fn() => App::db()->run('INSERT INTO resource_views(user_id, resource_id, first_at, last_at) VALUES(?, ?, ?, ?)
                ON CONFLICT(user_id, resource_id) DO UPDATE SET views = views + 1, last_at = excluded.last_at', [$u['id'], $i['id'], time(), time()]));
        }
        if ($i['kind'] === 'link') {
            return Response::away($i['url']);
        }
        if ($i['kind'] === 'page') {
            return View::page('page', ['c' => $c, 'i' => $i], ['title' => $i['title'], 'nav' => 'courses']);
        }
        if ($i['media_id'] === null) {
            throw new HttpError(404, t('course.file_missing'));
        }
        $src = Media::url(['id' => $i['media_id'], 'entry' => $i['entry']]);
        if ($i['kind'] === 'deck') {
            return View::page('player', ['c' => $c, 'i' => $i, 'src' => $src], ['title' => $i['title'], 'layout' => 'layout-player']);
        }
        $res = new Response('', 303);
        $res->headers['Location'] = $src;
        return $res;
    }

    public static function isPrefetch(Request $r): bool
    {
        return str_contains($r->header('Sec-Purpose'), 'prefetch');
    }
}
