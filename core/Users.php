<?php
declare(strict_types=1);

namespace Lite;

/** Accounts: create, student IDs, reset, delete. Every change is written to the audit log and announced to plugins. */
final class Users
{
    public static function find(int $id): ?array
    {
        return App::db()->one('SELECT id, username, role, status, student_id, name, phone, email, lang, must_change_password,
            last_login_at, last_seen_at, created_at FROM users WHERE id = ?', [$id]);
    }

    public static function byPhone(string $phone): ?array
    {
        $id = App::db()->val('SELECT id FROM users WHERE phone = ? OR username = ?', [$phone, Phone::local($phone)]);
        return $id ? self::find((int)$id) : null;
    }

    /** "EX26-0001 Ann Silva": how lists, logs and video calls name a student. */
    public static function label(array $u): string
    {
        return trim(($u['student_id'] ?? '') . ' ' . $u['name']);
    }

    public static function firstName(array $u): string
    {
        return explode(' ', trim($u['name']), 2)[0];
    }

    /**
     * Create an account. Students get an ID and a temporary password they must change.
     *
     * @param array{username:string,name:string,phone?:?string,email?:?string,role?:string,lang?:string} $d
     * @return array{0:array,1:string} user, temporary password
     */
    public static function create(array $d, string $note = ''): array
    {
        $pw = Password::temporary();
        $hash = Password::hash($pw);
        $role = $d['role'] ?? 'student';
        $id = App::db()->tx(static function (DB $db) use ($d, $hash, $role): int {
            $now = time();
            return $db->insert('users', [
                'username' => $d['username'], 'password' => $hash, 'role' => $role, 'name' => $d['name'],
                'student_id' => $role === 'student' ? self::nextStudentId($db) : null,
                'phone' => $d['phone'] ?? null, 'email' => ($d['email'] ?? '') ?: null, 'lang' => $d['lang'] ?? App::cfg('lang'),
                'must_change_password' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        });
        $u = self::find($id);
        Audit::add('user.create', $u, null, $note);
        App::fire('user.created', $u);
        return [$u, $pw];
    }

    /**
     * Next student ID from config "student_id", e.g. "EX{yy}-{n:4}". The running number never restarts and is never
     * reused, even after a student is deleted. Call inside a write transaction.
     */
    public static function nextStudentId(DB $db): string
    {
        $n = (int)$db->val("SELECT value FROM settings WHERE key = 'core.last_student_no'") + 1;
        $db->run("INSERT INTO settings(key, value) VALUES('core.last_student_no', ?)
            ON CONFLICT(key) DO UPDATE SET value = excluded.value", [(string)$n]);
        return (string)preg_replace_callback('/\{(yy|yyyy|n)(?::(\d))?\}/', static fn(array $m): string => match ($m[1]) {
            'yy' => when(time(), 'y'),
            'yyyy' => when(time(), 'Y'),
            default => str_pad((string)$n, (int)($m[2] ?? 4), '0', STR_PAD_LEFT),
        }, (string)App::cfg('student_id'));
    }

    /** New temporary password; every device is signed out. */
    public static function resetPassword(array $u, string $note = ''): string
    {
        $pw = Password::temporary();
        App::db()->update('users', ['password' => Password::hash($pw), 'must_change_password' => 1, 'updated_at' => time()], ['id' => $u['id']]);
        Auth::endSessions($u['id']);
        Audit::add('user.password_reset', $u, null, $note);
        return $pw;
    }

    /** The user chose a new password: other devices are signed out. */
    public static function changePassword(array $u, string $new): void
    {
        App::db()->update('users', ['password' => Password::hash($new), 'must_change_password' => 0, 'updated_at' => time()], ['id' => $u['id']]);
        Auth::endSessions($u['id'], true);
        Audit::add('user.password_change', $u);
    }

    /** Delete an account with its enrolments and history rows. The audit log keeps the name; the ID is never reused. */
    public static function delete(array $u, string $note = ''): void
    {
        $me = Auth::user();
        if ($u['role'] === 'admin' || ($me && $me['id'] === $u['id']) || ($u['role'] === 'organiser' && !Auth::atLeast('admin'))) {
            throw new HttpError(403);
        }
        foreach (App::db()->col('SELECT course_id FROM enrolments WHERE user_id = ?', [$u['id']]) as $c) {
            Media::dropTickets((int)$c, (int)$u['id']);
        }
        App::fire('user.deleting', $u);
        Audit::add('user.delete', $u, null, $note);
        App::db()->run('DELETE FROM users WHERE id = ?', [$u['id']]);
    }
}
