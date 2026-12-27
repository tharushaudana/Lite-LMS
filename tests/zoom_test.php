<?php
// Zoom classes: joining, access, guests, Zoom's events, attendance, recordings. Practice mode or a stand-in: never a call to Zoom.
declare(strict_types=1);

require __DIR__ . '/lib.php';

use Lite\{Access, App, Jobs};
use LitePlugin\Zoom\{Attendance, Classes, Hooks, Links, Meetings, Tasks, Zoom, ZoomError};

const SECRET = 'test-secret';
site(['plugins' => ['zoom' => ['webhook_secret' => SECRET]]]);

/** Remembers what the plugin asks for and answers what the test wants. */
final class FakeZoom implements Meetings
{
    public array $log = [];
    public array $runs = [];
    /** @var array<string,list<array>> */
    public array $people = [];
    public ?ZoomError $fail = null;
    private int $n = 0;

    private function did(string $what, mixed ...$a): void
    {
        $this->log[] = [$what, ...$a];
        if ($this->fail) {
            throw $this->fail;
        }
    }

    public function of(string $what): array
    {
        return array_values(array_filter($this->log, static fn($x) => $x[0] === $what));
    }

    public function create(array $m): array
    {
        $this->did('create', $m);
        return ['id' => (string)(80000000000 + ++$this->n), 'uuid' => "run{$this->n}"];
    }

    public function update(string $id, array $m): void
    {
        $this->did('update', $id, $m);
    }

    public function delete(string $id): void
    {
        $this->did('delete', $id);
    }

    public function running(string $id): bool
    {
        return false;
    }

    public function startUrl(string $id): string
    {
        return '/zoom/practice/host/1';
    }

    public function register(string $id, string $email, string $first, string $last): array
    {
        $this->did('register', $id, $email, $first, $last);
        $n = ++$this->n;
        return ['id' => "r$n", 'url' => "/zoom/practice/join/p" . str_pad((string)$n, 24, '0', STR_PAD_LEFT)];
    }

    public function setRegistrants(string $id, string $action, array $registrants): void
    {
        $this->did($action, $id, $registrants);
    }

    public function runs(string $id): array
    {
        return $this->runs;
    }

    public function participants(string $idOrUuid): ?array
    {
        return $this->people[$idOrUuid] ?? null;
    }

    public function recordings(int $from, int $to): array
    {
        return [];
    }

    public function lockRecording(string $uuid): void
    {
        $this->did('lock', $uuid);
    }

    public function recordingFiles(string $uuid): array
    {
        return [['id' => 'f1', 'type' => 'MP4', 'size' => 1000, 'ext' => 'mp4', 'url' => 'x']];
    }

    public function fileUrl(string $url): string
    {
        return '/zoom/practice/file';
    }
}

$db = App::db();
$admin = user('admin');
$org = user('organiser');
$ann = user('student', ['name' => 'Ann Example']);
$ben = user('student', ['name' => 'Ben Example']);
$out = user('student');
$c = course('A1');
$other = course('B1');
foreach ([$ann, $ben] as $u) {
    Access::set($u, $c, 'active');
}
$row = static fn(int $id): array => Classes::find($id);
$loc = static fn($r): string => (string)($r->headers['Location'] ?? '');
$work = static function () use ($db): void {
    $db->run('UPDATE jobs SET run_at = 0');
    Jobs::work(5.0);
};
$reg = static fn(array $u, int $class): ?array => $db->one('SELECT * FROM zoom_reg WHERE user_id = ? AND class_id = ?', [$u['id'], $class]);

