<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

use Lite\{Access, App, Auth, Jobs};
use LitePlugin\GoogleSheets\{Google, Sync};

/** Stands in for Google: keeps tabs in memory. Nothing leaves this computer. */
final class FakeGoogle
{
    public array $tabs = ['Sheet1' => ['id' => 0, 'rules' => 0, 'values' => []]];
    public array $calls = [];
    public array $fail = []; // [part of the address, status] answers to give first
    public int $tokens = 0;

    public function __invoke(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        if (str_contains($url, 'oauth2')) {
            $this->tokens++;
            parse_str((string)$body, $f);
            [$h, $c, $s] = explode('.', $f['assertion']);
            $d = static fn($x) => (string)base64_decode(strtr($x, '-_', '+/'));
            $claims = json_decode($d($c), true);
            $ok = openssl_verify("$h.$c", $d($s), $GLOBALS['public'], OPENSSL_ALGO_SHA256) === 1 && $claims['iss'] === 'robot@example.com'
                && $claims['scope'] === 'https://www.googleapis.com/auth/spreadsheets';
            return ['status' => $ok ? 200 : 400, 'body' => $ok ? '{"access_token":"tok' . $this->tokens . '","expires_in":3600}' : '{"error":"invalid_grant"}'];
        }
        $path = substr($url, strlen('https://sheets.googleapis.com/v4/spreadsheets/TestSheet_123'));
        $this->calls[] = [$method, $path, $data = json_decode((string)$body, true)];
        if ($this->fail && str_contains($path, $this->fail[0][0])) {
            return ['status' => array_shift($this->fail)[1], 'body' => '{"error":{"message":"told to fail"}}'];
        }
        $out = [];
        if (str_starts_with($path, '?')) {
            foreach ($this->tabs as $t => $x) {
                $out['sheets'][] = ['properties' => ['sheetId' => $x['id'], 'title' => $t, 'gridProperties' => ['rowCount' => 1000, 'columnCount' => 26]],
                    'conditionalFormats' => array_fill(0, $x['rules'], [])];
            }
        } elseif ($path === ':batchUpdate') {
            foreach ($data['requests'] as $r) {
                if (isset($r['addSheet'])) {
                    $this->tabs[$r['addSheet']['properties']['title']] = ['id' => count($this->tabs) + 100, 'rules' => 0, 'values' => []];
                } elseif (isset($r['updateSheetProperties']['properties']['title'])) {
                    $this->tabs = [$r['updateSheetProperties']['properties']['title'] => $this->tabs['Sheet1']];
                }
                $rule = $r['deleteConditionalFormatRule']['sheetId'] ?? $r['addConditionalFormatRule']['rule']['ranges'][0]['sheetId'] ?? null;
                foreach ($this->tabs as &$t) {
                    $t['rules'] += $rule === $t['id'] ? (isset($r['addConditionalFormatRule']) ? 1 : -1) : 0;
                }
                unset($t);
            }
        } elseif (str_starts_with($path, '/values:batchGet')) {
            preg_match_all('/ranges=([^&]+)/', $path, $m);
            foreach ($m[1] as $x) {
                $out['valueRanges'][] = ['values' => $this->tabs[trim(rawurldecode($x), "'")]['values']];
            }
        } elseif ($path === '/values:batchUpdate') {
            foreach ($data['data'] as $v) {
                $this->tabs[trim(explode('!', $v['range'])[0], "'")]['values'] = $v['values'];
            }
        }
        return ['status' => 200, 'body' => (string)json_encode($out ?: new stdClass())];
    }
}

/** Attendance as another plugin would give it. */
final class FakeClasses
{
    public static array $of = [];
    public static bool $broken = false;

    public static function table(array $t, int $course): array
    {
        if (self::$broken) {
            throw new RuntimeException('no attendance');
        }
        return self::$of[$course] ?? $t;
    }
}

// Windows PHP needs to be told where openssl.cnf is to make a key.
$conf = array_filter([getenv('OPENSSL_CONF') ?: '', dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf', dirname(PHP_BINARY) . '/extras/openssl/openssl.cnf',
    'C:/Program Files/Git/mingw64/etc/ssl/openssl.cnf'], 'is_file');
