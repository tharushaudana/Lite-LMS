<?php
declare(strict_types=1);

namespace Lite;

use PDO;

/**
 * Copies a Moodle 4 or 5 site into an empty Lite-LMS. Moodle is only read (one read-only transaction), never changed.
 * Kept: ids of users, courses, sections, activities and discussions; password hashes; course access; files.
 * Plugins and sites can copy more with the "moodle.import" hook: fn(MoodleImport $m).
 */
final class MoodleImport
{
    public PDO $db;
    public string $prefix;
    public string $dataroot;
    public string $wwwroot;
    /** @var array<string,int> */
    public array $done = [];
    /** @var list<string> */
    public array $notes = [];
    /** @var array<string,string> content hash => file already copied */
    private array $copied = [];

    public static function cli(array $a): int
    {
        $flags = array_filter($a, static fn($x) => str_starts_with($x, '--'));
        $dir = array_values(array_diff($a, $flags))[0] ?? '';
        $m = new self($dir);
        if (in_array('--dry', $flags, true)) {
            foreach (['user' => 'deleted = 0', 'course' => 'id > 1', 'course_modules' => 'deletioninprogress = 0', 'user_enrolments' => '1 = 1'] as $t => $w) {
                Cli::say($t . ': ' . $m->val("SELECT COUNT(*) FROM {{$t}} WHERE $w"));
            }
            return 0;
        }
        if (App::db()->val('SELECT COUNT(*) FROM users')) {
            if (!in_array('--replace', $flags, true)) {
                throw new \RuntimeException('This site already has users. Use --replace to delete everything in it and import again (a backup is made first)');
            }
            Cli::say('Backup: ' . basename(Backup::database()));
            $m->wipe();
        }
        $m->run();
        foreach ($m->done as $k => $n) {
            Cli::say("$k: $n");
        }
        foreach (App::db()->all("SELECT username, role FROM users WHERE role <> 'student' ORDER BY role, username") as $u) {
            Cli::say("Staff, please check: {$u['username']} ({$u['role']})");
        }
        foreach ($m->notes as $n) {
            Cli::say("Note: $n");
        }
        return 0;
    }

    public function __construct(string $moodleDir)
    {
        $src = @file_get_contents(rtrim($moodleDir, '/\\') . '/config.php');
        if ($src === false) {
            throw new \InvalidArgumentException('Usage: import:moodle <folder that holds Moodle\'s config.php> [--dry|--replace]');
        }
        // Read the values as text: Moodle's own code is never run.
        $get = static fn(string $k): string => preg_match('/^\s*\$CFG->' . $k . '\s*=\s*([\'"])(.*?)\1\s*;/m', $src, $x) ? stripslashes($x[2]) : '';
        $this->prefix = $get('prefix');
        $this->dataroot = $get('dataroot');
        $this->wwwroot = $get('wwwroot');
        $port = preg_match('/[\'"]dbport[\'"]\s*=>\s*[\'"]?(\d+)/', $src, $x) ? ";port=$x[1]" : '';
        $this->db = new PDO('mysql:host=' . $get('dbhost') . ";dbname={$get('dbname')}$port;charset=utf8mb4", $get('dbuser'), $get('dbpass'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_STRINGIFY_FETCHES => false]);
        $this->db->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->db->exec('START TRANSACTION READ ONLY');
    }

    /** Query Moodle; {table} becomes the prefixed name. */
    public function all(string $sql, array $p = []): array
    {
        $st = $this->db->prepare((string)preg_replace('/\{(\w+)\}/', $this->prefix . '$1', $sql));
        $st->execute($p);
        return $st->fetchAll();
    }

    public function val(string $sql, array $p = []): mixed
    {
        $r = $this->all($sql, $p);
        return $r ? reset($r[0]) : null;
    }

