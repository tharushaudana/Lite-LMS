<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, Http};

/** Zoom REST API v2 with a Server-to-Server OAuth app. The access token (1 hour) is kept in <data>/cache, not in the database. */
final class ZoomApi implements Meetings
{
    private const BASE = 'https://api.zoom.us/v2';
    /** Best picture first. */
    private const VIDEO = ['shared_screen_with_speaker_view', 'shared_screen_with_speaker_view(CC)', 'speaker_view', 'shared_screen_with_gallery_view',
        'gallery_view', 'shared_screen', 'active_speaker'];

    public function create(array $m): array
    {
        $j = $this->call('POST', '/users/' . rawurlencode(Zoom::cfg('host_email')) . '/meetings', self::meeting($m) + ['type' => 2, 'settings' => [
            'approval_type' => 0, 'registration_type' => 1, 'registrants_email_notification' => false, 'registrants_confirmation_email' => false,
            'allow_multiple_devices' => false, 'join_before_host' => false, 'waiting_room' => false, 'mute_upon_entry' => true, 'host_video' => true,
            'participant_video' => false, 'meeting_authentication' => false, 'show_share_button' => false, 'auto_recording' => 'none',
        ]]);
        return ['id' => (string)$j['id'], 'uuid' => (string)($j['uuid'] ?? '')];
    }

    public function update(string $id, array $m): void
    {
        $this->call('PATCH', "/meetings/$id", self::meeting($m));
    }

    private static function meeting(array $m): array
    {
        return ['topic' => mb_substr($m['topic'], 0, 190), 'agenda' => mb_substr($m['agenda'], 0, 1900), 'start_time' => gmdate('Y-m-d\TH:i:s\Z', $m['starts_at']),
            'duration' => $m['minutes'], 'timezone' => App::tz()->getName()];
    }

    public function delete(string $id): void
    {
        $this->unless404(fn() => $this->call('DELETE', "/meetings/$id", null, ['schedule_for_reminder' => 'false']));
    }

    public function running(string $id): bool
    {
        return ($this->unless404(fn() => $this->call('GET', "/meetings/$id"))['status'] ?? '') === 'started';
    }

    public function startUrl(string $id): string
    {
        return (string)($this->call('GET', "/meetings/$id")['start_url'] ?? '');
    }

    public function register(string $id, string $email, string $first, string $last): array
    {
        $j = $this->call('POST', "/meetings/$id/registrants", ['email' => $email, 'first_name' => $first, 'last_name' => $last, 'auto_approve' => true]);
        return ['id' => (string)$j['registrant_id'], 'url' => (string)$j['join_url']];
    }

    public function setRegistrants(string $id, string $action, array $registrants): void
    {
        foreach (array_chunk($registrants, 30) as $some) { // Zoom takes 30 at a time
            $this->unless404(fn() => $this->call('PUT', "/meetings/$id/registrants/status",
                ['action' => $action, 'registrants' => array_map(static fn($r) => ['id' => $r], $some)]));
        }
    }

    public function runs(string $id): array
    {
        try {
            $j = $this->call('GET', "/past_meetings/$id/instances");
        } catch (ZoomError $e) {
            if (in_array($e->status, [400, 403, 404], true)) { // no past run, or the app lacks this scope
                return [];
            }
            throw $e;
        }
        $out = [];
        foreach ($j['meetings'] ?? [] as $m) {
            if (!empty($m['uuid'])) {
                $out[] = ['uuid' => (string)$m['uuid'], 'at' => (int)strtotime((string)($m['start_time'] ?? ''))];
            }
        }
        return $out;
    }

