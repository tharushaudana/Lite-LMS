<?php
declare(strict_types=1);

namespace Lite;

/** Outgoing calls: HTTPS only, certificate checked, short timeouts, no redirects. Errors never contain headers or bodies. */
final class Http
{
    /**
     * @param array<string,string> $headers
     * @return array{status:int,body:string,headers:array<string,string>}
     */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 15): array
    {
        if (!str_starts_with($url, 'https://')) {
            throw new \LogicException('Only https');
        }
        $out = [];
        $max = 20 * 1048576;
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout, CURLOPT_NOPROGRESS => false,
            CURLOPT_XFERINFOFUNCTION => static fn($c, $total, $now) => $now > $max ? 1 : 0, CURLOPT_USERAGENT => 'Lite-LMS/' . LITE_VERSION,
            CURLOPT_HTTPHEADER => array_map(static fn($k, $v) => "$k: $v", array_keys($headers), $headers),
            CURLOPT_HEADERFUNCTION => static function ($c, string $l) use (&$out): int {
                [$k, $v] = explode(':', $l, 2) + [1 => ''];
                $out[strtolower(trim($k))] = trim($v);
                return strlen($l);
            },
        ] + (defined('CURLOPT_PROTOCOLS_STR') ? [CURLOPT_PROTOCOLS_STR => 'https'] : [CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]) + ($body !== null ? [CURLOPT_POSTFIELDS => $body] : []));
        $res = curl_exec($c);
        if ($res === false) {
            throw new \RuntimeException('No answer from ' . parse_url($url, PHP_URL_HOST) . ' (' . curl_errno($c) . ')');
        }
        return ['status' => (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'body' => (string)$res, 'headers' => $out];
    }

    /** JSON in, JSON out. @return array{status:int,json:mixed} */
    public static function json(string $method, string $url, array $headers = [], mixed $data = null, int $timeout = 15): array
    {
        $r = self::request($method, $url, $headers + ['Accept' => 'application/json'] + ($data !== null ? ['Content-Type' => 'application/json'] : []),
            $data !== null ? json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) : null, $timeout);
        return ['status' => $r['status'], 'json' => json_decode($r['body'], true)];
    }
}
