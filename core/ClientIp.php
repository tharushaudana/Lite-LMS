<?php
declare(strict_types=1);

namespace Lite;

/** The visitor's IP. The Cloudflare header is believed only when the connection really comes from Cloudflare. */
final class ClientIp
{
    // https://www.cloudflare.com/ips/
    private const CLOUDFLARE = ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15',
        '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32',
        '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32'];

    public static function resolve(array $server): string
    {
        $remote = (string)($server['REMOTE_ADDR'] ?? '');
        $cf = (string)($server['HTTP_CF_CONNECTING_IP'] ?? '');
        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
            foreach (self::CLOUDFLARE as $range) {
                if (self::in($remote, $range)) {
                    return $cf;
                }
            }
        }
        return $remote;
    }

    public static function in(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $a = @inet_pton($ip);
        $b = @inet_pton($net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }
        $bytes = intdiv((int)$bits, 8);
        $rest = (int)$bits % 8;
        if (strncmp($a, $b, $bytes) !== 0) {
            return false;
        }
        return $rest === 0 || (ord($a[$bytes]) >> (8 - $rest)) === (ord($b[$bytes]) >> (8 - $rest));
    }
}
