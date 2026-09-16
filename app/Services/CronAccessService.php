<?php
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Env;
use App\Core\Database;
use App\Admin\Layout;

final class CronAccessService
{
    public static function key(PDO $pdo, bool $create = false): string {
    static $createdKeys = null;
    $createdKeys ??= new \WeakMap();
    if (isset($createdKeys[$pdo])) { return $createdKeys[$pdo]; }
    $key = trim((string)\App\Services\SettingsReader::offer($pdo, 'system_cron_key', ''));
    if ($key === '' && $create) {
        $key = bin2hex(random_bytes(32));
        \App\Services\OfferSettingStore::save($pdo,
            'system_cron_key',
            $key,
            'text',
            'System-Cron-Schlüssel',
            'Gemeinsamer Schlüssel für alle serverseitigen Cronjobs.'
        );
        $createdKeys[$pdo] = $key;
    }
    return $key;
}

    public static function provided(array $query, array $server): string {
    $provided = trim((string)($query['key'] ?? ($server['HTTP_X_CRON_KEY'] ?? '')));
    if ($provided === '' && !empty($server['HTTP_AUTHORIZATION'])
        && preg_match('/^Bearer\s+(.+)$/i', (string)$server['HTTP_AUTHORIZATION'], $matches)) {
        $provided = trim((string)$matches[1]);
    }
    return $provided;
}

}
