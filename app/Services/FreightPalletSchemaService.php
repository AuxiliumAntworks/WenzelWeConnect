<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class FreightPalletSchemaService
{
    public static function ensureHeight(PDO $pdo): void {
        try {
            if (DatabaseSchema::tableExists($pdo, 'freight_tariff_sets') && !DatabaseSchema::hasColumn($pdo, 'freight_tariff_sets', 'pallet_height_cm')) {
                $pdo->exec('ALTER TABLE freight_tariff_sets ADD COLUMN pallet_height_cm DECIMAL(8,2) NULL AFTER pallet_width_cm');
            }
        } catch (Throwable $e) {
            // Darf keine Seite blockieren; Migration 110 liefert denselben Strukturstand.
        }
    }

    public static function ensureShortLabel(PDO $pdo): void {
        try {
            if (DatabaseSchema::tableExists($pdo, 'freight_pallet_types') && !DatabaseSchema::hasColumn($pdo, 'freight_pallet_types', 'short_label')) {
                $pdo->exec('ALTER TABLE freight_pallet_types ADD COLUMN short_label VARCHAR(40) NULL AFTER name');
            }
        } catch (Throwable $e) {
            // Darf keine Seite blockieren; ohne Kurzbezeichnung wird der Lademittel-Code verwendet.
        }
    }
}
