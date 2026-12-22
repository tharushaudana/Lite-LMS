<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, Auth, DB, HttpError, Request, Response, View};

/** Local pages that stand in for Zoom in practice mode. */
final class PracticePages
{
    private static function only(): void
    {
        if (Zoom::live()) {
            throw new HttpError(404);
        }
    }

    public static function join(Request $r): Response
    {
        self::only();
        $key = $r->str('key', 30);
        $k = $name = null;
        foreach ($key === '' ? [] : ['zoom_reg', 'zoom_guest', 'zoom_cohost'] as $t) {
            if ($x = App::db()->one("SELECT class_id, name FROM $t WHERE registrant_id = ?", [$key])) {
                $name = $x['name'];
                $k = Classes::find((int)$x['class_id']);
                break;
            }
        }
        return self::page(['kind' => 'join', 'name' => $name, 'k' => $k]);
    }

    public static function file(Request $r): Response
    {
        self::only();
        return self::page(['kind' => 'file', 'name' => null, 'k' => null]);
    }

    public static function host(Request $r): Response
    {
        self::only();
        return self::page(['kind' => 'host', 'name' => null, 'k' => Classes::find($r->int('id'))]);
    }

    private static function page(array $d): Response
    {
        return View::page('zoom::practice', $d, ['title' => t('zoom.practice'), 'nav' => 'zoom', 'layout' => Auth::user() ? 'layout' : 'layout-plain'])->header('Cache-Control', 'no-store');
    }

    /** Pretend that the class starts or ends, through the same code as Zoom's events. */
    public static function play(Request $r): Response
    {
        self::only();
        $k = Classes::find($r->int('id'));
        $event = ['start' => 'meeting.started', 'end' => 'meeting.ended'][$r->str('do')] ?? throw new HttpError(422);
        if (!str_starts_with($k['meeting_id'], 'P')) { // imported classes keep their real history
            return Response::redirect("/zoom/{$k['id']}", t('zoom.practice_imported'), 'warn');
        }
        App::db()->tx(static fn(DB $db) => Webhook::apply(['event' => $event, 'event_ts' => time() * 1000, 'payload' => ['object' => ['id' => $k['meeting_id'], 'uuid' => $k['meeting_id'] . '#1']]]));
        if ($r->str('do') === 'end' && Classes::find((int)$k['id'])['status'] === 'ended') {
            Attendance::load(Classes::find((int)$k['id']));
            Recordings::find(2);
        }
        return Response::redirect("/zoom/{$k['id']}");
    }
}
