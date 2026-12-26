<?php
declare(strict_types=1);

namespace Lite\Controllers;

use Lite\{Access, App, Auth, HttpError, Phone, Request, Response, Users, View, WhatsApp};

/** The Students page: list, one student, access per course, log. Plugins add tabs ("tabs") and panels ("slot:student.panel"). */
final class Students
{
    private const PER_PAGE = 40;

    /** @return array{0:string,1:array} */
    private static function where(Request $r): array
    {
        $w = ["u.role = 'student'"];
        $p = [];
        $q = $r->str('q', 80);
        if ($q !== '') {
            $like = '%' . strtr($q, ['\\' => '\\\\', '%' => '\%', '_' => '\_']) . '%';
            $or = "u.name LIKE ? ESCAPE '\\' OR u.username LIKE ? ESCAPE '\\' OR u.student_id LIKE ? ESCAPE '\\'";
            array_push($p, $like, $like, $like);
            $digits = (string)preg_replace('/\D/', '', $q);
            if (strlen($digits) >= 6) { // 077..., 77... and +9477... all match on the last digits
                $or .= ' OR u.phone LIKE ?';
                $p[] = '%' . substr($digits, -min(9, strlen($digits)));
            }
            $w[] = "($or)";
        }
        $course = $r->int('course');
        $status = in_array($r->str('status'), ['active', 'revoked'], true) ? $r->str('status') : '';
        if ($course || $status !== '') {
            $w[] = 'EXISTS (SELECT 1 FROM enrolments e WHERE e.user_id = u.id' . ($course ? ' AND e.course_id = ?' : '') . ($status ? ' AND e.status = ?' : '') . ')';
            array_push($p, ...($course ? [$course] : []), ...($status ? [$status] : []));
        }
        if ($r->str('seen') === 'never') {
            $w[] = 'u.last_login_at = 0';
        }
        return [implode(' AND ', $w), $p];
    }

