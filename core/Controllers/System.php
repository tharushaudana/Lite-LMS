<?php
declare(strict_types=1);

namespace Lite\Controllers;

use Lite\{App, Auth, Request, Response, Users, View};

/** Administrators: health, staff accounts, plugin settings. */
final class System
{
    public static function index(Request $r): Response
    {
        $db = App::db();
        $d = App::dataDir();
        $log = "$d/log/" . gmdate('Y-m') . '.log';
        $tail = [];
        if (is_file($log)) {
            $h = fopen($log, 'rb');
            fseek($h, -min(16384, (int)filesize($log)), SEEK_END);
            $tail = array_slice(array_reverse(array_filter(explode("\n", (string)stream_get_contents($h)))), 0, 15);
        }
        $backups = glob("$d/backup/lite-*.sqlite.gz") ?: [];
        rsort($backups);
        return View::page('system/index', [
            'facts' => [
                'version' => LITE_VERSION . ' (' . App::build() . ')',
                'php' => PHP_VERSION . ', SQLite ' . $db->val('SELECT sqlite_version()'),
                'database' => bytes((int)filesize("$d/lite.sqlite")),
                'files' => bytes((int)$db->val('SELECT COALESCE(SUM(size),0) FROM media')),
                'online' => (string)$db->val('SELECT COUNT(DISTINCT user_id) FROM sessions WHERE seen_at > ?', [time() - 900]),
                'cron' => ($c = (int)@filemtime("$d/cache/last-cron")) ? when($c, 'short') : t('system.never'),
                'backup' => $backups ? when((int)filemtime($backups[0]), 'short') . ', ' . bytes((int)filesize($backups[0])) : t('system.never'),
                'missing' => (string)(int)App::setting('core.missing_files', 0),
            ],
            'plugins' => App::manifest()['plugins'], 'jobs' => array_keys(App::manifest()['jobs']),
            'schedule' => array_column($db->all('SELECT * FROM schedule'), null, 'key'),
            'queue' => $db->all('SELECT handler, tries, run_at, error FROM jobs ORDER BY run_at LIMIT 20'), 'tail' => $tail,
        ], ['title' => t('nav.system'), 'nav' => 'system']);
    }

    public static function staff(Request $r): Response
    {
        return self::staffPage('');
    }

    private static function staffPage(string $error, ?array $new = null): Response
    {
        $p = View::page('system/staff', ['rows' => App::db()->all("SELECT id, name, username, email, role, last_seen_at FROM users WHERE role <> 'student' ORDER BY role, name"),
            'error' => $error, 'new' => $new], ['title' => t('system.staff'), 'nav' => 'system']);
        $p->status = $error === '' ? 200 : 422;
        return $p->header('Cache-Control', 'no-store');
    }

    public static function saveStaff(Request $r): Response
    {
        $id = $r->int('user');
        if ($id) {
            $u = Users::find($id);
            if ($u === null || $u['role'] === 'student' || $id === Auth::user()['id']) {
                return self::staffPage(t('error.403'));
            }
            if ($r->str('do') === 'password') {
                return self::staffPage('', ['user' => $u, 'password' => Users::resetPassword($u)]);
            }
            if ($r->str('do') === 'delete' && $u['role'] === 'organiser' && $r->str('confirm_word') === 'DELETE') {
                Users::delete($u);
                return Response::redirect('/system/staff', t('students.deleted', ['name' => $u['name']]));
            }
            return self::staffPage(t('form.type_delete'));
        }
        $d = ['username' => mb_strtolower($r->str('username', 60)), 'name' => $r->str('name', 100), 'email' => $r->str('email', 120), 'role' => 'organiser'];
        if (!preg_match('/^[a-z0-9._-]{3,60}$/', $d['username']) || $d['name'] === '') {
            return self::staffPage(t('system.bad_staff'));
        }
        if (App::db()->val('SELECT 1 FROM users WHERE username = ?', [$d['username']])) {
            return self::staffPage(t('system.username_taken'));
        }
        [$u, $pw] = Users::create($d);
        return self::staffPage('', ['user' => $u, 'password' => $pw]);
    }

    /** Fields of the settings page: from plugin manifests; secrets are never shown. */
    private static function fields(): array
    {
        return array_filter(App::manifest()['settings'], static fn($s) => ($s['type'] ?? 'text') !== 'secret');
    }

    public static function settings(Request $r): Response
    {
        $f = [];
        foreach (self::fields() as $key => $s) {
            $f[$s['plugin']][$key] = $s + ['value' => App::setting($key)];
        }
        return View::page('system/settings', ['groups' => $f, 'plugins' => App::manifest()['plugins']], ['title' => t('system.settings'), 'nav' => 'system']);
    }

    public static function saveSettings(Request $r): Response
    {
        foreach (self::fields() as $key => $s) {
            $name = strtr($key, '.', '_');
            if (!isset($r->post['has'][$key])) {
                continue;
            }
            $v = match ($s['type']) {
                'bool' => $r->bool($name),
                'int' => max($s['min'] ?? 0, min($s['max'] ?? PHP_INT_MAX, $r->int($name, (int)$s['default']))),
                'lines' => array_values(array_filter(array_map('trim', preg_split('/\r\n|\n|\r/', $r->str($name, 5000)) ?: []))),
                default => $r->str($name, 5000),
            };
            if ($v !== App::setting($key)) {
                App::setSetting($key, $v);
            }
        }
        \Lite\Audit::add('settings.save');
        return Response::redirect('/system/settings', t('form.saved'));
    }
}
