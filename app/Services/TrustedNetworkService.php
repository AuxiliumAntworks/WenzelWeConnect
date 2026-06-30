<?php
namespace App\Services;

use App\Core\Database;

final class TrustedNetworkService
{
    public static function isTrusted(string $ip): bool
    {
        $stmt = Database::pdo()->query('SELECT ip_address, cidr_range FROM trusted_networks WHERE is_active = 1');
        foreach ($stmt->fetchAll() as $row) {
            if (!empty($row['ip_address']) && $row['ip_address'] === $ip) {
                return true;
            }
            if (!empty($row['cidr_range']) && self::cidrMatch($ip, $row['cidr_range'])) {
                return true;
            }
        }
        return false;
    }

    private static function cidrMatch(string $ip, string $cidr): bool
    {
        if (!str_contains($cidr, '/')) return false;
        [$subnet, $bits] = explode('/', $cidr, 2);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ipLong = ip2long($ip);
            $subnetLong = ip2long($subnet);
            $mask = -1 << (32 - (int)$bits);
            return ($ipLong & $mask) === ($subnetLong & $mask);
        }
        return false;
    }
}
