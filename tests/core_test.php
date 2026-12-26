<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

use Lite\{Access, App, Auth, ClientIp, Html, Media, Password, Phone, Users, View};

site();
$admin = user('admin');
$org = user('organiser');
$a = user();
$b = user();
$c1 = course('MATH-1');
$c2 = course('ART-1');
$hidden = course('HID-1', ['visible' => 0]);
$sec = fn(array $c) => (int)App::db()->val('SELECT id FROM sections WHERE course_id = ?', [$c['id']]);
$res = fn(array $c, array $x = []) => App::db()->insert('resources', $x + ['course_id' => $c['id'], 'section_id' => $sec($c), 'kind' => 'page', 'title' => 'P', 'body' => '<p>hello</p>', 'created_at' => time(), 'updated_at' => time()]);
Auth::actAs($admin);
Access::set($a, $c1, 'active');
Access::set($a, $hidden, 'active');
$p1 = $res($c1);
$p2 = $res($c2);
$off = $res($c1, ['visible' => 0]);

// Access levels of every route: visitors and students never reach staff pages.
$m = App::manifest();
foreach ([[null, ['user', 'organiser', 'admin']], [$a, ['organiser', 'admin']], [$org, ['admin']]] as [$who, $closed]) {
    as_user($who);
    foreach ($m['static'] as $method => $routes) {
        foreach ($routes as $path => $r) {
            if (in_array($r['auth'], $closed, true)) {
                $s = call($method, $path)->status;
                check("$method $path closed for " . ($who['role'] ?? 'visitor'), in_array($s, $who ? [403] : [303, 401], true), $s);
            }
        }
    }
    foreach ($m['dynamic'] as $method => $routes) {
        foreach ($routes as [$rx, $r]) {
            if (in_array($r['auth'], $closed, true)) {
                $path = strtr(preg_replace(['/\(\?<\w+>\\\\d\{1,18\}\)/', '/\(\?<\w+>[^)]*\)/'], ['1', str_repeat('a', 40)], substr($rx, 2, -3)), ['\\' => '']);
                $s = call($method, $path)->status;
                check("$method $path closed for " . ($who['role'] ?? 'visitor'), in_array($s, $who ? [403] : [303, 401], true), $s);
            }
        }
    }
}

// Student sees only own, active, visible things.
as_user($a);
check('own course', call('GET', "/courses/{$c1['id']}")->status === 200);
check('queries on course page', $GLOBALS['t_queries'] <= 10, $GLOBALS['t_queries']);
check('home', call('GET', '/')->status === 200 && $GLOBALS['t_queries'] <= 10, $GLOBALS['t_queries']);
check('foreign course is 404', call('GET', "/courses/{$c2['id']}")->status === 404);
check('hidden course is 404', call('GET', "/courses/{$hidden['id']}")->status === 404);
check('own page', str_contains(call('GET', "/open/$p1")->body, 'hello'));
check('foreign page is 404', call('GET', "/open/$p2")->status === 404);
check('hidden page is 404', call('GET', "/open/$off")->status === 404);
check('view counted', (int)App::db()->val('SELECT views FROM resource_views WHERE resource_id = ?', [$p1]) === 1);
call('GET', "/open/$p1", [], ['server' => ['HTTP_SEC_PURPOSE' => 'prefetch;prerender']]);
check('prefetch not counted', (int)App::db()->val('SELECT views FROM resource_views WHERE resource_id = ?', [$p1]) === 1);

// Files: ticket, wrong ticket, traversal, revoke.
Auth::actAs($admin);
$media = Media::storeDeck(['index.html' => fn($t) => file_put_contents($t, '<html><head></head><b>deck</b>'), 'a/b.js' => fn($t) => file_put_contents($t, '1'),
    '../evil.html' => fn($t) => file_put_contents($t, 'x'), 'x.php' => fn($t) => file_put_contents($t, '<?php'), '.htaccess' => fn($t) => file_put_contents($t, 'x')], $c1['id']);
