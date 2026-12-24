<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, DB, Jobs, Log, Users};

/**
 * Personal Zoom links. work() compares what Zoom should have with what it has and repairs the difference, so it can run
 * any number of times: new students get a link, students who are revoked or not on the class list lose it, renamed students get a new one.
 */
final class Links
{
    /** Address given to Zoom instead of a real one: maps reports back to the user and can never receive mail. */
    public static function email(int $userId, int $rev): string
    {
        return self::prefix() . $userId . ($rev ? ".$rev" : '') . '@example.invalid';
    }

    public static function prefix(): string
    {
        return Zoom::cfg('registrant_prefix') ?: 'u';
    }

    /** First and last name for Zoom, which shows them as "ID Name". Zoom refuses an empty last name: a zero-width space shows nothing. */
    public static function names(?string $studentId, string $name): array
    {
        $cut = static fn(string $s): string => mb_substr($s, 0, 60);
        [$a, $b] = $studentId ? [$studentId, $name] : explode(' ', $name, 2) + [1 => ''];
        return [$cut($a), $b === '' ? "\u{200B}" : $cut($b)];
    }

    // ---- one student -------------------------------------------------------------------------------------------------

    /** The student's own link, made or approved again on the spot when it is missing. Check course access before. */
    public static function personal(array $k, array $u): string
    {
        $r = App::db()->one('SELECT * FROM zoom_reg WHERE class_id = ? AND user_id = ?', [$k['id'], $u['id']]);
        if ($r && Zoom::usable($r['join_url'])) {
            if ($r['status'] !== 'active') {
                Zoom::api($k)->setRegistrants($k['meeting_id'], 'approve', [$r['registrant_id']]);
                App::db()->update('zoom_reg', ['status' => 'active'], ['id' => $r['id']]);
            }
            return $r['join_url'];
        }
        // When Zoom does not answer, do not let a whole class wait for it one by one: say so at once for 20 seconds.
        $down = App::dataDir() . '/cache/zoom-down';
        if (is_file($down) && time() - filemtime($down) < 20) {
            throw new ZoomError(503, 0, 'did not answer a moment ago');
        }
        try {
            return self::register($k, $u, (int)($r['rev'] ?? 0));
        } catch (ZoomError $e) {
            if ($e->status === 0 || $e->status === 429 || $e->status >= 500) {
                touch($down);
            }
            throw $e;
        }
    }

