<?php
declare(strict_types=1);

namespace LitePlugin\Payments;

use Lite\{App, HttpError, Request, Response};

/** Payment slips: private files in <data>/slips. Only PHP sends them, after the access check of the route. */
final class Slips
{
    public const TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
    private const MAX_MB = 10;

    private static function path(string $name): string
    {
        return App::dataDir() . '/slips/' . basename($name);
    }

    /** Store the uploaded "slip"; '' when none was sent. The type comes from the content, never from the name. */
    public static function receive(Request $r): string
    {
        $f = $r->files['slip'] ?? null;
        if (!is_array($f) || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > self::MAX_MB * 1048576) {
            throw new HttpError(413, t('payments.slip_big', ['mb' => self::MAX_MB]));
        }
        $ext = array_search((new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']), self::TYPES, true);
        if ($ext === false) {
            throw new HttpError(422, t('payments.slip_type'));
        }
        $dir = App::dataDir() . '/slips';
        if (!is_dir($dir) && !mkdir($dir, 0700) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the slips folder');
        }
        $name = str_random(16) . ".$ext";
        if (!(is_uploaded_file($f['tmp_name']) ? move_uploaded_file($f['tmp_name'], self::path($name)) : rename($f['tmp_name'], self::path($name)))) {
            throw new \RuntimeException('Could not store the slip');
        }
        chmod(self::path($name), 0600);
        return $name;
    }

    public static function isImage(string $name): bool
    {
        return !str_ends_with($name, '.pdf');
    }

    public static function send(string $name): Response
    {
        $file = self::path($name);
        if ($name === '' || !is_file($file)) {
            throw new HttpError(404);
        }
        $ext = pathinfo($file, PATHINFO_EXTENSION);
        $res = new Response();
        $res->headers = ['Content-Type' => self::TYPES[$ext] ?? 'application/octet-stream', 'Content-Length' => (string)filesize($file),
            'Content-Disposition' => "inline; filename=\"slip.$ext\"", 'Cache-Control' => 'private, no-store'];
        $res->stream = static function () use ($file): void {
            readfile($file);
        };
        return $res;
    }

    /** @param list<string> $names */
    public static function delete(array $names): void
    {
        foreach (array_filter($names) as $n) {
            @unlink(self::path($n));
        }
    }
}
