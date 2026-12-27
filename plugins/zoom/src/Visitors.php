<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{Access, App, Auth, HttpError, Log, Request, Response, Throttle, View};
use Lite\Controllers\Courses;

/** What students and guests open: join a class, guest form, recordings. */
final class Visitors
{
    private const GUESTS_PER_ADDRESS = 25; // new names per hour, class and address: whole towns share one mobile address

    /** /class/5: check access now, then send the student to their own Zoom link. The link itself is never shown on a page. */
    public static function join(Request $r): Response
    {
        $k = Classes::find($r->int('id'));
        Access::course((int)$k['course_id']); // 404 or "paused" for everybody without access
        if (Auth::isStaff()) {
            return Response::redirect("/zoom/{$k['id']}");
        }
        if (Classes::isOpen($k) && !Audience::invited($k, (int)Auth::user()['id'])) {
            return self::state($k, 'not_listed', 403);
        }
        if (!Classes::canJoin($k)) {
            return self::state($k);
        }
        if (Courses::isPrefetch($r) || $r->method === 'HEAD') {
            return (new Response('', 503))->header('Cache-Control', 'no-store'); // nobody clicked yet: the browser asks again on a real click
        }
        $u = (array)Auth::user();
        try {
            $url = Links::personal($k, $u);
            $res = Zoom::go($url);
        } catch (ZoomError $e) {
            Log::write('WARN', "zoom join class {$k['id']}: " . $e->getMessage());
            return self::state($k, 'error', 502);
        }
        App::after(static fn() => App::db()->run('UPDATE zoom_reg SET clicks = clicks + 1, last_click = ?, first_click = CASE first_click WHEN 0 THEN ? ELSE first_click END
            WHERE class_id = ? AND user_id = ?', [time(), time(), $k['id'], $u['id']]));
        return $res;
    }

    private static function state(array $k, string $state = '', int $status = 200, string $layout = 'layout'): Response
    {
        $state = $state ?: Classes::state($k);
        $res = View::page('zoom::state', ['k' => $k, 'state' => $state, 'opens' => Classes::opensAt($k), 'back' => $layout === 'layout' ? "/courses/{$k['course_id']}" : ''],
            ['title' => $k['title'], 'nav' => 'courses', 'layout' => $layout, 'back' => $k['guest_token'] ? "/guest/{$k['guest_token']}" : '/login']);
        $res->status = $status;
        return $res->header('Cache-Control', 'no-store');
    }

    // ---- guests ---------------------------------------------------------------------------------------------------------

    public static function guest(Request $r): Response
    {
        $k = self::guestClass($r);
        return $k instanceof Response ? $k : self::guestForm($k, self::mine($r, $k)['name'] ?? '');
    }

    public static function guestJoin(Request $r): Response
    {
        $k = self::guestClass($r);
        if ($k instanceof Response) {
            return $k;
        }
        $name = Links::cleanGuestName($r->str('name', 200));
        $g = self::mine($r, $k);
        if ($r->str('website') !== '') { // a field people do not see
            return self::guestForm($k, $name, 'zoom.join_error');
        }
        if (mb_strlen($name) < 2 || !preg_match('/\p{L}/u', $name)) {
            return self::guestForm($k, $name, 'zoom.guest_bad_name');
        }
        if (!$g || $g['name'] !== $name) {
            if ((int)App::db()->val('SELECT COUNT(*) FROM zoom_guest WHERE class_id = ?', [$k['id']]) >= (int)App::setting('zoom.guest_max')) {
                return self::guestForm($k, $name, 'zoom.guest_full');
            }
            if (!Throttle::hit("zoom-guest|{$k['id']}|{$r->ip()}", self::GUESTS_PER_ADDRESS, 3600)) {
                return self::guestForm($k, $name, 'zoom.guest_wait', 429);
            }
            try {
                $g = Links::guest($k, $name);
            } catch (ZoomError $e) {
                Log::write('WARN', "zoom guest class {$k['id']}: " . $e->getMessage());
                return self::guestForm($k, $name, 'zoom.join_error', 502);
            }
        }
        App::db()->run('UPDATE zoom_guest SET clicks = clicks + 1 WHERE id = ?', [$g['id']]);
        return Zoom::go($g['join_url'])->cookie(Auth::cookieName('g'), "{$k['id']}.{$g['id']}." . self::mark($k, (int)$g['id']), ['expires' => time() + 86400]);
    }

    private static function guestClass(Request $r): array|Response
    {
        $k = App::db()->one(Classes::SELECT . 'WHERE k.guest_token = ?', [$r->str('token', 64)]);
        if (!$k) {
            $res = View::page('zoom::state', ['k' => null, 'state' => 'invalid', 'opens' => 0, 'back' => ''], ['title' => t('zoom.guest_title'), 'layout' => 'layout-plain']);
            $res->status = 404;
            return $res;
        }
        return Classes::canJoin($k) ? $k : self::state($k, '', 200, 'layout-plain');
    }

    /** The guest who used this browser before, from a signed cookie: the same name keeps the same Zoom link. */
    private static function mine(Request $r, array $k): ?array
    {
        [$class, $id, $mac] = explode('.', (string)($r->cookies[Auth::cookieName('g')] ?? ''), 3) + ['', '', ''];
        return $class === (string)$k['id'] && ctype_digit($id) && hash_equals(self::mark($k, (int)$id), $mac)
            ? App::db()->one("SELECT * FROM zoom_guest WHERE id = ? AND class_id = ? AND status = 'active'", [(int)$id, $k['id']]) : null;
    }

    private static function mark(array $k, int $id): string
    {
        return App::hmac("zoom-guest|{$k['id']}|$id");
    }

    private static function guestForm(array $k, string $name, string $error = '', int $status = 0): Response
    {
        Zoom::allow('form-action'); // the form ends at Zoom
        $res = View::page('zoom::guest', ['k' => $k, 'name' => $name, 'error' => $error], ['title' => t('zoom.guest_title'), 'layout' => 'layout-plain', 'back' => "/guest/{$k['guest_token']}"]);
        $res->status = $status ?: ($error === '' ? 200 : 422);
        return $res->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'same-origin');
    }

    // ---- recordings -----------------------------------------------------------------------------------------------------

    public static function recordings(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        $staff = Auth::isStaff();
        return View::page('zoom::recordings', ['c' => $c, 'staff' => $staff, 'rows' => App::db()->all('SELECT r.*, k.title, k.id AS class FROM zoom_rec r JOIN zoom_class k ON k.id = r.class_id
            WHERE k.course_id = ?' . ($staff ? '' : ' AND r.published_at > 0') . ' AND ' . Audience::MINE . ' ORDER BY r.started_at DESC LIMIT 200', [$c['id'], ...Audience::me()])],
            ['title' => t('zoom.recordings'), 'nav' => 'courses']);
    }

    public static function watch(Request $r): Response
    {
        $rec = App::db()->one('SELECT r.*, k.title, k.course_id, k.meeting_id, k.audience FROM zoom_rec r JOIN zoom_class k ON k.id = r.class_id WHERE r.id = ?', [$r->int('id')]) ?? throw new HttpError(404);
        $c = Access::course((int)$rec['course_id']);
        $staff = Auth::isStaff();
        if (!$staff && !$rec['published_at']) {
            throw new HttpError(404, t('zoom.rec_not_ready'));
        }
        if (!$staff && !Audience::invited(['id' => $rec['class_id']] + $rec, (int)Auth::user()['id'])) {
            throw new HttpError(403, App::filter('zoom.not_listed', t('zoom.join_not_listed'), $rec));
        }
        $agent = (string)($r->server['HTTP_USER_AGENT'] ?? '');
        $src = Recordings::player($rec, $agent);
        if ($src !== '') {
            Zoom::allow('frame-src');
        }
        if (!$staff && $r->method === 'GET' && !Courses::isPrefetch($r)) {
            App::after(static fn() => App::db()->run('UPDATE zoom_rec SET views = views + 1 WHERE id = ?', [$rec['id']]));
        }
        return View::page('zoom::watch', ['c' => $c, 'rec' => $rec, 'src' => $src, 'staff' => $staff, 'phone' => Recordings::phonePlayer($agent), 'alone' => Recordings::startsAlone($agent)], ['title' => $rec['title'], 'nav' => 'courses'])->header('Cache-Control', 'no-store');
    }
}
