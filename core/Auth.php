<?php
declare(strict_types=1);

namespace Lite;

/** Sign in, sessions, roles. The cookie holds a random token; the database holds only its SHA-256. */
final class Auth
{
    private const IDLE = 2592000;        // 30 days without a visit
    private const MAX = 7776000;         // 90 days in total
    private const STAFF_IDLE = 43200;    // organisers and admins: 12 hours
    private const STAFF_MAX = 604800;    // and 7 days in total
    private const DUMMY = 'p1$$2y$10$abcdefghijklmnopqrstuuW3cYJ0b0o0J5v7gq1yQx0oQm3bN2f2C';
    private static array|null|false $user = false;
    private static ?string $token = null;

    public static function cookieName(string $k): string
    {
        // __Host-: only this exact host over https can set it, Path=/ is required. A cookie path would not protect
        // anything in a sub-path install; the short id keeps two installations on one host apart.
        static $id = null;
        $id ??= substr(hash('sha256', (string)App::cfg('url')), 0, 6);
        return (App::https() ? '__Host-Http-' : '') . "lite_{$id}_$k";
    }

    /** The signed-in user, or null. One indexed query per request. */
    public static function user(): ?array
    {
        if (self::$user !== false) {
            return self::$user;
        }
        self::$user = null;
        $tok = $_COOKIE[self::cookieName('s')] ?? '';
        if (!is_string($tok) || !preg_match('/^[0-9a-f]{64}$/', $tok)) {
            return null;
        }
        $now = time();
        $u = App::db()->one("SELECT u.id, u.username, u.role, u.student_id, u.name, u.phone, u.email, u.lang, u.must_change_password,
                s.seen_at, s.created_at AS session_at
            FROM sessions s JOIN users u ON u.id = s.user_id
            WHERE s.token_hash = ? AND s.expires_at > ? AND u.status = 'active'", [hash('sha256', $tok), $now]);
        if ($u === null || !self::allowedIn($u)) {
            return null;
        }
        self::$token = $tok;
        if ($now - $u['seen_at'] > 300) { // at most one write per user every 5 minutes
            App::after(static function () use ($tok, $u, $now): void {
                $staff = $u['role'] !== 'student';
                App::db()->tx(static function (DB $db) use ($tok, $u, $now, $staff): void {
                    $db->run('UPDATE sessions SET seen_at = ?, expires_at = ? WHERE token_hash = ?', [$now,
                        min($now + ($staff ? self::STAFF_IDLE : self::IDLE), $u['session_at'] + ($staff ? self::STAFF_MAX : self::MAX)),
                        hash('sha256', $tok)]);
                    $db->run('UPDATE users SET last_seen_at = ? WHERE id = ?', [$now, $u['id']]);
                });
            });
        }
        return self::$user = $u;
    }

    public static function sessionToken(): ?string
    {
        self::user();
        return self::$token;
    }

    public static function atLeast(string $role): bool
    {
        $rank = ['student' => 1, 'user' => 1, 'organiser' => 2, 'admin' => 3];
        return ($rank[self::user()['role'] ?? ''] ?? 0) >= $rank[$role];
    }

    public static function isStaff(): bool
    {
        return self::atLeast('organiser');
    }

    /** config "sign_in" => "staff" keeps students out while a site is being prepared (allow_users lists exceptions). */
    private static function allowedIn(array $u): bool
    {
        return App::cfg('sign_in', 'all') !== 'staff' || $u['role'] !== 'student'
            || in_array($u['username'], (array)App::cfg('allow_users', []), true);
    }

    /**
     * Check a username (or phone number, or student ID) and password.
     * Limits: 5 wrong tries per account and address, 30 per account, 200 per address (whole classes share one mobile
     * address), in 15 minutes. Unknown names cost the same time as known ones.
     *
     * @return array{user:?array,error:string}
     */
    public static function attempt(string $login, string $password, string $ip): array
    {
        $db = App::db();
        $name = mb_strtolower($login);
        $phone = Phone::normalise($login);
        $u = $db->one('SELECT * FROM users WHERE username = ?', [$login])
            ?? ($phone ? $db->one('SELECT * FROM users WHERE phone = ?', [$phone]) : null)
            ?? $db->one('SELECT * FROM users WHERE student_id = ?', [strtoupper($login)]);
        $who = $u ? 'u' . $u['id'] : "n$name";
        // A device that signed in to this account before has its own counter, so strangers cannot lock its owner out.
        $dev = $_COOKIE[self::cookieName('d')] ?? '';
        $limits = $u && is_string($dev) && hash_equals(self::deviceMark($u['id']), $dev) ? [["login|$who|device", 10]]
            : [["login|$who|$ip", 5], ["login|$who", 30], ["login-ip|$ip", 200]];
        foreach ($limits as [$k, $max]) {
            if (Throttle::blocked($k, $max)) {
                return ['user' => null, 'error' => t('login.too_many')];
            }
        }
        // A fixed hash keeps the timing equal when the account does not exist.
        $hash = $u['password'] ?? self::DUMMY;
        if (!Password::verify($password, $hash) || $u === null || $u['status'] !== 'active') {
            if ($u !== null && !str_starts_with($hash, 'p1$')) {
                Password::verify($password, self::DUMMY); // imported hashes are faster: even out the time
            }
            foreach ($limits as [$k, $max]) {
                Throttle::hit($k, $max, 900);
            }
            return ['user' => null, 'error' => t('login.wrong')];
        }
        if (!self::allowedIn($u)) {
            return ['user' => null, 'error' => t('login.closed')];
        }
        Throttle::clear($limits[0][0]);
        if (Password::needsRehash($u['password'])) {
            $id = $u['id'];
            $old = $u['password'];
            App::after(static fn() => App::db()->run('UPDATE users SET password = ? WHERE id = ? AND password = ?',
                [Password::hash($password), $id, $old]));
        }
        return ['user' => $u, 'error' => ''];
    }

    /** Start a new session (always a new token) and set its cookie on the response. */
    public static function start(array $u, Response $r, string $agent = ''): void
    {
        $tok = str_random(32);
        $now = time();
        $staff = $u['role'] !== 'student';
        App::db()->tx(static function (DB $db) use ($tok, $u, $now, $agent, $staff): void {
            $old = $_COOKIE[self::cookieName('s')] ?? '';
            if (is_string($old) && $old !== '') {
                $db->run('DELETE FROM sessions WHERE token_hash = ?', [hash('sha256', $old)]);
            }
            $db->insert('sessions', ['token_hash' => hash('sha256', $tok), 'user_id' => $u['id'], 'created_at' => $now,
                'seen_at' => $now, 'expires_at' => $now + ($staff ? self::STAFF_IDLE : self::IDLE), 'agent' => mb_substr($agent, 0, 120)]);
            $db->run('UPDATE users SET last_login_at = ?, last_seen_at = ? WHERE id = ?', [$now, $now, $u['id']]);
        });
        $r->cookie(self::cookieName('s'), $tok, ['expires' => $now + ($staff ? self::STAFF_MAX : self::MAX)]);
        $r->cookie(self::cookieName('d'), self::deviceMark($u['id']), ['expires' => $now + 31536000]);
        $_COOKIE[self::cookieName('s')] = $tok;
        self::$user = false;
        self::$token = null;
    }

    private static function deviceMark(int $id): string
    {
        return $id . '.' . App::hmac("device|$id");
    }

    public static function logout(Response $r): void
    {
        $tok = self::sessionToken();
        if ($tok !== null) {
            App::db()->run('DELETE FROM sessions WHERE token_hash = ?', [hash('sha256', $tok)]);
        }
        $r->cookie(self::cookieName('s'), '', ['expires' => 1]);
        $r->header('Clear-Site-Data', '"cache"'); // no private pages left behind the Back button
        self::$user = null;
        self::$token = null;
    }

    /** End every session of a user, except the current one when $keepCurrent. */
    public static function endSessions(int $userId, bool $keepCurrent = false): void
    {
        $keep = $keepCurrent && self::sessionToken() !== null ? hash('sha256', (string)self::sessionToken()) : '';
        App::db()->run('DELETE FROM sessions WHERE user_id = ? AND token_hash <> ?', [$userId, $keep]);
    }

    /** For CLI jobs and tests: act as this user (null = system). */
    public static function actAs(?array $u): void
    {
        self::$user = $u;
        self::$token = null;
    }
}
