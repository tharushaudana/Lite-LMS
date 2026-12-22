<?php
declare(strict_types=1);

namespace Lite;

final class Response
{
    /** @var array<string,string> */
    public array $headers = ['Content-Type' => 'text/html; charset=utf-8'];
    /** @var list<array{string,string,array}> */
    public array $cookies = [];
    /** @var callable|null streams the body instead of $body */
    public $stream = null;

    public function __construct(public string $body = '', public int $status = 200)
    {
    }

    /** Redirect inside the site ("/courses/2"). Unknown or outside targets go to the home page. */
    public static function redirect(string $path, string $flash = '', string $kind = 'ok'): self
    {
        if (!preg_match('#^/(?![/\\\\])[^\x00-\x20\\\\]*$#', $path)) {
            $path = '/';
        }
        $r = new self('', 303);
        $r->headers['Location'] = url($path);
        if ($flash !== '') {
            $r->flash($flash, $kind);
        }
        return $r;
    }

    /** Redirect to another site. Only for addresses our own code built or fetched, never for user input. */
    public static function away(string $url): self
    {
        if (!preg_match('#^https://#', $url)) {
            throw new \LogicException('away() needs https');
        }
        $r = new self('', 303);
        $r->headers['Location'] = $url;
        $r->headers['Referrer-Policy'] = 'no-referrer';
        return $r;
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $r = new self((string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $status);
        $r->headers['Content-Type'] = 'application/json; charset=utf-8';
        return $r;
    }

    public static function text(string $s, int $status = 200): self
    {
        $r = new self($s, $status);
        $r->headers['Content-Type'] = 'text/plain; charset=utf-8';
        return $r;
    }

    public function header(string $k, string $v): self
    {
        $this->headers[$k] = $v;
        return $this;
    }

    public function cookie(string $name, string $value, array $opt = []): self
    {
        $this->cookies[] = [$name, $value, $opt];
        return $this;
    }

    /** One message shown on the next page (kept in a short-lived cookie, always escaped when shown). */
    public function flash(string $text, string $kind = 'ok'): self
    {
        $v = rtrim(strtr(base64_encode((string)json_encode([$kind, mb_substr($text, 0, 400)], JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
        return $this->cookie(Auth::cookieName('f'), $v, ['expires' => time() + 60]);
    }

    public function send(bool $head = false): void
    {
        http_response_code($this->status);
        $html = str_starts_with($this->headers['Content-Type'] ?? '', 'text/html');
        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            // no-cache, not no-store: the browser may keep the page for an instant Back, but always asks us first.
            'Cache-Control' => 'private, no-cache',
        ];
        if ($html) {
            $defaults['Content-Security-Policy'] = self::csp();
            if ($this->status === 200 && $this->stream === null) {
                $defaults['Speculation-Rules'] = '"' . Assets::url('speculation.rules') . '"';
            }
        }
        if (App::https()) {
            $defaults['Strict-Transport-Security'] = 'max-age=31536000';
        }
        if (App::cfg('noindex', true)) {
            $defaults['X-Robots-Tag'] = 'noindex, nofollow';
        }
        header_remove('X-Powered-By');
        foreach ($this->headers + $defaults as $k => $v) {
            if ($v !== '') {
                header("$k: " . str_replace(["\r", "\n"], '', $v));
            }
        }
        foreach ($this->cookies as [$n, $v, $o]) {
            setcookie($n, $v, $o + ['path' => '/', 'secure' => App::https(), 'httponly' => true, 'samesite' => 'Lax']);
        }
        if ($head) {
            return;
        }
        if ($this->stream !== null) {
            ($this->stream)();
            return;
        }
        echo $this->body;
    }

    /** Scripts run only with this one-time value, so an uploaded .js file on our own address can never be pulled in. */
    public static function nonce(): string
    {
        static $n = null;
        return $n ??= rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }

    /** Plugins may add sources through the "csp" filter, e.g. frame-src for a video player. */
    private static function csp(): string
    {
        $p = App::filter('csp', [
            'default-src' => ["'none'"], 'script-src' => ["'nonce-" . self::nonce() . "'"], 'style-src' => ["'self'"], 'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'"], 'connect-src' => ["'self'"], 'frame-src' => ["'self'"], 'media-src' => ["'self'"],
            'manifest-src' => ["'self'"], 'form-action' => ["'self'"], 'frame-ancestors' => ["'self'"], 'base-uri' => ["'none'"],
        ]);
        $out = [];
        foreach ($p as $k => $v) {
            $out[] = $k . ' ' . implode(' ', $v);
        }
        return implode('; ', $out);
    }
}