    public function hasTable(string $t): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $st->execute([$this->prefix . $t]);
        return (bool)$st->fetchColumn();
    }

    private function wipe(): void
    {
        // Course files are kept aside (one generation): some may have been added here and exist nowhere else.
        $d = App::dataDir();
        if (is_dir("$d/media-before-import")) {
            Media::rmTree("$d/media-before-import");
        }
        $ids = App::db()->col('SELECT id FROM media');
        Media::dropFiles($ids);
        $ids && mkdir("$d/media-before-import", 0700);
        foreach ($ids as $id) {
            is_dir(Media::dir((int)$id)) && rename(Media::dir((int)$id), "$d/media-before-import/$id");
        }
        App::db()->run('DELETE FROM media');
        App::db()->tx(static function (DB $db): void {
            foreach (['courses', 'users', 'audit', 'jobs'] as $t) {
                $db->run("DELETE FROM $t");
            }
            App::fire('moodle.wipe');
        });
    }

    private function run(): void
    {
        // Database rows in one transaction (fast); files after it, so the write lock is short.
        App::db()->tx(function (): void {
            $this->users();
            $this->courses();
            $this->enrolments();
            $this->news();
        });
        $this->materials();
        foreach (App::manifest()['hooks']['moodle.import'] ?? [] as $fn) {
            $fn($this);
        }
        Audit::add('import', null, null, implode(', ', array_map(static fn($k, $n) => "$n $k", array_keys($this->done), $this->done)));
    }

    public function count(string $what, int $n = 1): void
    {
        $this->done[$what] = ($this->done[$what] ?? 0) + $n;
    }

    private function users(): void
    {
        $admins = array_map('intval', explode(',', (string)$this->val("SELECT value FROM {config} WHERE name = 'siteadmins'")));
        $staff = array_flip(array_map(static fn($r) => (int)$r['userid'], $this->all("SELECT DISTINCT ra.userid FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
            WHERE r.archetype IN ('manager','coursecreator','editingteacher','teacher')")));
        $must = array_flip(array_map(static fn($r) => (int)$r['userid'], $this->all("SELECT userid FROM {user_preferences} WHERE name = 'auth_forcepasswordchange' AND value = '1'")));
        $phones = $sids = [];
        foreach ($this->all("SELECT * FROM {user} WHERE deleted = 0 AND username <> 'guest' ORDER BY id") as $u) {
            $id = (int)$u['id'];
            $role = in_array($id, $admins, true) ? 'admin' : (isset($staff[$id]) ? 'organiser' : 'student');
            $phone = Phone::normalise((string)$u['phone1']) ?? Phone::normalise((string)$u['phone2']) ?? Phone::normalise((string)$u['username']);
            if ($phone !== null && isset($phones[$phone])) {
                $this->notes[] = "User $id has the same phone number as user {$phones[$phone]}: number left out";
                $phone = null;
            }
            $phone !== null && $phones[$phone] = $id;
            $sid = trim((string)$u['idnumber']) ?: null;
            if ($sid !== null && isset($sids[$sid])) {
                $sid = null;
            }
            $sid !== null && $sids[$sid] = $id;
            $ok = preg_match('#^\$6\$(rounds=\d{4,6}\$)?[./0-9A-Za-z]{1,16}\$[./0-9A-Za-z]{86}$|^\$2y\$\d\d\$[./0-9A-Za-z]{53}$#', (string)$u['password']);
            if (!$ok) {
                $this->notes[] = "User $id has no usable password hash: give them a new password";
            }
            $email = (string)$u['email'];
            App::db()->insert('users', [
                'id' => $id, 'username' => $u['username'], 'password' => $ok ? $u['password'] : Password::hash(str_random()), 'role' => $role,
                'status' => $u['suspended'] ? 'blocked' : 'active', 'student_id' => $role === 'student' ? $sid : null,
                'name' => trim($u['firstname'] . ' ' . ($u['lastname'] === '-' ? '' : $u['lastname'])), 'phone' => $phone,
                'email' => $email === '' || str_contains($email, '.invalid') ? null : $email, 'lang' => isset(App::cfg('langs')[$u['lang']]) ? $u['lang'] : App::cfg('lang'),
                'must_change_password' => (int)isset($must[$id]), 'last_login_at' => max((int)$u['lastlogin'], (int)$u['currentlogin']), 'last_seen_at' => (int)$u['lastaccess'],
                'created_at' => (int)$u['timecreated'], 'updated_at' => (int)$u['timemodified'],
            ]);
            $this->count("$role accounts");
        }
        // Continue the running number of student IDs after the highest one in use.
        $max = 0;
        $rx = '/^' . preg_replace(['/\\\\\{yy(yy)?\\\\\}/', '/\\\\\{n(\\\\?:\d)?\\\\\}/'], ['\d+', '(\d+)'], preg_quote((string)App::cfg('student_id'), '/')) . '$/';
        foreach (array_keys($sids) as $s) {
            $max = preg_match($rx, (string)$s, $x) ? max($max, (int)$x[1]) : $max;
        }
        App::setSetting('core.last_student_no', $max);
    }

    /** Moodle text to safe HTML: links to Moodle's own files are dropped, links to the old site stay as text. */
    public function text(?string $html): string
    {
        return Html::clean((string)preg_replace('#@@PLUGINFILE@@/[^"\'\s>]*#', '', (string)$html));
    }

    private function courses(): void
    {
        $pos = 0;
        foreach ($this->all('SELECT * FROM {course} WHERE id > 1 ORDER BY sortorder') as $c) {
            $code = $c['shortname'];
            $title = preg_replace('/^' . preg_quote($code, '/') . '\s*[-:]\s*/', '', $c['fullname']);
            App::db()->insert('courses', ['id' => $c['id'], 'code' => $code, 'title' => $title, 'summary' => $this->text($c['summary']), 'visible' => (int)$c['visible'],
                'position' => $pos++, 'created_at' => (int)$c['timecreated'], 'updated_at' => (int)$c['timemodified']]);
            $this->count('courses');
            foreach ($this->all('SELECT * FROM {course_sections} WHERE course = ? ORDER BY section', [$c['id']]) as $s) {
                App::db()->insert('sections', ['id' => $s['id'], 'course_id' => $c['id'], 'title' => trim((string)$s['name']) ?: ($s['section'] ? "Topic {$s['section']}" : t('section.first')),
                    'summary' => $this->text($s['summary']), 'position' => (int)$s['section'], 'visible' => (int)$s['visible']]);
                $this->count('sections');
            }
        }
    }

    private function enrolments(): void
    {
        $seen = [];
        foreach ($this->all('SELECT userid, courseid, timeaccess FROM {user_lastaccess}') as $r) {
            $seen[$r['userid']][$r['courseid']] = (int)$r['timeaccess'];
        }
        foreach ($this->all('SELECT ue.userid, e.courseid, MIN(ue.status + e.status) AS off, MIN(ue.timecreated) AS made, MAX(ue.timemodified) AS changed
                FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid GROUP BY ue.userid, e.courseid') as $r) {
            if (App::db()->val('SELECT role FROM users WHERE id = ?', [$r['userid']]) !== 'student') {
                continue;
            }
            App::db()->insert('enrolments', ['user_id' => $r['userid'], 'course_id' => $r['courseid'], 'status' => $r['off'] ? 'revoked' : 'active',
                'visited_at' => $seen[$r['userid']][$r['courseid']] ?? 0, 'created_at' => (int)$r['made'], 'updated_at' => (int)$r['changed']]);
            $this->count('course places');
        }
    }

    private function news(): void
    {
        foreach ($this->all("SELECT d.id, d.course, d.name, d.userid, p.message, p.created, p.modified FROM {forum_discussions} d JOIN {forum} f ON f.id = d.forum
                JOIN {forum_posts} p ON p.id = d.firstpost WHERE f.type = 'news' AND p.deleted = 0") as $d) {
            App::db()->insert('announcements', ['id' => $d['id'], 'course_id' => $d['course'], 'title' => $d['name'], 'body' => $this->text($d['message']),
                'author_id' => App::db()->val('SELECT id FROM users WHERE id = ?', [$d['userid']]), 'created_at' => (int)$d['created'], 'updated_at' => (int)$d['modified']]);
            $this->count('announcements');
        }
    }

    private function materials(): void
    {
        foreach (App::db()->all('SELECT id FROM courses') as $c) {
            $ctx = $this->val('SELECT id FROM {context} WHERE contextlevel = 50 AND instanceid = ?', [$c['id']]);
            foreach ($this->all("SELECT * FROM {files} WHERE contextid = ? AND component = 'course' AND filearea = 'overviewfiles' AND filename <> '.' LIMIT 1", [$ctx]) as $f) {
                $ext = strtolower(pathinfo($f['filename'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && is_file($p = $this->path($f['contenthash']))) {
                    App::db()->update('courses', ['banner' => Controllers\Manage::storeBanner($p, $ext === 'jpeg' ? 'jpg' : $ext)], ['id' => $c['id']]);
                    $this->count('banners');
                }
            }
        }
        $order = [];
        foreach ($this->all('SELECT sequence FROM {course_sections}') as $s) {
            foreach (array_values(array_filter(explode(',', (string)$s['sequence']))) as $i => $cm) {
                $order[$cm] = $i;
            }
        }
        foreach ($this->all('SELECT cm.id, cm.course, cm.section, cm.instance, cm.visible, cm.added, m.name AS module, ctx.id AS ctx FROM {course_modules} cm
                JOIN {modules} m ON m.id = cm.module LEFT JOIN {context} ctx ON ctx.contextlevel = 70 AND ctx.instanceid = cm.id
                WHERE cm.deletioninprogress = 0 AND cm.course > 1 ORDER BY cm.id') as $cm) {
            if (!in_array($cm['module'], ['resource', 'url', 'page'], true)) {
                if ($cm['module'] !== 'forum') {
                    $this->notes[] = "Not copied: {$cm['module']} activity {$cm['id']} in course {$cm['course']}";
                }
                continue;
            }
            $row = $this->all("SELECT * FROM {{$cm['module']}} WHERE id = ?", [$cm['instance']])[0] ?? null;
            if ($row === null) {
                continue;
            }
            $d = ['id' => $cm['id'], 'course_id' => $cm['course'], 'section_id' => $cm['section'], 'title' => $row['name'], 'position' => $order[$cm['id']] ?? 0,
                'visible' => (int)$cm['visible'], 'created_at' => (int)$cm['added'], 'updated_at' => (int)$row['timemodified'], 'kind' => 'file'];
            if ($cm['module'] === 'url') {
                $d = ['kind' => 'link', 'url' => $row['externalurl']] + $d;
            } elseif ($cm['module'] === 'page') {
                $d = ['kind' => 'page', 'body' => $this->text($row['content'])] + $d;
            } else {
                $files = $this->all("SELECT * FROM {files} WHERE contextid = ? AND component = 'mod_resource' AND filearea = 'content' AND filename <> '.' ORDER BY sortorder DESC, id", [$cm['ctx']]);
                if ($files === [] || !is_file($this->path($files[0]['contenthash']))) {
                    $this->notes[] = "Files missing for \"{$row['name']}\" (activity {$cm['id']}): added without a file";
                } elseif (count($files) > 1 || preg_match('/\.html?$/i', $files[0]['filename'])) {
                    $d['kind'] = 'deck';
                    $d['media_id'] = Media::storeDeck($this->deck($files), (int)$cm['course'], ltrim($files[0]['filepath'] . $files[0]['filename'], '/'));
                } else {
                    $tmp = tempnam(App::dataDir() . '/cache', 'im');
                    copy($this->path($files[0]['contenthash']), $tmp);
                    $d['media_id'] = Media::storeFile($tmp, $files[0]['filename'], (int)$cm['course']);
                }
            }
            App::db()->insert('resources', $d);
            $this->count('materials');
        }
    }

    private function deck(array $files): \Generator
    {
        $lost = 0;
        foreach ($files as $f) {
            $h = $f['contenthash'];
            $src = $this->path($h);
            if (!is_file($src)) {
                $lost++;
                continue;
            }
            yield ltrim($f['filepath'] . $f['filename'], '/') => function (string $to) use ($h, $src): void {
                // The same file in many decks is stored once (hard link between our own copies).
                if (isset($this->copied[$h]) && is_file($this->copied[$h]) && @link($this->copied[$h], $to)) {
                    return;
                }
                copy($src, $to);
                chmod($to, 0644);
                $this->copied[$h] = $to;
            };
        }
        if ($lost) {
            $this->notes[] = "$lost files missing in Moodle's file store for \"{$files[0]['filename']}\" (context {$files[0]['contextid']})";
        }
    }

    public function path(string $hash): string
    {
        return $this->dataroot . '/filedir/' . substr($hash, 0, 2) . '/' . substr($hash, 2, 2) . "/$hash";
    }
}