// ---- create -------------------------------------------------------------------------------------------------------------
$z = Zoom::$fake = new FakeZoom();
as_user($ann);
check('students cannot open the organiser page', call('GET', '/zoom')->status >= 300);
as_user($org);
check('list page', call('GET', '/zoom')->status === 200);
check('form page', call('GET', '/zoom/new')->status === 200);
$new = array_map('strval', ['course' => $c['id'], 'title' => 'Day <1>', 'when' => 'later', 'starts_at' => when(time() + 5 * 3600, 'Y-m-d\TH:i'), 'minutes' => 120, 'notes' => 'Bring a pen', 'announce' => '1']);
check('no title is refused', call('POST', '/zoom/new', ['title' => ''] + $new)->status === 422 || $db->val('SELECT COUNT(*) FROM zoom_class') == 0);
check('a past time is refused', $loc(call('POST', '/zoom/new', ['starts_at' => '2020-01-01T10:00'] + $new)) === '');
check('nothing was made at Zoom', $z->of('create') === []);
$r = call('POST', '/zoom/new', $new);
$id = (int)$db->val('SELECT MAX(id) FROM zoom_class');
check('created', $r->status === 303 || $r->status === 302, $r->status);
$k = $row($id);
$post = $db->one('SELECT * FROM announcements WHERE id = ?', [$k['announcement_id']]);
check('announced with a join link', ($post['link'] ?? '') === "/class/$id" && str_contains($post['body'], 'Bring a pen'), $post);
check('guest link is on', strlen((string)$k['guest_token']) >= 32);
check('links are made right after the answer, without cron', count($z->of('register')) === 2);
$db->update('zoom_reg', ['status' => 'cancelled'], ['class_id' => $id, 'user_id' => $ann['id']]);
LitePlugin\Zoom\Links::later($id);
check('class page looks again while links are being made', str_contains(call('GET', "/zoom/$id")->body, 'id="links" data-refresh='));
$work();
check('one link per student', count($z->of('register')) === 2 && $reg($ann, $id)['status'] === 'active');
$endBtn = fn() => str_contains(call('GET', "/zoom/$id")->body, 'value="end"');
check('no "Mark as ended" before the class', !$endBtn());
$db->update('zoom_class', ['starts_at' => time() - 60], ['id' => $id]);
check('"Mark as ended" on the first tab once the class time has come', $endBtn());
$db->update('zoom_class', ['starts_at' => $k['starts_at']], ['id' => $id]);
$first = $z->of('register')[0];
check('Zoom gets ID, name and a stand-in address', $first[2] === "u{$ann['id']}@example.invalid" && $first[3] === $ann['student_id'] && $first[4] === 'Ann Example', $first);
check('and stops when they are ready', !str_contains(call('GET', "/zoom/$id")->body, 'data-refresh='));
foreach (['', '?tab=attendance', '?tab=change'] as $tab) {
    $r = call('GET', "/zoom/$id$tab");
    check("class page $tab", $r->status === 200 && str_contains($r->body, 'Day &lt;1&gt;') && !str_contains($r->body, 'Day <1>') && !preg_match('/zoom\.[a-z_]+</', $r->body));
    check("class page $tab: at most 10 queries", $GLOBALS['t_queries'] <= 10, $GLOBALS['t_queries']);
    check("class page $tab does not show personal links", !str_contains($r->body, 'practice/join/p'));
}

// ---- join ---------------------------------------------------------------------------------------------------------------
as_user($ann);
$r = call('GET', "/class/$id");
check('too early: says when it opens', $r->status === 200 && str_contains($r->body, when($k['starts_at'] - 3600, 'g:i A')));
$db->update('zoom_class', ['starts_at' => time() + 1800], ['id' => $id]);
foreach ([['HTTP_SEC_PURPOSE' => 'prefetch'], ['HTTP_SEC_PURPOSE' => 'prefetch;prerender']] as $h) {
    check('prefetch gets no link', $loc(call('GET', "/class/$id", [], ['server' => $h])) === '');
}
check('prefetch is not a click', (int)$reg($ann, $id)['clicks'] === 0);
$r = call('GET', "/class/$id");
check('join goes to the personal link', str_ends_with($loc($r), $reg($ann, $id)['join_url']), $loc($r));
check('join is not cached', str_contains($r->headers['Cache-Control'] ?? '', 'no-store'));
check('one click', (int)$reg($ann, $id)['clicks'] === 1 && $reg($ann, $id)['first_click'] > 0);
as_user($out);
check('no access: not found', call('GET', "/class/$id")->status === 404);
as_user(null);
check('visitor goes to sign in', str_contains($loc(call('GET', "/class/$id")), '/login'));
as_user($org);
check('staff goes to the class page', str_ends_with($loc(call('GET', "/class/$id")), "/zoom/$id"));

$db->run('DELETE FROM zoom_reg WHERE user_id = ?', [$ben['id']]);
as_user($ben);
check('a missing link is made on the spot', str_contains($loc(call('GET', "/class/$id")), 'practice/join/p') && $reg($ben, $id));
$db->run('DELETE FROM zoom_reg WHERE user_id = ?', [$ben['id']]);
$z->fail = new ZoomError(500, 0, 'down');
$r = call('GET', "/class/$id");
check('Zoom down: a page, not a crash', $r->status === 502 && str_contains($r->body, 'try again'), $r->status);
$z->fail = null;
$work();

