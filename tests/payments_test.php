<?php
// Payments: dates, ticks, slips, and classes that are only for students who paid. Zoom answers in practice mode.
declare(strict_types=1);

require __DIR__ . '/lib.php';

use Lite\{Access, App, Jobs};
use LitePlugin\Zoom\{Attendance, Classes, Tasks};

site(['plugins' => ['zoom' => [], 'payments' => []]]);
$db = App::db();
$admin = user('admin');
$org = user('organiser');
[$ann, $ben, $cat, $out] = [user('student', ['name' => 'Ann <b>']), user(), user(), user()];
$c = course('A1');
$other = course('B1');
foreach ([$ann, $ben, $cat] as $u) {
    Access::set($u, $c, 'active');
}
Access::set($out, $other, 'active');
$loc = static fn($r): string => (string)($r->headers['Location'] ?? '');
$json = ['server' => ['HTTP_ACCEPT' => 'application/json']];
$work = static function () use ($db): void {
    $db->run('UPDATE jobs SET run_at = 0');
    Jobs::work(5.0);
};
$regs = static fn(int $class): array => array_map('intval', $db->col("SELECT user_id FROM zoom_reg WHERE class_id = ? AND status = 'active' ORDER BY user_id", [$class]));
$png = static function (string $data = ''): array {
    $f = tempnam(sys_get_temp_dir(), 'slip');
    file_put_contents($f, $data ?: base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    return ['files' => ['slip' => ['name' => 'evil.php', 'tmp_name' => $f, 'error' => UPLOAD_ERR_OK, 'size' => filesize($f)]]];
};
$files = static fn(): int => count(glob(App::dataDir() . '/slips/*') ?: []);

// ---- who may open it ------------------------------------------------------------------------------------------------
as_user($admin);
call('POST', "/payments/course/{$c['id']}", ['day' => '2026-12-26']);
$old = (int)$db->val('SELECT MAX(id) FROM pay_date');
foreach ([$ann, $org] as $who) {
    as_user($who);
    foreach (['/payments', "/payments/course/{$c['id']}", "/payments/$old", "/payments/$old/{$ann['id']}", "/payments/$old/{$ann['id']}/file"] as $p) {
        check("{$who['role']} cannot open $p", call('GET', $p)->status === 403);
    }
    check("{$who['role']} cannot tick", call('POST', "/payments/$old", ['user' => (string)$ann['id'], 'paid' => '1'])->status === 403 && !$db->val('SELECT 1 FROM pay_mark'));
}

// ---- dates ------------------------------------------------------------------------------------------------------------
as_user($admin);
foreach (['', '2026-02-30', '26/12/2026', '1990-01-01'] as $bad) {
    call('POST', "/payments/course/{$c['id']}", ['day' => $bad]);
}
check('bad dates are refused', (int)$db->val('SELECT COUNT(*) FROM pay_date') === 1);
check('the same date opens the one that is there', str_ends_with($loc(call('POST', "/payments/course/{$c['id']}", ['day' => '2026-12-26'])), "/payments/$old") && (int)$db->val('SELECT COUNT(*) FROM pay_date') === 1);
call('POST', "/payments/course/{$c['id']}", ['day' => '2026-12-20']);
$date = (int)$db->val('SELECT MAX(id) FROM pay_date');
foreach (['/payments', "/payments/course/{$c['id']}", "/payments/$date"] as $p) {
    $r = call('GET', $p);
    check("$p", $r->status === 200 && !preg_match('/payments\.[a-z_]+</', $r->body) && $GLOBALS['t_queries'] <= 10, [$r->status, $GLOBALS['t_queries']]);
}
check('names are escaped', str_contains($r->body, 'Ann &lt;b&gt;') && !str_contains($r->body, 'Ann <b>'));
check('students of other courses are not in the list', !str_contains($r->body, "id=\"u{$out['id']}\""));

// ---- ticks ------------------------------------------------------------------------------------------------------------
$tick = static fn(array $u, int $paid, array $x = []) => call('POST', "/payments/$date", ['user' => (string)$u['id'], 'paid' => (string)$paid], $x);
$r = $tick($ann, 1, $json);
check('tick answers with the new row', $r->status === 200 && str_contains(json_decode($r->body, true)['row'], 'data-paid="1"'), $r->body);
$tick($ann, 1);
check('ticking twice is one tick', (int)$db->val('SELECT SUM(paid) FROM pay_mark') === 1 && (int)$db->val("SELECT COUNT(*) FROM audit WHERE action = 'payments.paid'") === 1);
check('without JavaScript: back to the row', str_ends_with($loc($tick($ann, 1)), "/payments/$date#u{$ann['id']}"));
check('not a student of this course', $tick($out, 1)->status === 404);
check('no state given', call('POST', "/payments/$date", ['user' => (string)$ben['id']])->status === 422);

// ---- slips ------------------------------------------------------------------------------------------------------------
check('only pictures and PDF', call('POST', "/payments/$date", ['user' => (string)$ben['id']], $png('<?php echo 1;') + $json)->status === 422 && $files() === 0);
call('POST', "/payments/$date", ['user' => (string)$ben['id']], $png() + $json);
$m = $db->one('SELECT * FROM pay_mark WHERE user_id = ?', [$ben['id']]);
check('a slip ticks the student, name from us', $m['paid'] === 1 && preg_match('/^[0-9a-f]{32}\.png$/', $m['slip']) === 1 && $files() === 1, $m);
$r = call('GET', "/payments/$date/{$ben['id']}/file");
check('slip is sent privately', $r->status === 200 && $r->headers['Content-Type'] === 'image/png' && str_contains($r->headers['Cache-Control'], 'no-store'));
check('slip page', call('GET', "/payments/$date/{$ben['id']}")->status === 200);
check('no slip, no file', call('GET', "/payments/$date/{$ann['id']}/file")->status === 404);
call('POST', "/payments/$date", ['user' => (string)$ben['id']], $png());
check('replacing deletes the old file', $files() === 1 && $db->val('SELECT slip FROM pay_mark WHERE user_id = ?', [$ben['id']]) !== $m['slip']);
$tick($ben, 0);
check('taking the tick away keeps the slip', $db->one('SELECT paid, slip <> \'\' AS slip FROM pay_mark WHERE user_id = ?', [$ben['id']]) === ['paid' => 0, 'slip' => 1]);
call('POST', "/payments/$date/{$ben['id']}/remove");
check('slip removed', $files() === 0);

// ---- classes for those who paid ---------------------------------------------------------------------------------------
$r = call('GET', '/zoom/new');
$at = strpos($r->body, "name=\"pay_date_{$c['id']}\"");
check('new class: "paid" is first, the date made last is first', strpos($r->body, 'value="paid"') < strpos($r->body, 'value="all"') && preg_match('/<option value="(\d+)"/', substr($r->body, (int)$at), $x) && (int)$x[1] === $date, $x ?? null);
$new = array_map('strval', ['course' => $c['id'], 'title' => 'Day 1', 'when' => 'later', 'starts_at' => when(time() + 1800, 'Y-m-d\TH:i'), 'minutes' => 60, 'announce' => '1']);
$make = static function (array $x) use ($new, $db): int {
    $before = (int)$db->val('SELECT COALESCE(MAX(id), 0) FROM zoom_class');
    call('POST', '/zoom/new', $x + $new);
    $id = (int)$db->val('SELECT COALESCE(MAX(id), 0) FROM zoom_class');
    return $id > $before ? $id : 0;
};
check('a date of another course is refused', $make(['who' => 'paid', "pay_date_{$c['id']}" => '999']) === 0 && $make(['who' => 'paid', 'course' => (string)$other['id'], "pay_date_{$other['id']}" => (string)$date]) === 0);
check('an unknown choice is refused, not "everybody"', $make(['who' => 'nonsense']) === 0);
$paid = ['who' => 'paid', "pay_date_{$c['id']}" => (string)$date];
$id = $make($paid);
$work();
check('links only for students who paid', $id > 0 && $regs($id) === [$ann['id']], $regs($id));
$all = $make(['who' => 'all']);
$work();
check('all students', $regs($all) === [$ann['id'], $ben['id'], $cat['id']], $regs($all));
as_user($ben);
$r = call('GET', "/class/$id");
check('not paid: stopped with the reason, no link made', $r->status === 403 && str_contains($r->body, 'your payment is not marked') && $regs($id) === [$ann['id']], $r->status);
check('not paid: the class for all still opens', str_contains($loc(call('GET', "/class/$all")), 'practice/join'));
as_user($ann);
check('paid: goes to the link', str_contains($loc(call('GET', "/class/$id")), 'practice/join'));
as_user($admin);
$tick($ben, 1);
as_user($ben);
check('ticked later: joins at once', str_contains($loc(call('GET', "/class/$id")), 'practice/join'));
as_user($admin);
$tick($cat, 1);
$work();
check('ticked later: link in the background', $regs($id) === [$ann['id'], $ben['id'], $cat['id']]);
$tick($cat, 0);
$work();
check('tick taken away: link cancelled', $regs($id) === [$ann['id'], $ben['id']]);
as_user($cat);
check('tick taken away: stopped', call('GET', "/class/$id")->status === 403);
Access::set($ben, $c, 'revoked');
$work();
as_user($ben);
check('paid but no course access: no link', $regs($id) === [$ann['id']] && call('GET', "/class/$id")->status === 403);
Access::set($ben, $c, 'active');
$db->run('DELETE FROM jobs');
$db->run('DELETE FROM zoom_invite');
Tasks::sync();
$work();
check('the sync job repairs a lost list', $regs($id) === [$ann['id'], $ben['id']], $regs($id));
$db->run('DELETE FROM jobs');
Tasks::sync();
check('nothing to repair: no work', !$db->val("SELECT 1 FROM jobs WHERE key LIKE 'zoom.links.%'"));

as_user($admin);
foreach (['', '?tab=change'] as $t) {
    $r = call('GET', "/zoom/$id$t");
    check("class page $t names the date", $r->status === 200 && str_contains($r->body, 'Paid for Sun, 20 Dec 2026') && $GLOBALS['t_queries'] <= 10, [$r->status, $GLOBALS['t_queries']]);
}
check('change form: the date is chosen', preg_match('/value="' . $date . '" selected/', $r->body) === 1);
$r = call('GET', '/zoom');
check('list counts only students who paid', str_contains($r->body, '2 of 2 student links') && $GLOBALS['t_queries'] <= 10);
call('POST', "/payments/$date/delete");
check('a date in use stays', (bool)$db->val('SELECT 1 FROM pay_date WHERE id = ?', [$date]));

// ---- change who can join ------------------------------------------------------------------------------------------------
$edit = ['title' => 'Day 1', 'starts_at' => when(time() + 1800, 'Y-m-d\TH:i'), 'minutes' => '60'];
call('POST', "/zoom/$id/edit", $edit);
check('a form without the field changes nothing', Classes::find($id)['audience'] === "payments:$date");
call('POST', "/zoom/$id/edit", ['who' => 'all'] + $edit);
$work();
check('opened for all', count($regs($id)) === 3 && Classes::find($id)['audience_label'] === '');
call('POST', "/zoom/$id/edit", $paid + $edit);
$work();
check('back to those who paid', $regs($id) === [$ann['id'], $ben['id']]);

// ---- attendance -----------------------------------------------------------------------------------------------------------
$db->run('UPDATE enrolments SET created_at = 1');
$db->update('zoom_class', ['status' => 'ended', 'starts_at' => time() - 3600, 'started_at' => time() - 3600, 'ended_at' => time() - 60], ['id' => $id]);
$db->insert('zoom_session', ['class_id' => $id, 'user_id' => $ann['id'], 'joined_at' => time() - 3600, 'left_at' => time() - 60, 'source' => 'report']);
$k = Classes::find($id);
$a = Attendance::table($k);
check('who did not pay is not absent', array_map('intval', array_column($a['rows'], 'id')) === [$ann['id'], $ben['id']] && $a['counts']['absent'] === 1, $a['counts']);
check('counts', Attendance::counts([$k])[$id] === ['present' => 1, 'all' => 2], Attendance::counts([$k]));
$t = Attendance::course((int)$c['id']);
check('spreadsheet stays empty for them', $t['marks'][$cat['id']]["zoom-$id"] === 'none' && !isset($t['marks'][$ben['id']]["zoom-$id"]), $t['marks']);
check('student page', count(Attendance::ofStudent($cat['id'])) === 0 && count(Attendance::ofStudent($ben['id'])) === 1);
$tick($cat, 1);
check('a tick after the class changes no attendance', count(Attendance::ofStudent($cat['id'])) === 0);
// ---- recordings: only for the students of that class ---------------------------------------------------------------------
$rec = static fn(int $class): int => $db->insert('zoom_rec', ['class_id' => $class, 'uuid' => "r$class", 'share_url' => '/zoom/practice/recording', 'seconds' => 60, 'started_at' => time(), 'published_at' => time(), 'created_at' => time(), 'updated_at' => time()]);
[$r1, $r2] = [$rec($id), $rec($all)];
$sees = static function (array $u, int $n) use ($c): array {
    as_user($u);
    return [call('GET', "/zoom/watch/$n")->status, ...array_map(static fn($p) => str_contains(call('GET', $p)->body, "/zoom/watch/$n\""), ['/', "/courses/{$c['id']}", "/courses/{$c['id']}/recordings"])];
};
check('paid: sees the recording everywhere', $sees($ann, $r1) === [200, true, true, true], $sees($ann, $r1));
check('paid after the class: sees it too', $sees($cat, $r1) === [200, true, true, true], $sees($cat, $r1));
as_user($admin);
$tick($cat, 0);
check('not paid: sees it nowhere', $sees($cat, $r1) === [403, false, false, false], $sees($cat, $r1));
check('not paid: told why', str_contains(call('GET', "/zoom/watch/$r1")->body, 'payment is not marked'));
check('class for all: everybody sees it', $sees($cat, $r2) === [200, true, true, true], $sees($cat, $r2));
check('staff see it', $sees($org, $r1) === [200, true, true, true], $sees($org, $r1));
as_user($admin);
check('class page says who sees it', str_contains(call('GET', "/zoom/$id?tab=recordings")->body, 'only for: Paid for'));
$tick($cat, 1);
check('student page opens', call('GET', "/students/{$cat['id']}")->status === 200);

// ---- delete ----------------------------------------------------------------------------------------------------------------
call('POST', "/payments/$date", ['user' => (string)$cat['id']], $png());
call('POST', "/payments/$old", ['user' => (string)$ann['id']], $png());
check('two slips', $files() === 2);
Lite\Users::delete($cat);
check('a deleted student takes the slip along', $files() === 1);
call('POST', "/payments/$old/delete");
check('a deleted date takes its slips along', $files() === 0 && !$db->val('SELECT 1 FROM pay_date WHERE id = ?', [$old]));
check('no errors were logged', !str_contains(implode('', array_map('file_get_contents', glob(App::dataDir() . '/log/*.log') ?: [])), 'ERROR'), implode('', array_map('file_get_contents', glob(App::dataDir() . '/log/*.log') ?: [])));