    private static function register(array $k, array $u, int $rev): string
    {
        $z = Zoom::api($k)->register($k['meeting_id'], self::email((int)$u['id'], $rev), ...self::names($u['student_id'], $u['name']));
        App::db()->run("INSERT INTO zoom_reg(class_id, user_id, registrant_id, join_url, name, rev, created_at) VALUES(?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(class_id, user_id) DO UPDATE SET registrant_id = excluded.registrant_id, join_url = excluded.join_url, name = excluded.name,
            rev = excluded.rev, status = 'active'", [$k['id'], $u['id'], $z['id'], $z['url'], Users::label($u), $rev, time()]);
        return $z['url'];
    }

    // ---- everybody ---------------------------------------------------------------------------------------------------

    /** Repair the links of a class in the background. */
    public static function later(int $classId, int $delay = 0): void
    {
        Jobs::push("zoom.links.$classId", [self::class, 'job'], [$classId], $delay);
    }

    public static function job(int $classId): void
    {
        $k = App::db()->one(Classes::SELECT . 'WHERE k.id = ?', [$classId]);
        if (!$k || !Classes::isOpen($k)) {
            return;
        }
        $r = self::work($k, 4.0);
        if ($r['left'] > 0) {
            self::later($classId, $r['wait']); // the rest in the next bite
        }
    }

    /** What is wrong with the links of a class? One query. */
    private static function todo(array $k): array
    {
        $out = ['cancel' => [], 'approve' => [], 'make' => [], 'rename' => []];
        foreach (App::db()->all("SELECT u.id, u.student_id, u.name, e.status = 'active' AND u.status = 'active' AND " . Audience::ON_LIST . " AS allowed, r.id AS reg, r.registrant_id, r.join_url, r.name AS sent,
                r.status, r.rev FROM zoom_class k JOIN enrolments e ON e.course_id = k.course_id JOIN users u ON u.id = e.user_id LEFT JOIN zoom_reg r ON r.class_id = k.id AND r.user_id = u.id
                WHERE k.id = ? AND u.role = 'student' ORDER BY u.id", [$k['id']]) as $u) {
            $has = $u['reg'] !== null && Zoom::usable($u['join_url']);
            if (!$u['allowed']) {
                $has && $u['status'] === 'active' && $out['cancel'][] = $u;
            } elseif (!$has) {
                $out['make'][] = $u;
            } elseif ($u['status'] !== 'active') {
                $out['approve'][] = $u;
            } elseif ($u['sent'] !== '' && $u['sent'] !== Users::label($u) && $k['status'] === 'scheduled') { // never change a link during the class
                $out['rename'][] = $u;
            }
        }
        return $out;
    }

    /**
     * Repair for up to $seconds.
     *
     * @return array{left:int,wait:int,error:string} left = still to do now, wait = seconds Zoom asked us to wait
     */
    public static function work(array $k, float $seconds): array
    {
        $end = microtime(true) + $seconds;
        $api = Zoom::api($k);
        $db = App::db();
        $todo = self::todo($k);
        $left = count($todo['make']) + count($todo['rename']);
        try {
            foreach (['cancel' => 'cancelled', 'approve' => 'active'] as $do => $status) { // taking access away comes first
                foreach (array_chunk($todo[$do], 30) as $some) {
                    $api->setRegistrants($k['meeting_id'], $do, array_column($some, 'registrant_id'));
                    $db->run('UPDATE zoom_reg SET status = ? WHERE id IN (' . DB::marks($some) . ')', [$status, ...array_column($some, 'reg')]);
                }
            }
            self::cohosts($k);
            foreach ([...$todo['make'], ...$todo['rename']] as $u) {
                if (microtime(true) >= $end) {
                    return ['left' => $left, 'wait' => 0, 'error' => ''];
                }
                $rename = $u['reg'] !== null && Zoom::usable($u['join_url']);
                self::register($k, $u, (int)$u['rev'] + ($rename ? 1 : 0));
                // The old id is saved nowhere else now: a job tries again until Zoom has cancelled it.
                $rename && Jobs::push("zoom.drop.{$k['id']}.{$u['registrant_id']}", [Tasks::class, 'dropRegistrants'], [$k['meeting_id'], [$u['registrant_id']]]);
                $left--;
            }
        } catch (ZoomError $e) {
            Log::write('WARN', "zoom links of class {$k['id']}: " . $e->getMessage());
            if ($e->status === 429 && $e->retryAfter <= 60) {
                return ['left' => max(1, $left), 'wait' => $e->retryAfter, 'error' => $e->getMessage()];
            }
            $db->update('zoom_class', ['links_error' => $e->getMessage(), 'links_next' => time() + max(900, $e->retryAfter)], ['id' => $k['id']]);
            return ['left' => 0, 'wait' => 0, 'error' => $e->getMessage()]; // the sync job tries again later
        }
        if ($k['links_error'] !== '' || $k['links_next']) {
            $db->update('zoom_class', ['links_error' => '', 'links_next' => 0], ['id' => $k['id']]);
        }
        return ['left' => 0, 'wait' => 0, 'error' => ''];
    }

    /** Safety net of the sync job: queue every open class whose links do not match the course (a lost job, a new co-host). */
    public static function repair(): void
    {
        $db = App::db();
        $ids = $db->col("SELECT DISTINCT k.id FROM zoom_class k JOIN enrolments e ON e.course_id = k.course_id JOIN users u ON u.id = e.user_id AND u.role = 'student'
            LEFT JOIN zoom_reg r ON r.class_id = k.id AND r.user_id = u.id WHERE k.status IN ('scheduled', 'live') AND k.links_next <= ?
            AND (e.status = 'active' AND u.status = 'active' AND " . Audience::ON_LIST . ") <> (COALESCE(r.status, '') = 'active')", [time()]);
        $have = [];
        foreach ($db->all("SELECT k.id, h.email FROM zoom_class k LEFT JOIN zoom_cohost h ON h.class_id = k.id AND h.status = 'active'
                WHERE k.status IN ('scheduled', 'live') AND k.links_next <= ?", [time()]) as $r) {
            $have[$r['id']][] = $r['email'];
        }
        $want = array_keys(self::wantedCohosts());
        foreach ($have as $id => $emails) {
            $emails = array_filter($emails);
            if (array_diff($want, $emails) || array_diff($emails, $want)) {
                $ids[] = $id;
            }
        }
        foreach (array_unique($ids) as $id) {
            self::later((int)$id);
        }
    }

    // ---- co-hosts ----------------------------------------------------------------------------------------------------

    /** Setting "cohosts", one per line: "email Name". @return array<string,string> email => name */
    public static function wantedCohosts(): array
    {
        $out = [];
        foreach ((array)App::setting('zoom.cohosts', []) as $line) {
            $p = preg_split('/[\s,;]+/', trim((string)$line), 2) ?: [];
            $email = mb_strtolower($p[0] ?? '');
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[$email] = trim($p[1] ?? '') ?: explode('@', $email)[0];
            }
        }
        return $out;
    }

    private static function cohosts(array $k): void
    {
        $db = App::db();
        $api = Zoom::api($k);
        $want = self::wantedCohosts();
        $have = array_column($db->all('SELECT * FROM zoom_cohost WHERE class_id = ?', [$k['id']]), null, 'email');
        foreach ($have as $email => $h) {
            if ($h['status'] === 'active' && !isset($want[$email])) {
                $api->setRegistrants($k['meeting_id'], 'cancel', [$h['registrant_id']]);
                $db->update('zoom_cohost', ['status' => 'cancelled'], ['id' => $h['id']]);
            }
        }
        foreach ($want as $email => $name) {
            $h = $have[$email] ?? null;
            if ($h && Zoom::usable($h['join_url'])) {
                if ($h['status'] !== 'active') {
                    $api->setRegistrants($k['meeting_id'], 'approve', [$h['registrant_id']]);
                    $db->update('zoom_cohost', ['status' => 'active'], ['id' => $h['id']]);
                }
                continue;
            }
            $z = $api->register($k['meeting_id'], $email, ...self::names(null, $name));
            $db->run("INSERT INTO zoom_cohost(class_id, email, name, registrant_id, join_url, created_at) VALUES(?, ?, ?, ?, ?, ?) ON CONFLICT(class_id, email)
                DO UPDATE SET name = excluded.name, registrant_id = excluded.registrant_id, join_url = excluded.join_url, status = 'active'",
                [$k['id'], $email, $name, $z['id'], $z['url'], time()]);
        }
    }

    // ---- guests ------------------------------------------------------------------------------------------------------

    public static function cleanGuestName(string $s): string
    {
        return mb_substr(trim((string)preg_replace('/[\s\p{Cf}<>]+/u', ' ', $s)), 0, 60);
    }

    public static function guest(array $k, string $name): array
    {
        $email = 'guest-' . str_random(6) . '@example.invalid';
        $z = Zoom::api($k)->register($k['meeting_id'], $email, ...self::names(null, $name));
        $id = App::db()->insert('zoom_guest', ['class_id' => $k['id'], 'name' => $name, 'email' => $email, 'registrant_id' => $z['id'], 'join_url' => $z['url'], 'created_at' => time()]);
        return (array)App::db()->one('SELECT * FROM zoom_guest WHERE id = ?', [$id]);
    }

    /** Turn the guest link off and cancel every guest. @return int guests cancelled */
    public static function guestsOff(array $k): int
    {
        $db = App::db();
        $db->update('zoom_class', ['guest_token' => null], ['id' => $k['id']]);
        $all = $db->map("SELECT id, registrant_id FROM zoom_guest WHERE class_id = ? AND status = 'active'", [$k['id']]);
        foreach (array_chunk($all, 30, true) as $some) {
            // As a job: it is repeated when Zoom does not answer, so no guest keeps a working link.
            Jobs::push("zoom.drop.{$k['id']}." . array_key_first($some), [Tasks::class, 'dropRegistrants'], [$k['meeting_id'], array_values($some)]);
            $db->run("UPDATE zoom_guest SET status = 'cancelled' WHERE id IN (" . DB::marks($some) . ')', array_keys($some));
        }
        return count($all);
    }
}
