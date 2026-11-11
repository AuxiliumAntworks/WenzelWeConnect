<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/** Offer-owned quantity prefix; never changes a tariff, quantity or price. */
final class OfferFreightRowLabelService
{
    /** Recognize saved legacy rows without assigning a new quantity or price. */
    public static function isLegacyWp(string $label): bool
    {
        return preg_match('/(?:^|[\s·|])WP(?:$|[\s·|])/iu', trim($label)) === 1;
    }

    /** Validate the complete posted catalog before any row/price write. */
    public static function assertNoNewWpRows(PDO $pdo, int $setId, mixed $rows): void
    {
        if (!is_array($rows)) { return; }
        $read = $pdo->prepare('SELECT row_label FROM freight_tariff_price_rows WHERE id=:id AND tariff_set_id=:set_id');
        foreach ($rows as $id => $row) {
            if (!is_array($row) || !self::isLegacyWp((string)($row['row_label'] ?? ''))) { continue; }
            $read->execute([':id'=>(int)$id, ':set_id'=>$setId]);
            $saved = $read->fetchColumn();
            if ($saved === false || !self::isLegacyWp((string)$saved)) {
                throw new \RuntimeException('WP wird nicht mehr verwendet. Bitte eine konkrete Lademittelmenge verwenden; „ab Menge“ wird im Angebot gewählt.');
            }
        }
    }

    public static function isFrom(string $label): bool
    {
        return preg_match('/^ab\s+/iu', trim($label)) === 1;
    }

    public static function withFrom(string $label, bool $from): string
    {
        $base = preg_replace('/^(?:ab\s+)+/iu', '', trim($label)) ?? trim($label);
        return $from && $base !== '' ? 'ab '.$base : $base;
    }

    public static function isUntil(string $label): bool
    {
        return preg_match('/^bis\s+/iu', trim($label)) === 1;
    }

    public static function baseLabel(string $label): string
    {
        return preg_replace('/^(?:(?:ab|bis)\s+)+/iu', '', trim($label)) ?? trim($label);
    }

    public static function isFullLoad(string $label): bool
    {
        return preg_match('/^Komplett(?:ladung)?$/iu', self::baseLabel($label)) === 1;
    }

    public static function withPrefix(string $label, string $prefix): string
    {
        $base = self::baseLabel($label);
        return $base !== '' && in_array($prefix, ['ab', 'bis'], true) ? $prefix.' '.$base : $base;
    }

    /**
     * Nutzerentscheidung 10.11.2026: Zeilen mit Preis je Lademittel in Sendungspreis-Matrizen tragen den
     * Zusatz „je <Lademittel>“ in der Zeilenbezeichnung („ab 11 Pal. je Pal.“). Nur Darstellung:
     * Staffel- und Mengenauswertungen lesen die Bezeichnung ohne diesen Zusatz.
     */
    private const PER_UNIT = '/\s+je\s+\S.*$/iuD';

    public static function isPerUnit(string $label): bool
    {
        return preg_match('/^(?:(?:ab|bis)\s+)?\d+(?:[.,]\d+)?(?:\s*[–-]\s*\d+(?:[.,]\d+)?)?\b.*\s+je\s+\S/iu', trim($label)) === 1;
    }

    public static function withoutPerUnit(string $label): string
    {
        $label = trim($label);
        return self::isPerUnit($label) ? trim(preg_replace(self::PER_UNIT, '', $label) ?? $label) : $label;
    }

    /** Lademittel der Mengenangabe („11 Pal.“ → „Pal.“); ohne Angabe „Lademittel“. */
    public static function unitOf(string $label): string
    {
        $base = self::baseLabel(self::withoutPerUnit($label));
        return preg_match('/^\d+(?:[.,]\d+)?(?:\s*[–-]\s*\d+(?:[.,]\d+)?)?\s+(.+)$/uD', $base, $m) ? trim($m[1]) : 'Lademittel';
    }

    public static function withPerUnit(string $label, bool $perUnit): string
    {
        $core = self::withoutPerUnit($label);
        if (!$perUnit || $core === '' || self::isLegacyWp($core) || self::isFullLoad($core) || !preg_match('/^(?:(?:ab|bis)\s+)?\d/iu', $core)
            || preg_match('/^(?:kg|t|to|ldm|cbm|m³|m3)\.?$/iu', self::unitOf($core))) { return $core; }
        return $core.' je '.self::unitOf($core);
    }