check('deck keeps only safe files', (int)App::db()->val('SELECT files FROM media WHERE id = ?', [$media]) === 2);
$deck = $res($c1, ['kind' => 'deck', 'media_id' => $media]);
as_user($a);
preg_match('#src="/lms(/media/[^"]+)"#', call('GET', "/open/$deck")->body, $x);
$url = html_entity_decode($x[1] ?? '');
$f = call('GET', $url);
check('deck file', $f->status === 200 && str_starts_with($f->headers['Content-Security-Policy'], 'sandbox') && !str_contains($f->headers['Content-Security-Policy'], 'allow-same-origin'), $f->status);
foreach (['../../../app.key', '..%2f..%2fapp.key', 'a/../../../lite.sqlite'] as $bad) {
    check("traversal $bad", call('GET', dirname($url) . '/' . rawurldecode($bad))->status === 404);
}
as_user($b);
check('old link without ticket', call('GET', preg_replace('#/[0-9a-f]{40}/#', '/' . str_repeat('0', 40) . '/', $url))->status === 404);
Auth::actAs($org);
Access::set($a, $c1, 'revoked', 'unpaid');
as_user($a);
check('revoked course says so', call('GET', "/courses/{$c1['id']}")->status === 403);
check('revoked file link is dead', call('GET', $url)->status !== 200);
Auth::actAs($org);
Access::set($a, $c1, 'active');
check('history written', App::db()->col('SELECT action FROM audit WHERE user_id = ? AND course_id = ? ORDER BY id', [$a['id'], $c1['id']]) === ['access.give', 'access.revoke', 'access.restore']);

// Hidden section, stale links, odd names (security review, 2026-12).
as_user($a);
$fresh = fn() => (function () use ($deck) {
    preg_match('#src="/lms(/media/[^"]+)"#', call('GET', "/open/$deck")->body, $x);
    return html_entity_decode($x[1] ?? '');
})();
$url = $fresh();
check('link again after restore', call('GET', $url)->status === 200);
App::db()->update('sections', ['visible' => 0], ['id' => $sec($c1)]);
check('hidden section: page', call('GET', "/open/$deck")->status === 404);
check('hidden section: made-up link', call('GET', "/media/$media/" . str_repeat('a', 40) . '/index.html')->status === 404);
App::db()->update('sections', ['visible' => 1], ['id' => $sec($c1)]);
$url = $fresh();
as_user($org);
call('POST', "/courses/{$c1['id']}/section", ['section' => (string)$sec($c1), 'title' => 'First']);
check('hiding a section ends its links', !is_file(App::dataDir() . '/tickets/' . $media . '-' . explode('/', $url)[3]));
App::db()->update('sections', ['visible' => 1], ['id' => $sec($c1)]);
check('names', array_map(Media::cleanName(...), ['a.php.jpg', 'page.html.zip', 'Notes 1.2.pdf', '../x.PDF']) === ['a_php.jpg', 'page_html.zip', 'Notes 1.2.pdf', 'x.pdf'], array_map(Media::cleanName(...), ['a.php.jpg', 'page.html.zip', 'Notes 1.2.pdf', '../x.PDF']));
$before = (int)App::db()->val('SELECT COUNT(*) FROM media');
try {
    Media::storeDeck(['index.html' => fn($t) => file_put_contents($t, 'x'), 'b.js' => fn($t) => throw new RuntimeException('disk')], $c1['id']);
} catch (RuntimeException) {
}
check('failed upload leaves nothing', (int)App::db()->val('SELECT COUNT(*) FROM media') === $before && count(glob(App::dataDir() . '/media/*', GLOB_ONLYDIR)) === $before);
check('less-than signs stay', Html::clean('<p>Use <5V and x<y then stop. A<B</p>') === '<p>Use &lt;5V and x&lt;y then stop. A&lt;B</p>', Html::clean('<p>Use <5V and x<y then stop. A<B</p>'));
check('no secrets in logged paths', Lite\Log::path('/guest/' . str_repeat('ab', 20)) === '/guest/*');