// ---- access -------------------------------------------------------------------------------------------------------------
$z->log = [];
$db->run('DELETE FROM jobs');
Access::set($ann, $c, 'revoked');
as_user($ann);
$r = call('GET', "/class/$id");
check('revoked: stopped at once', $r->status !== 200 && !str_contains($loc($r), 'practice'), $r->status);
$work();
check('revoked: cancelled at Zoom', ($z->of('cancel')[0][2] ?? null) === [$reg($ann, $id)['registrant_id']] && $reg($ann, $id)['status'] === 'cancelled');
Access::set($ann, $c, 'active');
$work();
check('restored: approved again, same link', count($z->of('approve')) === 1 && !in_array("u{$ann['id']}@example.invalid", array_column($z->of('register'), 2), true) && $reg($ann, $id)['status'] === 'active');
$old = $reg($ann, $id)['registrant_id'];
$db->update('users', ['name' => 'Ann Newname'], ['id' => $ann['id']]);
App::fire('user.updated', Lite\Users::find($ann['id']));
$work();
check('renamed: new link, old one cancelled', $reg($ann, $id)['registrant_id'] !== $old && in_array($old, array_merge(...array_column($z->of('cancel'), 2)), true));
$late = user('student');
Access::set($late, $c, 'active');
$work();
check('a new student gets a link', (bool)$reg($late, $id));
$gone = $reg($late, $id)['registrant_id'];
$z->log = [];
as_user($admin);
Lite\Users::delete($late);
$work();
check('deleted student is cancelled at Zoom', in_array([$gone], array_column($z->of('cancel'), 2), true), $z->log);
$z->fail = new ZoomError(500, 0, 'down');
$db->run('DELETE FROM zoom_reg WHERE user_id = ?', [$ben['id']]);
Links::later($id);
$work();
check('a problem is shown to the organiser', $row($id)['links_error'] !== '');
$z->fail = null;
$db->run('DELETE FROM jobs');
$db->update('zoom_class', ['links_next' => 0], ['id' => $id]);
Tasks::sync();
$work();
check('the sync job repairs lost links', $reg($ben, $id) && $row($id)['links_error'] === '');

// ---- guests -------------------------------------------------------------------------------------------------------------
as_user(null);
$token = $row($id)['guest_token'];
$r = call('GET', "/guest/$token");
check('guest form', $r->status === 200 && str_contains($r->body, 'name="name"'));
check('unknown guest link', call('GET', '/guest/' . str_repeat('ab', 20))->status === 404);
check('guest form needs its token', call('POST', "/guest/$token", ['name' => 'Eve'], ['raw' => true])->status === 403 && $db->val('SELECT COUNT(*) FROM zoom_guest') == 0);
check('robots are stopped', $loc(call('POST', "/guest/$token", ['name' => 'Bot', 'website' => 'x'])) === '');
check('a name is needed', $loc(call('POST', "/guest/$token", ['name' => ' 1 '])) === '' && $db->val('SELECT COUNT(*) FROM zoom_guest') == 0);
$r = call('POST', "/guest/$token", ['name' => $ann['student_id'] . ' Ann Newname']);
check('guest joins', str_contains($loc($r), 'practice/join/p'), $loc($r));
for ($i = 0, $ok = 0; $i < 30; $i++) {
    $ok += $loc(call('POST', "/guest/$token", ['name' => 'Guest ' . chr(65 + $i % 26) . chr(65 + intdiv($i, 26))])) !== '' ? 1 : 0;
}
check('one address: 25 names an hour', $ok === 24, $ok);
App::setSetting('zoom.guest_max', 26);
check('another address still works', $loc(call('POST', "/guest/$token", ['name' => 'Far Away'], ['ip' => '198.51.100.7'])) !== '');
check('the class limit holds', $loc(call('POST', "/guest/$token", ['name' => 'One More'], ['ip' => '198.51.100.8'])) === '');
as_user($org);
call('POST', "/zoom/$id", ['do' => 'guest_new']);
as_user(null);
check('a new guest link replaces the old one', $row($id)['guest_token'] !== $token && call('GET', "/guest/$token")->status === 404);