$opt = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + (DIRECTORY_SEPARATOR === '\\' && $conf ? ['config' => reset($conf)] : []);
$key = openssl_pkey_new($opt) ?: exit("Cannot make a test key\n");
openssl_pkey_export($key, $pem, null, $opt);
$GLOBALS['public'] = openssl_pkey_get_details($key)['key'];
$dir = $GLOBALS['t_dir'];
file_put_contents("$dir/site/key.json", json_encode(['client_email' => 'robot@example.com', 'private_key' => $pem]));

// Off unless enabled is exactly true
site(['plugins' => ['google-sheets' => ['spreadsheet' => 'TestSheet_123', 'key_file' => "$dir/site/key.json"]]]);
$db = App::db();
$org = user('organiser');
$fake = new FakeGoogle();
Sync::$google = new Google($fake(...), 0);
as_user($org);
$p = call('GET', '/students/sheet');
check('page says it is off', $p->status === 200 && str_contains($p->body, 'turned off') && !str_contains($p->body, '<form method="post" action="/lms/students/sheet'));
$r = call('POST', '/students/sheet');
Sync::nightly();
check('nothing starts when off', Sync::run('manual')['ok'] === 0 && $fake->calls === [] && $fake->tokens === 0 && !$db->val('SELECT COUNT(*) FROM jobs') && !$db->val('SELECT COUNT(*) FROM sheets_log'));

App::configure(['plugins' => ['google-sheets' => ['enabled' => true, 'spreadsheet' => 'https://docs.google.com/spreadsheets/d/TestSheet_123/edit#gid=0', 'key_file' => "$dir/site/key.json"]]]
    + require "$dir/site/config.php");
$m = App::manifest();
$m['hooks']['attendance.table'] = [[FakeClasses::class, 'table']];
(new ReflectionProperty(App::class, 'manifest'))->setValue(null, $m);
$db = App::db();

$c1 = course('MATH-1');
$c2 = course('ART-1');
$a = user('student', ['name' => '=1+1 Name']);
$b = user();
$c = user();
Auth::actAs(null);
foreach ([$a, $b, $c] as $u) {
    Access::set($u, $c1, 'active');
}
Access::set($c, $c1, 'revoked');
$db->update('users', ['last_login_at' => 1767171600, 'last_seen_at' => 1767175200], ['id' => $a['id']]);
$at = 1767171600; // 31 Dec 2025, 14:30 in Colombo
FakeClasses::$of[$c1['id']] = ['classes' => [['id' => 9, 'at' => $at + 7200, 'title' => 'Second'], ['id' => 7, 'at' => $at, 'title' => 'First']],
    'marks' => [$a['id'] => [7 => 'present', 9 => 'late'], $b['id'] => [7 => 'partial']]];

as_user($org);
$r = call('POST', '/students/sheet');
check('button runs the job', $r->status === 303 && !$db->val('SELECT COUNT(*) FROM jobs') && (int)$db->val('SELECT ok FROM sheets_log') === 1, $db->all('SELECT * FROM sheets_log'));
$log = $db->one('SELECT * FROM sheets_log');
check('log', $log['user_id'] === $org['id'] && $log['tabs'] === 2 && $log['students'] === 3 && $log['classes'] === 2, $log);
check('one tab per course, Sheet1 reused', array_keys($fake->tabs) === ['MATH-1', 'ART-1'], array_keys($fake->tabs));
$v = $fake->tabs['MATH-1']['values'];
check('class columns by date', array_slice($v[0], 10) === ['Notes', '2025-12-31', '2025-12-31 (2)'], $v[0]);
check('row', array_slice($v[1], 0, 5) === [$a['student_id'], '=1+1 Name', '0' . substr($a['phone'], 3), $a['username'], 'Active'] && array_slice($v[1], 6) === ['2025-12-31 15:30', 2, 2, 1, '', 'Present', 'Late'], $v[1]);
check('missing mark is absent, partial does not count', array_slice($v[2], 6) === ['Never', 0, 2, 0, '', 'Partial', 'Absent'], $v[2]);
check('revoked student stays', $v[3][4] === 'Revoked');
$raw = array_values(array_filter($fake->calls, static fn($x) => $x[1] === '/values:batchUpdate'));
check('RAW values', $raw[0][2]['valueInputOption'] === 'RAW');
$json = json_encode($fake->calls);
check('never signed in is coloured', str_contains($json, '=$G2=\"Never\"'));
$order = array_column($fake->calls, 1);
check('written before cleared', array_search('/values:batchUpdate', $order, true) < array_search('/values:batchClear', $order, true));
check('one sign-in per sync', $fake->tokens === 1);