// Forms.
as_user($org);
check('no token', call('POST', '/students/new', ['name' => 'X'], ['raw' => true])->status === 403);
check('cross site', call('POST', '/students/new', [], ['server' => ['HTTP_SEC_FETCH_SITE' => 'cross-site']])->status === 403);
check('other origin', call('POST', '/students/new', [], ['server' => ['HTTP_ORIGIN' => 'https://evil.example']])->status === 403);
check('short text is not folded', split_lead('<p>a</p><p>b</p>') === ['<p>a</p><p>b</p>', '']);
$long = str_repeat('word ', 90);
check('long text keeps its first paragraph', split_lead("<p>a</p><h4>b</h4><p>$long</p>") === ['<p>a</p>', "<h4>b</h4><p>$long</p>"]);
check('long text without a first paragraph is folded whole', split_lead("<ul><li>$long</li></ul>") === ['', "<ul><li>$long</li></ul>"] && split_lead("<p>$long</p>") === ["<p>$long</p>", '']);

$r = call('POST', '/students/new', ['name' => 'New <b>Person</b>', 'phone' => '077 999 8887', 'courses' => [(string)$c1['id']]]);
check('student created', $r->status === 200 && ($r->headers['Cache-Control'] ?? '') === 'no-store' && !str_contains($r->body, '<b>Person</b>'));
$n = Users::byPhone('+94779998887');
check('student id', (bool)preg_match('/^T\d\d-\d{4}$/', (string)$n['student_id']));
check('same number goes to the account', call('POST', '/students/new', ['name' => 'Again', 'phone' => '+94779998887'])->headers['Location'] === "/lms/students/{$n['id']}");
check('delete needs the word', call('POST', "/students/{$n['id']}", ['do' => 'delete', 'confirm_word' => 'delete'])->status === 303 && Users::find($n['id']) !== null);
call('POST', "/students/{$n['id']}", ['do' => 'delete', 'confirm_word' => 'DELETE']);
check('deleted', Users::find($n['id']) === null);
$n2 = user();
check('number not reused', (int)substr($n2['student_id'], -4) === (int)substr($n['student_id'], -4) + 1);
$n3 = user();
$list = call('GET', '/students?seen=never');
check('row buttons', str_contains($list->body, "formaction=\"/lms/students/{$n3['id']}\"") && str_contains($list->body, 'value="?seen=never"') && $GLOBALS['t_queries'] <= 10, $GLOBALS['t_queries']);
$back = ['back' => 'list', 'query' => '?seen=never'];
$r = call('POST', "/students/{$n3['id']}", ['do' => 'give', 'course' => (string)$c1['id']] + $back);
check('row action returns to the same list', $r->headers['Location'] === '/lms/students?seen=never' && Access::canOpen(Users::find($n3["id"]), (int)$c1["id"]));
$c9 = (int)course('MANY-1')['id'];
check('row offers only courses the student does not have', (bool)preg_match("#/students/{$n3['id']}\" name=\"do\" value=\"give\"[^>]*data-pick=\"([^\"]*)#", call('GET', '/students')->body, $x)
    && isset(json_decode(html_entity_decode($x[1]), true)[$c9]) && !isset(json_decode(html_entity_decode($x[1]), true)[$c1['id']]), $x[1] ?? '');
call('POST', "/students/{$n3['id']}", ['do' => 'give', 'courses' => [(string)$c9, (string)$c1['id']]] + $back);
check('several courses at once', Access::canOpen(Users::find($n3['id']), (int)$c9) && Access::canOpen(Users::find($n3['id']), (int)$c1['id']));
check('unknown course', call('POST', "/students/{$n3['id']}", ['do' => 'give', 'courses' => ['99999']] + $back)->status === 404);
App::db()->run('DELETE FROM courses WHERE id = ?', [$c9]);
check('no course chosen: nothing changes', call('POST', "/students/{$n3['id']}", ['do' => 'revoke'] + $back)->headers['Location'] === "/lms/students/{$n3['id']}" && Access::canOpen(Users::find($n3["id"]), (int)$c1["id"]));
check('list address stays on this site', call('POST', "/students/{$n3['id']}", ['do' => 'delete', 'confirm_word' => 'DELETE', 'back' => 'list', 'query' => '//evil.example'])->headers['Location'] === '/lms/students' && Users::find($n3['id']) === null);
$body = call('GET', '/students?q=x')->body;
check('footer links', str_contains($body, '<a href="/lms/account">Me</a>') && str_contains($body, '<a href="https://example.com/a" target="_blank" rel="noopener">Out</a>')
    && str_contains($body, 'Test &amp; Co') && !str_contains($body, 'javascript:'));
