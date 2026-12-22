<?php
declare(strict_types=1);

namespace Lite\Controllers;

use Lite\{Access, App, Audit, Auth, HttpError, Html, Media, Request, Response, View};

/** Organisers: courses, sections, resources, announcements. */
final class Manage
{
    private static function row(string $table, int $id, int $courseId): array
    {
        return App::db()->one("SELECT * FROM $table WHERE id = ? AND course_id = ?", [$id, $courseId]) ?? throw new HttpError(404);
    }

    private static function form(string $view, array $data, string $title): Response
    {
        $p = View::page($view, $data + ['error' => ''], ['title' => $title, 'nav' => 'courses']);
        $p->status = ($data['error'] ?? '') === '' ? 200 : 422;
        return $p;
    }

    public static function newCourse(Request $r): Response
    {
        return self::form('manage/course', ['c' => ['id' => 0, 'code' => '', 'title' => '', 'summary' => '', 'banner' => '', 'visible' => 0]], t('course.new'));
    }

    public static function editCourse(Request $r): Response
    {
        return self::form('manage/course', ['c' => Access::course($r->int('id'))], t('course.edit'));
    }

    public static function saveCourse(Request $r): Response
    {
        $id = $r->int('course_id');
        $old = $id ? Access::course($id) : null;
        $d = ['code' => strtoupper($r->str('code', 30)), 'title' => $r->str('title', 200), 'summary' => Html::input($r->str('summary', 20000)),
            'visible' => (int)$r->bool('visible'), 'updated_at' => time()];
        $error = match (true) {
            !preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $d['code']) => t('course.bad_code'),
            $d['title'] === '' => t('form.title_missing'),
            (bool)App::db()->val('SELECT 1 FROM courses WHERE code = ? AND id <> ?', [$d['code'], $id]) => t('course.code_taken'),
            default => '',
        };
        $pic = self::upload($r, 'banner');
        if ($error === '' && $pic !== null) {
            $info = @getimagesize($pic['tmp_name']);
            $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
            if ($ext === null || $pic['size'] > 5 * 1048576) {
                $error = t('course.bad_banner');
            } else {
                $d['banner'] = self::storeBanner($pic['tmp_name'], $ext);
            }
        }
        if ($error !== '') {
            return self::form('manage/course', ['c' => $d + ($old ?? ['id' => 0, 'banner' => '']), 'error' => $error], t($id ? 'course.edit' : 'course.new'));
        }
        if ($id) {
            App::db()->update('courses', $d, ['id' => $id]);
            $d['visible'] || Media::dropFiles(App::db()->col('SELECT id FROM media WHERE course_id = ?', [$id]));
        } else {
            $id = App::db()->insert('courses', $d + ['created_at' => time(), 'position' => 1 + (int)App::db()->val('SELECT MAX(position) FROM courses')]);
            App::db()->insert('sections', ['course_id' => $id, 'title' => t('section.first'), 'position' => 0]);
            Audit::add('course.create', null, $id, '', $d['code']);
        }
        return Response::redirect("/courses/$id", t('form.saved'));
    }

    /** Banners are public pictures with a hashed name in public/_build. The original stays in <data>/banner. */
    public static function storeBanner(string $file, string $ext): string
    {
        $data = (string)file_get_contents($file);
        $name = 'banner-' . substr(hash('sha256', $data), 0, 16) . ".$ext";
        write_atomic(App::dataDir() . "/banner/$name", $data);
        write_atomic(LITE_ROOT . "/public/_build/$name", $data, 0644);
        return $name;
    }

    public static function deleteCourse(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        if ($r->str('confirm_word') !== 'DELETE') {
            return Response::redirect("/courses/{$c['id']}/edit", t('form.type_delete'), 'bad');
        }
        $media = App::db()->col('SELECT id FROM media WHERE course_id = ?', [$c['id']]);
        App::fire('course.deleting', $c);
        App::db()->run('DELETE FROM courses WHERE id = ?', [$c['id']]);
        foreach ($media as $m) {
            Media::delete((int)$m);
        }
        Audit::add('course.delete', null, null, '', $c['code'] . ' ' . $c['title']);
        return Response::redirect('/courses', t('course.deleted', ['course' => $c['code']]));
    }

    public static function editSection(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        $s = $r->int('section') ? self::row('sections', $r->int('section'), $c['id']) : ['id' => 0, 'title' => '', 'summary' => '', 'visible' => 1];
        return self::form('manage/section', ['c' => $c, 's' => $s], t($s['id'] ? 'section.edit' : 'section.new'));
    }

    public static function saveSection(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        $id = $r->int('section');
        $id && self::row('sections', $id, $c['id']);
        if ($id && $r->bool('delete')) {
            if (App::db()->val('SELECT 1 FROM resources WHERE section_id = ?', [$id])) {
                return Response::redirect("/courses/{$c['id']}", t('section.not_empty'), 'bad');
            }
            App::db()->run('DELETE FROM sections WHERE id = ?', [$id]);
            return Response::redirect("/courses/{$c['id']}", t('section.deleted'));
        }
        $d = ['title' => $r->str('title', 200), 'summary' => Html::input($r->str('summary', 20000)), 'visible' => (int)$r->bool('visible')];
        if ($d['title'] === '') {
            return self::form('manage/section', ['c' => $c, 's' => $d + ['id' => $id], 'error' => t('form.title_missing')], t('section.edit'));
        }
        if ($id) {
            App::db()->update('sections', $d, ['id' => $id]);
            $d['visible'] || Media::dropFiles(App::db()->col('SELECT media_id FROM resources WHERE section_id = ? AND media_id IS NOT NULL', [$id]));
        } else {
            $id = App::db()->insert('sections', $d + ['course_id' => $c['id'],
                'position' => 1 + (int)App::db()->val('SELECT MAX(position) FROM sections WHERE course_id = ?', [$c['id']])]);
        }
        return Response::redirect("/courses/{$c['id']}#s$id", t('form.saved'));
    }

    public static function editResource(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        $i = $r->int('item') ? self::row('resources', $r->int('item'), $c['id'])
            : ['id' => 0, 'section_id' => $r->int('section'), 'kind' => 'file', 'title' => '', 'body' => '', 'url' => '', 'media_id' => null, 'visible' => 1];
        return self::resourceForm($c, $i, '');
    }

    private static function resourceForm(array $c, array $i, string $error): Response
    {
        return self::form('manage/resource', ['c' => $c, 'i' => $i, 'error' => $error,
            'sections' => App::db()->map('SELECT id, title FROM sections WHERE course_id = ? ORDER BY position, id', [$c['id']]),
            'file' => $i['media_id'] ? App::db()->one('SELECT entry, size, files, created_at FROM media WHERE id = ?', [$i['media_id']]) : null],
            t($i['id'] ? 'resource.edit' : 'resource.new'));
    }

    public static function saveResource(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        $id = $r->int('item');
        $old = $id ? self::row('resources', $id, $c['id']) : null;
        if ($old && $r->bool('delete')) {
            App::db()->run('DELETE FROM resources WHERE id = ?', [$id]);
            $old['media_id'] && Media::delete((int)$old['media_id']);
            Audit::add('resource.delete', null, (int)$c['id'], '', $old['title']);
            return Response::redirect("/courses/{$c['id']}", t('resource.deleted'));
        }
        $kind = $old['kind'] ?? $r->str('kind');
        $d = ['section_id' => $r->int('section'), 'title' => $r->str('title', 200), 'body' => Html::input($r->str('body', 60000)),
            'url' => $r->str('url', 1000), 'visible' => (int)$r->bool('visible'), 'updated_at' => time()];
        $new = $d + ['id' => $id, 'kind' => $kind, 'media_id' => $old['media_id'] ?? null];
        $error = match (true) {
            !in_array($kind, ['file', 'deck', 'link', 'page'], true) => t('error.422'),
            $d['title'] === '' => t('form.title_missing'),
            !App::db()->val('SELECT 1 FROM sections WHERE id = ? AND course_id = ?', [$d['section_id'], $c['id']]) => t('error.422'),
            $kind === 'link' && !preg_match('#^https://[^\s/]+#', $d['url']) => t('resource.bad_link'),
            default => '',
        };
        $up = in_array($kind, ['file', 'deck'], true) ? self::upload($r, 'file') : null;
        if ($error === '' && $up === null && $old === null && in_array($kind, ['file', 'deck'], true)) {
            $error = t('resource.no_file', ['mb' => App::cfg('upload_mb')]);
        }
        if ($error === '' && $up !== null) {
            try {
                $d['media_id'] = $kind === 'deck' ? Media::storeDeckZip($up['tmp_name'], (int)$c['id']) : Media::storeFile($up['tmp_name'], $up['name'], (int)$c['id']);
            } catch (HttpError $e) {
                $error = $e->getMessage();
            }
        }
        if ($error !== '') {
            return self::resourceForm($c, $new, $error);
        }
        if ($old) {
            App::db()->update('resources', $d, ['id' => $id]);
            $d['visible'] || !$old['media_id'] || Media::dropFiles([$old['media_id']]);
            isset($d['media_id']) && $old['media_id'] && Media::delete((int)$old['media_id']);
        } else {
            $id = App::db()->insert('resources', $d + ['course_id' => $c['id'], 'kind' => $kind, 'created_at' => time(),
                'position' => 1 + (int)App::db()->val('SELECT MAX(position) FROM resources WHERE section_id = ?', [$d['section_id']])]);
            Audit::add('resource.create', null, (int)$c['id'], '', $d['title']);
        }
        return Response::redirect("/courses/{$c['id']}#s{$d['section_id']}", t('form.saved'));
    }

    /** One uploaded file, or null when none was chosen. */
    private static function upload(Request $r, string $name): ?array
    {
        $f = $r->files[$name] ?? null;
        if (!is_array($f) || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > App::cfg('upload_mb') * 1048576) {
            throw new HttpError(413, t('upload.too_big'));
        }
        return $f;
    }

    /** Swap with the neighbour above or below. */
    public static function move(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        [$table, $group] = $r->str('what') === 'section' ? ['sections', 'course_id'] : ['resources', 'section_id'];
        $row = self::row($table, $r->int('row'), $c['id']);
        App::db()->tx(static function ($db) use ($table, $group, $row, $r): void {
            $ids = $db->col("SELECT id FROM $table WHERE $group = ? ORDER BY position, id", [$row[$group]]);
            $at = array_search($row['id'], $ids, true);
            $to = $at + ($r->str('dir') === 'up' ? -1 : 1);
            if (isset($ids[$to])) {
                [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
            }
            foreach ($ids as $p => $id) {
                $db->run("UPDATE $table SET position = ? WHERE id = ? AND position <> ?", [$p, $id, $p]);
            }
        });
        return Response::redirect("/courses/{$c['id']}#s" . ($table === 'sections' ? $row['id'] : $row['section_id']));
    }

    public static function editNews(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        $a = $r->int('item') ? self::row('announcements', $r->int('item'), $c['id']) : ['id' => 0, 'title' => '', 'body' => ''];
        return self::form('manage/news', ['c' => $c, 'a' => $a], t($a['id'] ? 'news.edit' : 'news.new'));
    }

    public static function saveNews(Request $r): Response
    {
        $c = Access::course($r->int('id'));
        $id = $r->int('item');
        $id && self::row('announcements', $id, $c['id']);
        if ($id && $r->bool('delete')) {
            App::db()->run('DELETE FROM announcements WHERE id = ?', [$id]);
            return Response::redirect("/courses/{$c['id']}/news", t('news.deleted'));
        }
        $d = ['title' => $r->str('title', 200), 'body' => Html::input($r->str('body', 30000)), 'updated_at' => time()];
        if ($d['title'] === '') {
            return self::form('manage/news', ['c' => $c, 'a' => $d + ['id' => $id], 'error' => t('form.title_missing')], t('news.new'));
        }
        $id ? App::db()->update('announcements', $d, ['id' => $id])
            : App::db()->insert('announcements', $d + ['course_id' => $c['id'], 'author_id' => Auth::user()['id'], 'created_at' => time()]);
        return Response::redirect("/courses/{$c['id']}/news", t('form.saved'));
    }
}
