<?php
declare(strict_types=1);

namespace LitePlugin\Registration;

use Lite\Controllers\Students;
use Lite\{Access, App, Audit, DB, HttpError, Phone, Request, Response, Users, View};

/** Students > Requests: create the account (or give access to an existing one), reject, reopen, delete. */
final class Requests
{
    private const PER_PAGE = 40;
    private static ?int $waiting = null;

    public static function waiting(): int
    {
        return self::$waiting ??= (int)App::db()->val("SELECT COUNT(*) FROM registration_requests WHERE status = 'new'");
    }

    /** Forget the counted number after a change. */
    public static function changed(): void
    {
        self::$waiting = null;
    }

    public static function index(Request $r): Response
    {
        return self::page($r->str('show') === 'handled', max(1, $r->int('page', 1)));
    }

    /** @param array{user:array,login:array,paused:list<string>}|null $made the account that was just made */
    private static function page(bool $handled, int $page, ?array $made = null): Response
    {
        $db = App::db();
        $rows = $db->all('SELECT q.*, u.student_id FROM registration_requests q LEFT JOIN users u ON u.id = q.user_id WHERE q.status '
            . ($handled ? "<> 'new' ORDER BY q.updated_at DESC, q.id DESC" : "= 'new' ORDER BY q.created_at, q.id") . ' LIMIT ? OFFSET ?',
            [self::PER_PAGE + 1, ($page - 1) * self::PER_PAGE]);
        $more = count($rows) > self::PER_PAGE;
        $rows = array_slice($rows, 0, self::PER_PAGE);
        $phones = array_column($rows, 'phone');
        $names = array_map(Phone::local(...), $phones);
        $owner = [];
        foreach ($db->all('SELECT id, phone, username FROM users WHERE phone IN (' . DB::marks($phones) . ') OR username IN (' . DB::marks($names) . ')', [...$phones, ...$names]) as $u) {
            $owner[$u['phone'] ?? ''] = $owner[Phone::normalise($u['username']) ?? ''] = $u['id'];
        }
        $res = View::page('registration::requests', ['rows' => $rows, 'owner' => $owner, 'handled' => $handled, 'page' => $page, 'more' => $more, 'made' => $made,
            'waiting' => self::waiting(), 'codes' => $db->map('SELECT id, code FROM courses')], ['title' => t('registration.tab'), 'nav' => 'students']);
        return $made ? $res->header('Cache-Control', 'no-store') : $res; // the page holds a password
    }

    public static function act(Request $r): Response
    {
        $db = App::db();
        $q = $db->one('SELECT * FROM registration_requests WHERE id = ?', [$r->int('id')]);
        $back = '/students/requests' . ($r->str('show') === 'handled' ? '?show=handled' : '');
        if ($q === null) {
            return Response::redirect($back, t('registration.gone'), 'warn');
        }
        $who = $q['name'] . ' (' . Phone::local($q['phone']) . ')';
        self::changed();
        switch ($r->str('do')) {
            case 'create':
                return self::create($q, $back);
            case 'reject':
                if ($db->run("UPDATE registration_requests SET status = 'rejected', updated_at = ? WHERE id = ? AND status = 'new'", [time(), $q['id']])) {
                    Audit::add('registration.reject', null, null, $r->str('note', 200), $who);
                }
                return Response::redirect($back, t('registration.rejected_done', ['name' => $q['name']]), 'warn');
            case 'reopen':
                // Not when the number has sent a newer request meanwhile: one waiting request per number.
                $ok = $db->run("UPDATE OR IGNORE registration_requests SET status = 'new', updated_at = ? WHERE id = ? AND (status = 'rejected' OR user_id IS NULL)", [time(), $q['id']]);
                return Response::redirect($back, t($ok ? 'registration.reopened' : 'registration.has_newer'), $ok ? 'ok' : 'warn');
            case 'delete':
                $db->run('DELETE FROM registration_requests WHERE id = ?', [$q['id']]);
                Audit::add('registration.delete', null, null, '', $who);
                return Response::redirect($back, t('registration.deleted'));
        }
        throw new HttpError(422);
    }

    private static function create(array $q, string $back): Response
    {
        $db = App::db();
        // Take the request first, so a double press or two organisers cannot make two accounts.
        if (!$db->run("UPDATE registration_requests SET status = 'created', updated_at = ? WHERE id = ? AND status <> 'created'", [time(), $q['id']])) {
            return Response::redirect($back, t('registration.already'), 'warn');
        }
        $ids = array_map('intval', array_filter(explode(',', $q['courses'])));
        $mine = App::locale();
        try {
            $u = Users::byPhone($q['phone']);
            if ($u !== null && $u['role'] !== 'student') {
                $db->update('registration_requests', ['status' => $q['status']], ['id' => $q['id']]);
                return Response::redirect($back, t('registration.is_staff'), 'bad');
            }
            isset(App::cfg('langs')[$q['lang']]) && App::setLocale($q['lang']); // the message goes out in the student's language
            $paused = [];
            if ($u === null) {
                [$u, $login] = Students::register($q['name'], $q['phone'], $ids, t('registration.from_form'));
                $q['lang'] !== '' && $db->update('users', ['lang' => App::locale()], ['id' => $u['id']]);
            } else {
                [$login, $paused] = self::giveAccess($u, $ids);
            }
        } catch (\Throwable $e) {
            $db->update('registration_requests', ['status' => $q['status']], ['id' => $q['id']]);
            throw $e;
        } finally {
            App::setLocale($mine);
        }
        $db->update('registration_requests', ['user_id' => $u['id']], ['id' => $q['id']]);
        return self::page(false, 1, ['user' => $u, 'login' => $login, 'paused' => $paused]);
    }

    /** The number has an account: add the courses, keep the password. Revoked access is not given back here. */
    private static function giveAccess(array $u, array $ids): array
    {
        $has = App::db()->map('SELECT course_id, status FROM enrolments WHERE user_id = ?', [$u['id']]);
        $titles = $paused = [];
        foreach (App::db()->all('SELECT id, code, title FROM courses WHERE id IN (' . DB::marks($ids) . ')', $ids) as $c) {
            if (($has[$c['id']] ?? '') === 'revoked') {
                $paused[] = $c['code'];
                continue;
            }
            Access::set($u, $c, 'active', t('registration.from_form'));
            $titles[] = $c['title'];
        }
        return [Students::loginBox($u, '', $titles, 'existing'), $paused];
    }
}
