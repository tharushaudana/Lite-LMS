<?php
declare(strict_types=1);

namespace LitePlugin\Payments;

use Lite\{Access, App, Audit, Auth, DB, HttpError, Request, Response, View};
use LitePlugin\Zoom\Audience;

/** Courses, then the dates of a course, then the students of a date. */
final class Pages
{
    /** Every student of the course with the tick of date d. */
    private const ROWS = "SELECT u.id, u.student_id, u.name, u.phone, u.status AS account, e.status AS access, COALESCE(m.paid, 0) AS paid, COALESCE(m.slip, '') AS slip, m.marked_at, a.name AS marker
        FROM pay_date d JOIN enrolments e ON e.course_id = d.course_id JOIN users u ON u.id = e.user_id AND u.role = 'student'
        LEFT JOIN pay_mark m ON m.date_id = d.id AND m.user_id = u.id LEFT JOIN users a ON a.id = m.marked_by WHERE d.id = ? ";

    public static function day(string $day): string
    {
        return (new \DateTimeImmutable($day))->format('D, j M Y');
    }

    private static function find(int $id): array
    {
        return App::db()->one('SELECT d.*, c.code, c.title AS course FROM pay_date d JOIN courses c ON c.id = d.course_id WHERE d.id = ?', [$id]) ?? throw new HttpError(404);
    }

    private static function student(int $dateId, int $userId): array
    {
        return App::db()->one(self::ROWS . 'AND u.id = ?', [$dateId, $userId]) ?? throw new HttpError(404);
    }

