<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, Response};

/** Mode, credentials and which side answers: the real Zoom or the practice stand-in. */
final class Zoom
{
    /** Tests put their own stand-in here. */
    public static ?Meetings $fake = null;
    /** @var array<string,list<string>> extra page rules for this response only */
    private static array $allow = [];

    /** Credentials and mode come only from config.php ("plugins.zoom"), never from the settings page. */
    public static function cfg(string $key): string
    {
        return trim((string)App::cfg("plugins.zoom.$key", ''));
    }

    public static function live(): bool
    {
        return self::cfg('mode') === 'live';
    }

    public static function ready(): bool
    {
        return !self::live() || (self::cfg('account_id') !== '' && self::cfg('client_id') !== '' && self::cfg('client_secret') !== '' && self::cfg('host_email') !== '');
    }

    /** A class made in practice mode stays practice, also after the site goes live. */
    public static function api(?array $class = null): Meetings
    {
        $practice = !self::live() || ($class !== null && self::isPractice($class));
        return self::$fake ?? ($practice ? new PracticeZoom() : new ZoomApi());
    }

    public static function isPractice(array $class): bool
    {
        return !self::live() || str_starts_with((string)$class['meeting_id'], 'P');
    }

    /** Can this stored link be used now? Practice links are useless for a real meeting. */
    public static function usable(string $url): bool
    {
        return $url !== '' && (!self::live() || !str_starts_with($url, '/'));
    }

    /** Send the browser to a Zoom link. In practice mode an imported real link leads to the practice page instead. */
    public static function go(string $url): Response
    {
        if (str_starts_with($url, '/')) {
            $r = Response::redirect($url);
        } elseif (!self::live()) {
            $r = Response::redirect('/zoom/practice/join');
        } elseif (self::isZoomUrl($url)) {
            $r = Response::away($url);
        } else {
            throw new ZoomError(0, 0, 'unexpected link');
        }
        return $r->header('Cache-Control', 'no-store');
    }

    public static function isZoomUrl(string $url): bool
    {
        $u = parse_url($url);
        return is_array($u) && ($u['scheme'] ?? '') === 'https' && !isset($u['user']) && preg_match('/(^|\.)zoom\.us$/i', $u['host'] ?? '') === 1;
    }

    /** Allow Zoom for the page being built: "frame-src" for the player, "form-action" for buttons that end at Zoom. */
    public static function allow(string $rule): void
    {
        self::$allow[$rule] = ['https://zoom.us', 'https://*.zoom.us'];
    }

    public static function csp(array $c): array
    {
        foreach (self::$allow as $rule => $hosts) {
            $c[$rule] = [...($c[$rule] ?? []), ...$hosts];
        }
        self::$allow = [];
        return $c;
    }

    /** One text in every language of the site, the main language last; a missing translation is not repeated. */
    public static function everyLang(string $key, array $a = [], string $glue = "\n"): string
    {
        $now = App::locale();
        $main = (string)App::cfg('lang');
        $out = [];
        foreach ([...array_diff(array_keys((array)App::cfg('langs')), [$main]), $main] as $l) {
            App::setLocale($l);
            $out[] = t($key, $a);
        }
        App::setLocale($now);
        return implode($glue, array_unique($out));
    }

    /** One text in the site's main language, for things that are stored or sent to many people. */
    public static function mainLang(string $key, array $a = []): string
    {
        $now = App::locale();
        App::setLocale((string)App::cfg('lang'));
        $s = t($key, $a);
        App::setLocale($now);
        return $s;
    }
}
