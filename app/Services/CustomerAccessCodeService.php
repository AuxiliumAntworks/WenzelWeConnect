<?php
declare(strict_types=1);

namespace App\Services;


final class CustomerAccessCodeService
{
    public static function normalize(string $code): string
    {
        return strtoupper((string)(preg_replace('/[^A-Z0-9]/i', '', trim($code)) ?? ''));
    }

    public static function display(string $code): string
    {
        $normalized = \App\Services\CustomerAccessCodeService::normalize($code);
        if (str_starts_with($normalized, 'WZL')) { $normalized = substr($normalized, 3); }
        return 'WZL-'.implode('-', str_split($normalized, 4));
    }

    public static function generate(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $random = '';
        for ($i=0; $i<16; $i++) { $random .= $alphabet[random_int(0, strlen($alphabet)-1)]; }
        return \App\Services\CustomerAccessCodeService::display('WZL'.$random);
    }
}
