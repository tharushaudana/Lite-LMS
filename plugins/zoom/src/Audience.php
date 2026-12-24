<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, Auth, DB, Log, Request};

/**
 * Classes for some students only. Another plugin offers the choice (slot "zoom.fields"), turns the form into a key
 * (filter "zoom.audience") and knows who is on the list (filter "zoom.invited"). This class keeps a copy per class.
 */
final class Audience
{
    /** SQL: is the student of enrolment "e" on the list of class "k"? */
    public const ON_LIST = "(k.audience = '' OR EXISTS (SELECT 1 FROM zoom_invite i WHERE i.class_id = k.id AND i.user_id = e.user_id))";

    /** SQL: may the signed-in user see the recordings of class "k"? Values: self::me(). */
    public const MINE = "(? = 1 OR k.audience = '' OR EXISTS (SELECT 1 FROM zoom_invite i WHERE i.class_id = k.id AND i.user_id = ?))";

    /** @return array{0:int,1:int} */
    public static function me(): array
    {
        return [(int)Auth::isStaff(), (int)(Auth::user()['id'] ?? 0)];
    }

    /**
     * The choice in a class form. A choice nobody understands is an error, never "everybody".
     *
     * @return array{0:array,1:string} columns to save ([] = the form had no such field), error
     */
    public static function read(Request $r, array $course): array
    {
        $who = $r->str('who', 40);
        if ($who === '') {
            return [[], ''];
        }
        if ($who === 'all') {
            return [['audience' => '', 'audience_label' => ''], ''];
        }
        $a = App::filter('zoom.audience', null, $who, $course, $r);
        return is_array($a) && ($a['audience'] ?? '') !== '' ? [['audience' => $a['audience'], 'audience_label' => mb_substr((string)$a['audience_label'], 0, 120)], '']
            : [[], $a['error'] ?? t('zoom.bad_audience')];
    }

    public static function invited(array $k, int $userId): bool
    {
        return $k['audience'] === '' || (bool)App::db()->val('SELECT 1 FROM zoom_invite WHERE class_id = ? AND user_id = ?', [$k['id'], $userId]);
    }

    /** The list behind $audience changed: copy it to the classes that use it and repair the links of the open ones. Ended classes need it for recordings. */
    public static function refresh(string $audience): void
    {
        // Read and copy in one transaction: two changes at the same moment cannot undo each other.
        App::db()->tx(static function (DB $db) use ($audience): void {
            $want = App::filter('zoom.invited', null, $audience);
            if (!is_array($want)) {
                Log::write('WARN', 'zoom: no plugin knows a class list, the old one stays');
                return;
            }
            foreach ($db->map("SELECT id, status = 'ended' FROM zoom_class WHERE audience = ? AND status <> 'cancelled'", [$audience]) as $id => $ended) {
                $have = array_map('intval', $db->col('SELECT user_id FROM zoom_invite WHERE class_id = ?', [$id]));
                foreach ($gone = array_diff($have, $want) as $u) {
                    $db->run('DELETE FROM zoom_invite WHERE class_id = ? AND user_id = ?', [$id, $u]);
                }
                foreach ($new = array_diff($want, $have) as $u) {
                    $db->insert('zoom_invite', ['class_id' => $id, 'user_id' => $u, 'late' => $ended], 'IGNORE');
                }
                if (!$ended && ($gone || $new)) {
                    Links::later((int)$id);
                }
            }
        });
    }

    /** Safety net of the sync job. */
    public static function refreshAll(): void
    {
        foreach (App::db()->col("SELECT DISTINCT audience FROM zoom_class WHERE audience <> '' AND status IN ('scheduled', 'live')") as $a) {
            self::refresh($a);
        }
    }

    /** Who was expected in the class, for those $classes that have a list. @return array<int,array<int,true>> class id => user id => true */
    public static function lists(array $classes): array
    {
        $ids = array_column(array_filter($classes, static fn($k) => $k['audience'] !== ''), 'id');
        $out = array_fill_keys($ids, []);
        foreach ($ids ? App::db()->all('SELECT class_id, user_id FROM zoom_invite WHERE class_id IN (' . DB::marks($ids) . ') AND late = 0', $ids) : [] as $i) {
            $out[$i['class_id']][$i['user_id']] = true;
        }
        return $out;
    }
}
