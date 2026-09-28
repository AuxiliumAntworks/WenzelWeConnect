<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\LegacyOfferAccess;
use PDO;
use RuntimeException;

/** Copies saved freight values without reimporting the current tariff catalog. */
final class OfferFreightCloneService
{
    public static function copy(PDO $pdo, int $source, int $target, array $blocks, ?int $actor): void
    {
        LegacyOfferAccess::requireLegacy();
        if (!$pdo->inTransaction()) {
            throw new \LogicException('Freight copy requires the offer clone transaction.');
        }
        $lines = [];
        foreach (self::rows($pdo, 'offer_freight_tariff_lines', 'offer_id', $source) as $row) {
            $old = (int)$row['id'];
            $row['offer_id'] = $target;
            if (array_key_exists('block_instance_id', $row)) {
                $row['block_instance_id'] = self::mapped($blocks, $row['block_instance_id']);
            }
            $lines[$old] = self::insert($pdo, 'offer_freight_tariff_lines', $row, $actor);
        }
        $matrices = [];
        foreach (self::rows($pdo, 'offer_freight_matrices', 'offer_id', $source) as $row) {
            $old = (int)$row['id'];
            $row['offer_id'] = $target;
            $row['block_instance_id'] = self::mapped($blocks, $row['block_instance_id']);
            $matrix = self::insert($pdo, 'offer_freight_matrices', $row, $actor);
            $matrices[$old] = $matrix;
            $rows = [];
            foreach (self::rows($pdo, 'offer_freight_matrix_rows', 'offer_matrix_id', $old) as $child) {
                $oldRow = (int)$child['id'];
                $child['offer_matrix_id'] = $matrix;
                $rows[$oldRow] = self::insert($pdo, 'offer_freight_matrix_rows', $child, $actor);
            }
            foreach (self::rows($pdo, 'offer_freight_matrix_cells', 'offer_matrix_id', $old) as $cell) {
                $cell['offer_matrix_id'] = $matrix;
                $cell['offer_matrix_row_id'] = self::mapped($rows, $cell['offer_matrix_row_id']);
                $cell['source_offer_line_id'] = self::mapped($lines, $cell['source_offer_line_id']);
                self::insert($pdo, 'offer_freight_matrix_cells', $cell, $actor);
            }
        }
        foreach (self::rows($pdo, 'offer_freight_price_adjustments', 'offer_id', $source) as $row) {
            $row['offer_id'] = $target;
            $row['block_instance_id'] = self::mapped($blocks, $row['block_instance_id']);
            $row['offer_matrix_id'] = self::mapped($matrices, $row['offer_matrix_id']);
            self::insert($pdo, 'offer_freight_price_adjustments', $row, $actor);
        }
    }

    private static function mapped(array $map, mixed $id): ?int
    {
        if (!(int)$id) {
            return null;
        }
        return $map[(int)$id] ?? throw new RuntimeException('Frachtmatrix verweist auf Daten außerhalb des Ursprungsangebots.');
    }

    private static function rows(PDO $pdo, string $table, string $key, int $id): array
    {
        if (!DatabaseSchema::tableExists($pdo, $table)) {
            return [];
        }
        $stmt = $pdo->prepare('SELECT * FROM '.$table.' WHERE '.$key.'=? ORDER BY id');
        $stmt->execute([$id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function insert(PDO $pdo, string $table, array $row, ?int $actor): int
    {
        unset($row['id']);
        foreach (['created_by', 'updated_by'] as $key) {
            if (array_key_exists($key, $row)) { $row[$key] = $actor; }
        }
        foreach (['created_at', 'updated_at'] as $key) {
            if (array_key_exists($key, $row)) { $row[$key] = date('Y-m-d H:i:s'); }
        }
        $pdo->prepare('INSERT INTO '.$table.' (`'.implode('`,`', array_keys($row)).'`) VALUES ('.implode(',', array_fill(0, count($row), '?')).')')->execute(array_values($row));
        return (int)(method_exists($pdo, 'lastInsertIdForTable') ? $pdo->lastInsertIdForTable($table) : $pdo->lastInsertId());
    }
}
