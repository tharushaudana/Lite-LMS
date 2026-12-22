<?php
declare(strict_types=1);

namespace Lite\Controllers;

use Lite\{App, Auth, Password, Request, Response, Users, View};

final class Account
{
    public static function login(Request $r): Response
    {
        return Auth::user() ? Response::redirect('/') : self::form($r->str('to', 500), '', '');
    }

    private static function form(string $to, string $login, string $error): Response
    {
        return View::page('login', ['to' => $to, 'login' => $login, 'error' => $error], ['title' => t('login.title'), 'layout' => 'layout-plain']);
    }

    public static function signIn(Request $r): Response
    {
        $login = $r->str('login', 100);
        $res = Auth::attempt($login, $r->secret('password'), $r->ip());
        if ($res['user'] === null) {
            $page = self::form($r->str('to', 500), $login, $res['error']);
            $page->status = 422;
            return $page;
        }
        $out = Response::redirect($res['user']['must_change_password'] ? '/account/password' . ($r->str('to', 500) ? '?to=' . rawurlencode($r->str('to', 500)) : '') : ($r->str('to', 500) ?: '/'));
        Auth::start($res['user'], $out, $r->header('User-Agent'));
        return $out;
    }

    public static function logout(Request $r): Response
    {
        $out = Response::redirect('/login');
        Auth::logout($out);
        return $out;
    }

    public static function language(Request $r): Response
    {
        $l = $r->str('lang', 5);
        $out = Response::redirect($r->str('to', 500) ?: '/');
        if (isset(App::cfg('langs')[$l])) {
            $out->cookie(Auth::cookieName('l'), $l, ['expires' => time() + 31536000]);
            if ($u = Auth::user()) {
                App::db()->update('users', ['lang' => $l], ['id' => $u['id']]);
            }
        }
        return $out;
    }

    public static function show(Request $r): Response
    {
        $u = Auth::user();
        return View::page('account', ['u' => $u, 'devices' => (int)App::db()->val('SELECT COUNT(*) FROM sessions WHERE user_id = ? AND expires_at > ?', [$u['id'], time()])],
            ['title' => t('account.title'), 'nav' => 'account']);
    }

    public static function password(Request $r): Response
    {
        return self::passwordForm($r, '');
    }

    private static function passwordForm(Request $r, string $error): Response
    {
        $first = (bool)Auth::user()['must_change_password'];
        $p = View::page('password', ['to' => $r->str('to', 500), 'first' => $first, 'error' => $error, 'min' => Auth::isStaff() ? 12 : 8],
            ['title' => t($first ? 'password.first_title' : 'password.title'), 'layout' => $first ? 'layout-plain' : 'layout', 'nav' => 'account']);
        $p->status = $error === '' ? 200 : 422;
        return $p;
    }

    public static function savePassword(Request $r): Response
    {
        $u = Auth::user();
        $hash = (string)App::db()->val('SELECT password FROM users WHERE id = ?', [$u['id']]);
        $new = $r->secret('new');
        if (!$u['must_change_password']) { // right after signing in with the temporary password we do not ask for it again
            if (!\Lite\Throttle::hit("pw|{$u['id']}", 10, 900) || !Password::verify($r->secret('current'), $hash)) {
                return self::passwordForm($r, t('password.wrong_current'));
            }
        }
        $problem = Password::problem($new, $u) ?? (Password::verify($new, $hash) ? t('password.same') : null)
            ?? (hash_equals($new, $r->secret('again')) ? null : t('password.mismatch'));
        if ($problem !== null) {
            return self::passwordForm($r, $problem);
        }
        Users::changePassword($u, $new);
        $out = Response::redirect($r->str('to', 500) ?: '/', t('password.done'));
        Auth::start(['id' => $u['id'], 'role' => $u['role']], $out, $r->header('User-Agent'));
        return $out;
    }

    public static function signOutOthers(Request $r): Response
    {
        Auth::endSessions(Auth::user()['id'], true);
        return Response::redirect('/account', t('account.others_done'));
    }
}