    public function participants(string $idOrUuid): ?array
    {
        $out = [];
        $next = '';
        do {
            try {
                $j = $this->call('GET', '/report/meetings/' . self::path($idOrUuid) . '/participants', null,
                    ['page_size' => 300, 'include_fields' => 'registrant_id'] + ($next !== '' ? ['next_page_token' => $next] : []));
            } catch (ZoomError $e) {
                if ($e->status === 404 || $e->zoomCode === 3001) {
                    return null;
                }
                throw $e;
            }
            foreach ($j['participants'] ?? [] as $p) {
                $out[] = ['name' => (string)($p['name'] ?? ''), 'email' => (string)($p['user_email'] ?? ''), 'registrant_id' => (string)($p['registrant_id'] ?? ''),
                    'participant_id' => (string)($p['participant_user_id'] ?? $p['id'] ?? $p['user_id'] ?? ''),
                    'joined_at' => (int)strtotime((string)($p['join_time'] ?? '')), 'left_at' => (int)strtotime((string)($p['leave_time'] ?? ''))];
            }
            $next = (string)($j['next_page_token'] ?? '');
        } while ($next !== '');
        return $out;
    }

    public function recordings(int $from, int $to): array
    {
        $out = [];
        $next = '';
        do {
            $j = $this->call('GET', '/users/' . rawurlencode(Zoom::cfg('host_email')) . '/recordings', null, ['from' => gmdate('Y-m-d', $from),
                'to' => gmdate('Y-m-d', $to), 'page_size' => 100] + ($next !== '' ? ['next_page_token' => $next] : []));
            foreach ($j['meetings'] ?? [] as $m) {
                $r = self::recording($m);
                $r !== null && $out[] = $r;
            }
            $next = (string)($j['next_page_token'] ?? '');
        } while ($next !== '');
        return $out;
    }

    /** Length = all finished parts of the best video (a paused recording has several). Null while Zoom still works on it. */
    public static function recording(array $m): ?array
    {
        $types = [];
        foreach ($m['recording_files'] ?? [] as $f) {
            if (($f['file_type'] ?? '') === 'MP4' && ($f['status'] ?? '') === 'completed') {
                $types[$f['recording_type'] ?? ''][] = $f;
            }
        }
        if ($types === [] || empty($m['share_url'])) {
            return null;
        }
        $best = array_values(array_intersect(self::VIDEO, array_keys($types)))[0] ?? array_key_first($types);
        $secs = 0;
        $start = PHP_INT_MAX;
        foreach ($types[$best] as $f) {
            $a = (int)strtotime((string)$f['recording_start']);
            $secs += max(0, (int)strtotime((string)$f['recording_end']) - $a);
            $start = min($start, $a);
        }
        return ['meeting_id' => (string)$m['id'], 'uuid' => (string)$m['uuid'], 'share_url' => (string)$m['share_url'],
            'passcode' => (string)($m['recording_play_passcode'] ?? ''), 'seconds' => $secs, 'started_at' => $start, 'size' => (int)($m['total_size'] ?? 0)];
    }

    public function lockRecording(string $uuid): void
    {
        $this->call('PATCH', '/meetings/' . self::path($uuid) . '/recordings/settings', ['viewer_download' => false, 'share_recording' => 'publicly', 'on_demand' => false]);
    }

    public function recordingFiles(string $uuid): array
    {
        $order = ['MP4' => 1, 'M4A' => 2, 'CHAT' => 3, 'TRANSCRIPT' => 4];
        $files = array_filter($this->unless404(fn() => $this->call('GET', '/meetings/' . self::path($uuid) . '/recordings'))['recording_files'] ?? [],
            static fn($f) => isset($order[$f['file_type'] ?? '']) && ($f['status'] ?? '') === 'completed' && !empty($f['download_url']) && !empty($f['id']));
        usort($files, static fn($a, $b) => [$order[$a['file_type']], (string)($a['recording_start'] ?? '')] <=> [$order[$b['file_type']], (string)($b['recording_start'] ?? '')]);
        return array_map(static fn($f) => ['id' => (string)$f['id'], 'type' => (string)$f['file_type'], 'size' => (int)($f['file_size'] ?? 0),
            'ext' => strtolower((string)($f['file_extension'] ?? $f['file_type'])), 'url' => (string)$f['download_url']], $files);
    }

