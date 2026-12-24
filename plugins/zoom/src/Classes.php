<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, Audit, Auth, DB, Html, HttpError, Jobs};

/** Create, change and cancel classes, and the words around them. A class row here always carries its course ("code", "course"). */
final class Classes
{
    public const LENGTHS = [30, 45, 60, 90, 120, 150, 180, 210, 240, 300];
    public const SELECT = 'SELECT k.*, c.code, c.title AS course FROM zoom_class k JOIN courses c ON c.id = k.course_id ';
    /** Live, or planned and not over. */
    public const CURRENT = "(k.status = 'live' OR (k.status = 'scheduled' AND k.starts_at + k.minutes * 60 > ?))";

    public static function find(int $id): array
    {
        return App::db()->one(self::SELECT . 'WHERE k.id = ?', [$id]) ?? throw new HttpError(404);
    }

    public static function isOpen(array $k): bool
    {
        return $k['status'] === 'scheduled' || $k['status'] === 'live';
    }

    /** scheduled, soon (students can join), live, ended or cancelled */
    public static function state(array $k): string
    {
        return $k['status'] === 'scheduled' && time() >= self::opensAt($k) ? 'soon' : $k['status'];
    }

    public static function opensAt(array $k): int
    {
        return $k['starts_at'] - 60 * (int)App::setting('zoom.join_minutes');
    }

    public static function canJoin(array $k): bool
    {
        return in_array(self::state($k), ['soon', 'live'], true);
    }

    public static function length(int $minutes): string
    {
        return $minutes < 60 ? t('zoom.len_m', ['m' => $minutes]) : ($minutes % 60 ? t('zoom.len_hm', ['h' => intdiv($minutes, 60), 'm' => $minutes % 60])
            : t('zoom.len_h', ['h' => intdiv($minutes, 60)]));
    }

    // ---- changes ---------------------------------------------------------------------------------------------------

    /** @param array $d title, notes, starts_at, minutes and, from Audience::read(), audience and audience_label */
    public static function create(array $course, array $d, bool $announce): array
    {
        $api = Zoom::api();
        $m = $api->create(self::meeting($course['code'], $d));
        $now = time();
        try {
            $id = App::db()->insert('zoom_class', $d + ['course_id' => $course['id'], 'meeting_id' => $m['id'], 'uuid' => $m['uuid'],
                'guest_token' => App::setting('zoom.guest_link') ? str_random(20) : null, 'created_by' => Auth::user()['id'] ?? null, 'created_at' => $now, 'updated_at' => $now]);
        } catch (\Throwable $e) {
            $api->delete($m['id']); // no meeting without a class
            throw $e;
        }
        $k = self::find($id);
        $k['audience'] === '' || Audience::refresh($k['audience']);
        if ($announce) {
            App::db()->update('zoom_class', ['announcement_id' => self::announce($k, 'new')], ['id' => $id]);
        }
        Audit::add('zoom.create', null, (int)$course['id'], '', $d['title']);
        Links::later($id);
        App::fire('zoom.created', $k = self::find($id));
        return $k;
    }

    /** @param array $d as for create() */
    public static function update(array $k, array $d): void
    {
        Zoom::api($k)->update($k['meeting_id'], self::meeting($k['code'], $d));
        App::db()->update('zoom_class', $d + ['updated_at' => time()], ['id' => $k['id']]);
        $new = $d + $k;
        if ($new['audience'] !== $k['audience']) {
            $new['audience'] === '' || Audience::refresh($new['audience']);
            Links::later((int)$k['id']);
        }
        if ($k['announcement_id']) {
            App::db()->update('announcements', ['title' => self::newsTitle($new, 'new'), 'body' => self::newsBody($new, 'new'), 'updated_at' => time()], ['id' => $k['announcement_id']]);
            if ($k['starts_at'] !== $d['starts_at']) {
                self::announce($new, 'moved');
            }
        }
        App::fire('zoom.updated', $new);
    }

    public static function cancel(array $k, bool $announce): void
    {
        Zoom::api($k)->delete($k['meeting_id']); // with the meeting every personal link stops working
        App::db()->tx(static function (DB $db) use ($k): void {
            $db->update('zoom_class', ['status' => 'cancelled', 'guest_token' => null, 'updated_at' => time()], ['id' => $k['id']]);
            foreach (['zoom_reg', 'zoom_cohost', 'zoom_guest'] as $t) {
                $db->update($t, ['status' => 'cancelled'], ['class_id' => $k['id']]);
            }
        });
        if ($announce) {
            self::announce($k, 'cancelled');
        }
        Audit::add('zoom.cancel', null, (int)$k['course_id'], '', $k['title']);
        App::fire('zoom.cancelled', $k);
    }

    private static function meeting(string $code, array $d): array
    {
        return ['topic' => $code . ': ' . $d['title'], 'agenda' => $d['notes'], 'starts_at' => $d['starts_at'], 'minutes' => $d['minutes']];
    }

    // ---- announcements ---------------------------------------------------------------------------------------------

    private static function announce(array $k, string $kind): int
    {
        return App::db()->insert('announcements', ['course_id' => $k['course_id'], 'title' => self::newsTitle($k, $kind), 'body' => self::newsBody($k, $kind),
            'link' => $kind === 'cancelled' ? '' : "/class/{$k['id']}", 'author_id' => Auth::user()['id'] ?? null, 'created_at' => time(), 'updated_at' => time()]);
    }

    private static function newsTitle(array $k, string $kind): string
    {
        return mb_substr(Zoom::mainLang("zoom.news_$kind", ['title' => $k['title'], 'when' => when($k['starts_at'], 'D j M, g:i A')]), 0, 200);
    }

    private static function newsBody(array $k, string $kind): string
    {
        $text = '**' . when($k['starts_at'], 'l, j F Y, g:i A') . '**, ' . Zoom::mainLang('zoom.minutes', ['n' => $k['minutes']])
            . ($k['notes'] !== '' && $kind !== 'cancelled' ? "\n\n" . $k['notes'] : '') . "\n\n" . Zoom::everyLang($kind === 'cancelled' ? 'zoom.news_cancelled_help' : 'zoom.news_help', [], "\n\n");
        return Html::clean(Html::fromText($text));
    }

    // ---- messages for WhatsApp ---------------------------------------------------------------------------------------

    private static function facts(array $k): array
    {
        return ['course' => $k['code'] . ' ' . $k['course'], 'title' => $k['title'], 'when' => when($k['starts_at'], 'l, j F Y, g:i A'),
            'length' => Zoom::mainLang('zoom.minutes', ['n' => $k['minutes']]), 'notes' => $k['notes'] !== '' ? "\n📝 " . $k['notes'] : ''];
    }

    public static function studentMessage(array $k): string
    {
        return t('zoom.wa_class', self::facts($k) + ['help' => Zoom::everyLang('zoom.wa_class_help', [], "\n\n"), 'link' => full_url("/class/{$k['id']}")]);
    }

    public static function guestMessage(array $k): string
    {
        return t('zoom.wa_class', self::facts($k) + ['help' => Zoom::everyLang('zoom.wa_guest_help', [], "\n\n"), 'link' => full_url("/guest/{$k['guest_token']}")]);
    }

    public static function cohostMessage(array $k, array $cohost): string
    {
        return t('zoom.wa_cohost', self::facts($k) + ['name' => $cohost['name'], 'link' => str_starts_with($cohost['join_url'], '/') ? full_url($cohost['join_url']) : $cohost['join_url']]);
    }
}