// ---- Zoom's events ------------------------------------------------------------------------------------------------------
$start = time() - 7200;
$db->update('zoom_class', ['starts_at' => $start, 'minutes' => 120], ['id' => $id]);
$db->run('UPDATE enrolments SET created_at = ?', [$start - 86400]);
$mid = $row($id)['meeting_id'];
$send = static function (array|string $e, ?int $ts = null, ?string $sig = null): Lite\Response {
    $body = is_array($e) ? json_encode($e) : $e;
    $ts ??= time();
    return call('POST', '/zoom/webhook', [], ['raw' => true, 'body' => $body, 'server' => ['HTTP_X_ZM_REQUEST_TIMESTAMP' => (string)$ts,
        'HTTP_X_ZM_SIGNATURE' => $sig ?? 'v0=' . hash_hmac('sha256', "v0:$ts:$body", SECRET)]]);
};
$event = static fn(string $e, int $at, array $o = []): array => ['event' => "meeting.$e", 'event_ts' => $at * 1000, 'payload' => ['object' => $o + ['id' => $mid, 'uuid' => 'run1']]];
$iso = static fn(int $t): string => gmdate('Y-m-d\TH:i:s\Z', $t);
$check = ['event' => 'endpoint.url_validation', 'payload' => ['plainToken' => 'abc123']];
$r = $send($check, null, 'v0=' . str_repeat('0', 64));
check('validation without a signature gets no answer', $r->status === 401 && !str_contains($r->body, hash_hmac('sha256', 'abc123', SECRET)));
check('validation', json_decode($send($check)->body, true)['encryptedToken'] === hash_hmac('sha256', 'abc123', SECRET));
check('validation signs no free text', $send(['payload' => ['plainToken' => 'v0:1:{}']] + $check)->status === 400);
check('old call is refused', $send($event('started', $start), time() - 7300)->status === 401);
check('future call is refused', $send($event('started', $start), time() + 900)->status === 401);
check('still planned', $row($id)['status'] === 'scheduled');
check('started', $send($event('started', $start, ['start_time' => $iso($start)]))->status === 200 && $row($id)['status'] === 'live');
$p = static fn(array $u, string $who, array $x = []): array => ['participant' => $x + ['registrant_id' => $db->val('SELECT registrant_id FROM zoom_reg WHERE user_id = ? AND class_id = ?', [$u['id'], $id]),
    'user_name' => $u['student_id'] . ' x', 'participant_uuid' => $who]];
$join = $event('participant_joined', $start + 60, $p($ann, 'w1', ['join_time' => $iso($start + 60)]));
$send($join);
$send($join);
check('the same event twice counts once', $db->val('SELECT COUNT(*) FROM zoom_session') == 1);
$a = Attendance::table($row($id));
check('in class now', $a['online'] === 1 && $a['source'] === 'webhook');
as_user($org);
$r = call('GET', "/zoom/$id?tab=attendance");
check('live page refreshes itself', str_contains($r->body, 'data-refresh="30"'));
as_user($ann);
check('bar on top of other pages', str_contains(call('GET', '/courses')->body, "/class/$id") && $GLOBALS['t_queries'] <= 10, $GLOBALS['t_queries']);
check('home shows the class', substr_count(call('GET', '/')->body, "/class/$id\"") >= 1 && $GLOBALS['t_queries'] <= 10, $GLOBALS['t_queries']);
$send($event('participant_left', $start + 7000, $p($ann, 'w1', ['leave_time' => $iso($start + 7000)])));
$send($event('ended', $start + 7100, ['end_time' => $iso($start + 7100)]));
check('ended', $row($id)['status'] === 'ended' && $row($id)['ended_at'] === $start + 7100);
$send($event('started', $start + 1));
check('a late "started" does not reopen it', $row($id)['status'] === 'ended');
check('cannot join after the end', $loc(call('GET', "/class/$id")) === '');
check('events of other meetings are ignored', $send(['payload' => ['object' => ['id' => '1']]] + $event('started', time()))->status === 200);

