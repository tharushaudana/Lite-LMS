<?php
declare(strict_types=1);

namespace Lite;

final class Request
{
    /** @var array<string,string> route parameters */
    public array $params = [];
    /** @var array<string,mixed> the matched route */
    public array $route = [];
    private ?string $body = null;

    public function __construct(public string $method, public string $path, public array $query, public array $post,
        public array $server, public array $cookies = [], public array $files = [])
    {
    }

    public static function capture(): self
    {
        $path = rawurldecode((string)parse_url('http://x' . ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
        $base = App::basePath();
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            $path = substr($path, strlen($base));
        }
        $path = '/' . trim($path, '/');
        return new self(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path, $_GET, $_POST, $_SERVER, $_COOKIE, $_FILES);
    }

    public function int(string $name, int $default = 0): int
    {
        $v = $this->params[$name] ?? $this->post[$name] ?? $this->query[$name] ?? null;
        return is_string($v) && preg_match('/^-?\d{1,18}$/', $v) ? (int)$v : $default;
    }

    /** Trimmed text input with control characters removed; arrays and bad UTF-8 become ''. */
    public function str(string $name, int $max = 255, string $default = ''): string
    {
        $v = $this->params[$name] ?? $this->post[$name] ?? $this->query[$name] ?? null;
        if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
            return $default;
        }
        $v = trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $v));
        return mb_substr($v, 0, $max);
    }

    /** Password input: untouched apart from a length cap. */
    public function secret(string $name): string
    {
        $v = $this->post[$name] ?? '';
        return is_string($v) ? substr($v, 0, 256) : '';
    }

    /** @return list<string> values of a checkbox group or multi select */
    public function list(string $name): array
    {
        $v = $this->post[$name] ?? $this->query[$name] ?? [];
        return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
    }

    public function bool(string $name): bool
    {
        return in_array($this->post[$name] ?? $this->query[$name] ?? '', ['1', 'on', 'yes', 'true'], true);
    }

    public function header(string $name): string
    {
        return (string)($this->server['HTTP_' . strtoupper(strtr($name, '-', '_'))] ?? '');
    }

    public function body(): string
    {
        return $this->body ??= (string)file_get_contents('php://input', false, null, 0, 1 << 20);
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    /** True when our own JavaScript asked for JSON. */
    public function wantsJson(): bool
    {
        return str_contains($this->header('Accept'), 'application/json');
    }

    public function ip(): string
    {
        return ClientIp::resolve($this->server);
    }
}