check('language stays on this site', call('POST', '/language', ['lang' => 'en', 'to' => '//evil.example'])->headers['Location'] === '/lms/' && call('POST', '/language', ['lang' => 'en', 'to' => '/students?q=x'])->headers['Location'] === '/lms/students?q=x');
check('staff are not students', call('POST', "/students/{$admin['id']}", ['do' => 'delete', 'confirm_word' => 'DELETE'])->status === 404);
check('list with search', str_contains(call('GET', '/students?q=' . urlencode($a['name']))->body, $a['student_id']) && $GLOBALS['t_queries'] <= 10);
check('like wildcards are text', !str_contains(call('GET', '/students?q=%25')->body, $a['student_id']));

// Sign in.
as_user(null);
$try = fn(string $u, string $p, string $ip = '198.51.100.1') => call('POST', '/login', ['login' => $u, 'password' => $p], ['ip' => $ip]);
check('good password', $try($a['username'], $a['pw'])->status === 303);
$_COOKIE = [];
check('phone works', $try(Phone::local($a['phone']), $a['pw'])->status === 303);
$_COOKIE = [];
$w1 = $try($a['username'], 'wrong')->body;
$w2 = $try('nobody', 'wrong')->body;
$strip = fn($s) => preg_replace(['/value="[^"]*"/', '/nonce="[^"]*"/'], '', $s);
check('same answer for unknown names', $strip($w1) === $strip($w2));
for ($i = 0; $i < 6; $i++) {
    $try($b['username'], 'wrong');
}
check('locked for that address', $try($b['username'], $b['pw'])->status === 422);
check('open from another address', $try($b['username'], $b['pw'], '198.51.100.2')->status === 303);
$_COOKIE = [];
App::db()->update('users', ['password' => crypt('moodle pass', '$6$rounds=5000$abcdefgh$')], ['id' => $b['id']]);
check('imported hash', $try($b['username'], 'moodle pass', '198.51.100.3')->status === 303);
check('replaced after sign-in', str_starts_with((string)App::db()->val('SELECT password FROM users WHERE id = ?', [$b['id']]), 'p1$') && !Password::needsRehash((string)App::db()->val('SELECT password FROM users WHERE id = ?', [$b['id']])));
$_COOKIE = [];
foreach (['//evil.example', 'https://evil.example', '/\\evil.example', "/a\nb"] as $to) {
    check("no open redirect $to", call('POST', '/login', ['login' => $a['username'], 'password' => $a['pw'], 'to' => $to], ['ip' => '198.51.100.9'])->headers['Location'] === '/lms/');
    $_COOKIE = [];
}
App::db()->update('users', ['must_change_password' => 1], ['id' => $b['id']]);
as_user($b);
check('temporary password leads to change', call('GET', '/')->headers['Location'] === '/lms/account/password');
check('weak password refused', call('POST', '/account/password', ['new' => '0' . substr($b['phone'], 3), 'again' => '0' . substr($b['phone'], 3)])->status === 422);
check('temporary password keeps the way', call('GET', '/courses')->headers['Location'] === '/lms/account/password?to=%2Fcourses');
check('password changed', call('POST', '/account/password', ['new' => 'blue river 42', 'again' => 'blue river 42', 'to' => '/courses'])->headers['Location'] === '/lms/courses');

