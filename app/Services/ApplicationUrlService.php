<?php
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Env;
use App\Core\Database;
use App\Admin\Layout;

final class ApplicationUrlService
{
    public static function absoluteAdmin(array $server, string $path): string {
    $https = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off') || (($server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = (string)($server['HTTP_HOST'] ?? 'weconnect.wenzel-logistics.com');
    return $scheme . '://' . $host . $path;
}

    public static function publicBase(array $server): string {
    $configured = trim((string)Env::get('APP_URL', ''));
    if ($configured !== '') { return rtrim($configured, '/'); }
    $scheme = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($server['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host;
}

    public static function offer(?PDO $pdo, array $server, int $offerId): string {
    if (\App\Tenancy\OfferReadMode::enabled()) {
        return $pdo ? \App\Tenancy\TenantOfferUrl::internal($pdo,$offerId) : '';
    }
    $base = trim((string)\App\Services\SettingsReader::offer($pdo, 'app_url', ''));
    if ($base === '') {
        $scheme = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string)($server['HTTP_HOST'] ?? 'localhost');
        $base = $scheme . '://' . $host;
    }
    return rtrim($base, '/') . '/system/offers/show?id=' . $offerId;
}

}
