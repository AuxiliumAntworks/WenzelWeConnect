<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * Nutzerentscheidungen 12.11.2026: Die Spalte „Hinweis“ einer Angebotsmatrix lässt sich nachträglich
 * ergänzen und je Zeile bearbeiten. Der Hinweis gehört zum Angebot (offer_freight_tariff_lines.hint_text),
 * weil Stammmatrizen von mehreren Angeboten genutzt werden. NULL = kein angebotseigener Wert, es gilt der
 * Hinweis der Stammzeile; Leertext = im Angebot bewusst entfernt. Beim erneuten Excel-Import bleiben
 * angebotseigene Hinweise je Zeilenbezeichnung erhalten, außer der Import bringt eine Spalte „Hinweis“ mit.
 */
final class OfferFreightRowHint
{
    public const MIGRATION = '502_offer_freight_line_row_hints.sql';
    public const FIELD = 'offer_row_hint';

    public static function ready(PDO $pdo): bool
    {
        return FreightMatrixRowHint::ready($pdo) && FreightMatrixRowHint::snapshotReady($pdo)
            && DatabaseSchema::cachedHasColumn($pdo, 'offer_freight_tariff_lines', 'hint_text');
    }

    /** Select fragment for queries that join freight_tariff_price_rows as „r“. */
    public static function masterSelect(PDO $pdo): string
    {
        return FreightMatrixRowHint::ready($pdo) ? ', r.hint_text AS master_hint_text' : '';
    }

    /**
     * Effective hint per price row from offer lines (l.* plus master_hint_text): the first stored offer
     * value of the row wins, otherwise the master row hint.
     *
     * @return array<int,string>
     */
    public static function byRow(array $lines): array
    {
        $offer = [];
        $master = [];
        foreach ($lines as $line) {
            $rowId = (int)($line['price_row_id'] ?? 0);
            if ($rowId <= 0) { continue; }
            if (!array_key_exists($rowId, $offer) && array_key_exists('hint_text', $line) && $line['hint_text'] !== null) {
                $offer[$rowId] = FreightMatrixRowHint::clean((string)$line['hint_text']);
            }
            if (!isset($master[$rowId])) {
                $value = FreightMatrixRowHint::clean((string)($line['master_hint_text'] ?? ''));
                if ($value !== '') { $master[$rowId] = $value; }
            }
        }
        $hints = [];
        foreach (array_unique(array_merge(array_keys($offer), array_keys($master))) as $rowId) {
            $hints[$rowId] = $offer[$rowId] ?? $master[$rowId] ?? '';
        }
        return $hints;
    }

    public static function hasAny(array $hints): bool
    {
        foreach ($hints as $hint) {
            if (trim((string)$hint) !== '') { return true; }
        }
        return false;
    }