// ---- attendance ----------------------------------------------------------------------------------------------------------
$cls = ['status' => 'ended', 'starts_at' => 100000, 'minutes' => 100, 'started_at' => 100000, 'ended_at' => 106000];
$judge = static fn(array $stays, array $x = []): string => Attendance::judge($x + $cls, array_map(static fn($s) => ['joined_at' => 100000 + $s[0], 'left_at' => 100000 + $s[1]], $stays))['status'];
check('present', $judge([[0, 6000]]) === 'present');
check('present at exactly half', $judge([[0, 3000]]) === 'present');
check('partial below half', $judge([[0, 2999]]) === 'partial');
check('10 minutes is not late', $judge([[600, 6000]]) === 'present');
check('late after 10 minutes', $judge([[601, 6000]]) === 'late');
check('absent', $judge([]) === 'absent');
check('two visits add up', $judge([[0, 1600], [4000, 5500]]) === 'present');
check('two devices at once count once', $judge([[0, 2000], [100, 2100]]) === 'partial');
check('host opened early: nobody is late for that', $judge([[0, 6000]], ['started_at' => 98000]) === 'present');

$who = static fn(array $u, int $from, int $to, array $x = []): array => $x + ['name' => $u['student_id'] . ' ' . $u['name'], 'email' => '', 'registrant_id' => (string)$db->val('SELECT registrant_id FROM zoom_reg WHERE user_id = ? AND class_id = ?', [$u['id'], $id]),
    'participant_id' => 'x', 'joined_at' => $start + $from, 'left_at' => $start + $to];
$z->runs = [['uuid' => 'run1', 'at' => $start], ['uuid' => 'run2', 'at' => $start + 4000]];
$z->people = ['run1' => [$who($ann, 0, 2500), $who($ben, 0, 1000, ['registrant_id' => ''])]];
check('one run missing: not complete yet', Attendance::load($row($id)) === false && (int)$row($id)['report_state'] === 0);
$guest = $db->one('SELECT * FROM zoom_guest ORDER BY id');
$z->people['run2'] = [$who($ann, 4000, 7000), $who($ann, 4000, 7000, ['name' => $guest['name'], 'registrant_id' => $guest['registrant_id']]), $who($out, 4000, 7000, ['registrant_id' => ''])];
check('both runs', Attendance::load($row($id)) === true && (int)$row($id)['report_state'] === 1);
Attendance::load($row($id));
$a = Attendance::table($row($id));
$by = array_column($a['rows'], null, 'id');
check('runs are added up, also when loaded twice', $by[$ann['id']]['status'] === 'present' && $by[$ann['id']]['seconds'] === 5500, $by[$ann['id']]);
check('matched by student ID in the name', $by[$ben['id']]['status'] === 'partial');
check('a guest with a student ID as name stays a guest', count(array_filter($a['others'], static fn($o) => $o['guest'])) === 1);
check('a student of another course is not counted', count($a['others']) === 2 && !isset($by[$out['id']]));
$t = App::filter('attendance.table', ['classes' => [], 'marks' => []], (int)$c['id']);
check('results for other plugins', count($t['classes']) === 1 && $t['marks'][$ann['id']]["zoom-$id"] === 'present', $t);
as_user($org);
foreach (['/zoom', "/zoom/$id", "/students/{$ann['id']}"] as $path) {
    $r = call('GET', $path);
    check("$path after the class", $r->status === 200 && $GLOBALS['t_queries'] <= 10, [$r->status, $GLOBALS['t_queries']]);
}

// ---- recordings ----------------------------------------------------------------------------------------------------------
$rec = $db->insert('zoom_rec', ['class_id' => $id, 'uuid' => 'run1', 'share_url' => 'https://zoom.us/rec/share/abc', 'passcode' => 'p&1', 'seconds' => 7000, 'started_at' => $start, 'created_at' => time(), 'updated_at' => time()]);
as_user($ann);
check('phones get the phone player', \LitePlugin\Zoom\Recordings::phonePlayer('Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) Mobile/15E148') && \LitePlugin\Zoom\Recordings::phonePlayer('Mozilla/5.0 (Linux; Android 14; SM-X710)')
    && !\LitePlugin\Zoom\Recordings::phonePlayer('Mozilla/5.0 (Windows NT 10.0; Win64; x64)') && !\LitePlugin\Zoom\Recordings::phonePlayer('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)'));
