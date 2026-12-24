<?php
declare(strict_types=1);

namespace LitePlugin\Payments;

use Lite\{App, Auth, DB, Request, View};

/** What the class form, the Zoom links and account deletion need from the payment dates. The key of a date is "payments:<id>". */
final class Hooks
{
    public static function key(int $dateId): string
    {
        return "payments:$dateId";
    }

    private static function dateId(string $key): int
    {
        return preg_match('/^payments:(\d+)$/D', $key, $m) ? (int)$m[1] : 0;
    }

    /** "Who can join" in the class form. $d: courses (id => code), class (null = new), post (what was sent, after an error). */
    public static function field(array $d): string
    {
        $dates = [];
        $ids = array_keys($d['courses']);
        foreach (App::db()->all('SELECT d.id, d.course_id, d.day, (SELECT COUNT(*) FROM pay_mark m WHERE m.date_id = d.id AND m.paid = 1) AS paid
                FROM pay_date d WHERE d.course_id IN (' . DB::marks($ids) . ') ORDER BY d.id DESC LIMIT 300', $ids) as $x) {
            $dates[$x['course_id']][] = $x;
        }
        $now = $d['class'] ? self::dateId($d['class']['audience']) : 0;
        $who = $d['post']['who'] ?? ($d['class'] && !$now ? 'all' : 'paid');
        return View::render('payments::field', ['courses' => $d['courses'], 'dates' => $dates, 'who' => $who, 'now' => $now, 'post' => $d['post'], 'new' => !$d['class'], 'admin' => Auth::atLeast('admin')]);
    }

    /** The class form was sent with "students who paid". */
    public static function audience(?array $a, string $who, array $course, Request $r): ?array
    {
        if ($who !== 'paid') {
            return $a;
        }
        $x = App::db()->one('SELECT id, day FROM pay_date WHERE id = ? AND course_id = ?', [$r->int("pay_date_{$course['id']}"), $course['id']]);
        return $x ? ['audience' => self::key((int)$x['id']), 'audience_label' => t('payments.label', ['day' => Pages::day($x['day'])])]
            : ['error' => t('payments.need_date', ['course' => $course['code']])];
    }

    /** Students on the list of a class: everybody ticked as paid. */
    public static function invited(?array $list, string $audience): ?array
    {
        $id = self::dateId($audience);
        return $id ? array_map('intval', App::db()->col('SELECT user_id FROM pay_mark WHERE date_id = ? AND paid = 1', [$id])) : $list;
    }

    public static function notListed(string $text, array $class): string
    {
        return self::dateId($class['audience']) ? t('payments.not_marked') : $text;
    }

    public static function userDeleting(array $u): void
    {
        Slips::delete(App::db()->col('SELECT slip FROM pay_mark WHERE user_id = ?', [$u['id']]));
    }

    public static function courseDeleting(array $c): void
    {
        Slips::delete(App::db()->col('SELECT m.slip FROM pay_mark m JOIN pay_date d ON d.id = m.date_id WHERE d.course_id = ?', [$c['id']]));
    }
}
