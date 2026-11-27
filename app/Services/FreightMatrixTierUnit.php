<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/**
 * Nutzerentscheidung 10.11.2026: a matrix with a load unit (import form) always uses
 * it; the unit text of the table is ignored. Otherwise (09.11.2026): the load unit named in quantity tiers
 * („bis 3 IBC“) is matched against the load-unit catalog (code, name or
 * short label). An unknown unit counts as „Sonderformat“ (CUSTOM). A matrix
 * that already has a load unit must match it, otherwise nothing is imported;
 * only a matrix without a load unit takes over the recognised unit. Rows
 * without a unit use the matrix load unit. Pallet notations (Pal., Eup …)
 * keep their established behaviour and are not resolved here.
 */
final class FreightMatrixTierUnit
{
    public const CUSTOM = 'CUSTOM';

    /** @return array{code:string,name:string,label:string,assign:bool}|null */
    public static function resolve(PDO $pdo, array $set, array $validation): ?array
    {
        $generic = array_filter((array)($validation['rows'] ?? []), static fn($row): bool => is_array($row) && array_key_exists('tier_prefix', $row));
        if (!$generic) { return null; }
        $unitText = trim((string)($validation['metadata']['tier_unit'] ?? ''));
        $setCode = trim((string)(($set['pallet_type_code'] ?? '') ?: ($set['loading_equipment_code'] ?? '')));
        $catalog = self::catalog($pdo);
        $setUnit = $setCode !== '' ? self::byCode($catalog, $setCode) : null;
        $setName = trim((string)(($set['pallet_type_name'] ?? '') ?: ($set['loading_equipment_name'] ?? ''))) ?: ($setUnit['name'] ?? $setCode);
        // Nutzerentscheidung 10.11.2026: das Lademittel kommt aus dem Formular (Matrix);
        // die Einheit in der Tabelle („FP“) wird dann nicht ausgewertet. Eine Matrix
        // „Sonderformat“ behält wie bisher die Tabellenbezeichnung (unten).
        if ($unitText === '' || ($setCode !== '' && strcasecmp($setCode, self::CUSTOM) !== 0)) {
            return ['code'=>$setCode, 'name'=>$setName, 'label'=>$setUnit !== null ? self::shortLabel($setUnit) : $setCode, 'assign'=>false];
        }
        $matches = self::matching($catalog, $unitText);
        if (count($matches) > 1) {
            throw new RuntimeException('Das Lademittel „'.$unitText.'“ ist in den Lademitteln nicht eindeutig. Es wurden keine Preise übernommen.');
        }
        $unit = $matches[0] ?? self::byCode($catalog, self::CUSTOM);
        $known = $matches !== [];
        if ($unit === null) {
            throw new RuntimeException('Das Lademittel „'.$unitText.'“ ist nicht hinterlegt und das Lademittel „Sonderformat“ fehlt in den Lademitteln. Es wurden keine Preise übernommen.');
        }
        if ($setCode !== '' && strcasecmp($unit['code'], $setCode) !== 0) {
            throw new RuntimeException('Das Lademittel „'.$unitText.'“'.($known ? '' : ' (nicht hinterlegt, daher Sonderformat)')
                .' passt nicht zum Lademittel der Matrix „'.$setName.'“. Es wurden keine Preise übernommen.');
        }
        // Sonderformat keeps the unit text of the table; catalog units use their short label (else code).
        $custom = strcasecmp($unit['code'], self::CUSTOM) === 0;
        return ['code'=>$unit['code'], 'name'=>$unit['name'], 'label'=>$known && !$custom ? self::shortLabel($unit) : $unitText, 'assign'=>$setCode === ''];
    }

    /** Replaces the source notation of generic tier rows by the resolved unit label. */
    public static function apply(array $validation, array $unit): array
    {
        foreach ((array)($validation['rows'] ?? []) as $index => $row) {
            if (!is_array($row) || !array_key_exists('tier_prefix', $row)) { continue; }
            $prefix = (string)$row['tier_prefix'];
            $label = trim(($prefix !== '' ? $prefix.' ' : '').(int)$row['pallet_count'].' '.$unit['label']);
            // Kennzeichnung „je Lademittel“ erhalten (bisher ging sie hier verloren; Befund 26.11.2026).
            if (OfferFreightRowLabelService::isPerUnit((string)($row['label'] ?? ''))) { $label = OfferFreightRowLabelService::withPerUnit($label, true); }
            $validation['rows'][$index]['label'] = $label;
            $validation['rows'][$index]['row_key'] = $label;
        }
        return $validation;
    }

    /** Only a matrix without a load unit takes over the recognised one. */
    public static function assign(PDO $pdo, int $setId, array $unit): void
    {
        if (!$unit['assign'] || $unit['code'] === '') { return; }
        $columns = DatabaseSchema::cachedColumns($pdo, 'freight_tariff_sets');
        $set = $where = [];
        $params = [':id'=>$setId];
        foreach (['pallet_type', 'loading_equipment'] as $field) {
            if (!isset($columns[$field.'_code'])) { continue; }
            $set[] = $field.'_code=:'.$field.'_code';
            $params[':'.$field.'_code'] = $unit['code'];
            $where[] = "COALESCE(".$field."_code,'')=''";
            if (isset($columns[$field.'_name'])) { $set[] = $field.'_name=:'.$field.'_name'; $params[':'.$field.'_name'] = $unit['name']; }
        }
        if (!$set) { return; }
        $pdo->prepare('UPDATE freight_tariff_sets SET '.implode(', ', $set).', updated_at=NOW() WHERE id=:id AND '.implode(' AND ', $where))->execute($params);
    }

    /** @return list<array{code:string,name:string,short_label:string}> active catalog units */
    private static function catalog(PDO $pdo): array
    {
        if (!DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')) { return []; }
        $short = DatabaseSchema::cachedHasColumn($pdo, 'freight_pallet_types', 'short_label') ? 'short_label' : "'' AS short_label";
        $rows = $pdo->query('SELECT code, name, '.$short.' FROM freight_pallet_types WHERE is_active=1')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn(array $row): array => ['code'=>trim((string)$row['code']), 'name'=>trim((string)$row['name']), 'short_label'=>trim((string)$row['short_label'])], $rows);
    }

    private static function key(string $value): string
    {
        return rtrim(mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? $value)), '.');
    }

    private static function matching(array $catalog, string $unitText): array
    {
        $key = self::key($unitText);
        $found = [];
        foreach ($catalog as $unit) {
            foreach (['code', 'name', 'short_label'] as $field) {
                if ($unit[$field] !== '' && self::key($unit[$field]) === $key) { $found[strtoupper($unit['code'])] = $unit; break; }
            }
        }
        return array_values($found);
    }

    private static function byCode(array $catalog, string $code): ?array
    {
        foreach ($catalog as $unit) { if (strcasecmp($unit['code'], $code) === 0) { return $unit; } }
        return null;
    }

    private static function shortLabel(array $unit): string
    {
        return $unit['short_label'] !== '' ? $unit['short_label'] : $unit['code'];
    }
}