check('draft is hidden from students', call('GET', "/zoom/watch/$rec")->status === 404 && !str_contains(call('GET', "/courses/{$c['id']}/recordings")->body, "/zoom/watch/$rec"));
as_user($org);
call('POST', "/zoom/$id", ['do' => 'publish', 'rec' => (string)$rec]);
check('publishing switches off Zoom\'s download', count($z->of('lock')) === 1);
check('organisers cannot download', call('GET', "/zoom/files/$rec")->status !== 200);
as_user($ann);
check('students can watch', call('GET', "/zoom/watch/$rec")->status === 200 && str_contains(call('GET', "/courses/{$c['id']}")->body, "/zoom/watch/$rec"));
check('views are counted', (int)$db->val('SELECT views FROM zoom_rec') === 1);
call('GET', "/zoom/watch/$rec", [], ['server' => ['HTTP_SEC_PURPOSE' => 'prefetch']]);
check('prefetch is not a view', (int)$db->val('SELECT views FROM zoom_rec') === 1);
check('no download for students', call('GET', "/zoom/files/$rec")->status !== 200);
as_user($out);
check('no access, no recording', call('GET', "/zoom/watch/$rec")->status === 404);
as_user($admin);
check('administrators can download', call('GET', "/zoom/files/$rec")->status === 200 && str_ends_with($loc(call('POST', "/zoom/files/$rec", ['file' => 'f1'])), '/zoom/practice/file'));
$plug = static fn(array $x) => App::configure(['plugins' => ['zoom' => $x + ['webhook_secret' => SECRET]]] + require $GLOBALS['t_dir'] . '/site/config.php');
$plug(['practice_player' => true]);
$r = call('GET', "/zoom/watch/$rec");
$rules = new ReflectionMethod(Lite\Response::class, 'csp');
$csp = $rules->invoke(null);
check('player frame', str_contains($r->body, 'src="https://zoom.us/rec/share/abc?pwd=p%261"'));
check('only the watch page may show Zoom', preg_match('/frame-src[^;]*zoom\.us/', $csp) === 1 && call('GET', '/')->status === 200 && !str_contains($rules->invoke(null), 'zoom.us'), $csp);
$phone = static fn(string $agent): string => call('GET', "/zoom/watch/$rec", [], ['server' => ['HTTP_USER_AGENT' => $agent]])->body;
$android = $phone('Mozilla/5.0 (Linux; Android 14; SM-A155F) Chrome/140.0.0.0 Mobile Safari/537.36');
$apple = $phone('Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) Mobile/15E148');
check('recordings start by themselves on phones', str_contains($android, '?pwd=p%261&amp;autoplay=1"') && !str_contains($android, 'zoom-tap'));
check('Apple phones say where to tap', !str_contains($apple, 'autoplay=1') && str_contains($apple, 'zoom-tap'));
check('phones show a loading sign', str_contains($android, 'data-cover hidden') && str_contains($apple, 'data-cover hidden') && !str_contains($r->body, 'data-cover'));
check('computers stay as they were', !str_contains($r->body, 'autoplay=1') && !str_contains($r->body, 'zoom-tap'));
$plug([]);

// ---- change and cancel -----------------------------------------------------------------------------------------------------
as_user($org);
call('POST', '/zoom/new', ['title' => 'Day 2'] + $new);
$id2 = (int)$db->val('SELECT MAX(id) FROM zoom_class');
$work();
$news = (int)$db->val('SELECT COUNT(*) FROM announcements');
call('POST', "/zoom/$id2/edit", ['title' => 'Day two', 'starts_at' => when(time() + 90000, 'Y-m-d\TH:i'), 'minutes' => '60', 'notes' => '']);
check('changed at Zoom and in the news', count($z->of('update')) === 1 && $row($id2)['minutes'] === 60 && (int)$db->val('SELECT COUNT(*) FROM announcements') === $news + 1);
$z->fail = new ZoomError(500, 0, 'down');
call('POST', "/zoom/$id2", ['do' => 'cancel']);
check('not cancelled when Zoom refuses', $row($id2)['status'] === 'scheduled');
$z->fail = null;
call('POST', "/zoom/$id2", ['do' => 'cancel', 'announce' => '1']);
check('cancelled', $row($id2)['status'] === 'cancelled' && $row($id2)['guest_token'] === null && $reg($ann, $id2)['status'] === 'cancelled' && $row($id2)['meeting_id'] === end($z->of('delete')[0]));
as_user($ann);
$r = call('GET', "/class/$id2");
check('cancelled class says so', $loc($r) === '' && str_contains($r->body, 'cancelled'));

