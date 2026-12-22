<?php
declare(strict_types=1);

namespace LitePlugin\GoogleSheets;

use Lite\{App, Auth, Jobs, Request, Response, View};

/** Students > Spreadsheet: link, Sync button, log. */
final class Page
{
    private const JOB = 'google-sheets.sync';
    private const PER_PAGE = 30;

    public static function index(Request $r): Response
    {
        $db = App::db();
        $page = max(1, $r->int('page', 1));
        $rows = $db->all('SELECT l.*, u.name FROM sheets_log l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.at DESC, l.id DESC LIMIT ? OFFSET ?', [self::PER_PAGE + 1, ($page - 1) * self::PER_PAGE]);
        return View::page('google-sheets::index', ['problem' => Google::problem(), 'working' => (bool)$db->val('SELECT 1 FROM jobs WHERE key = ?', [self::JOB]),
            'last' => (int)$db->val('SELECT MAX(at) FROM sheets_log WHERE ok = 1'), 'nightly' => (bool)App::setting('google-sheets.nightly', true),
            'rows' => array_slice($rows, 0, self::PER_PAGE), 'page' => $page, 'more' => count($rows) > self::PER_PAGE], ['title' => t('google-sheets.tab'), 'nav' => 'students']);
    }

    public static function sync(Request $r): Response
    {
        if ($p = Google::problem()) {
            return Response::redirect('/students/sheet', $p, 'bad');
        }
        Jobs::push(self::JOB, [Sync::class, 'job'], [Auth::user()['id']]);
        App::after(static fn() => Jobs::work(60.0)); // start now, do not wait for cron
        return Response::redirect('/students/sheet');
    }

    public static function wipe(): void
    {
        App::db()->run('DELETE FROM sheets_log');
    }
}
