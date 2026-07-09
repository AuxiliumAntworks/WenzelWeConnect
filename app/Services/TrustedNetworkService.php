<?php
namespace App\Services;

use App\Core\Database;

final class TrustedNetworkService
{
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