// ---- practice mode from start to end ---------------------------------------------------------------------------------------
Zoom::$fake = null;
as_user($org);
call('POST', '/zoom/new', ['title' => 'Practice', 'when' => 'now'] + $new);
$id3 = (int)$db->val('SELECT MAX(id) FROM zoom_class');
$work();
check('start leads to the practice page', str_ends_with($loc(call('POST', "/zoom/$id3", ['do' => 'start'])), "/zoom/practice/host/$id3"));
call('POST', "/zoom/practice/host/$id3", ['do' => 'start']);
check('practice class is live', $row($id3)['status'] === 'live');
as_user($ann);
check('practice join page', call('GET', $reg($ann, $id3)['join_url'])->status === 200);
as_user($org);
call('POST', "/zoom/practice/host/$id3", ['do' => 'end']);
check('practice class ends', $row($id3)['status'] === 'ended', $row($id3)['status']);
call('POST', "/zoom/$id3", ['do' => 'report']);
check('practice report', (int)$row($id3)['report_state'] === 1 && Attendance::table($row($id3))['source'] === 'report');
call('POST', "/zoom/$id3", ['do' => 'find']);
check('practice recording', (int)$db->val('SELECT COUNT(*) FROM zoom_rec WHERE class_id = ?', [$id3]) === 1);

// ---- live mode without credentials: a clear message, no call -----------------------------------------------------------------
$plug(['mode' => 'live']);
$r = call('GET', '/zoom');
check('says that Zoom is not connected', str_contains($r->body, 'config.php'));
check('practice pages are gone', call('GET', "/zoom/practice/host/$id3")->status === 404);
$ok = false;
try {
    Zoom::go('https://zoom.us.example.com/j/1');
} catch (ZoomError) {
    $ok = true;
}
check('never sends anybody to another site', $ok);

// ---- lessons of the review (2026-12) -------------------------------------------------------------------------------------
check('room open for hours: a student who stayed the whole class is present', $judge([[0, 6000]], ['started_at' => 97000, 'ended_at' => 112000]) === 'present');
$m = new ReflectionMethod(Attendance::class, 'merge');
$s = static fn(int $a, int $b): array => ['joined_at' => $a, 'left_at' => $b];
$rep = [$s(5000, 9000), $s(5200, 8000)];
check('events of a run without a report stay', $m->invoke(null, $rep, [$s(1000, 4000), $s(5100, 7000), $s(4990, 5500)]) === [$s(1000, 4000)]);
check('no report: all events', $m->invoke(null, [], [$s(1, 2)]) === [$s(1, 2)]);
$t0 = time() + 5 * 86400;
$far = $db->insert('zoom_class', array_diff_key($db->one('SELECT * FROM zoom_class WHERE id = ?', [$id]), ['id' => 1, 'guest_token' => 1]));
$db->update('zoom_class', ['meeting_id' => '999888777', 'status' => 'scheduled', 'report_state' => 1, 'starts_at' => $t0, 'started_at' => 0, 'ended_at' => 0, 'status_at' => 0, 'guest_token' => null], ['id' => $far]);
LitePlugin\Zoom\Webhook::apply(['event' => 'meeting.started', 'event_ts' => time() * 1000, 'payload' => ['object' => ['id' => '999888777']]]);
check('a rehearsal days before does not start the class', $row($far)['status'] === 'scheduled');
LitePlugin\Zoom\Webhook::apply(['event' => 'meeting.started', 'event_ts' => ($t0 - 600) * 1000, 'payload' => ['object' => ['id' => '999888777']]]);
check('ten minutes before does', $row($far)['status'] === 'live');
$db->update('zoom_class', ['status' => 'ended', 'ended_at' => $t0 + 60], ['id' => $far]);
check('a class nobody came to is not exported', !in_array("zoom-$far", array_column(Attendance::course((int)$row($far)['course_id'])['classes'], 'id'), true));
$new = user('student');
$db->insert('enrolments', ['user_id' => $new['id'], 'course_id' => $row($id)['course_id'], 'status' => 'active', 'created_at' => time() + 90 * 86400, 'updated_at' => time()]);
check('joined the course later: no mark against them', Attendance::course((int)$row($id)['course_id'])['marks'][$new['id']]["zoom-$id"] === 'none');
try {
    Lite\Http::request('GET', 'https://127.0.0.1:1/', [], null, 2);
} catch (RuntimeException $e) {
    check('outgoing calls work on every PHP version', str_contains($e->getMessage(), 'No answer'));
}
