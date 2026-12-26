<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

use Lite\{App, HttpError, Jobs, Request, Response, View};

/** Pages for organisers. */
final class Pages
{
    private const PER_PAGE = 20;

    public static function index(Request $r): Response
    {
        $db = App::db();
        $courses = self::courses();
        $course = isset($courses[$r->int('course')]) ? $r->int('course') : 0;
        $and = $course ? ' AND k.course_id = ?' : '';
        $p = $course ? [$course] : [];
        $page = max(1, $r->int('page', 1));
        $list = Audience::ON_LIST;
        $open = $db->all("SELECT k.*, c.code, c.title AS course,
                (SELECT COUNT(*) FROM zoom_reg r JOIN enrolments e ON e.user_id = r.user_id AND e.course_id = k.course_id AND e.status = 'active' WHERE r.class_id = k.id AND r.status = 'active' AND $list) AS links,
                (SELECT COUNT(*) FROM enrolments e JOIN users u ON u.id = e.user_id AND u.status = 'active' AND u.role = 'student' WHERE e.course_id = k.course_id AND e.status = 'active' AND $list) AS students,
                (SELECT COUNT(DISTINCT s.user_id) FROM zoom_session s WHERE s.class_id = k.id AND s.source = 'webhook' AND s.left_at = 0) AS online
            FROM zoom_class k JOIN courses c ON c.id = k.course_id WHERE k.status IN ('live', 'scheduled')$and ORDER BY k.status <> 'live', k.starts_at", $p);
        $past = $db->all('SELECT k.*, c.code, (SELECT COUNT(*) FROM zoom_rec r WHERE r.class_id = k.id) AS recs, (SELECT COUNT(*) FROM zoom_rec r WHERE r.class_id = k.id AND r.published_at > 0) AS published
            FROM zoom_class k JOIN courses c ON c.id = k.course_id WHERE k.status IN (\'ended\', \'cancelled\')' . $and . ' ORDER BY k.starts_at DESC LIMIT ? OFFSET ?',
            [...$p, self::PER_PAGE + 1, ($page - 1) * self::PER_PAGE]);
        $more = count($past) > self::PER_PAGE;
        $past = array_slice($past, 0, self::PER_PAGE);
        return View::page('zoom::index', ['open' => $open, 'past' => $past, 'counts' => Attendance::counts($past), 'courses' => $courses, 'course' => $course, 'page' => $page,
            'more' => $more, 'ready' => Zoom::ready()], ['title' => t('zoom.nav'), 'nav' => 'zoom']);
    }

    /** @return array<int,string> */
    private static function courses(): array
    {
        return App::db()->map('SELECT id, code FROM courses ORDER BY position, id');
    }

    // ---- new and edit ----------------------------------------------------------------------------------------------------

    public static function create(Request $r): Response
    {
        return self::form($r, ['course' => $r->int('course'), 'when' => 'later', 'title' => '', 'notes' => '', 'starts_at' => (int)(ceil((time() + 900) / 1800) * 1800), 'minutes' => 120,
            'announce' => (bool)App::setting('zoom.announce')]);
    }

    private static function form(Request $r, array $d, string $error = ''): Response
    {
        $res = View::page('zoom::new', ['d' => $d, 'error' => $error, 'courses' => self::courses(), 'ready' => Zoom::ready(), 'post' => $r->post], ['title' => t('zoom.new'), 'nav' => 'zoom']);
        $res->status = $error === '' ? 200 : 422;
        return $res;
    }

    /** @return array{0:array,1:string} values, error */
    private static function input(Request $r, bool $now): array
    {
        $at = $now ? new \DateTimeImmutable() : \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($r->str('starts_at', 30), 0, 16), App::tz());
        $d = ['title' => $r->str('title', 120), 'notes' => $r->str('notes', 1500), 'starts_at' => $at ? $at->getTimestamp() : 0, 'minutes' => $r->int('minutes')];
        return [$d, match (true) {
            $d['title'] === '' => t('form.title_missing'),
            $at === false || abs($d['starts_at'] - time()) > 3 * 365 * 86400 => t('zoom.bad_time'),
            $d['minutes'] < 5 || $d['minutes'] > 720 => t('zoom.bad_length'),
            default => '',
        }];
    }

    public static function store(Request $r): Response
    {
        $now = $r->str('when') === 'now';
        [$d, $error] = self::input($r, $now);
        $keep = $d + ['course' => $r->int('course'), 'when' => $now ? 'now' : 'later', 'announce' => $r->bool('announce')];
        $c = App::db()->one('SELECT * FROM courses WHERE id = ?', [$r->int('course')]);
        if (!$c) {
            $error = $error ?: t('students.choose_course');
        } elseif ($error === '' && $d['starts_at'] < time() - 300) {
            $error = t('zoom.past_time');
        }
        if ($error === '') {
            [$who, $error] = Audience::read($r, $c);
        }
        if ($error !== '') {
            return self::form($r, $keep, $error);
        }
        try {
            $k = Classes::create($c, $d + $who, $keep['announce']);
        } catch (ZoomError $e) {
            return self::form($r, $keep, t('zoom.failed', ['error' => $e->getMessage()]));
        }
        App::after(static fn() => Jobs::work(20.0)); // make the links now, do not wait for cron
        return Response::redirect("/zoom/{$k['id']}", t('zoom.created'));
    }

    public static function update(Request $r): Response
    {
        $k = Classes::find($r->int('id'));
        [$d, $error] = self::input($r, false);
        $back = "/zoom/{$k['id']}";
        if (!Classes::isOpen($k)) {
            return Response::redirect($back, t('zoom.not_open'), 'bad');
        }
        if ($error === '') {
            [$who, $error] = Audience::read($r, ['id' => $k['course_id'], 'code' => $k['code'], 'title' => $k['course']]);
        }
        try {
            $error === '' && Classes::update($k, $d + $who);
        } catch (ZoomError $e) {
            $error = t('zoom.failed', ['error' => $e->getMessage()]);
        }
        return $error === '' ? Response::redirect($back, t('zoom.updated')) : Response::redirect("$back?tab=change", $error, 'bad');
    }

    // ---- one class ---------------------------------------------------------------------------------------------------------

    public static function show(Request $r): Response
    {
        $k = Classes::find($r->int('id'));
        $open = Classes::isOpen($k);
        $tabs = [...($open ? ['invite'] : []), ...($k['status'] === 'cancelled' ? [] : ['attendance']), ...($k['status'] === 'ended' ? ['recordings'] : []), ...($open ? ['change'] : [])];
        $tab = in_array($r->str('tab'), $tabs, true) ? $r->str('tab') : ($tabs[0] ?? '');
        $db = App::db();
        $data = match ($tab) {
            'invite' => ['guests' => (int)$db->val('SELECT COUNT(*) FROM zoom_guest WHERE class_id = ?', [$k['id']]),
                'cohosts' => $db->all("SELECT * FROM zoom_cohost WHERE class_id = ? AND status = 'active' ORDER BY id", [$k['id']]), 'wanted' => Links::wantedCohosts(),
                'links' => $db->all("SELECT u.id, u.student_id, u.name, e.status AS access, " . Audience::ON_LIST . " AS listed, r.status, r.clicks, r.last_click
                    FROM zoom_class k JOIN enrolments e ON e.course_id = k.course_id JOIN users u ON u.id = e.user_id AND u.role = 'student'
                    LEFT JOIN zoom_reg r ON r.class_id = k.id AND r.user_id = u.id WHERE k.id = ? ORDER BY listed DESC, u.student_id, u.name", [$k['id']])],
            'attendance' => ['a' => Attendance::table($k)],
            'recordings' => ['recs' => $db->all('SELECT * FROM zoom_rec WHERE class_id = ? ORDER BY started_at', [$k['id']])],
            default => [],
        };
        $open && Zoom::allow('form-action'); // "Start in Zoom" ends at Zoom
        return View::page('zoom::class', $data + ['k' => $k, 'open' => $open, 'state' => Classes::state($k), 'tabs' => $tabs, 'tab' => $tab, 'practice' => Zoom::isPractice($k)],
            ['title' => $k['title'], 'nav' => 'zoom'])->header('Cache-Control', 'no-store');
    }

    public static function act(Request $r): Response
    {
        $k = Classes::find($r->int('id'));
        try {
            return self::run($r, $k, "/zoom/{$k['id']}");
        } catch (ZoomError $e) {
            return Response::redirect("/zoom/{$k['id']}", t('zoom.failed', ['error' => $e->getMessage()]), 'bad');
        }
    }

    private static function run(Request $r, array $k, string $back): Response
    {
        $do = $r->str('do');
        if (in_array($do, ['start', 'links', 'guest_new', 'guest_off', 'cancel', 'end'], true) && !Classes::isOpen($k)) {
            return Response::redirect($back, t('zoom.not_open'), 'bad');
        }
        $db = App::db();
        switch ($do) {
            case 'start':
                return Zoom::go(Zoom::api($k)->startUrl($k['meeting_id']));
            case 'links':
                $x = Links::work($k, 10.0);
                $x['left'] && Links::later((int)$k['id'], $x['wait']);
                return $x['error'] !== '' ? Response::redirect($back, t('zoom.failed', ['error' => $x['error']]), 'bad')
                    : Response::redirect($back, $x['left'] ? t('zoom.links_more', ['n' => $x['left']]) : t('zoom.links_done'));
            case 'guest_new':
                $db->update('zoom_class', ['guest_token' => str_random(20)], ['id' => $k['id']]);
                return Response::redirect($back, t('zoom.guest_new_done'));
            case 'guest_off':
                return Response::redirect($back, t('zoom.guest_off_done', ['n' => Links::guestsOff($k)]));
            case 'end':
                $db->update('zoom_class', ['status' => 'ended', 'status_at' => time(), 'ended_at' => time(), 'updated_at' => time()], ['id' => $k['id']]);
                $db->run("UPDATE zoom_session SET left_at = MAX(joined_at, ?) WHERE class_id = ? AND source = 'webhook' AND left_at = 0", [time(), $k['id']]);
                return Response::redirect($back, t('zoom.ended_done'));
            case 'cancel':
                Classes::cancel($k, $r->bool('announce'));
                return Response::redirect('/zoom', t('zoom.cancelled_done'));
            case 'report':
                $before = (int)$db->val("SELECT COUNT(*) FROM zoom_session WHERE class_id = ? AND source = 'report'", [$k['id']]);
                $all = Attendance::load($k);
                $now = (int)$db->val("SELECT COUNT(*) FROM zoom_session WHERE class_id = ? AND source = 'report'", [$k['id']]);
                return Response::redirect("$back?tab=attendance", t($all ? 'zoom.report_done' : ($now > $before ? 'zoom.report_part' : 'zoom.report_none')), $all ? 'ok' : 'warn');
            case 'find':
                Recordings::find((int)ceil((time() - $k['starts_at']) / 86400) + 1);
                $has = $db->val('SELECT 1 FROM zoom_rec WHERE class_id = ?', [$k['id']]);
                return Response::redirect("$back?tab=recordings", t($has ? 'zoom.rec_found' : 'zoom.rec_none'), $has ? 'ok' : 'warn');
            case 'publish':
            case 'unpublish':
                $rec = $db->one('SELECT * FROM zoom_rec WHERE id = ? AND class_id = ?', [$r->int('rec'), $k['id']]) ?? throw new HttpError(404);
                Recordings::publish($k, $rec, $do === 'publish');
                return Response::redirect($r->str('back') === 'course' ? "/courses/{$k['course_id']}/recordings" : "$back?tab=recordings", t("zoom.{$do}_done"));
        }
        throw new HttpError(422);
    }

    // ---- download of a recording (administrators) -----------------------------------------------------------------------------

    private static function recording(Request $r): array
    {
        return App::db()->one('SELECT r.*, k.title, k.course_id, k.meeting_id, k.id AS class, c.code FROM zoom_rec r JOIN zoom_class k ON k.id = r.class_id JOIN courses c ON c.id = k.course_id
            WHERE r.id = ?', [$r->int('id')]) ?? throw new HttpError(404);
    }

    public static function files(Request $r): Response
    {
        $rec = self::recording($r);
        $files = [];
        $error = '';
        try {
            $files = Zoom::api($rec)->recordingFiles($rec['uuid']);
        } catch (ZoomError $e) {
            $error = t('zoom.failed', ['error' => $e->getMessage()]);
        }
        Zoom::allow('form-action');
        return View::page('zoom::files', ['rec' => $rec, 'files' => $files, 'error' => $error], ['title' => t('zoom.download'), 'nav' => 'zoom'])->header('Cache-Control', 'no-store');
    }

    /** Zoom gives a signed address that works for a short time; the browser fetches the file there. Our Zoom key never leaves the server. */
    public static function download(Request $r): Response
    {
        $rec = self::recording($r);
        try {
            foreach (Zoom::api($rec)->recordingFiles($rec['uuid']) as $f) {
                if ($f['id'] === $r->str('file', 100)) {
                    \Lite\Audit::add('zoom.download', null, (int)$rec['course_id'], $f['type'], $rec['title']);
                    return Zoom::go(Zoom::api($rec)->fileUrl($f['url']));
                }
            }
        } catch (ZoomError $e) {
            return Response::redirect("/zoom/files/{$rec['id']}", t('zoom.failed', ['error' => $e->getMessage()]), 'bad');
        }
        return Response::redirect("/zoom/files/{$rec['id']}", t('zoom.file_gone'), 'bad');
    }
}
