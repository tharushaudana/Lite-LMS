<?php
declare(strict_types=1);

namespace LitePlugin\GoogleSheets;

use Lite\{App, Cli, Phone};

/**
 * One way, LMS to sheet. Every course has a tab named after its code. A sync rewrites the tab and keeps only the Notes
 * column, matched by student ID (or username). Tabs that are not a course are never touched.
 */
final class Sync
{
    private const HEAD = ['Student ID', 'Name', 'WhatsApp', 'Username', 'Access', 'Registered', 'Last login', 'Attended', 'Classes held', 'Attendance %', 'Notes'];
    private const ACCESS = 4;
    private const LAST_LOGIN = 6;
    private const ATTENDED = 7;
    private const PERCENT = 9;
    private const NOTES = 10;
    /** Words in class cells and their colours. */
    private const MARKS = ['present' => ['Present', [0.80, 0.93, 0.82]], 'late' => ['Late', [1.00, 0.93, 0.70]],
        'partial' => ['Partial', [0.99, 0.85, 0.70]], 'absent' => ['Absent', [0.96, 0.80, 0.80]]];
    private const RED = [0.96, 0.80, 0.80];
    private const NEVER = [0.89, 0.85, 0.98];
    private const KEEP_DAYS = 365;
    /** Set by tests. */
    public static ?Google $google = null;

    // ---- ways to start -------------------------------------------------------------------------------------------

    /** The Sync button (queued job). Errors go to the log on the page; pressing the button again is the retry. */
    public static function job(int $userId): void
    {
        self::run('manual', $userId);
    }

    public static function nightly(): void
    {
        if (Google::problem() !== null || !App::setting('google-sheets.nightly', true)) {
            return;
        }
        $r = self::run('nightly');
        if (!$r['ok']) {
            throw new \RuntimeException($r['message']); // shown on the System page
        }
    }

    public static function cli(array $a): int
    {
        if ($p = Google::problem()) {
            fwrite(STDERR, "$p\n");
            return 1;
        }
        $r = self::run('command');
        Cli::say(($r['ok'] ? 'Synced. ' : 'Failed. ') . $r['message']);
        return $r['ok'] ? 0 : 1;
    }

