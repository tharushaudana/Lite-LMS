<?php
declare(strict_types=1);

namespace LitePlugin\GoogleSheets;

use Lite\{App, Http};

/** Google Sheets API v4 with a service account (signed JWT, no Google library). The token lives only in memory. */
class Google
{
    private const BASE = 'https://sheets.googleapis.com/v4/spreadsheets/';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const SCOPE = 'https://www.googleapis.com/auth/spreadsheets';
    private string $token = '';
    private ?array $key = null;
    /** @var \Closure(string,string,array,?string,int):array{status:int,body:string} */
    private \Closure $http;

    /** Tests pass their own $http and $pause = 0, so nothing leaves the computer. */
    public function __construct(?\Closure $http = null, private int $pause = 2)
    {
        $this->http = $http ?? Http::request(...);
    }

    /** Null when a sync may run, else the reason in words. */
    public static function problem(): ?string
    {
        if (App::cfg('plugins.google-sheets.enabled') !== true) {
            return t('google-sheets.off');
        }
        $has = App::cfg('plugins.google-sheets.key_file') || (App::cfg('plugins.google-sheets.client_email') && App::cfg('plugins.google-sheets.private_key'));
        return $has && self::spreadsheet() !== '' ? null : t('google-sheets.not_ready');
    }

    /** Id of the spreadsheet; config may hold the id or the whole address. */
    public static function spreadsheet(): string
    {
        $v = trim((string)App::cfg('plugins.google-sheets.spreadsheet', ''));
        $v = preg_match('#/spreadsheets/d/([\w-]+)#', $v, $m) ? $m[1] : $v;
        return preg_match('/^[\w-]{10,}$/D', $v) ? $v : '';
    }

    public static function link(): string
    {
        return 'https://docs.google.com/spreadsheets/d/' . self::spreadsheet() . '/edit';
    }

    /** @return array{client_email:string,private_key:string} */
    private function key(): array
    {
        if ($this->key === null) {
            $c = (array)App::cfg('plugins.google-sheets');
            if (!empty($c['key_file'])) {
                $c = json_decode((string)@file_get_contents((string)$c['key_file']), true) ?: [];
            }
            if (empty($c['client_email']) || empty($c['private_key'])) {
                throw new \RuntimeException(t('google-sheets.bad_key'));
            }
            $this->key = ['client_email' => (string)$c['client_email'], 'private_key' => (string)$c['private_key']];
        }
        return $this->key;
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private function token(): string
    {
        if ($this->token !== '') {
            return $this->token;
        }
        $k = $this->key();
        $now = time();
        $jwt = self::b64('{"alg":"RS256","typ":"JWT"}') . '.' . self::b64((string)json_encode(['iss' => $k['client_email'], 'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL, 'iat' => $now - 30, 'exp' => $now + 3000], JSON_UNESCAPED_SLASHES));
        $pem = @openssl_pkey_get_private($k['private_key']);
        if ($pem === false || !openssl_sign($jwt, $sig, $pem, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException(t('google-sheets.bad_key'));
        }
        $r = ($this->http)('POST', self::TOKEN_URL, ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt . '.' . self::b64($sig)]), 20);
        $j = json_decode($r['body'], true);
        if (empty($j['access_token'])) {
            throw new \RuntimeException("Google sign-in {$r['status']}: " . mb_substr((string)($j['error_description'] ?? $j['error'] ?? ''), 0, 200));
        }
        return $this->token = (string)$j['access_token'];
    }

    /** One call on the spreadsheet. Busy answers (429, 5xx) are tried again twice, an old token once. */
    public function call(string $method, string $path, ?array $body = null, string $query = ''): array
    {
        $url = self::BASE . self::spreadsheet() . $path . ($query !== '' ? "?$query" : '');
        $data = $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        for ($try = 0; ; $try++) {
            $r = ($this->http)($method, $url, ['Authorization' => 'Bearer ' . $this->token(), 'Accept' => 'application/json']
                + ($data !== null ? ['Content-Type' => 'application/json'] : []), $data, 40);
            if ($r['status'] < 400) {
                return json_decode($r['body'], true) ?: [];
            }
            if ($r['status'] === 401 && $try === 0) {
                $this->token = '';
                continue;
            }
            if (($r['status'] === 429 || $r['status'] >= 500) && $try < 2) {
                sleep($this->pause * ($try + 1));
                continue;
            }
            $msg = mb_substr((string)(json_decode($r['body'], true)['error']['message'] ?? ''), 0, 300);
            if (in_array($r['status'], [403, 404], true)) {
                $msg .= ' ' . t('google-sheets.share', ['email' => $this->key()['client_email']]);
            }
            throw new \RuntimeException("Google {$r['status']}: $msg");
        }
    }

    /** 'CF''S'!A1: a tab name for a range. */
    public static function range(string $title, string $cells = ''): string
    {
        return "'" . str_replace("'", "''", $title) . "'" . ($cells !== '' ? "!$cells" : '');
    }

    /** Column letters: 0 = A, 26 = AA. */
    public static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }
}
