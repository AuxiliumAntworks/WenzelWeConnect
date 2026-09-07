<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class OfferSpotDispatcherSchemaService
{
    public static function ensure(PDO $pdo): void {
        static $attempted;
        $attempted ??= new \WeakMap();
        if (isset($attempted[$pdo])) { return; }
        $attempted[$pdo] = true;
        if (!DatabaseSchema::tableExists($pdo, 'offers')) { return; }
        try {
            if (!DatabaseSchema::hasColumn($pdo, 'offers', 'spot_dispatcher_user_id')) {
                $pdo->exec('ALTER TABLE offers ADD COLUMN spot_dispatcher_user_id INT UNSIGNED NULL');
            }
            $indexStmt = $pdo->query("SHOW INDEX FROM offers WHERE Key_name='idx_offers_spot_dispatcher_user'");
            if (!$indexStmt || !$indexStmt->fetchColumn()) {
                $pdo->exec('ALTER TABLE offers ADD INDEX idx_offers_spot_dispatcher_user (spot_dispatcher_user_id)');
            }
        } catch (Throwable $e) {
            error_log('Offer spot dispatcher schema ensure failed: '.$e->getMessage());
        }
    }
}