    public static function index(Request $r): Response
    {
        // The latest date is the one made last: the same one that a new class takes.
        return View::page('payments::index', ['courses' => App::db()->all('SELECT c.id, c.code, c.title, d.day, (SELECT COUNT(*) FROM pay_mark m WHERE m.date_id = d.id AND m.paid = 1) AS paid
            FROM courses c LEFT JOIN pay_date d ON d.id = (SELECT MAX(id) FROM pay_date WHERE course_id = c.id) ORDER BY c.position, c.id')],
            ['title' => t('payments.nav'), 'nav' => 'payments']);
    }

    // ---- dates of a course ---------------------------------------------------------------------------------------------

    public static function course(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        return View::page('payments::course', ['c' => $c, 'dates' => App::db()->all('SELECT d.id, d.day, (SELECT COUNT(*) FROM pay_mark m WHERE m.date_id = d.id AND m.paid = 1) AS paid
            FROM pay_date d WHERE d.course_id = ? ORDER BY d.id DESC', [$c['id']])], ['title' => t('payments.nav') . ', ' . $c['code'], 'nav' => 'payments']);
    }

    public static function addDate(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        $day = $r->str('day', 10);
        $at = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if (!$at || $at->format('Y-m-d') !== $day || abs($at->getTimestamp() - time()) > 3 * 365 * 86400) {
            return Response::redirect("/payments/course/{$c['id']}", t('payments.bad_day'), 'bad');
        }
        $new = App::db()->run('INSERT OR IGNORE INTO pay_date(course_id, day, created_by, created_at) VALUES(?, ?, ?, ?)', [$c['id'], $day, Auth::user()['id'], time()]);
        $id = (int)App::db()->val('SELECT id FROM pay_date WHERE course_id = ? AND day = ?', [$c['id'], $day]);
        $new && Audit::add('payments.date', null, (int)$c['id'], $day);
        return Response::redirect("/payments/$id", t($new ? 'payments.date_added' : 'payments.date_exists'), $new ? 'ok' : 'warn');
    }

    public static function deleteDate(Request $r): Response
    {
        $d = self::find($r->int('id'));
        $slips = App::db()->tx(static function (DB $db) use ($d): ?array {
            if ($db->val("SELECT 1 FROM zoom_class WHERE audience = ? AND status IN ('scheduled', 'live')", [Hooks::key((int)$d['id'])])) {
                return null;
            }
            $slips = $db->col('SELECT slip FROM pay_mark WHERE date_id = ?', [$d['id']]);
            $db->run('DELETE FROM pay_date WHERE id = ?', [$d['id']]);
            return $slips;
        });
        if ($slips === null) {
            return Response::redirect("/payments/{$d['id']}", t('payments.date_used'), 'bad');
        }
        Slips::delete($slips);
        Audit::add('payments.date_deleted', null, (int)$d['course_id'], $d['day']);
        return Response::redirect("/payments/course/{$d['course_id']}", t('payments.date_deleted'));
    }

    // ---- students of a date --------------------------------------------------------------------------------------------

    public static function date(Request $r): Response
    {
        $d = self::find($r->int('id'));
        $rows = App::db()->all(self::ROWS . 'ORDER BY u.student_id, u.name', [$d['id']]);
        $classes = App::db()->all("SELECT id, title, starts_at FROM zoom_class WHERE audience = ? AND status IN ('scheduled', 'live') ORDER BY starts_at", [Hooks::key((int)$d['id'])]);
        // no-store: the Back button must never show old ticks.
        return View::page('payments::date', ['d' => $d, 'rows' => $rows, 'classes' => $classes, 'paid' => array_sum(array_column($rows, 'paid'))],
            ['title' => self::day($d['day']) . ', ' . $d['code'], 'nav' => 'payments'])->header('Cache-Control', 'no-store');
    }

    /** One student: paid=1 or paid=0 and/or a slip. The form says the wanted state, so pressing twice or two people at once do no harm. */
    public static function mark(Request $r): Response
    {
        $d = self::find($r->int('id'));
        $u = self::student((int)$d['id'], $r->int('user'));
        $slip = Slips::receive($r);
        $paid = $r->str('paid');
        if ($slip === '' && !in_array($paid, ['0', '1'], true)) {
            throw new HttpError(422, t('payments.slip_none'));
        }
        $paid = $slip !== '' ? 1 : (int)$paid; // somebody who sent a slip has paid
        try {
            $old = App::db()->tx(static function (DB $db) use ($d, $u, $paid, $slip): array {
                $old = $db->one('SELECT paid, slip FROM pay_mark WHERE date_id = ? AND user_id = ?', [$d['id'], $u['id']]) ?? ['paid' => 0, 'slip' => ''];
                if ($old['paid'] !== $paid || $slip !== '') {
                    $db->run("INSERT INTO pay_mark(date_id, user_id, paid, slip, marked_by, marked_at) VALUES(?, ?, ?, ?, ?, ?) ON CONFLICT(date_id, user_id) DO UPDATE SET
                        paid = excluded.paid, slip = CASE excluded.slip WHEN '' THEN slip ELSE excluded.slip END, marked_by = excluded.marked_by, marked_at = excluded.marked_at",
                        [$d['id'], $u['id'], $paid, $slip, Auth::user()['id'], time()]);
                }
                return $old;
            });
        } catch (\Throwable $e) {
            Slips::delete([$slip]);
            throw $e;
        }
        $slip !== '' && Slips::delete([$old['slip']]);
        if ($old['paid'] !== $paid) {
            Audit::add($paid ? 'payments.paid' : 'payments.unpaid', $u, (int)$d['course_id'], $d['day']);
            Audience::refresh(Hooks::key((int)$d['id']));
        }
        if ($r->wantsJson()) {
            return Response::json(['row' => View::render('payments::row', ['d' => $d, 'u' => self::student((int)$d['id'], (int)$u['id'])])]);
        }
        return Response::redirect($r->str('back') === 'slip' ? "/payments/{$d['id']}/{$u['id']}" : "/payments/{$d['id']}#u{$u['id']}", t('form.saved'));
    }

    // ---- the slip of one student -----------------------------------------------------------------------------------------

    public static function slip(Request $r): Response
    {
        $d = self::find($r->int('id'));
        $u = self::student((int)$d['id'], $r->int('user'));
        return View::page('payments::slip', ['d' => $d, 'u' => $u], ['title' => t('payments.slip') . ', ' . $u['name'], 'nav' => 'payments'])->header('Cache-Control', 'no-store');
    }

    public static function slipFile(Request $r): Response
    {
        return Slips::send(self::student($r->int('id'), $r->int('user'))['slip']);
    }

    public static function removeSlip(Request $r): Response
    {
        $d = self::find($r->int('id'));
        $u = self::student((int)$d['id'], $r->int('user'));
        if ($u['slip'] !== '') {
            App::db()->update('pay_mark', ['slip' => ''], ['date_id' => $d['id'], 'user_id' => $u['id'], 'slip' => $u['slip']]);
            Slips::delete([$u['slip']]);
            Audit::add('payments.slip_removed', $u, (int)$d['course_id'], $d['day']);
        }
        return Response::redirect("/payments/{$d['id']}#u{$u['id']}", t('payments.slip_removed'));
    }
}
