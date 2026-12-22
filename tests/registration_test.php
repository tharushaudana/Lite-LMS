<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

use Lite\{Access, App, Auth, Users};

site(['plugins' => ['registration' => ['courses' => ['ART-1', 'math-1', 'HID-1', 'NONE-1']]]]);
$org = user('organiser');
$math = course('MATH-1');
$art = course('ART-1');
course('HID-1', ['visible' => 0]);
$db = App::db();

/** Send the public form as a visitor. */
$send = static function (array $x = [], string $path = '/register', array $opt = []) use ($math) {
    static $ip = 0;
    as_user(null);
    App::setLocale('en');
    $t = (string)(time() - 60);
    return call('POST', $path, $x + ['name' => 'Nimal  Test', 'phone' => '077 123 4567', 'courses' => [(string)$math['id']], 'agree' => '1', 'website' => '',
        'seen' => "$t." . App::hmac("registration|$t")], $opt + ['ip' => '198.51.100.' . (++$ip % 250)]);
};
$count = static fn(string $w = '1 = 1') => (int)$db->val("SELECT COUNT(*) FROM registration_requests WHERE $w");

// The form
as_user(null);
$p = call('GET', '/register');
check('form is public', $p->status === 200 && str_contains($p->body, 'name="agree"'), $p->status);
check('few queries', $GLOBALS['t_queries'] <= 6, $GLOBALS['t_queries']);
check('courses in the order of the setting, hidden one left out', strpos($p->body, 'Course ART-1') < strpos($p->body, 'Course MATH-1') && !str_contains($p->body, 'HID-1'));
check('no inline style or script', !preg_match('/ style=| on\w+=|<script(?![^>]*src)/', $p->body));
check('Sinhala by link', str_contains(call('GET', '/register?lang=si')->body, 'ලියාපදිංචි'));
App::setLocale('en');
check('link on the sign-in page', str_contains(call('GET', '/login')->body, '/lms/register'));

// Checks
foreach (['name' => ['name' => 'x'], 'link as name' => ['name' => 'win https://bad.example'], 'phone' => ['phone' => '0112345678'], 'course' => ['courses' => []],
    'hidden course' => ['courses' => ['3']], 'two courses' => ['courses' => ['1', '2']], 'agreement' => ['agree' => '']] as $what => $x) {
    $r = $send($x);
    check("bad $what is refused", $r->status === 422 && str_contains($r->body, 'class="err"') && $count() === 0, $r->status);
}
check('typed text stays, escaped', str_contains($send(['name' => '"><b>Zed', 'agree' => ''])->body, '&quot;&gt;&lt;b&gt;Zed'));
check('honeypot looks like success', $send(['website' => 'x'])->status === 303 && $count() === 0);
$t = (string)time();
check('too fast asks again', $send(['seen' => "$t." . App::hmac("registration|$t")])->status === 422 && $count() === 0);
check('forged time is refused', $send(['seen' => ($t - 60) . '.x'])->status === 422 && $count() === 0);
check('big body', $send([], '/register', ['server' => ['CONTENT_LENGTH' => '40000']])->status === 413);
check('needs the form token', call('POST', '/register', ['name' => 'Nimal'], ['raw' => true])->status === 403);

// Stored once, same answer for everybody
$r = $send();
check('accepted', $r->status === 303 && $r->headers['Location'] === '/lms/register?done=1', $r->headers);
$q = $db->one('SELECT * FROM registration_requests');
check('stored clean', $q['name'] === 'Nimal Test' && $q['phone'] === '+94771234567' && $q['courses'] === (string)$math['id'] && $q['status'] === 'new', $q);
$r2 = $send(['name' => 'Somebody Else', 'phone' => '+94771234567', 'courses' => [(string)$art['id']]]);
$q2 = $db->one('SELECT * FROM registration_requests');
check('second time: same answer, first request unchanged', $r2->headers['Location'] === $r->headers['Location'] && $count() === 1 && $q2['name'] === 'Nimal Test' && $q2['courses'] === $q['courses']);
check('organiser is told', $q2['note'] === 'ART-1', $q2['note']);
check('thank-you page', str_contains(call('GET', '/register?done=1')->body, 'What happens next'));
for ($i = 0; $i < 32; $i++) {
    $last = $send(['phone' => '07700000' . sprintf('%02d', $i)], '/register', ['ip' => '2001:db8:1:1::' . $i]);
}
check('limit per address (IPv6 /64)', $last->status === 429 && $count() === 31, $count());
$db->run("DELETE FROM registration_requests WHERE phone LIKE '+947700000%'");
$db->run('DELETE FROM throttle');
for ($i = 0; $i < 300; $i++) {
    Lite\Throttle::hit('registration-site', 300, 86400);
}
check('limit for the site', $send(['phone' => '0770000099'])->status === 429 && $count() === 1);
$db->run('DELETE FROM throttle');