    /** Zoom answers a download address (asked with our token) with a redirect to its file store; the browser goes there without the token. */
    public function fileUrl(string $url): string
    {
        if (!Zoom::isZoomUrl($url)) { // our token goes only to Zoom
            throw new ZoomError(0, 0, 'unexpected download address');
        }
        for ($try = 0; $try < 2; $try++) {
            // One byte only: if Zoom ever sends the file itself instead of a redirect, we do not load it here.
            $r = self::send('GET', $url, ['Authorization' => 'Bearer ' . self::token($try > 0), 'Range' => 'bytes=0-0']);
            if ($r['status'] !== 401) {
                break;
            }
        }
        $to = $r['headers']['location'] ?? '';
        if ($r['status'] >= 300 && $r['status'] < 400 && Zoom::isZoomUrl($to)) {
            return $to;
        }
        throw new ZoomError($r['status'], 0, 'no download link');
    }

    /** @return array decoded answer, [] when it is empty */
    private function call(string $method, string $path, ?array $body = null, array $query = []): array
    {
        for ($try = 0; ; $try++) {
            $r = self::send($method, self::BASE . $path . ($query ? '?' . http_build_query($query) : ''),
                ['Authorization' => 'Bearer ' . self::token($try > 0), 'Accept' => 'application/json'] + ($body !== null ? ['Content-Type' => 'application/json'] : []),
                $body === null ? null : (string)json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            if ($r['status'] === 401 && $try === 0) {
                continue; // the token ended early: get a new one, once
            }
            $j = json_decode($r['body'], true);
            if ($r['status'] < 400) {
                return is_array($j) ? $j : [];
            }
            $wait = $r['headers']['retry-after'] ?? '';
            throw new ZoomError($r['status'], (int)($j['code'] ?? 0), (string)($j['message'] ?? ''),
                $r['status'] === 429 ? max(5, min(3600, ctype_digit($wait) ? (int)$wait : (int)strtotime($wait) - time())) : 0);
        }
    }

    private static function send(string $method, string $url, array $headers, ?string $body = null): array
    {
        try {
            return Http::request($method, $url, $headers, $body, 12);
        } catch (\RuntimeException $e) {
            throw new ZoomError(0, 0, $e->getMessage());
        }
    }

    private static function token(bool $fresh = false): string
    {
        static $mem = null;
        $file = App::dataDir() . '/cache/zoom-token.json';
        $app = hash('sha256', Zoom::cfg('account_id') . '|' . Zoom::cfg('client_id') . '|' . Zoom::cfg('client_secret'));
        $mem = $fresh ? null : ($mem ?? json_decode((string)@file_get_contents($file), true));
        if (is_array($mem) && ($mem['app'] ?? '') === $app && $mem['until'] > time() + 60) {
            return $mem['token'];
        }
        if (!Zoom::ready()) {
            throw new ZoomError(0, 0, t('zoom.not_set'));
        }
        $r = self::send('POST', 'https://zoom.us/oauth/token?' . http_build_query(['grant_type' => 'account_credentials', 'account_id' => Zoom::cfg('account_id')]),
            ['Authorization' => 'Basic ' . base64_encode(Zoom::cfg('client_id') . ':' . Zoom::cfg('client_secret')), 'Content-Type' => 'application/x-www-form-urlencoded'], '');
        $j = json_decode($r['body'], true);
        if ($r['status'] !== 200 || empty($j['access_token'])) {
            throw new ZoomError($r['status'], 0, 'sign-in refused, check the Zoom app credentials');
        }
        $mem = ['app' => $app, 'token' => (string)$j['access_token'], 'until' => time() + (int)($j['expires_in'] ?? 3600)];
        write_atomic($file, (string)json_encode($mem), 0600);
        return $mem['token'];
    }

    private function unless404(callable $fn): array
    {
        try {
            return $fn();
        } catch (ZoomError $e) {
            if ($e->status !== 404) {
                throw $e;
            }
            return [];
        }
    }

    /** A run id that starts with "/" or holds "//" must be encoded twice in a path. */
    public static function path(string $uuid): string
    {
        $e = rawurlencode($uuid);
        return str_starts_with($uuid, '/') || str_contains($uuid, '//') ? rawurlencode($e) : $e;
    }
}
