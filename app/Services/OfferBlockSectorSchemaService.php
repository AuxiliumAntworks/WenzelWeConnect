<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferBlockSectorSchemaService
{
    public static function ensure(PDO $pdo): void {
        try {
            if (!self::tableExists($pdo, 'offer_block_sectors')) {
                $pdo->exec("CREATE TABLE offer_block_sectors (
                    code VARCHAR(80) NOT NULL PRIMARY KEY,
                    name VARCHAR(160) NOT NULL,
                    description TEXT NULL,
                    sort_order INT NOT NULL DEFAULT 100,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            }
            foreach ([
                ['basis','Basis','Angebotsweite Bausteine wie Deckblatt, Einleitung und Kontakt',5],
                ['general','Allgemein','Allgemeine Leistungen ohne spezifische Sparte',10],
                ['road','Straße','Straßen- und Stückgutlogistik',20],
                ['rail','Schiene','Schienenverkehr',30],
                ['sea','Schiff / Seefracht','Schiff und Seefracht',40],
                ['air','Luft','Luftfracht',50],
                ['warehouse','Lager','Lagerlogistik',60],
            ] as $d) {
                $check = $pdo->prepare('SELECT 1 FROM offer_block_sectors WHERE code=:code LIMIT 1');
                $check->execute([':code'=>$d[0]]);
                if (!$check->fetchColumn()) {
                    $ins = $pdo->prepare('INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at) VALUES (:code,:name,:description,:sort_order,1,NOW(),NOW())');
                    $ins->execute([':code'=>$d[0], ':name'=>$d[1], ':description'=>$d[2], ':sort_order'=>$d[3]]);
                }
            }
        } catch (Throwable $e) {
            error_log('offer block sectors schema ensure failed: '.$e->getMessage());
        }
    }

    /** Fresh metadata from the same connection as the sector reads and writes. */
    public static function tableExists(PDO $pdo, string $table): bool
    {
        try {
            $statement = $pdo->query('SHOW TABLES LIKE '.$pdo->quote($table));
            return $statement && (bool)$statement->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    public static function hasLegacyColumn(PDO $pdo): bool
    {
        try {
            $statement = $pdo->query('SHOW COLUMNS FROM offer_blocks LIKE '.$pdo->quote('sector_code'));
            return $statement && (bool)$statement->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }
}
