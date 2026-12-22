<?php
declare(strict_types=1);

namespace LitePlugin\Registration;

use Lite\{App, Auth, DB, HttpError, Phone, Request, Response, Throttle, View};

/**
 * The public form. It only stores a request; accounts are made by an organiser. The answer is the same whether the
 * number is new, waiting or already has an account, so nobody can use the form to look up numbers.
 */
final class Form
{
    private const PER_ADDRESS = 30;   // an hour; many phones share one mobile address
    private const PER_ADDRESS_DAY = 100;
    private const PER_PHONE = 3;      // a day
    private const PER_SITE = 300;     // a day
    private const MIN_SECONDS = 3;    // people need longer than this to fill in the form

    /** @return array<int,array> visible courses offered on the form, in the order of the setting */
    public static function courses(): array
    {
        $codes = array_values(array_filter(array_map(strval(...), (array)App::setting('registration.courses', []))));
        if ($codes === []) {
            return [];
        }
        $rows = App::db()->all('SELECT id, code, title FROM courses WHERE visible = 1 AND code IN (' . DB::marks($codes) . ')', $codes);
        $pos = array_flip(array_map(mb_strtolower(...), $codes));
        usort($rows, static fn($a, $b) => $pos[mb_strtolower($a['code'])] <=> $pos[mb_strtolower($b['code'])]);
        return array_column($rows, null, 'id');
    }

    /** Language: ?lang= in the link, else what the visitor chose before, else the setting "lang", else the site's. */
    private static function language(Request $r): string
    {
        $langs = (array)App::cfg('langs');
        $l = $r->str('lang', 5);
        if (!isset($langs[$l]) && Auth::user() === null && !isset($r->cookies[Auth::cookieName('l')])) {
            $l = (string)App::setting('registration.lang', '');
        }
        if (isset($langs[$l])) {
            App::setLocale($l);
        }
        return App::locale();
    }

    public static function show(Request $r): Response
    {
        $lang = self::language($r);
        if ($r->bool('done')) {
            return View::page('registration::done', [], ['title' => t('registration.done_title'), 'layout' => 'layout-plain', 'wide' => true, 'back' => '/register?done=1']);
        }
        return self::page($lang, ['name' => '', 'phone' => '', 'courses' => [], 'seen' => self::stamp()]);
    }

    /** @param array<string,string> $errors field => message; '' = about the whole form */
    private static function page(string $lang, array $d, array $errors = [], int $status = 200): Response
    {
        $courses = self::courses();
        if (count($courses) === 1) {
            $d['courses'] = array_keys($courses);
        }
        $res = View::page('registration::form', ['courses' => $courses, 'many' => (bool)App::setting('registration.multiple', false), 'lang' => $lang,
            'd' => $d, 'errors' => $errors, 'intro' => self::text('intro'), 'notice' => self::text('notice'), 'agreement' => self::text('agreement')],
            ['title' => t('registration.title'), 'layout' => 'layout-plain', 'wide' => true, 'back' => '/register']);
        $res->status = $status;
        return $res;
    }

    /** Text from the settings page, else from the language files. @return list<string> lines */
    private static function text(string $key): array
    {
        $s = trim((string)App::setting("registration.$key", '')) ?: t("registration.$key");
        return array_values(array_filter(array_map(trim(...), preg_split('/\R/u', $s) ?: [])));
    }

    /** When the form was opened, signed. */
    private static function stamp(): string
    {
        return ($t = (string)time()) . '.' . App::hmac("registration|$t");
    }

    private static function age(string $stamp): ?int
    {
        [$t, $mac] = explode('.', $stamp, 2) + [1 => ''];
        $age = ctype_digit($t) && hash_equals(App::hmac("registration|$t"), $mac) ? time() - (int)$t : null;
        return $age !== null && $age <= 86400 ? $age : null; // a form from yesterday gets a new stamp
    }

    public static function send(Request $r): Response
    {
        if ((int)($r->server['CONTENT_LENGTH'] ?? 0) > 32768) {
            throw new HttpError(413);
        }
        $lang = self::language($r);
        $done = Response::redirect('/register?done=1' . ($r->str('lang', 5) !== '' ? "&lang=$lang" : ''))
            ->cookie(Auth::cookieName('l'), $lang, ['expires' => time() + 31536000]); // the sign-in page opens in the same language
        if ($r->str('website') !== '') {
            return $done; // people never see this field; a program filled it in
        }
        $offered = self::courses();
        $picked = array_values(array_unique(array_filter(array_map('intval', $r->list('courses')), static fn($id) => isset($offered[$id]))));
        $d = ['name' => (string)preg_replace('/\s+/u', ' ', $r->str('name', 100)), 'phone' => $r->str('phone', 30), 'courses' => $picked, 'seen' => $r->str('seen', 100)];
        if ($offered === []) {
            return self::page($lang, $d, [], 422);
        }
        $phone = Phone::normalise($d['phone']);
        $errors = array_filter([
            'name' => mb_strlen($d['name']) < 2 || preg_match('#https?:|www\.|[<>{}]#i', $d['name']) ? t('registration.bad_name') : '',
            'phone' => $phone === null ? t('registration.bad_phone') : '',
            'courses' => $picked === [] || (count($picked) > 1 && !App::setting('registration.multiple', false)) ? t('registration.bad_course') : '',
            'agree' => $r->bool('agree') ? '' : t('registration.bad_agree'),
        ]);
        if ($errors) {
            return self::page($lang, $d, $errors, 422);
        }
        $age = self::age($d['seen']);
        if ($age === null || $age < self::MIN_SECONDS) {
            return self::page($lang, ($age === null ? ['seen' => self::stamp()] : []) + $d, ['' => t('registration.again')], 422);
        }
        if (!Throttle::hit('registration|' . self::bucket($r->ip()), self::PER_ADDRESS, 3600)
            || !Throttle::hit('registration-day|' . self::bucket($r->ip()), self::PER_ADDRESS_DAY, 86400)) {
            return self::page($lang, $d, ['' => t('registration.busy')], 429);
        }
        if (!Throttle::hit("registration-phone|$phone", self::PER_PHONE, 86400)) {
            return $done;
        }
        if (!Throttle::hit('registration-site', self::PER_SITE, 86400)) {
            return self::page($lang, $d, ['' => t('registration.busy')], 429);
        }
        self::store($d['name'], (string)$phone, $picked, $offered, $lang);
        return $done;
    }

    private static function store(string $name, string $phone, array $picked, array $offered, string $lang): void
    {
        App::db()->tx(static function (DB $db) use ($name, $phone, $picked, $offered, $lang): void {
            $now = time();
            $id = $db->val("SELECT id FROM registration_requests WHERE phone = ? AND status = 'new'", [$phone]);
            if ($id !== null) {
                // The first request stays as it is: a stranger who knows the number must not change it.
                $codes = implode(', ', array_map(static fn($c) => $offered[$c]['code'], $picked));
                $db->update('registration_requests', ['note' => $codes, 'updated_at' => $now], ['id' => $id]);
                return;
            }
            $db->insert('registration_requests', ['name' => $name, 'phone' => $phone, 'courses' => implode(',', $picked), 'lang' => $lang,
                'created_at' => $now, 'updated_at' => $now]);
        });
    }

    /** One home or phone gets a whole IPv6 /64, so count that as one address. */
    private static function bucket(string $ip): string
    {
        $b = @inet_pton($ip);
        return $b !== false && strlen($b) === 16 ? bin2hex(substr($b, 0, 8)) : $ip;
    }
}
