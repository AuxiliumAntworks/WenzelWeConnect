<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Services\OfferSettingStore;

final class CustomerAccessUrlService
{
    public static function url(PDO $pdo, array $server, string $code): string
    {
        $host = trim((string)($server['HTTP_HOST'] ?? ''));
        if ($host !== '') {
            $scheme = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme.'://'.$host;
        } else {
            $base = rtrim((string)OfferSettingStore::get($pdo, 'app_base_url', 'https://weconnect.wenzel-logistics.com'), '/');
        }
        return $base.'/anfrage?code='.rawurlencode(\App\Services\CustomerAccessCodeService::display($code));
    }
}