    /** Sync and write one log row. Does nothing, not even a log row, when the plugin is off. */
    public static function run(string $source, ?int $userId = null): array
    {
        if ($p = Google::problem()) {
            return ['ok' => 0, 'message' => $p];
        }
        $t = hrtime(true);
        $row = ['at' => time(), 'source' => $source, 'user_id' => $userId ?: null, 'ok' => 1, 'message' => ''];
        ignore_user_abort(true);
        set_time_limit(300);
        $lock = fopen(App::dataDir() . '/cache/google-sheets.lock', 'c');
        try {
            if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
                throw new \RuntimeException(t('google-sheets.busy'));
            }
            $done = self::push(self::$google ?? new Google());
            $row['tabs'] = count($done);
            $row['students'] = array_sum(array_column($done, 0));
            $row['classes'] = array_sum(array_column($done, 1));
            $row['message'] = implode('; ', array_map(static fn($c, $n) => "$c: $n[0] students, $n[1] classes", array_keys($done), $done));
        } catch (\Throwable $e) {
            $row['ok'] = 0;
            $row['message'] = mb_substr($e->getMessage(), 0, 600);
        } finally {
            $lock && flock($lock, LOCK_UN);
        }
        $row['ms'] = (int)((hrtime(true) - $t) / 1e6);
        $db = App::db();
        if ($row['user_id'] && !$db->val('SELECT 1 FROM users WHERE id = ?', [$row['user_id']])) {
            $row['user_id'] = null;
        }
        $db->insert('sheets_log', $row);
        $db->run('DELETE FROM sheets_log WHERE at < ?', [time() - self::KEEP_DAYS * 86400]);
        return $row;
    }

    // ---- data ----------------------------------------------------------------------------------------------------

    /**
     * Classes and marks from the plugins that record attendance (filter "attendance.table", see README.md).
     * Called directly instead of App::filter(): that one goes on after an error, and we would then wipe the columns.
     *
     * @return array{classes:list<array>,marks:array}
     */
    private static function attendance(int $courseId): array
    {
        $t = ['classes' => [], 'marks' => []];
        foreach (App::manifest()['hooks']['attendance.table'] ?? [] as $fn) {
            $t = $fn($t, $courseId);
        }
        usort($t['classes'], static fn($a, $b) => [$a['at'], $a['id']] <=> [$b['at'], $b['id']]);
        return $t;
    }

    /**
     * @param array<string,string> $notes student key => note kept from the sheet
     * @return array{0:list<list<mixed>>,1:list<string>} rows with the header first, notes for the class headers
     */
    public static function rows(array $course, array $notes): array
    {
        ['classes' => $classes, 'marks' => $marks] = self::attendance((int)$course['id']);
        $head = self::HEAD;
        $about = $seen = [];
        foreach ($classes as $c) {
            $day = when($c['at'], 'Y-m-d');
            $n = $seen[$day] = ($seen[$day] ?? 0) + 1;
            $head[] = $day . ($n > 1 ? " ($n)" : '');
            $about[] = $c['title'] . "\n" . when($c['at'], 'D j M Y, g:i A') . (!empty($c['live']) ? "\nLive when synced" : '');
        }
        $rows = [$head];
        $held = count($classes);
        foreach (App::db()->all("SELECT u.id, u.student_id, u.name, u.phone, u.username, u.status AS account, u.created_at, u.last_login_at, u.last_seen_at, e.status
                FROM enrolments e JOIN users u ON u.id = e.user_id WHERE e.course_id = ? AND u.role = 'student'
                ORDER BY u.student_id IS NULL, u.student_id, u.name", [$course['id']]) as $u) {
            $cells = [];
            $attended = 0;
            $total = $held;
            foreach ($classes as $c) {
                $m = $marks[$u['id']][$c['id']] ?? 'absent';
                if ($m === 'none') { // was not in the course yet
                    $total--;
                    $cells[] = '';
                    continue;
                }
                $attended += (int)in_array($m, ['present', 'late'], true);
                $cells[] = self::MARKS[$m][0] ?? ucfirst((string)$m);
            }
            $rows[] = [(string)$u['student_id'], $u['name'], Phone::local($u['phone']), $u['username'],
                $u['account'] !== 'active' ? 'Blocked' : ($u['status'] === 'active' ? 'Active' : 'Revoked'), when($u['created_at'], 'Y-m-d'),
                $u['last_login_at'] ? when(max($u['last_login_at'], $u['last_seen_at']), 'Y-m-d H:i') : 'Never',
                $attended, $total, $total ? round($attended / $total, 4) : '', $notes[self::key((string)$u['student_id'], $u['username'])] ?? '', ...$cells];
        }
        return [$rows, $about];
    }

    private static function key(string $studentId, string $username): string
    {
        return $studentId !== '' ? $studentId : "u:$username";
    }

    /** @return array<string,string> student key => note typed in the sheet */
    private static function notes(array $values, string $tab): array
    {
        $head = $values[0] ?? [];
        [$sid, $user, $note] = array_map(static fn($h) => array_search($h, $head, true), ['Student ID', 'Username', 'Notes']);
        if ($values === [] || $head === []) {
            return [];
        }
        if ($note === false || ($sid === false && $user === false)) {
            throw new \RuntimeException(t('google-sheets.no_header', ['tab' => $tab])); // writing now would wipe the notes
        }
        $out = [];
        foreach (array_slice($values, 1) as $r) {
            $n = trim((string)($r[$note] ?? ''));
            if ($n !== '') {
                $out[self::key($sid === false ? '' : (string)($r[$sid] ?? ''), $user === false ? '' : (string)($r[$user] ?? ''))] = $n;
            }
        }
        return $out;
    }

    // ---- writing -------------------------------------------------------------------------------------------------

    /** @return array<string,array> tab title => sheet */
    private static function sheets(Google $g): array
    {
        $m = $g->call('GET', '', null, 'fields=' . rawurlencode('sheets(properties(sheetId,title,gridProperties),conditionalFormats)'));
        return array_column(array_map(static fn($s) => ['title' => $s['properties']['title']] + $s, $m['sheets'] ?? []), null, 'title');
    }

    /** @return array<string,array{int,int}> course code => students, classes */
    private static function push(Google $g): array
    {
        $courses = App::db()->all('SELECT id, code FROM courses ORDER BY position, id');
        if ($courses === []) {
            throw new \RuntimeException(t('google-sheets.no_courses'));
        }
        $codes = array_column($courses, 'code');

        // 1. Make missing tabs. In a new spreadsheet the lone empty "Sheet1" becomes the first course.
        $sheets = self::sheets($g);
        $missing = array_values(array_diff($codes, array_keys($sheets)));
        if ($missing) {
            $req = [];
            if (count($missing) === count($codes) && array_keys($sheets) === ['Sheet1']) {
                $req[] = ['updateSheetProperties' => ['properties' => ['sheetId' => $sheets['Sheet1']['properties']['sheetId'], 'title' => array_shift($missing)], 'fields' => 'title']];
            }
            foreach ($missing as $t) {
                $req[] = ['addSheet' => ['properties' => ['title' => $t]]];
            }
            $g->call('POST', ':batchUpdate', ['requests' => $req]);
            $sheets = self::sheets($g);
        }

        // 2. Read the notes, then build all rows. Nothing is written until every course is ready.
        $old = $g->call('GET', '/values:batchGet', null, 'majorDimension=ROWS&ranges=' . implode('&ranges=', array_map(static fn($c) => rawurlencode(Google::range($c)), $codes)));
        if (count($old['valueRanges'] ?? []) !== count($codes)) {
            throw new \RuntimeException(t('google-sheets.bad_answer'));
        }
        $data = $size = $write = $clear = $look = $done = [];
        foreach ($courses as $i => $c) {
            [$rows, $about] = self::rows($c, self::notes($old['valueRanges'][$i]['values'] ?? [], $c['code']));
            $code = $c['code'];
            [$nr, $nc] = [count($rows), count($rows[0])];
            $p = $sheets[$code]['properties'];
            // Big enough for the data, and one spare row and column to clear. Never smaller than it was.
            $gr = max((int)($p['gridProperties']['rowCount'] ?? 0), $nr + 10);
            $gc = max((int)($p['gridProperties']['columnCount'] ?? 0), $nc + 1);
            $size[] = ['updateSheetProperties' => ['properties' => ['sheetId' => $p['sheetId'], 'gridProperties' => ['rowCount' => $gr, 'columnCount' => $gc,
                'frozenRowCount' => 1, 'frozenColumnCount' => 2]], 'fields' => 'gridProperties(rowCount,columnCount,frozenRowCount,frozenColumnCount)']];
            $write[] = ['range' => Google::range($code, 'A1'), 'majorDimension' => 'ROWS', 'values' => $rows];
            array_push($clear, Google::range($code, 'A' . ($nr + 1) . ':' . Google::col($gc - 1) . $gr), Google::range($code, Google::col($nc) . '1:' . Google::col($gc - 1) . $gr));
            array_push($look, ...self::look($p['sheetId'], $nr, $nc, $about, count($sheets[$code]['conditionalFormats'] ?? [])));
            $done[$code] = [$nr - 1, count($about)];
        }

        // 3. Write over the old cells and clear the rest after that, so a failure half way never loses the notes.
        $g->call('POST', ':batchUpdate', ['requests' => $size]);
        $g->call('POST', '/values:batchUpdate', ['valueInputOption' => 'RAW', 'data' => $write]); // RAW: a name like "=1+1" stays text
        $g->call('POST', '/values:batchClear', ['ranges' => $clear]);
        $g->call('POST', ':batchUpdate', ['requests' => $look]);
        return $done;
    }

    private static function rgb(array $c): array
    {
        return ['red' => $c[0], 'green' => $c[1], 'blue' => $c[2]];
    }

    /** Header, colours, filter, column widths. @return list<array> requests */
    private static function look(int $sid, int $nr, int $nc, array $about, int $oldRules): array
    {
        $first = count(self::HEAD);
        $grid = static fn(int $r0, int $r1, int $c0, int $c1): array => ['sheetId' => $sid, 'startRowIndex' => $r0, 'endRowIndex' => $r1, 'startColumnIndex' => $c0, 'endColumnIndex' => $c1];
        $cells = static fn(array $range, array $format): array => ['repeatCell' => ['range' => $range, 'cell' => ['userEnteredFormat' => $format],
            'fields' => 'userEnteredFormat(' . implode(',', array_keys($format)) . ')']];
        $width = static fn(int $from, int $to, int $px): array => ['updateDimensionProperties' => ['range' => ['sheetId' => $sid, 'dimension' => 'COLUMNS',
            'startIndex' => $from, 'endIndex' => $to], 'properties' => ['pixelSize' => $px], 'fields' => 'pixelSize']];
        $req = [];
        for ($i = $oldRules - 1; $i >= 0; $i--) {
            $req[] = ['deleteConditionalFormatRule' => ['sheetId' => $sid, 'index' => $i]];
        }
        $req[] = $cells($grid(0, 1, 0, $nc), ['backgroundColor' => self::rgb([0.04, 0.11, 0.24]), 'textFormat' => ['bold' => true, 'foregroundColor' => self::rgb([1, 1, 1])],
            'horizontalAlignment' => 'CENTER', 'verticalAlignment' => 'MIDDLE', 'wrapStrategy' => 'WRAP']);
        $req[] = ['updateCells' => ['range' => $grid(0, 1, 0, 1), 'fields' => 'note', 'rows' => [['values' => [['note' => t('google-sheets.sheet_note', ['site' => App::cfg('name')])]]]]]];
        if ($about) {
            $req[] = ['updateCells' => ['range' => $grid(0, 1, $first, $nc), 'fields' => 'note', 'rows' => [['values' => array_map(static fn($n) => ['note' => $n], $about)]]]];
        }
        if ($nr > 1) {
            $req[] = $cells($grid(1, $nr, self::PERCENT, self::PERCENT + 1), ['numberFormat' => ['type' => 'PERCENT', 'pattern' => '0%']]);
            $req[] = $cells($grid(1, $nr, self::ATTENDED, $nc), ['horizontalAlignment' => 'CENTER']);
            $req[] = $cells($grid(1, $nr, self::NOTES, self::NOTES + 1), ['horizontalAlignment' => 'LEFT', 'backgroundColor' => self::rgb([1, 0.98, 0.88])]);
            $rules = [];
            if ($about) {
                foreach (self::MARKS as [$word, $c]) {
                    $rules[] = [$grid(1, $nr, $first, $nc), 'TEXT_EQ', $word, $c];
                }
            }
            $rules[] = [$grid(1, $nr, self::ACCESS, self::ACCESS + 1), 'TEXT_EQ', 'Revoked', self::RED];
            $rules[] = [$grid(1, $nr, self::ACCESS, self::ACCESS + 1), 'TEXT_EQ', 'Blocked', self::RED];
            // The whole row of a student who never signed in. Last, so the colours above win in their own cells.
            $rules[] = [$grid(1, $nr, 0, $nc), 'CUSTOM_FORMULA', '=$' . Google::col(self::LAST_LOGIN) . '2="Never"', self::NEVER];
            foreach ($rules as $i => [$range, $type, $value, $c]) {
                $req[] = ['addConditionalFormatRule' => ['index' => $i, 'rule' => ['ranges' => [$range], 'booleanRule' => [
                    'condition' => ['type' => $type, 'values' => [['userEnteredValue' => $value]]], 'format' => ['backgroundColor' => self::rgb($c)]]]]];
            }
        }
        $req[] = ['setBasicFilter' => ['filter' => ['range' => $grid(0, $nr, 0, $nc)]]];
        $req[] = ['autoResizeDimensions' => ['dimensions' => ['sheetId' => $sid, 'dimension' => 'COLUMNS', 'startIndex' => 0, 'endIndex' => $first]]];
        $req[] = $width(self::NOTES, self::NOTES + 1, 220);
        if ($about) {
            $req[] = $width($first, $nc, 96);
        }
        return $req;
    }
}
