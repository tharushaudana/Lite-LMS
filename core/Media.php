<?php
declare(strict_types=1);

namespace Lite;

/**
 * Course files. PHP checks access once and creates a "ticket" (an empty file with a secret name); after that the web
 * server sends every file of the folder by itself: /media/<id>/<ticket>/<path>. See docs/architecture.md.
 *
 * Tickets are the same for one user, file and 6-hour window, so the browser cache works; revoking access deletes them.
 */
final class Media
{
    private const WINDOW = 21600;
    public const TYPES = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'txt' => 'text/plain',
        'csv' => 'text/csv', 'zip' => 'application/zip', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'doc' => 'application/msword',
        'xls' => 'application/vnd.ms-excel', 'ppt' => 'application/vnd.ms-powerpoint', 'ino' => 'text/plain'];
    /** Allowed uploads, with the site's own from config 'file_types' => ['ext' => 'mime/type']. */
    public static function types(): array
    {
        return self::TYPES + (array)App::cfg('file_types', []);
    }

    /** Extra types allowed inside a deck. */
    private const DECK = ['html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8', 'css' => 'text/css', 'js' => 'text/javascript', 'mjs' => 'text/javascript',
        'json' => 'application/json', 'map' => 'application/json', 'svg' => 'image/svg+xml', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
        'ttf' => 'font/ttf', 'otf' => 'font/otf', 'ico' => 'image/x-icon', 'avif' => 'image/avif', 'wasm' => 'application/wasm', 'vtt' => 'text/vtt',
        'ogg' => 'audio/ogg', 'wav' => 'audio/wav', 'md' => 'text/plain', 'xml' => 'application/xml'];

    /** Names that a browser may run as a page, also in the middle ("a.html.zip"): always sent with the sandbox header. */
    public const ACTIVE = '(?i)\.(html?|xhtml|shtml|svgz?|xml)(\.|$)';
    /** Names that some hosts run as a program, also in the middle ("a.php.jpg"): never stored, never sent. */
    public const PROGRAM = '(?i)\.(ph(p\d*|t|tml|ar|ps)|cgi|pl|py|sh)(\.|$)';

    /** Folder names in the web root. Secret, so that nobody can reach the files around the ticket check. */
    public static function link(string $what): string
    {
        return '_' . $what[0] . '-' . substr(App::hmac("link|$what"), 0, 24);
    }

    /** Rules inside the media folder itself: they hold whatever way a file is reached. */
    public static function rules(): string
    {
        return "Require all granted\nOptions -Indexes -ExecCGI\n<IfModule mod_mime.c>\nRemoveHandler .php .phtml .phar .cgi .pl .py\nRemoveType .php .phtml\n</IfModule>\n"
            . '<FilesMatch "' . self::PROGRAM . "\">\nRequire all denied\n</FilesMatch>\n<IfModule mod_headers.c>\n"
            . "Header set Cache-Control \"private, max-age=86400\"\nHeader set Access-Control-Allow-Origin \"*\"\nHeader set Cross-Origin-Resource-Policy \"cross-origin\"\n"
            . "Header set X-Content-Type-Options \"nosniff\"\nHeader set X-Robots-Tag \"noindex, nofollow\"\n"
            . '<FilesMatch "' . self::ACTIVE . "\">\nHeader set Content-Security-Policy \"" . self::SANDBOX . "\"\n</FilesMatch>\n</IfModule>\n";
    }

    public static function dir(int $id): string
    {
        return App::dataDir() . "/media/$id";
    }

    /** Link to a file for the current user. Call only after Access said yes. */
    public static function url(array $media, ?int $userId = null): string
    {
        $userId ??= Auth::user()['id'] ?? 0;
        $tok = self::token((int)$media['id'], $userId, intdiv(time(), self::WINDOW));
        $f = App::dataDir() . "/tickets/{$media['id']}-$tok";
        if (!is_file($f)) {
            @touch($f);
            // Access may have been taken away while this request was running.
            $u = Auth::user();
            if ($u !== null && $u['id'] === $userId && $u['role'] === 'student' && !App::db()->val("SELECT 1 FROM resources r
                JOIN enrolments e ON e.course_id = r.course_id AND e.user_id = ? AND e.status = 'active' WHERE r.media_id = ?", [$userId, $media['id']])) {
                @unlink($f);
                throw new HttpError(403);
            }
        }
        return url("/media/{$media['id']}/$tok/" . implode('/', array_map('rawurlencode', explode('/', $media['entry']))));
    }

    private static function token(int $id, int $userId, int $window): string
    {
        return substr(App::hmac("media|$id|$userId|$window"), 0, 40);
    }

    /** Used only when the web server could not serve the file itself (no ticket, or no rewrite support). */
    public static function serve(Request $r): Response
    {
        $id = $r->int('id');
        $tok = $r->str('ticket');
        $path = $r->params['path'];
        $m = App::db()->one('SELECT m.*, r.course_id AS via, r.visible AND s.visible AS visible FROM media m
            LEFT JOIN resources r ON r.media_id = m.id LEFT JOIN sections s ON s.id = r.section_id WHERE m.id = ?', [$id]);
        if ($m === null) {
            throw new HttpError(404);
        }
        if (!is_file(App::dataDir() . "/tickets/$id-$tok") || self::expired($id, $tok)) {
            // An old link: give people who still have access a fresh one, only for the page itself.
            if ($path !== $m['entry']) {
                throw new HttpError(404);
            }
            if (Auth::user() === null) {
                return Response::redirect('/login');
            }
            Access::course((int)($m['course_id'] ?? $m['via']));
            if (!Auth::isStaff() && !$m['visible']) {
                throw new HttpError(404);
            }
            $res = new Response('', 303);
            $res->headers['Location'] = self::url($m);
            return $res;
        }
        $root = realpath(self::dir($id));
        $file = realpath(self::dir($id) . '/' . $path);
        if ($root === false || $file === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) {
            throw new HttpError(404);
        }
        if (preg_match('/' . self::PROGRAM . '/', basename($file))) {
            throw new HttpError(404);
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $res = new Response();
        $res->headers = ['Content-Type' => (self::types() + self::DECK)[$ext] ?? 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400', 'Access-Control-Allow-Origin' => '*', 'Accept-Ranges' => 'bytes',
            'Cross-Origin-Resource-Policy' => 'cross-origin', 'Content-Security-Policy' => '', 'Content-Length' => (string)filesize($file)];
        if (preg_match('/' . self::ACTIVE . '/', basename($file))) {
            $res->headers['Content-Security-Policy'] = self::SANDBOX;
        }
        if (!isset((self::types() + self::DECK)[$ext])) {
            $res->headers['Content-Disposition'] = 'attachment';
        }
        [$from, $to] = [0, filesize($file) - 1];
        if (preg_match('/^bytes=(\d*)-(\d*)$/', $r->header('Range'), $x) && ($x[1] !== '' || $x[2] !== '')) {
            $from = $x[1] === '' ? max(0, $to + 1 - (int)$x[2]) : (int)$x[1];
            $to = $x[1] !== '' && $x[2] !== '' ? min($to, (int)$x[2]) : $to;
            if ($from > $to) {
                throw new HttpError(416);
            }
            $res->status = 206;
            $res->headers['Content-Range'] = "bytes $from-$to/" . filesize($file);
            $res->headers['Content-Length'] = (string)($to - $from + 1);
        }
        $res->stream = static function () use ($file, $from, $to): void {
            $h = fopen($file, 'rb');
            fseek($h, $from);
            stream_copy_to_stream($h, fopen('php://output', 'wb'), $to - $from + 1);
        };
        return $res;
    }

    /** Decks run in their own opaque origin: their scripts cannot read our cookies or pages. */
    public const SANDBOX = 'sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox allow-forms allow-modals allow-downloads';

    private static function expired(int $id, string $tok): bool
    {
        return filemtime(App::dataDir() . "/tickets/$id-$tok") < time() - 2 * self::WINDOW;
    }

    /** Take away the current links of a user for every file of a course. */
    public static function dropTickets(int $courseId, int $userId): void
    {
        $now = intdiv(time(), self::WINDOW);
        foreach (App::db()->col('SELECT media_id FROM resources WHERE course_id = ? AND media_id IS NOT NULL', [$courseId]) as $id) {
            foreach ([$now, $now - 1, $now - 2] as $w) {
                @unlink(App::dataDir() . "/tickets/$id-" . self::token((int)$id, $userId, $w));
            }
        }
    }

    /** Take away every link to these files, for everyone. */
    public static function dropFiles(array $mediaIds): void
    {
        foreach ($mediaIds as $id) {
            foreach (glob(App::dataDir() . '/tickets/' . (int)$id . '-*') ?: [] as $f) {
                @unlink($f);
            }
        }
    }

    /** Scheduled: remove old tickets. */
    public static function sweepTickets(): void
    {
        foreach (new \FilesystemIterator(App::dataDir() . '/tickets') as $f) {
            if ($f->isFile() && $f->getFilename()[0] !== '.' && $f->getMTime() < time() - 2 * self::WINDOW) {
                @unlink($f->getPathname());
            }
        }
    }

    /** Store one uploaded file. $tmp is moved. */
    public static function storeFile(string $tmp, string $name, int $courseId): int
    {
        $name = self::cleanName($name);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::types()[$ext])) {
            throw new HttpError(422, t('upload.type', ['types' => implode(', ', array_keys(self::types()))]));
        }
        $id = App::db()->insert('media', ['course_id' => $courseId, 'kind' => 'file', 'entry' => $name, 'mime' => self::types()[$ext],
            'size' => (int)filesize($tmp), 'files' => 1, 'created_by' => Auth::user()['id'] ?? null, 'created_at' => time()]);
        self::mkdir(self::dir($id));
        if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, self::dir($id) . "/$name") : rename($tmp, self::dir($id) . "/$name"))) {
            App::db()->run('DELETE FROM media WHERE id = ?', [$id]);
            throw new \RuntimeException('Could not store the upload');
        }
        chmod(self::dir($id) . "/$name", 0644); // the web server reads it, whatever umask the host has
        return $id;
    }

    /** Store a deck from a zip (index.html at the top, or inside one folder). */
    public static function storeDeckZip(string $zipFile, int $courseId): int
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new HttpError(422, t('upload.zip'));
        }
        $files = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $s = $zip->statIndex($i);
            $n = strtr($s['name'], '\\', '/');
            if (str_ends_with($n, '/') || str_starts_with($n, '__MACOSX/') || basename($n)[0] === '.') {
                continue;
            }
            $total += $s['size'];
            if (count($files) >= 3000 || $total > 300 * 1048576) {
                throw new HttpError(422, t('upload.too_big'));
            }
            $files[$n] = $i;
        }
        $prefix = '';
        if (!isset($files['index.html'])) {
            $tops = array_unique(array_map(static fn($n) => explode('/', $n)[0], array_keys($files)));
            $prefix = count($tops) === 1 ? reset($tops) . '/' : '';
            if (!isset($files[$prefix . 'index.html'])) {
                throw new HttpError(422, t('upload.zip'));
            }
        }
        $left = 300 * 1048576;
        return self::storeDeck((static function () use ($files, $prefix, $zip, &$left): \Generator {
            foreach ($files as $n => $i) {
                yield substr($n, strlen($prefix)) => static function (string $to) use ($zip, $i, &$left): void {
                    // Count the real bytes: the size written in the zip can be a lie.
                    $in = $zip->getStreamIndex($i) ?: throw new HttpError(422, t('upload.zip'));
                    $out = fopen($to, 'wb');
                    while (!feof($in)) {
                        $b = (string)fread($in, 65536);
                        $left -= strlen($b);
                        if ($left < 0) {
                            fclose($out);
                            throw new HttpError(422, t('upload.too_big'));
                        }
                        fwrite($out, $b);
                    }
                    fclose($out);
                };
            }
        })(), $courseId);
    }

    /**
     * Store a deck. $files yields path => callable(string $target) that writes the file.
     * Paths are checked one by one and only known file types are kept.
     */
    public static function storeDeck(iterable $files, int $courseId, string $entry = 'index.html'): int
    {
        $id = App::db()->insert('media', ['course_id' => $courseId, 'kind' => 'deck', 'entry' => $entry, 'mime' => 'text/html',
            'created_by' => Auth::user()['id'] ?? null, 'created_at' => time()]);
        $dir = self::dir($id);
        self::mkdir($dir);
        try {
            [$n, $size] = self::writeAll($files, $dir);
        } catch (\Throwable $e) {
            self::delete($id);
            throw $e;
        }
        App::db()->update('media', ['files' => $n, 'size' => $size], ['id' => $id]);
        return $id;
    }

    /** @return array{0:int,1:int} files, bytes */
    private static function writeAll(iterable $files, string $dir): array
    {
        $n = $size = 0;
        foreach ($files as $path => $write) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (!isset((self::types() + self::DECK)[$ext]) || !preg_match('#^[^\x00-\x1F\\\\:*?"<>|]+$#u', $path)
                || preg_match('#(^|/)\.|//|^/#', $path) || preg_match('#' . self::PROGRAM . '#', $path)) {
                continue;
            }
            self::mkdir(dirname("$dir/$path"));
            $write("$dir/$path");
            if (in_array($ext, ['html', 'htm'], true)) {
                self::shim("$dir/$path");
            }
            if ((fileperms("$dir/$path") & 0044) !== 0044) {
                chmod("$dir/$path", 0644);
            }
            $n++;
            $size += (int)filesize("$dir/$path");
        }
        return [$n, $size];
    }

    /**
     * Slide tools use localStorage, which throws in a sandboxed page. Give them a copy that lives in memory.
     * Written into a new file, because an imported file may be a hard link shared with other decks.
     */
    private static function shim(string $file): void
    {
        $h = (string)file_get_contents($file);
        if (str_contains($h, 'data-lite-shim')) {
            return;
        }
        $js = '<script data-lite-shim>for(const n of["localStorage","sessionStorage"]){try{window[n].length}catch(e){const m=new Map;'
            . 'Object.defineProperty(window,n,{value:{getItem:k=>m.has(k+"")?m.get(k+""):null,setItem:(k,v)=>{m.set(k+"",v+"")},'
            . 'removeItem:k=>{m.delete(k+"")},clear:()=>m.clear(),key:i=>[...m.keys()][i]??null,get length(){return m.size}}})}}</script>';
        $h = preg_match('/<head[^>]*>/i', $h) ? preg_replace('/<head[^>]*>/i', '$0' . addcslashes($js, '\\$'), $h, 1) : $js . $h;
        unlink($file);
        file_put_contents($file, $h);
    }

    public static function delete(int $id): void
    {
        self::dropFiles([$id]);
        App::db()->run('DELETE FROM media WHERE id = ?', [$id]);
        $dir = self::dir($id);
        if ($id > 0 && is_dir($dir)) {
            self::rmTree($dir);
        }
    }

    public static function rmTree(string $dir): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }

    public static function cleanName(string $n): string
    {
        $n = trim((string)preg_replace('/[^\p{L}\p{M}\p{N}._ ()-]+/u', '-', basename(strtr($n, '\\', '/'))), ' .-');
        $ext = pathinfo($n, PATHINFO_EXTENSION);
        $base = mb_substr(pathinfo($n, PATHINFO_FILENAME), 0, 100);
        if (preg_match('/' . self::ACTIVE . '|' . self::PROGRAM . '/', $n) && !preg_match('/' . self::ACTIVE . '|' . self::PROGRAM . '/', ".$ext")) {
            $base = strtr($base, '.', '_'); // "page.html.zip" becomes "page_html.zip"
        }
        return $base . ($ext !== '' ? '.' . strtolower($ext) : '');
    }

    private static function mkdir(string $d): void
    {
        if (is_dir($d)) {
            return;
        }
        self::mkdir(dirname($d));
        if (!mkdir($d) && !is_dir($d)) {
            throw new \RuntimeException('Cannot create a media folder');
        }
        chmod($d, 0711); // the web server may pass, neighbours on a shared host cannot list
    }
}
