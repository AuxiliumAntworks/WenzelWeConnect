<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class AfterLoginRedirectService
{
    public static function resolve(PDO $pdo, int $userId, bool $canEditCustomers, string $intendedUrl, string $default = '/system'): string {
        if ($intendedUrl !== '') {
            return $intendedUrl;
        }
        if ($userId <= 0 || !$canEditCustomers) {
            return $default;
        }
        try {
            $mailStatus = \App\Services\M365SelectionService::status($pdo, $userId, true);
            if (empty($mailStatus['ok'])) {
                return '/system/leads/mail-accounts?mail_status='.rawurlencode((string)($mailStatus['reason'] ?? 'required'));
            }
        } catch (Throwable $e) {
            return '/system/leads/mail-accounts?mail_status=reconnect';
        }
        return $default;
    }
}
