<?php
namespace App\Services;

use App\Core\Database;

final class TrustedNetworkService
{
    /**
     * Offizielle Cloudflare-Proxy-Netze. Nur wenn REMOTE_ADDR aus einem dieser
     * Netze stammt, darf CF-Connecting-IP als echte Client-IP verwendet werden.
     * Quellen: https://www.cloudflare.com/ips-v4/ und /ips-v6/
     */
    private const CLOUDFLARE_PROXY_CIDRS = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22',
        '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22',
        '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
        '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    public static function resolveClientIp(array $server): string
    {
        $remoteIp = trim((string)($server['REMOTE_ADDR'] ?? ''));
        if (!filter_var($remoteIp, FILTER_VALIDATE_IP)) {
            return '';
        }

        if (self::matchesCidrList($remoteIp, self::CLOUDFLARE_PROXY_CIDRS)) {
            $cloudflareIp = trim((string)($server['HTTP_CF_CONNECTING_IP'] ?? ''));
            if (filter_var($cloudflareIp, FILTER_VALIDATE_IP)) {
                return $cloudflareIp;
            }
        }

        return $remoteIp;
    }

    public static function isTrusted(string $ip): bool
    {
        $ip = trim($ip);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        try {
            $stmt = Database::pdo()->query('SELECT ip_address, cidr_range FROM trusted_networks WHERE is_active = 1');
            $rows = $stmt ? ($stmt->fetchAll() ?: []) : [];
        } catch (\Throwable) {
            return false;
        }
        foreach ($rows as $row) {
            $rowIp = trim((string)($row['ip_address'] ?? ''));
            $rowCidr = trim((string)($row['cidr_range'] ?? ''));
            if ($rowIp !== '' && $rowIp === $ip) {
                return true;
            }
            if ($rowCidr !== '' && self::cidrMatch($ip, $rowCidr)) {
                return true;
            }
        }
        return false;
    }

    private static function matchesCidrList(string $ip, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if (self::cidrMatch($ip, $cidr)) {
                return true;
            }
        }
        return false;
    }

    private static function cidrMatch(string $ip, string $cidr): bool
    {
        if (!str_contains($cidr, '/')) return false;
        [$subnet, $bits] = array_map('trim', explode('/', $cidr, 2));
        if (!ctype_digit($bits)) { return false; }
        $bits = (int)$bits;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            if ($bits < 0 || $bits > 32) { return false; }
            if ($bits === 0) { return true; }
            $ipLong = ip2long($ip);
            $subnetLong = ip2long($subnet);
            $mask = -1 << (32 - (int)$bits);
            return ($ipLong & $mask) === ($subnetLong & $mask);
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            if ($bits < 0 || $bits > 128) { return false; }
            $ipBin = inet_pton($ip);
            $subnetBin = inet_pton($subnet);
            if ($ipBin === false || $subnetBin === false) { return false; }
            $fullBytes = intdiv($bits, 8);
            $remainingBits = $bits % 8;
            if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
                return false;
            }
            if ($remainingBits === 0) { return true; }
            $mask = (0xff << (8 - $remainingBits)) & 0xff;
            return (ord($ipBin[$fullBytes]) & $mask) === (ord($subnetBin[$fullBytes]) & $mask);
        }
        return false;
    }
}