    public static function index(Request $r): Response
    {
        [$w, $p] = self::where($r);
        $db = App::db();
        $total = (int)$db->val("SELECT COUNT(*) FROM users u WHERE $w", $p);
        $page = max(1, min($r->int('page', 1), (int)ceil($total / self::PER_PAGE) ?: 1));
        $rows = $db->all("SELECT u.id, u.student_id, u.name, u.username, u.phone, u.status, u.last_seen_at, u.last_login_at, u.created_at
            FROM users u WHERE $w ORDER BY u.id DESC LIMIT ? OFFSET ?", [...$p, self::PER_PAGE, ($page - 1) * self::PER_PAGE]);
        $access = [];
        $ids = array_column($rows, 'id');
        foreach ($db->all('SELECT user_id, course_id, status FROM enrolments WHERE user_id IN (' . \Lite\DB::marks($ids) . ')', $ids) as $e) {
            $access[$e['user_id']][$e['course_id']] = $e['status'];
        }
        $courses = $db->all('SELECT id, code, title FROM courses ORDER BY position, id');
        return View::page('students/index', ['rows' => $rows, 'access' => $access, 'total' => $total, 'page' => $page, 'pages' => (int)ceil($total / self::PER_PAGE),
            'courses' => array_column($courses, 'code', 'id'), 'titles' => array_column($courses, 'title', 'id'), 'f' => ['q' => $r->str('q', 80), 'course' => $r->int('course'), 'status' => $r->str('status'), 'seen' => $r->str('seen')]],
            ['title' => t('nav.students'), 'nav' => 'students']);
    }

    /** @return array<int,string> id => code */
    private static function courses(): array
    {
        return App::db()->map('SELECT id, code FROM courses ORDER BY position, id');
    }

    private static function student(int $id): array
    {
        $u = Users::find($id);
        return $u !== null && $u['role'] === 'student' ? $u : throw new HttpError(404);
    }

    public static function show(Request $r): Response
    {
        return self::page(self::student($r->int('id')));
    }

    private static function page(array $s, ?array $login = null): Response
    {
        $db = App::db();
        $res = View::page('students/show', ['s' => $s, 'login' => $login,
            'courses' => $db->all('SELECT c.id, c.code, c.title, e.status, e.updated_at FROM courses c
                LEFT JOIN enrolments e ON e.course_id = c.id AND e.user_id = ? ORDER BY c.position, c.id', [$s['id']]),
            'log' => $db->all('SELECT a.at, a.action, a.note, c.code, x.name AS actor FROM audit a LEFT JOIN courses c ON c.id = a.course_id
                LEFT JOIN users x ON x.id = a.actor_id WHERE a.user_id = ? ORDER BY a.at DESC, a.id DESC LIMIT 12', [$s['id']])],
            ['title' => $s['name'], 'nav' => 'students']);
        if ($login !== null) { // the page holds a password: never keep it in any cache
            $res->header('Cache-Control', 'no-store');
        }
        return $res;
    }

    public static function create(Request $r): Response
    {
        return self::createForm(['name' => '', 'phone' => '', 'courses' => []], '');
    }

    private static function createForm(array $d, string $error): Response
    {
        $p = View::page('students/new', ['d' => $d, 'error' => $error, 'courses' => self::courses()], ['title' => t('students.add'), 'nav' => 'students']);
        $p->status = $error === '' ? 200 : 422;
        return $p;
    }

    public static function store(Request $r): Response
    {
        $d = ['name' => (string)preg_replace('/\s+/u', ' ', $r->str('name', 100)), 'phone' => $r->str('phone', 30), 'courses' => array_map('intval', $r->list('courses'))];
        $phone = Phone::normalise($d['phone']);
        if (mb_strlen($d['name']) < 2) {
            return self::createForm($d, t('students.bad_name'));
        }
        if ($phone === null) {
            return self::createForm($d, t('students.bad_phone'));
        }
        if ($u = Users::byPhone($phone)) {
            return $u['role'] === 'student' ? Response::redirect("/students/{$u['id']}", t('students.exists'), 'warn')
                : self::createForm($d, t('students.exists'));
        }
        return self::page(...self::register($d['name'], $phone, $d['courses']));
    }

    /**
     * Create a student with access to courses (also used by the registration plugin).
     *
     * @param list<int> $courseIds
     * @return array{0:array,1:array} student, login details for the WhatsApp box
     */
    public static function register(string $name, string $phone, array $courseIds, string $note = ''): array
    {
        [$u, $pw] = Users::create(['username' => Phone::local($phone), 'name' => $name, 'phone' => $phone], $note);
        $titles = [];
        foreach (App::db()->all('SELECT id, code, title FROM courses WHERE id IN (' . \Lite\DB::marks($courseIds) . ')', $courseIds) as $c) {
            Access::set($u, $c, 'active');
            $titles[] = $c['title'];
        }
        return [$u, self::loginBox($u, $pw, $titles, 'new')];
    }

    /** Text and link for sending login details. $kind: new, reset, existing. */
    public static function loginBox(array $u, string $pw, array $courseTitles, string $kind): array
    {
        $text = t("wa.$kind", ['name' => Users::firstName($u), 'site' => App::cfg('name'), 'url' => full_url('/login'), 'username' => $u['username'],
            'password' => $pw, 'id' => (string)$u['student_id'], 'courses' => implode("\n", array_map(static fn($c) => "• $c", $courseTitles))]);
        return ['kind' => $kind, 'password' => $pw, 'text' => $text, 'link' => WhatsApp::link($u['phone'], $text)];
    }

    public static function act(Request $r): Response
    {
        $s = self::student($r->int('id'));
        $back = $r->str('back') === 'list' ? '/students' . (str_starts_with($q = $r->str('query', 300), '?') ? $q : '') : "/students/{$s['id']}";
        $note = $r->str('note', 200);
        switch ($r->str('do')) {
            case 'revoke':
            case 'restore':
            case 'give':
                if ($r->str('do') === 'give' && ($ids = array_map('intval', $r->list('courses')))) { // several at once, from the list
                    $add = App::db()->all('SELECT id, code, title FROM courses WHERE id IN (' . \Lite\DB::marks($ids) . ') ORDER BY position, id', $ids) ?: throw new HttpError(404);
                    foreach ($add as $c) {
                        Access::set($s, $c, 'active', $note);
                    }
                    return Response::redirect($back, t('students.done_active', ['name' => $s['name'], 'course' => implode(', ', array_column($add, 'code'))]));
                }
                if (!$r->int('course')) { // the list asks for the course in its dialog; without JavaScript, choose it on the student's page
                    return Response::redirect("/students/{$s['id']}");
                }
                $c = App::db()->one('SELECT id, code, title FROM courses WHERE id = ?', [$r->int('course')]) ?? throw new HttpError(404);
                $status = $r->str('do') === 'revoke' ? 'revoked' : 'active';
                Access::set($s, $c, $status, $note);
                return Response::redirect($back, t("students.done_$status", ['name' => $s['name'], 'course' => $c['code']]), $status === 'revoked' ? 'warn' : 'ok');
            case 'password':
                $pw = Users::resetPassword($s);
                $titles = App::db()->col("SELECT c.title FROM enrolments e JOIN courses c ON c.id = e.course_id WHERE e.user_id = ? AND e.status = 'active'", [$s['id']]);
                return self::page(self::student((int)$s['id']), self::loginBox($s, $pw, $titles, 'reset'));
            case 'save':
                $name = (string)preg_replace('/\s+/u', ' ', $r->str('name', 100));
                $phone = Phone::normalise($r->str('phone', 30));
                $owner = $phone ? Users::byPhone($phone) : null;
                if (mb_strlen($name) < 2 || $phone === null || ($owner && $owner['id'] !== $s['id'])) {
                    return Response::redirect($back, t($phone === null ? 'students.bad_phone' : ($owner ? 'students.exists' : 'students.bad_name')), 'bad');
                }
                App::db()->update('users', ['name' => $name, 'phone' => $phone, 'updated_at' => time()], ['id' => $s['id']]);
                \Lite\Audit::add('user.edit', $s);
                App::fire('user.updated', self::student((int)$s['id']));
                return Response::redirect($back, t('form.saved'));
            case 'delete':
                if ($r->str('confirm_word') !== 'DELETE') {
                    return Response::redirect($back, t('form.type_delete'), 'bad');
                }
                Users::delete($s);
                return Response::redirect($r->str('back') === 'list' ? $back : '/students', t('students.deleted', ['name' => Users::label($s)]));
        }
        throw new HttpError(422);
    }

    /** Revoke or restore one course for many students: the ticked ones, or everybody. */
    public static function bulk(Request $r): Response
    {
        $c = App::db()->one('SELECT id, code, title FROM courses WHERE id = ?', [$r->int('course')]);
        if ($c === null) {
            return Response::redirect('/students', t('students.choose_course'), 'bad');
        }
        $to = $r->str('do') === 'revoke' ? 'revoked' : 'active';
        $ids = $r->bool('everyone') ? null : array_map('intval', $r->list('ids'));
        if ($ids === []) {
            return Response::redirect('/students?course=' . $c['id'], t('students.choose_some'), 'bad');
        }
        $rows = App::db()->all("SELECT u.id, u.student_id, u.name, u.role FROM enrolments e JOIN users u ON u.id = e.user_id
            WHERE e.course_id = ? AND e.status = ? AND u.role = 'student'" . ($ids === null ? '' : ' AND u.id IN (' . \Lite\DB::marks($ids) . ')'),
            [$c['id'], $to === 'revoked' ? 'active' : 'revoked', ...($ids ?? [])]);
        foreach ($rows as $s) {
            Access::set($s, $c, $to, $r->str('note', 200));
        }
        return Response::redirect('/students?course=' . $c['id'], t("students.bulk_$to", ['n' => count($rows), 'course' => $c['code']]), $to === 'revoked' ? 'warn' : 'ok');
    }

    public static function log(Request $r): Response
    {
        $page = max(1, $r->int('page', 1));
        $rows = App::db()->all('SELECT a.*, c.code, x.name AS actor, u.id AS still FROM audit a LEFT JOIN courses c ON c.id = a.course_id
            LEFT JOIN users x ON x.id = a.actor_id LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 51 OFFSET ?', [($page - 1) * 50]);
        return View::page('students/log', ['rows' => array_slice($rows, 0, 50), 'page' => $page, 'more' => count($rows) > 50], ['title' => t('students.tab_log'), 'nav' => 'students']);
    }

    /** CSV of the filtered list. Cells that a spreadsheet could run as a formula get a leading apostrophe. */
    public static function export(Request $r): Response
    {
        [$w, $p] = self::where($r);
        $rows = App::db()->all("SELECT u.student_id, u.name, u.phone, u.username, u.created_at, u.last_seen_at,
            (SELECT group_concat(c.code || CASE e.status WHEN 'active' THEN '' ELSE ' (revoked)' END, ', ') FROM enrolments e JOIN courses c ON c.id = e.course_id WHERE e.user_id = u.id) AS courses
            FROM users u WHERE $w ORDER BY u.id", $p);
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, ['Student ID', 'Name', 'Phone', 'Username', 'Registered', 'Last seen', 'Courses'], ',', '"', '');
        foreach ($rows as $x) {
            $x['phone'] = Phone::local($x['phone']);
            $x['created_at'] = when($x['created_at'], 'Y-m-d');
            $x['last_seen_at'] = when($x['last_seen_at'], 'Y-m-d H:i');
            fputcsv($h, array_map(static fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'$v" : (string)$v, array_values($x)), ',', '"', '');
        }
        rewind($h);
        \Lite\Audit::add('students.export', null, null, count($rows) . ' rows');
        $res = new Response((string)stream_get_contents($h));
        $res->headers = ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="students-' . when(time(), 'Ymd') . '.csv"', 'Cache-Control' => 'no-store'];
        return $res;
    }
}
