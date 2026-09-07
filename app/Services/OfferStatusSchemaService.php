<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferStatusSchemaService
{
    public static function seed(PDO $pdo): void {
        if (!self::tableExists($pdo)) { return; }
        try {
            $cnt = (int)$pdo->query('SELECT COUNT(*) FROM offer_statuses')->fetchColumn();
            if ($cnt > 0) { return; }
            $stmt = $pdo->prepare('INSERT INTO offer_statuses (status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at) VALUES (:k,:l,:s,:a,:f,:cr,:sr,NOW(),NOW())');
            foreach (OfferStatusService::defaults() as $r) {
                $stmt->execute([':k'=>$r[0],':l'=>$r[1],':s'=>$r[2],':a'=>$r[3],':f'=>$r[4],':cr'=>$r[5],':sr'=>$r[6]]);
            }
        } catch (Throwable $e) {}
    }

    public static function tableExists(PDO $pdo): bool
    {
        try {
            $statement = $pdo->query('SHOW TABLES LIKE '.$pdo->quote('offer_statuses'));
            return $statement && (bool)$statement->fetchColumn();
        } catch (Throwable) { return false; }
    }
}
