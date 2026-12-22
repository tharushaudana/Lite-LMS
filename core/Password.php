<?php
declare(strict_types=1);

namespace Lite;

/** Password hashing. bcrypt cost 10 is set on purpose: PHP's newer default (12) costs 4 times the CPU at a class start. */
final class Password
{
    private const OPT = ['cost' => 10];

    public static function hash(string $plain): string
    {
        // bcrypt reads only 72 bytes; hashing first keeps longer passphrases whole. "p1$" marks this scheme.
        return 'p1$' . password_hash(self::pre($plain), PASSWORD_BCRYPT, self::OPT);
    }

    /** Also accepts plain crypt() hashes (bcrypt, SHA-512) brought over from another system. */
    public static function verify(string $plain, string $hash): bool
    {
        return str_starts_with($hash, 'p1$') ? password_verify(self::pre($plain), substr($hash, 3)) : password_verify($plain, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return !str_starts_with($hash, 'p1$') || password_needs_rehash(substr($hash, 3), PASSWORD_BCRYPT, self::OPT);
    }

    /** Null when fine, else a message. Length and a short block list, no "one symbol" rules. */
    public static function problem(string $plain, array $user): ?string
    {
        $min = ($user['role'] ?? 'student') === 'student' ? 8 : 12;
        if (mb_strlen($plain) < $min) {
            return t('password.short', ['n' => $min]);
        }
        $l = mb_strtolower($plain);
        $digits = preg_replace('/\D/', '', (string)$user['phone']);
        $own = [mb_strtolower($user['username']), $digits, '0' . substr($digits, -9), mb_strtolower((string)$user['student_id'])];
        if (in_array($l, $own, true) || preg_match('/^(.)\1+$/u', $l) || str_contains('01234567890123456789 qwertyuiop abcdefghijkl', $l)
            || in_array($l, ['password', 'password1', 'password123', 'qwerty123', 'iloveyou', 'srilanka', 'admin123'], true)) {
            return t('password.easy');
        }
        return null;
    }

    /** Temporary password: 10 characters without look-alikes, easy to type from a chat message. */
    public static function temporary(): string
    {
        $abc = 'abcdefghjkmnpqrstuvwxyz23456789';
        $s = '';
        for ($i = 0; $i < 10; $i++) {
            $s .= $abc[random_int(0, strlen($abc) - 1)] . ($i === 4 ? '-' : '');
        }
        return $s;
    }

    private static function pre(string $plain): string
    {
        return base64_encode(hash('sha384', $plain, true));
    }
}