    /**
     * Saves the posted hints of the offer matrix (field offer_row_hint[price_row_id]) inside the caller's
     * transaction. Only changed rows are written; untouched rows keep the master fallback.
     */
    public static function save(PDO $pdo, int $offerId, int $blockInstanceId, int $tariffSetId, mixed $posted, ?int $actorId): int
    {
        if (!is_array($posted) || $offerId <= 0 || $tariffSetId <= 0 || !self::ready($pdo)) { return 0; }
        $wanted = [];
        foreach ($posted as $rowIdRaw => $value) {
            $rowId = (int)$rowIdRaw;
            if ($rowId <= 0 || !is_string($value)) { continue; }
            $error = FreightMatrixRowHint::error($value);
            if ($error !== null) { throw new DomainException('Spalte „Hinweis“: '.$error); }
            $wanted[$rowId] = FreightMatrixRowHint::clean($value);
        }
        if (!$wanted) { return 0; }

        $blockSql = $blockInstanceId > 0 ? ' AND l.block_instance_id=:block_instance_id' : ' AND l.block_instance_id IS NULL';
        $params = [':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId];
        if ($blockInstanceId > 0) { $params[':block_instance_id'] = $blockInstanceId; }
        $current = $pdo->prepare('SELECT l.price_row_id, l.hint_text, r.hint_text AS master_hint_text FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id'.$blockSql.' ORDER BY l.price_row_id, l.id');
        $current->execute($params);
        $stored = [];
        $master = [];
        foreach ($current->fetchAll(PDO::FETCH_ASSOC) as $line) {
            $rowId = (int)$line['price_row_id'];
            if (!array_key_exists($rowId, $stored) || ($stored[$rowId] === null && $line['hint_text'] !== null)) {
                $stored[$rowId] = $line['hint_text'] === null ? null : (string)$line['hint_text'];
            }
            $master[$rowId] ??= FreightMatrixRowHint::clean((string)($line['master_hint_text'] ?? ''));
        }

        $update = $pdo->prepare('UPDATE offer_freight_tariff_lines SET hint_text=:hint, updated_by=:uid, updated_at=NOW() WHERE offer_id=:offer_id AND tariff_set_id=:tariff_set_id AND price_row_id=:price_row_id'.($blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : ' AND block_instance_id IS NULL'));
        $written = 0;
        foreach ($wanted as $rowId => $hint) {
            if (!array_key_exists($rowId, $stored)) { continue; }
            $old = $stored[$rowId];
            $unchanged = $old === null ? ($hint === '' && $master[$rowId] === '') : $old === $hint;
            if ($unchanged) { continue; }
            $update->execute([':hint'=>$hint, ':uid'=>$actorId, ':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId, ':price_row_id'=>$rowId] + ($blockInstanceId > 0 ? [':block_instance_id'=>$blockInstanceId] : []));
            $written++;
        }
        return $written;
    }

    /**
     * Before an Excel re-import replaces the offer lines: remember the stored offer hints by row label.
     *
     * @return array<string,string>
     */
    public static function rememberForImport(PDO $pdo, int $offerId, int $blockInstanceId): array
    {
        if ($offerId <= 0 || !self::ready($pdo)) { return []; }
        $params = [':offer_id'=>$offerId];
        if ($blockInstanceId > 0) { $params[':block_instance_id'] = $blockInstanceId; }
        $stmt = $pdo->prepare('SELECT r.row_label, l.hint_text FROM offer_freight_tariff_lines l JOIN freight_tariff_price_rows r ON r.id=l.price_row_id WHERE l.offer_id=:offer_id'.($blockInstanceId > 0 ? ' AND l.block_instance_id=:block_instance_id' : ' AND l.block_instance_id IS NULL').' AND l.hint_text IS NOT NULL AND l.hint_text<>\'\' ORDER BY r.sort_order, l.price_row_id, l.id');
        $stmt->execute($params);
        $remembered = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = self::labelKey((string)$row['row_label']);
            if ($key !== '' && !isset($remembered[$key])) { $remembered[$key] = FreightMatrixRowHint::clean((string)$row['hint_text']); }
        }
        return $remembered;
    }

    /**
     * After the re-import: carry remembered hints over to rows with the same label. An import with its own
     * „Hinweis“ column wins and nothing is carried over.
     */
    public static function applyAfterImport(PDO $pdo, int $offerId, int $blockInstanceId, int $tariffSetId, array $remembered, array $validation): int
    {
        if (!$remembered || $tariffSetId <= 0 || FreightMatrixRowHint::hasHints($validation) || !self::ready($pdo)) { return 0; }
        $params = [':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId];
        if ($blockInstanceId > 0) { $params[':block_instance_id'] = $blockInstanceId; }
        $blockSql = $blockInstanceId > 0 ? ' AND l.block_instance_id=:block_instance_id' : ' AND l.block_instance_id IS NULL';
        $rows = $pdo->prepare('SELECT DISTINCT r.id, r.row_label FROM offer_freight_tariff_lines l JOIN freight_tariff_price_rows r ON r.id=l.price_row_id WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id'.$blockSql);
        $rows->execute($params);
        $update = $pdo->prepare('UPDATE offer_freight_tariff_lines SET hint_text=:hint WHERE offer_id=:offer_id AND tariff_set_id=:tariff_set_id AND price_row_id=:price_row_id'.($blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : ' AND block_instance_id IS NULL'));
        $applied = 0;
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $hint = $remembered[self::labelKey((string)$row['row_label'])] ?? '';
            if ($hint === '') { continue; }
            $update->execute([':hint'=>$hint, ':price_row_id'=>(int)$row['id']] + $params);
            $applied++;
        }
        return $applied;
    }

    public static function labelKey(string $label): string
    {
        return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $label)), 'UTF-8');
    }
}