// Cleaner and templates.
foreach (['<script>alert(1)</script>', '<img src=x onerror=alert(1)>', '<a href="javascript:alert(1)">x</a>', '<a href="java&#10;script:alert(1)">x</a>', '<svg/onload=alert(1)>', '<p onclick="x">a</p>',
    '<iframe src="https://x"></iframe>', '<math><mi//xlink:href="data:x,<script>alert(1)</script>">', '<a href=" data:text/html,x">x</a>', '<style>@import "x"</style>', '<noscript><p title="</noscript><img src=x onerror=alert(1)>">', '<!--><img src=x onerror=alert(1)>-->'] as $x) {
    $o = Html::clean($x);
    check("cleaned $x", !preg_match('/<(script|img|svg|iframe|style|math)|\son\w+=|(javascript|data):/i', $o), $o);
}
check('keeps text', Html::clean('<p>සිංහල <b>x</b> &lt;i&gt;</p>') === '<p>සිංහල <b>x</b> &lt;i&gt;</p>', Html::clean('<p>සිංහල <b>x</b> &lt;i&gt;</p>'));
check('plain text to list', Html::input("Hi\n\n- a\n- b") === '<p>Hi</p><ul><li>a</li><li>b</li></ul>');
foreach (["📅 පළමු **📅 දවස** `x/1`", "One\ntwo **bold** & <x>\n\n- a\n- b\n\nSee https://example.com/a?b=1&c=2", "සිංහල\n\nEnd", "### Day 1\n\n1. One\n2. [Join here](https://example.com/x*y) now\n\n**Bring** it", "a [b](javascript:alert(1)) c"] as $x) {
    check('editor gives the text back', Html::edit(Html::input($x)) === $x, Html::edit(Html::input($x)));
}
check('editor keeps richer HTML', str_contains(Html::edit('<h3>A</h3><table><tr><td>x</td></tr></table>'), '<table>'));
check('escape', str_contains(View::compile('{{ $x }}'), 'e($x)') && e('<a "\'>') === '&lt;a &quot;&#039;&gt;');

// Small parts.
check('phone forms', array_map(Phone::normalise(...), ['0771234567', '+94 77 123 4567', '0094771234567', '771234567', '0112345678', '+4477123456']) === ['+94771234567', '+94771234567', '+94771234567', '+94771234567', null, null]);
check('cloudflare header only from cloudflare', ClientIp::resolve(['REMOTE_ADDR' => '9.9.9.9', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4']) === '9.9.9.9' && ClientIp::resolve(['REMOTE_ADDR' => '172.64.0.9', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4']) === '1.2.3.4');
check('backup', is_file(Lite\Backup::database()));

// Jobs: run once, come back after a failure, same key waits only once.
$GLOBALS['ran'] = 0;
final class JobT
{
    public static function add(int $n): void { $GLOBALS['ran'] += $n; }
    public static function again(int $n): void
    {
        $GLOBALS['again'] = ($GLOBALS['again'] ?? 0) + 1;
        $n && Lite\Jobs::push('t.c', [self::class, 'again'], [0]);
    }
    public static function bad(): void { throw new RuntimeException('x'); }
}
Lite\Jobs::push('t.a', [JobT::class, 'add'], [2]);
Lite\Jobs::push('t.a', [JobT::class, 'add'], [3]);
Lite\Jobs::push('t.b', [JobT::class, 'bad']);
Lite\Jobs::push('t.c', [JobT::class, 'again'], [1]);
Lite\Jobs::work(5);
check('job ran once with the newest values', $GLOBALS['ran'] === 3, $GLOBALS['ran']);
$j = App::db()->one("SELECT * FROM jobs WHERE key = 't.b'");
check('failed job waits', $j !== null && (int)$j['tries'] === 1 && $j['run_at'] > time() + 30, $j);
check('job pushed again while it runs is not lost', ($GLOBALS['again'] ?? 0) === 2 && !App::db()->val("SELECT 1 FROM jobs WHERE key = 't.c'"), $GLOBALS['again'] ?? 0);
