<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Kennzeichen „Prüfung erforderlich“ für aus dem Adresspool angelegte Unternehmen (Paket 4a, Entscheidungen 19, P4-1, P4-2, P4-5).
 *
 * Gesperrt für neue Angebote ist ein Unternehmen, wenn ein Prüfgrund gesetzt ist (ohne UID bzw. UID laut VIES ungültig),
 * „Prüfung abgeschlossen“ noch nicht gesetzt wurde und die aktuell eingetragene UID nicht laut letzter VIES-Prüfung gültig ist.
 * Die Freigabe durch eine gültige UID wird bei jeder Abfrage live ermittelt, es gibt keinen zusätzlichen Schreibweg.
 */
final class CustomerSourceReview
{
    public const OFFER_MESSAGE_PREFIX = 'Unternehmen:';

    public function __construct(private readonly PDO $pdo) {}

    public function ready(): bool
    {
        return DatabaseSchema::hasColumn($this->pdo, 'customers', 'source_review_reason');
    }

    /** Herkunft der Neuanlage für den Hinweis, z. B. „Translogica · Wenzel · 210594“. @return list<string> */
    public function origins(int $customerId): array
    {
        if ($customerId <= 0 || !DatabaseSchema::tableExists($this->pdo, 'customer_source_addresses')) return [];
        $s = $this->pdo->prepare("SELECT DISTINCT a.source, t.name AS tenant_name, a.source_customer_number FROM customer_source_addresses a LEFT JOIN app_tenants t ON t.id = a.tenant_id
            WHERE a.customer_id = ? AND a.assignment_source = 'created' ORDER BY a.source DESC, t.name, a.source_customer_number LIMIT 5");
        $s->execute([$customerId]);
        $names = ['translogica' => 'Translogica', 'shippingnet' => 'Shipping.net'];
        return array_map(static fn(array $r): string => implode(' · ', array_filter([$names[$r['source']] ?? (string)$r['source'], (string)($r['tenant_name'] ?? ''), (string)($r['source_customer_number'] ?? '')])),
            $s->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array{required:bool,reason:string,match_open:bool} */
    public function status(int $customerId): array
    {
        $result = ['required' => false, 'reason' => '', 'match_open' => false];
        if ($customerId <= 0 || !$this->ready()) return $result;
        $s = $this->pdo->prepare('SELECT id, uid_number, source_review_reason, source_review_done_at, source_match_open FROM customers WHERE id = ?');
        $s->execute([$customerId]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) return $result;
        $required = $this->required([$row]);
        return ['required' => isset($required[$customerId]), 'reason' => trim((string)($row['source_review_reason'] ?? '')),
            'match_open' => (int)$row['source_match_open'] === 1 && $row['source_review_done_at'] === null];
    }

    /**
     * Gesperrte Unternehmen unter den angegebenen IDs.
     *
     * @param list<int> $customerIds
     * @return array<int,string> ID => Prüfgrund
     */
    public function blocked(array $customerIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $customerIds), static fn(int $id): bool => $id > 0)));
        if ($ids === [] || !$this->ready()) return [];
        $rows = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $s = $this->pdo->prepare('SELECT id, uid_number, source_review_reason, source_review_done_at FROM customers
                WHERE source_review_reason IS NOT NULL AND source_review_done_at IS NULL AND id IN ('.implode(',', array_fill(0, count($chunk), '?')).')');
            $s->execute($chunk);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) $rows[] = $row;
        }
        return $this->required($rows);
    }

    /** Hinweistext in der Angebots-Livesuche (vorhandenes Warnfeld). */
    public static function searchWarning(string $reason): string
    {
        return 'Prüfung erforderlich – für Angebote gesperrt'.($reason !== '' ? ' ('.$reason.')' : '');
    }

    /**
     * Kennzeichen in der Angebots-Livesuche (P4-2): ergänzt das vorhandene Warnfeld address_quality_warning, das die
     * Auswahlkarte bereits anzeigt. Nur für die Angebots-Suchendpunkte; andere Livesuchen bleiben unverändert.
     *
     * @param list<array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    public function decorateOfferSearch(array $items): array
    {
        $blocked = $this->blocked(array_map(static fn(array $item): int => (int)($item['id'] ?? 0), $items));
        if ($blocked === []) return $items;
        foreach ($items as &$item) {
            $id = (int)($item['id'] ?? 0);
            if (!isset($blocked[$id])) continue;
            $warning = self::searchWarning($blocked[$id]);
            $existing = trim((string)($item['address_quality_warning'] ?? ''));
            $item['address_quality_warning'] = $existing !== '' ? $warning.' · '.$existing : $warning;
        }
        unset($item);
        return $items;
    }

    /** Meldung beim Anlegen eines Angebots (Feldfehler am Unternehmen, P4-2). */
    public static function offerMessage(string $reason): string
    {
        return self::OFFER_MESSAGE_PREFIX.' Für dieses Unternehmen ist die Prüfung noch nicht abgeschlossen'.($reason !== '' ? ' ('.$reason.')' : '')
            .'. Bitte auf der Unternehmensseite die Daten prüfen und „Prüfung abgeschlossen“ setzen oder eine gültige UID eintragen. Ihre Eingaben bleiben erhalten.';
    }

    /** Sperre beim Anlegen eines Angebots; wirft OfferCreationTemplateException (Formular wird mit Eingaben erneut angezeigt). */
    public function assertOfferAllowed(int $customerId): void
    {
        if ($customerId <= 0 || !$this->ready()) return;
        $blocked = $this->blocked([$customerId]);
        if (isset($blocked[$customerId])) throw new OfferCreationTemplateException(self::offerMessage($blocked[$customerId]));
    }

    /**
     * „Prüfung abgeschlossen“ (P4-1): Recht „Kunden bearbeiten“ prüft die Route; protokolliert mit Benutzer und Zeit
     * (Spalten am Unternehmen, Änderungsprotokoll der gemeinsamen Verbindung und Audit-Log).
     */
    public function complete(int $customerId, int $actor): bool
    {
        if ($customerId <= 0 || $actor <= 0 || !$this->ready()) return false;
        $this->pdo->beginTransaction();
        try {
            $s = $this->pdo->prepare('SELECT id, source_review_reason, source_review_done_at, source_match_open FROM customers WHERE id = ? FOR UPDATE');
            $s->execute([$customerId]);
            $row = $s->fetch(PDO::FETCH_ASSOC);
            if (!$row || ($row['source_review_reason'] === null && (int)$row['source_match_open'] !== 1) || $row['source_review_done_at'] !== null) {
                $this->pdo->rollBack();
                return false;
            }
            $before = CustomerMasterAudit::snapshot($this->pdo, 'customer', $customerId);
            $this->pdo->prepare('UPDATE customers SET source_review_done_at = NOW(), source_review_done_by = ?, source_match_open = 0, updated_by = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$actor, $actor, $customerId]);
            CustomerMasterAudit::updated($this->pdo, 'customer', $customerId, $customerId, $actor, $before);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        \App\Core\Audit::log('customer.source_review_completed', $actor, 'customer', (string)$customerId, ['reason' => (string)($row['source_review_reason'] ?? ''), 'match_open' => (int)$row['source_match_open'] === 1]);
        return true;
    }

    /**
     * @param list<array<string,mixed>> $rows Unternehmen mit offenem Prüfgrund
     * @return array<int,string>
     */
    private function required(array $rows): array
    {
        $open = array_values(array_filter($rows, static fn(array $r): bool => trim((string)($r['source_review_reason'] ?? '')) !== '' && ($r['source_review_done_at'] ?? null) === null));
        if ($open === []) return [];
        $valid = $this->validUids(array_map(static fn(array $r): string => TranslogicaSyncComparison::uid((string)($r['uid_number'] ?? '')), $open));
        $result = [];
        foreach ($open as $row) {
            $uid = TranslogicaSyncComparison::uid((string)($row['uid_number'] ?? ''));
            if ($uid !== '' && isset($valid[$uid])) continue;
            $result[(int)$row['id']] = trim((string)$row['source_review_reason']);
        }
        return $result;
    }

    /**
     * UIDs, deren letzte erfolgreiche VIES-Prüfung gültig war.
     *
     * @param list<string> $uids normalisiert
     * @return array<string,true>
     */
    private function validUids(array $uids): array
    {
        $uids = array_values(array_unique(array_filter($uids, static fn(string $u): bool => $u !== '')));
        if ($uids === [] || !DatabaseSchema::tableExists($this->pdo, 'customer_vat_checks')) return [];
        $valid = [];
        foreach (array_chunk($uids, 500) as $chunk) {
            $s = $this->pdo->prepare('SELECT v.uid_checked, v.is_valid FROM customer_vat_checks v
                JOIN (SELECT uid_checked, MAX(id) AS id FROM customer_vat_checks WHERE check_ok = 1 AND uid_checked IN ('.implode(',', array_fill(0, count($chunk), '?')).') GROUP BY uid_checked) m ON m.id = v.id');
            $s->execute($chunk);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if ((int)$row['is_valid'] === 1) $valid[TranslogicaSyncComparison::uid((string)$row['uid_checked'])] = true;
            }
        }
        return $valid;
    }
}