    public static function display(string $masterLabel, string $savedLabel): string
    {
        if (trim($savedLabel) === '') { return $masterLabel; }
        $label = self::withPrefix(self::withoutPerUnit($masterLabel), self::isUntil($savedLabel) ? 'bis' : (self::isFrom($savedLabel) ? 'ab' : ''));
        return self::withPerUnit($label, self::isPerUnit($savedLabel));
    }

    /** Missing entries (including older open forms) leave saved labels untouched. */
    public static function save(PDO $pdo, int $offerId, int $blockId, int $setId, mixed $flags, ?int $actorId, mixed $untilFlags = null, mixed $perUnitFlags = null): void
    {
        if ($offerId <= 0 || $setId <= 0 || !is_array($flags) || !$flags || ($untilFlags !== null && !is_array($untilFlags)) || ($perUnitFlags !== null && !is_array($perUnitFlags))) { return; }
        $type=$pdo->prepare('SELECT tariff_basis FROM freight_tariff_sets WHERE id=:id');
        $type->execute([':id'=>$setId]);
        if ($type->fetchColumn()===FreightMatrixCountryParcelStorage::BASIS) { return; }
        $scope = 'offer_id=:offer AND tariff_set_id=:tariff AND '.($blockId > 0 ? 'block_instance_id=:block' : 'block_instance_id IS NULL');
        $params = [':offer'=>$offerId, ':tariff'=>$setId];
        if ($blockId > 0) { $params[':block'] = $blockId; }
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) { $pdo->beginTransaction(); }
        try {
            $select = $pdo->prepare('SELECT id, price_row_id, from_text, (SELECT r.row_label FROM freight_tariff_price_rows r WHERE r.id=price_row_id AND r.tariff_set_id=offer_freight_tariff_lines.tariff_set_id) AS master_label FROM offer_freight_tariff_lines WHERE '.$scope.' FOR UPDATE');
            $select->execute($params);
            $update = $pdo->prepare('UPDATE offer_freight_tariff_lines SET from_text=:label, updated_by=:actor, updated_at=NOW() WHERE id=:id AND '.$scope);
            foreach ($select->fetchAll(PDO::FETCH_ASSOC) as $line) {
                $flag = $flags[(int)$line['price_row_id']] ?? null;
                if (!in_array($flag, ['0', '1'], true)) { continue; }
                $old = (string)$line['from_text'];
                $masterLabel = (string)($line['master_label'] ?? '');
                if (self::isFullLoad($old) || self::isFullLoad($masterLabel) || self::isLegacyWp($old) || self::isLegacyWp($masterLabel)) { continue; }
                $source = trim($old) !== '' ? $old : $masterLabel;
                $rowId = (int)$line['price_row_id'];
                if (is_array($untilFlags) && array_key_exists($rowId, $untilFlags)) {
                    $until = $untilFlags[$rowId];
                    // Reject contradictory or malformed choices without guessing an intent.
                    if (!in_array($until, ['0', '1'], true) || ($flag === '1' && $until === '1')) { continue; }
                    $label = self::withPrefix($source, $until === '1' ? 'bis' : ($flag === '1' ? 'ab' : ''));
                } else {
                    // Forms opened before this change cannot clear or reinterpret an upper bound.
                    if (self::isUntil($source) || self::isUntil($masterLabel)) { continue; }
                    $label = self::withFrom($source, $flag === '1');
                }
                // „je Lademittel“: ausdrückliche Auswahl; ältere offene Formulare ohne das Feld behalten den gespeicherten Zusatz.
                $perUnit = is_array($perUnitFlags) && array_key_exists($rowId, $perUnitFlags) ? $perUnitFlags[$rowId] : null;
                if ($perUnit !== null && !in_array($perUnit, ['0', '1'], true)) { continue; }
                $label = self::withPerUnit($label, $perUnit !== null ? $perUnit === '1' : self::isPerUnit($source));
                if ($label === $old || $label === '') { continue; }
                $update->execute($params + [':id'=>(int)$line['id'], ':label'=>$label, ':actor'=>$actorId]);
            }
            if ($ownsTransaction) { $pdo->commit(); }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }
}
