<?php
declare(strict_types=1);

namespace App\Http;


final class CustomerAccessSession
{
    public static function store(array &$session, string $code): void
    {
        $session['public_request_customer_access'] = [
            'code'=>\App\Services\CustomerAccessCodeService::display($code),
            'expires_at'=>time() + 7200,
        ];
    }

    public static function code(array &$session): string
    {
        $sessionAccess = $session['public_request_customer_access'] ?? null;
        if (!is_array($sessionAccess) || (int)($sessionAccess['expires_at'] ?? 0) < time()) {
            unset($session['public_request_customer_access']);
            return '';
        }
        return trim((string)($sessionAccess['code'] ?? ''));
    }

    public static function clear(array &$session): void
    {
        unset($session['public_request_customer_access']);
    }
}
