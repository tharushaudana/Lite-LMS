<?php
declare(strict_types=1);

namespace Lite;

/**
 * Two checks on every POST: the browser must say the request comes from this site, and the form must carry a token.
 * Signed in: the token is tied to the session. Signed out: a signed time stamp (valid 12 hours).
 */
final class Csrf
{
    public static function token(): string
    {
        $s = Auth::sessionToken();
        if ($s !== null) {
            return 's' . App::hmac('csrf|' . $s);
        }
        $ts = (string)time();
        return "g$ts." . App::hmac("csrf-guest|$ts");
    }

    public static function check(Request $r): void
    {
        $site = $r->header('Sec-Fetch-Site');
        if ($site !== '' && $site !== 'same-origin') {
            throw new HttpError(403, t('error.form_expired'));
        }
        $origin = $r->header('Origin');
        if ($origin !== '') {
            $u = parse_url((string)App::cfg('url'));
            $own = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
            if (!hash_equals($own, $origin)) {
                throw new HttpError(403, t('error.form_expired'));
            }
        }
        $t = $r->post['_csrf'] ?? $r->header('X-CSRF-Token');
        if (!is_string($t) || !self::valid($t)) {
            throw new HttpError(403, t('error.form_expired'));
        }
    }

    private static function valid(string $t): bool
    {
        $s = Auth::sessionToken();
        if ($s !== null) {
            return hash_equals('s' . App::hmac('csrf|' . $s), $t);
        }
        if (!preg_match('/^g(\d{10})\.([0-9a-f]{64})$/', $t, $m)) {
            return false;
        }
        return hash_equals(App::hmac("csrf-guest|$m[1]"), $m[2]) && abs(time() - (int)$m[1]) < 43200;
    }
}