// Organiser
as_user(null);
check('requests are for staff', call('GET', '/students/requests')->status === 303);
as_user(user());
check('not for students', call('GET', '/students/requests')->status === 403 && call('POST', "/students/requests/{$q['id']}", ['do' => 'create'])->status === 403);
as_user($org);
$p = call('GET', '/students/requests');
check('list', $p->status === 200 && str_contains($p->body, 'Nimal Test') && str_contains($p->body, '077'), $p->status);
check('few queries on the list', $GLOBALS['t_queries'] <= 10, $GLOBALS['t_queries']);
check('badge', preg_match('/class="count">1</', $p->body) === 1);
check('waiting requests are counted in the menu', preg_match('~<span class="count">1<~', call('GET', '/')->body) === 1);
$p = call('POST', "/students/requests/{$q['id']}", ['do' => 'create']);
$u = Users::byPhone('+94771234567');
check('account made', $u !== null && $u['name'] === 'Nimal Test' && $u['student_id'] !== null && $u['must_change_password'] === 1);
check('access given', Access::canOpen($u, $math['id']) && !Access::canOpen($u, $art['id']));
check('message shown once, never cached', str_contains($p->body, 'wa.me/94771234567') && str_contains($p->body, 'Temporary password') && $p->headers['Cache-Control'] === 'no-store');
check('badge is gone', !str_contains($p->body, 'class="count"'));
$n = (int)$db->val('SELECT COUNT(*) FROM users');
check('double press makes nothing', call('POST', "/students/requests/{$q['id']}", ['do' => 'create'])->status === 303 && (int)$db->val('SELECT COUNT(*) FROM users') === $n);
check('handled list', str_contains(call('GET', '/students/requests?show=handled')->body, 'Nimal Test'));

// A number with an account: access only, password stays, revoked access stays revoked
$hash = $db->val('SELECT password FROM users WHERE id = ?', [$u['id']]);
Access::set($u, $math, 'revoked');
$send(['courses' => [(string)$art['id']]], '/register?lang=si');
$send(['courses' => [(string)$math['id']], 'phone' => '0771234567']);
$id = (int)$db->val("SELECT id FROM registration_requests WHERE status = 'new'");
$db->update('registration_requests', ['courses' => "{$art['id']},{$math['id']}"], ['id' => $id]);
as_user($org);
check('marked as known', str_contains(call('GET', '/students/requests')->body, 'Has an account'));
$p = call('POST', "/students/requests/$id", ['do' => 'create']);
check('existing account gets access', Access::canOpen($u, $art['id']) && !Access::canOpen($u, $math['id']) && str_contains($p->body, 'was not given back'));
check('password unchanged', $hash === $db->val('SELECT password FROM users WHERE id = ?', [$u['id']]) && !str_contains($p->body, 'Temporary password'));
check('page language is still the organiser\'s', App::locale() === 'en');

// Language of the student, reject, reopen, delete
$send(['phone' => '0772222222'], '/register?lang=si');
$id = (int)$db->val("SELECT id FROM registration_requests WHERE status = 'new'");
as_user($org);
App::setLocale('en');
call('POST', "/students/requests/$id", ['do' => 'reject', 'note' => 'test']);
check('rejected', $count("status = 'rejected'") === 1 && $db->val("SELECT note FROM audit WHERE action = 'registration.reject'") === 'test');
call('POST', "/students/requests/$id", ['do' => 'reopen']);
check('reopened', $count("status = 'new'") === 1);
call('POST', "/students/requests/$id", ['do' => 'reject']);
$send(['phone' => '0772222222']);
as_user($org);
check('no second waiting request by reopening', call('POST', "/students/requests/$id", ['do' => 'reopen'])->status === 303 && $count("status = 'new'") === 1);
call('POST', "/students/requests/$id", ['do' => 'create']);
check('account from a rejected request, in the chosen language', (Users::byPhone('+94772222222')['lang'] ?? '') === 'si');
call('POST', "/students/requests/$id", ['do' => 'delete']);
check('deleted, account stays', $count("id = $id") === 0 && Users::byPhone('+94772222222') !== null);
check('unknown request', call('POST', '/students/requests/99999', ['do' => 'create'])->status === 303);

$staffPhone = '+94773333333';
$db->update('users', ['phone' => $staffPhone], ['id' => $org['id']]);
$send(['phone' => $staffPhone]);
as_user($org);
$id = (int)$db->val('SELECT id FROM registration_requests WHERE phone = ?', [$staffPhone]);
call('POST', "/students/requests/$id", ['do' => 'create']);
check('number of an organiser is refused', $db->val('SELECT status FROM registration_requests WHERE id = ?', [$id]) === 'new');

// Deleting the student frees the number
call('POST', "/students/{$u['id']}", ['do' => 'delete', 'confirm_word' => 'DELETE']);
check('requests go with the account', $count("phone = '+94771234567'") === 0);
check('number can register again', $send()->status === 303 && $count("phone = '+94771234567' AND status = 'new'") === 1);

// Closed form
App::setSetting('registration.courses', []);
as_user(null);
check('closed', str_contains(call('GET', '/register')->body, 'closed at the moment') && $send(['phone' => '0774444444'])->status === 422 && $count("phone = '+94774444444'") === 0);