// A renamed header must stop the sync before anything is written.
$tab = 'MATH-1';
$keep = $fake->tabs[$tab]['values'];
$fake->tabs[$tab]['values'][0][10] = 'Remarks';
$before = $fake->tabs;
$x = Sync::run('command');
check('renamed Notes header: nothing is written', $x['ok'] === 0 && str_contains($x['message'], 'Notes') && $fake->tabs === $before, $x);
$fake->tabs[$tab]['values'] = $keep;

// Notes survive and follow the student, also when the rows were sorted by hand
$fake->tabs['MATH-1']['values'][1][10] = 'Paid';
$fake->tabs['MATH-1']['values'][2][4] = 'typed here';
$fake->tabs['MATH-1']['values'] = [$v[0], ...array_reverse(array_slice($fake->tabs['MATH-1']['values'], 1))];
$fake->tabs['Own tab'] = ['id' => 5, 'rules' => 0, 'values' => [['mine']]];
check('second sync', Sync::run('command')['ok'] === 1);
$v = $fake->tabs['MATH-1']['values'];
check('note kept, the rest replaced', $v[1][10] === 'Paid' && $v[2][4] === 'Active' && $v[2][10] === '');
check('rules are replaced, not piled up', $fake->tabs['MATH-1']['rules'] === 7 && $fake->tabs['Own tab'] === ['id' => 5, 'rules' => 0, 'values' => [['mine']]], $fake->tabs['MATH-1']['rules']);

// Errors
$n = count($fake->calls);
$fake->fail = [['fields=', 429], ['fields=', 503]];
check('busy Google is asked again', Sync::run('command')['ok'] === 1);
$fake->fail = [['fields=', 401]];
$t = $fake->tokens;
check('old token is renewed', Sync::run('command')['ok'] === 1 && $fake->tokens === $t + 1);
$fake->fail = [['fields=', 403]];
$r = Sync::run('command');
check('not shared: says with whom', $r['ok'] === 0 && str_contains($r['message'], 'robot@example.com'), $r['message']);
$n = count($fake->calls);
FakeClasses::$broken = true;
$r = Sync::run('command');
$new = array_column(array_slice($fake->calls, $n), 1);
check('broken attendance stops before writing', $r['ok'] === 0 && !in_array('/values:batchUpdate', $new, true) && !in_array('/values:batchClear', $new, true), $new);
FakeClasses::$broken = false;
$lock = fopen(App::dataDir() . '/cache/google-sheets.lock', 'c');
flock($lock, LOCK_EX);
check('one sync at a time', str_contains(Sync::run('command')['message'], 'Another sync'));
flock($lock, LOCK_UN);
$fake->fail = [['fields=', 400]];
$threw = false;
try {
    Sync::nightly();
} catch (RuntimeException) {
    $threw = true;
}
check('nightly error is visible to the System page', $threw);
App::setSetting('google-sheets.nightly', false);
$n = count($fake->calls);
Sync::nightly();
check('nightly can be turned off', count($fake->calls) === $n);

as_user($org);
$p = call('GET', '/students/sheet');
check('page', $p->status === 200 && str_contains($p->body, 'TestSheet_123') && str_contains($p->body, 'told to fail') && $GLOBALS['t_queries'] <= 10, $GLOBALS['t_queries']);
check('no key on the page', !str_contains($p->body, 'PRIVATE') && !str_contains($p->body, 'tok1'));
Jobs::push('google-sheets.sync', [Sync::class, 'job'], [1], 60);
check('waiting state refreshes itself', str_contains(call('GET', '/students/sheet')->body, 'data-refresh="4"'));
as_user($a);
check('students cannot open or start it', call('GET', '/students/sheet')->status === 403 && call('POST', '/students/sheet')->status === 403);
