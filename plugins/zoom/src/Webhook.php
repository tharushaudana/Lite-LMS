<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, DB, Request, Response};

/** Zoom's event calls. Nothing is read from the body before its signature is right. */
final class Webhook
{
    public static function receive(Request $r): Response
    {
        $secret = Zoom::cfg('webhook_secret');
        if ($secret === '') {
            return Response::text('not set up', 503);
        }
        $body = $r->body();
        $ts = $r->header('X-Zm-Request-Timestamp');
        $sign = 'v0=' . hash_hmac('sha256', "v0:$ts:$body", $secret);
        if (!preg_match('/^\d{10}$/D', $ts) || !hash_equals($sign, $r->header('X-Zm-Signature')) || (int)$ts < time() - 7200 || (int)$ts > time() + 300) {
            return Response::text('bad signature', 401); // Zoom repeats a failed call for about an hour, hence the long window
        }
        $e = json_decode($body, true);
        if (!is_array($e) || !is_string($e['event'] ?? null)) {
            return Response::text('bad request', 400);
        }
        if ($e['event'] === 'endpoint.url_validation') {
            $plain = $e['payload']['plainToken'] ?? null;
            if (!is_string($plain) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $plain)) { // never sign text of somebody's choice
                return Response::text('bad request', 400);
            }
            return Response::json(['plainToken' => $plain, 'encryptedToken' => hash_hmac('sha256', $plain, $secret)]);
        }
        App::db()->tx(static function (DB $db) use ($body, $e): void {
            // Same transaction as the change: a repeated call does nothing, a failed one can be repeated.
            if ($db->run('INSERT OR IGNORE INTO zoom_event(hash, at) VALUES(?, ?)', [hash('sha256', $body), time()])) {
                self::apply($e);
            }
        });
        return Response::text('ok');
    }

    /** One event. Also used by the practice buttons. */
    public static function apply(array $e): void
    {
        $o = $e['payload']['object'] ?? null;
        if (!is_array($o) || !is_scalar($o['id'] ?? null)) {
            return;
        }
        $k = App::db()->one("SELECT * FROM zoom_class WHERE meeting_id = ? AND status <> 'cancelled' ORDER BY starts_at DESC", [(string)$o['id']]);
        if (!$k) {
            return; // another meeting of the host
        }
        $at = is_numeric($e['event_ts'] ?? null) ? intdiv((int)$e['event_ts'], 1000) : time();
        // The host may open the same meeting on another day, to try something. That is not this class.
        if ($k['status'] !== 'live' && !str_starts_with($k['meeting_id'], 'P') && ($at < $k['starts_at'] - 10800 || $at > $k['starts_at'] + $k['minutes'] * 60 + 10800)) {
            return;
        }
        $p = is_array($o['participant'] ?? null) ? $o['participant'] : null;
        match ($e['event']) {
            'meeting.started' => self::started($k, $o, $at),
            'meeting.ended' => self::ended($k, $o, $at),
            'meeting.participant_joined' => $p && self::joined($k, $p, $at),
            'meeting.participant_left' => $p && self::left($k, $p, $at),
            default => null,
        };
    }

    /** A meeting can run several times (host lost the connection): the first start and the last end count. */
    private static function started(array $k, array $o, int $at): void
    {
        $start = self::time($o['start_time'] ?? null, $at);
        $set = ['started_at' => $k['started_at'] ? min($k['started_at'], $start) : $start];
        if ($at >= $k['status_at']) { // an old event that arrives after "ended" must not open the class again
            $set += ['status' => 'live', 'status_at' => $at, 'ended_at' => 0, 'uuid' => self::text($o['uuid'] ?? $k['uuid'])];
        }
        App::db()->update('zoom_class', $set + ['updated_at' => time()], ['id' => $k['id']]);
    }

    private static function ended(array $k, array $o, int $at): void
    {
        if ($at < $k['status_at']) {
            return;
        }
        $db = App::db();
        $end = self::time($o['end_time'] ?? null, $at);
        $set = ['status' => 'ended', 'status_at' => $at, 'ended_at' => $end, 'uuid' => self::text($o['uuid'] ?? $k['uuid']), 'report_state' => 0, 'report_next' => 0];
        if ($end < $k['starts_at'] && $end - ($k['started_at'] ?: $end) < $k['minutes'] * 30) {
            $set = ['status' => 'scheduled', 'started_at' => 0, 'ended_at' => 0] + $set; // the host only tried it before the class
        }
        $db->update('zoom_class', $set + ['updated_at' => time()], ['id' => $k['id']]);
        $db->run("UPDATE zoom_session SET left_at = MAX(joined_at, ?) WHERE class_id = ? AND source = 'webhook' AND left_at = 0", [$end, $k['id']]);
    }

    private static function joined(array $k, array $p, int $at): void
    {
        $db = App::db();
        if ($k['status'] === 'scheduled' && $at >= $k['status_at']) { // the start event was lost or is late: the class clearly runs
            $db->update('zoom_class', ['status' => 'live', 'started_at' => $k['started_at'] ?: $at, 'updated_at' => time()], ['id' => $k['id']]);
        }
        $join = self::time($p['join_time'] ?? null, $at);
        $early = $db->val("SELECT id FROM zoom_session WHERE class_id = ? AND source = 'webhook' AND participant_id = ? AND joined_at = 0 AND left_at >= ? ORDER BY left_at", [$k['id'], self::who($p), $join]);
        if ($early) { // its "left" event arrived first
            $db->update('zoom_session', ['joined_at' => $join], ['id' => $early]);
            return;
        }
        self::add($k, $p, $join, 0);
    }

    private static function left(array $k, array $p, int $at): void
    {
        $db = App::db();
        $leave = self::time($p['leave_time'] ?? null, $at);
        $id = $db->val("SELECT id FROM zoom_session WHERE class_id = ? AND source = 'webhook' AND participant_id = ? AND left_at = 0 AND joined_at <= ? ORDER BY joined_at DESC", [$k['id'], self::who($p), $leave]);
        if ($id) {
            $db->update('zoom_session', ['left_at' => $leave], ['id' => $id]);
        } elseif ($k['status'] !== 'ended') {
            self::add($k, $p, 0, $leave);
        }
    }

    private static function add(array $k, array $p, int $join, int $leave): void
    {
        $reg = self::text($p['registrant_id'] ?? '');
        $name = self::text($p['user_name'] ?? '');
        $email = self::text($p['email'] ?? '');
        App::db()->insert('zoom_session', ['class_id' => $k['id'], 'user_id' => Attendance::matcher($k)($reg, $email, $name), 'source' => 'webhook', 'joined_at' => $join, 'left_at' => $leave]
            + Attendance::cut(['name' => $name, 'email' => $email, 'registrant_id' => $reg, 'participant_id' => self::who($p)]));
    }

    private static function who(array $p): string
    {
        return mb_substr(self::text($p['participant_uuid'] ?? '') ?: self::text($p['user_id'] ?? '') . ':' . self::text($p['user_name'] ?? ''), 0, 200);
    }

    private static function text(mixed $v): string
    {
        return is_scalar($v) ? mb_scrub((string)$v) : '';
    }

    private static function time(mixed $iso, int $else): int
    {
        return (is_string($iso) && $iso !== '' ? strtotime($iso) : false) ?: $else;
    }
}
