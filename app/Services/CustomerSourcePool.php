<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Adresspool „Systemadressen“/„Systemansprechpartner“ (Konzept _docs/adresspool-konzept.md, Nutzerauftrag 21.11.2026).
 *
 * Spiegelt die Translogica-Adressen und -Ansprechpartner und ordnet sie WeConnect-Unternehmen zu. Schreibt ausschließlich
 * in die Pooltabellen (Migration 530); Unternehmen, Adressen, Ansprechpartner und customer_external_ids bleiben unverändert.
 *
 * Zuordnung je Pooladresse (Entscheidungen 13, 17):
 * 1. manuelle Zuordnung bleibt,
 * 2. vorhandene TL-Verknüpfung (customer_external_ids, gleiche TL-Adress-ID, eigener Mandant bevorzugt),
 * 3. gleiche UID bei genau einem Unternehmen,
 * sonst keine Zuordnung: „new“ (UID unbekannt, Neuanlage folgt in Paket 4), „no_uid“ (Prüfung erforderlich) oder
 * „ambiguous“ (UID bei mehreren Unternehmen). Über TL-/SN-Nummern wird nie automatisch zugeordnet.
 * Danach verknüpft CustomerSourceLinks::autoLink() eindeutig gleiche Adressen bzw. E-Mail-Adressen (Paket 3).
 */
final class CustomerSourcePool
{
    public const SOURCE_TL = 'translogica';
    /** Shipping.net (Paket 2, Nutzerentscheidungen 23.11.2026): automatisch je neuer Datei, Mandant aus der SN-Einstellung, nur Umsatz seit 2022. */
    public const SOURCE_SN = 'shippingnet';
    public const SOURCES = [self::SOURCE_TL, self::SOURCE_SN];
    private const LOCK = 'wc_customer_source_pool';
    private const TZ = 'Europe/Vienna';
    private const BATCH = 300;
    private const START_HOUR = 0;
    private const START_MINUTE = 30;
    private const RETRY_MINUTES = 15;
    private const STALE_MINUTES = 30;

    public function __construct(private readonly PDO $pdo) {}

    public function ready(): bool
    {
        return DatabaseSchema::tableExists($this->pdo, 'customer_source_addresses')
            && DatabaseSchema::tableExists($this->pdo, 'customer_source_contacts')
            && DatabaseSchema::tableExists($this->pdo, 'customer_source_pool_runs')
            && DatabaseSchema::tableExists($this->pdo, 'translogica_company_tenants');
    }

    /**
     * Täglich ab 0:30 Uhr einmal (vor dem Umsatzlauf ab 1:00 Uhr, damit dessen Neuzuordnung die Poolzuordnung nutzt);
     * der erste Lauf sofort. Nach einem Fehler frühestens nach 15 Minuten erneut.
     *
     * @param callable():TranslogicaPoolSource $sourceFactory
     */
    public function runIfDue(callable $sourceFactory, ?DateTimeImmutable $now = null): array
    {
        if (!$this->ready()) return ['status' => 'idle', 'reason' => 'not_ready'];
        $now ??= new DateTimeImmutable('now', new DateTimeZone(self::TZ));
        if ((int)$this->pdo->query("SELECT GET_LOCK('".self::LOCK."', 0)")->fetchColumn() !== 1) return ['status' => 'busy'];
        try {
            $stale = $now->modify('-'.self::STALE_MINUTES.' minutes')->format('Y-m-d H:i:s');
            $this->pdo->prepare("UPDATE customer_source_pool_runs SET status = 'failed', finished_at = ?, error_message = 'Abgebrochen: keine Rückmeldung.' WHERE status = 'running' AND started_at < ?")
                ->execute([$now->format('Y-m-d H:i:s'), $stale]);
            if (!$this->due($now)) return ['status' => 'idle'];
            return $this->run($sourceFactory, $now);
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('".self::LOCK."')");
        }
    }

    private function due(DateTimeImmutable $now): bool
    {
        $s = $this->pdo->prepare("SELECT status, started_at FROM customer_source_pool_runs WHERE source = ? ORDER BY id DESC LIMIT 1");
        $s->execute([self::SOURCE_TL]);
        $last = $s->fetch(PDO::FETCH_ASSOC);
        if (!$last) return true;
        if ($last['status'] === 'running') return false;
        $lastAt = new DateTimeImmutable((string)$last['started_at'], new DateTimeZone(self::TZ));
        if ($last['status'] === 'failed' && $lastAt > $now->modify('-'.self::RETRY_MINUTES.' minutes')) return false;
        $today = $now->setTime(self::START_HOUR, self::START_MINUTE);
        if ($now < $today) return false;
        $s = $this->pdo->prepare("SELECT COUNT(*) FROM customer_source_pool_runs WHERE source = ? AND status = 'done' AND started_at >= ?");
        // Jeder erfolgreiche Lauf des Kalendertags zählt (auch ein Erstlauf vor 0:30).
        $s->execute([self::SOURCE_TL, $now->format('Y-m-d').' 00:00:00']);
        return (int)$s->fetchColumn() === 0;
    }

    /** @param callable():TranslogicaPoolSource $sourceFactory */
    private function run(callable $sourceFactory, DateTimeImmutable $now): array
    {
        $at = $now->format('Y-m-d H:i:s');
        $this->pdo->prepare("INSERT INTO customer_source_pool_runs (source, status, started_at) VALUES (?, 'running', ?)")->execute([self::SOURCE_TL, $at]);
        $runId = (int)(method_exists($this->pdo, 'lastInsertIdForTable') ? $this->pdo->lastInsertIdForTable('customer_source_pool_runs') : $this->pdo->lastInsertId());
        try {
            $source = $sourceFactory();
            $addresses = $source->addresses();
            $contacts = $source->contacts();
            $counts = $this->withoutAudit(fn(): array => $this->sync($addresses, $contacts, $now));
            $this->pdo->prepare("UPDATE customer_source_pool_runs SET status = 'done', finished_at = ?, counts_json = ? WHERE id = ?")
                ->execute([(new DateTimeImmutable('now', new DateTimeZone(self::TZ)))->format('Y-m-d H:i:s'), json_encode($counts, JSON_UNESCAPED_UNICODE), $runId]);
            return ['status' => 'done', 'run' => $runId] + $counts;
        } catch (Throwable $e) {
            $this->pdo->prepare("UPDATE customer_source_pool_runs SET status = 'failed', finished_at = ?, error_message = ? WHERE id = ?")
                ->execute([(new DateTimeImmutable('now', new DateTimeZone(self::TZ)))->format('Y-m-d H:i:s'), mb_substr($e->getMessage(), 0, 500), $runId]);
            return ['status' => 'failed', 'run' => $runId, 'error' => mb_substr($e->getMessage(), 0, 300)];
        }
    }

    /**
     * Shipping.net: übernimmt die älteste ausreichend alte CSV-Datei des Eingangs in den Pool und archiviert sie
     * (success/ bzw. error/). Ohne festgelegten Mandanten (Einstellung) oder ohne Datei: nichts zu tun.
     */
    public function runShippingnet(ShippingnetPoolSource $source, ?DateTimeImmutable $now = null): array
    {
        if (!$this->ready()) return ['status' => 'idle', 'reason' => 'not_ready'];
        $tenant = ShippingnetAddressSettings::poolTenant($this->pdo);
        if ($tenant <= 0) return ['status' => 'idle', 'reason' => 'no_tenant'];
        $filename = $source->next();
        if ($filename === null) return ['status' => 'idle'];
        $now ??= new DateTimeImmutable('now', new DateTimeZone(self::TZ));
        if ((int)$this->pdo->query("SELECT GET_LOCK('".self::LOCK."', 0)")->fetchColumn() !== 1) return ['status' => 'busy'];
        try {
            $at = $now->format('Y-m-d H:i:s');
            $this->pdo->prepare("INSERT INTO customer_source_pool_runs (source, status, started_at) VALUES (?, 'running', ?)")->execute([self::SOURCE_SN, $at]);
            $runId = (int)(method_exists($this->pdo, 'lastInsertIdForTable') ? $this->pdo->lastInsertIdForTable('customer_source_pool_runs') : $this->pdo->lastInsertId());
            $finished = fn(): string => (new DateTimeImmutable('now', new DateTimeZone(self::TZ)))->format('Y-m-d H:i:s');
            try {
                $file = $source->read($filename);
                $config = ShippingnetAddressSettings::load($this->pdo);
                $counts = $this->withoutAudit(fn(): array => $this->syncShippingnet($file['records'], $tenant, $config['excluded_prefixes'], $now));
                $counts = ['file' => $filename, 'sha256' => $file['sha256'], 'tenant_id' => $tenant] + $counts;
                $this->pdo->prepare("UPDATE customer_source_pool_runs SET status = 'done', finished_at = ?, counts_json = ? WHERE id = ?")
                    ->execute([$finished(), json_encode($counts, JSON_UNESCAPED_UNICODE), $runId]);
            } catch (Throwable $e) {
                // Fehlerhafte Datei nach error/ verschieben, damit sie nicht jede Minute erneut gelesen wird; sie bleibt dort erhalten.
                $archived = '';
                try { $archived = $source->archive($filename, 'error', $runId); } catch (Throwable) {}
                $this->pdo->prepare("UPDATE customer_source_pool_runs SET status = 'failed', finished_at = ?, counts_json = ?, error_message = ? WHERE id = ?")
                    ->execute([$finished(), json_encode(['file' => $filename, 'archive' => basename($archived)], JSON_UNESCAPED_UNICODE), mb_substr($e->getMessage(), 0, 500), $runId]);
                return ['status' => 'failed', 'run' => $runId, 'file' => $filename, 'error' => mb_substr($e->getMessage(), 0, 300)];
            }
            // Erst nach dem gespeicherten Lauf archivieren; ein abgebrochenes Verschieben wiederholt nur das idempotente Spiegeln.
            $archive = $source->archive($filename, 'success', $runId);
            return ['status' => 'done', 'run' => $runId, 'archive' => basename($archive)] + $counts;
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('".self::LOCK."')");
        }
    }

    /**
     * Spiegelt eine vollständige Shipping.net-Adressdatei für einen Mandanten. Nur Zeilen mit HasSalesVolumeSince2022 = true
     * (Nutzerentscheidung 23.11.2026) sowie alle bereits verknüpften Adressen; ohne diese Spalte wird die Datei abgelehnt. Zuordnung wie bei Translogica: manuell →
     * vorhandene SN-Verknüpfung (customer_external_ids, SN-ID) → UID bei genau einem Unternehmen; nie über Nummern.
     * Shipping.net-Einträge dieses Mandanten, die in der Datei fehlen, erhalten missing_since.
     *
     * @param list<array<string,mixed>> $records Zeilen aus ShippingnetAddressCsv::rows()
     * @param list<string> $excludedPrefixes Ausschlusspräfixe der SN-Einstellungen (Name 1 bzw. interner Name)
     * @return array<string,int>
     */
    public function syncShippingnet(array $records, int $tenant, array $excludedPrefixes, DateTimeImmutable $now): array
    {
        if ($tenant <= 0) throw new \InvalidArgumentException('Mandant fehlt.');
        $column = ShippingnetAddressMatcher::SALES_VOLUME_COLUMN;
        $hasColumn = false;
        foreach ($records as $record) {
            if (!empty($record['data'])) { $hasColumn = array_key_exists($column, $record['data']); break; }
        }
        if (!$hasColumn) throw new \RuntimeException('Spalte '.$column.' fehlt; Datei wird nicht übernommen.');
        $at = $now->format('Y-m-d H:i:s');
        [$customerIds, $byUid] = $this->customers();
        $mappings = [];
        foreach ($this->pdo->query("SELECT customer_id, external_address_id, source_customer_number FROM customer_external_ids
            WHERE source = 'shippingnet' AND is_active = 1 AND customer_id IS NOT NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = trim((string)($row['external_address_id'] ?? ''));
            // Bestehende Verknüpfungen; ältere ohne SN-ID sind über die SN-Nummer angelegt worden.
            $key = $id !== '' ? $id : 'nr:'.trim((string)($row['source_customer_number'] ?? ''));
            if ($key !== 'nr:') $mappings[$key][] = ['tenant' => null, 'customer' => (int)$row['customer_id']];
        }
        $existing = [];
        $s = $this->pdo->prepare('SELECT source_address_id, content_hash, customer_id, assignment_source, source_changed_at FROM customer_source_addresses WHERE source = ? AND tenant_id = ?');
        $s->execute([self::SOURCE_SN, $tenant]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) $existing[(string)$row['source_address_id']] = $row;

        $counts = ['lines' => count($records), 'addresses' => 0, 'new_rows' => 0, 'changed' => 0, 'missing' => 0,
            'skipped_no_sales' => 0, 'skipped_excluded' => 0, 'linked_without_sales' => 0, 'skipped_invalid' => 0, 'skipped_duplicate' => 0,
            'assigned_manual' => 0, 'assigned_created' => 0, 'assigned_mapping' => 0, 'assigned_uid' => 0, 'unassigned_new' => 0, 'unassigned_no_uid' => 0, 'unassigned_ambiguous' => 0];
        $rows = [];
        $seen = [];
        foreach ($records as $record) {
            $data = is_array($record['data'] ?? null) ? $record['data'] : [];
            $id = trim((string)($data['ID'] ?? ''));
            if ($data === [] || $id === '' || str_starts_with((string)($record['error'] ?? ''), 'Zeile fehlerhaft')) { $counts['skipped_invalid']++; continue; }
            // Bereits verknüpfte SN-Adressen immer übernehmen, auch ohne Umsatz seit 2022 bzw. mit Ausschlusspräfix
            // (Nutzerentscheidung 23.11.2026: alle Verknüpfungen über Systemadressen abbilden).
            $linked = isset($mappings[$id]) || isset($mappings['nr:'.trim((string)($data['BusinessPartnerNumber'] ?? ''))]);
            $sales = strtolower(trim((string)($data[$column] ?? '')));
            if ($sales !== 'true' && !$linked) { $counts[$sales === 'false' ? 'skipped_no_sales' : 'skipped_invalid']++; continue; }
            if (self::excluded($data, $excludedPrefixes) && !$linked) { $counts['skipped_excluded']++; continue; }
            if ($sales !== 'true') $counts['linked_without_sales']++;
            if (isset($seen[$id])) { $counts['skipped_duplicate']++; continue; }
            $seen[$id] = true;
            $uidConflict = (string)($record['error'] ?? '') === 'Widersprüchliche UID-Spalten.';
            $mirror = self::shippingnetMirror($data, $uidConflict ? '' : (string)($data['_uid'] ?? ''));
            $hash = hash('sha256', (string)json_encode($mirror, JSON_UNESCAPED_UNICODE));
            $old = $existing[$id] ?? null;
            $number = (string)($mirror['source_customer_number'] ?? '');
            $candidateKey = isset($mappings[$id]) ? $id : 'nr:'.$number;
            [$customerId, $assignment, $note] = $this->assign($old, $tenant, $candidateKey, (string)$mirror['uid_key'], 0, $customerIds, $byUid, $mappings);
            $counts[$customerId !== null ? 'assigned_'.$assignment : 'unassigned_'.$assignment]++;
            if ($old === null) $counts['new_rows']++;
            elseif ((string)$old['content_hash'] !== $hash) $counts['changed']++;
            $changedAt = $old === null ? null : ((string)$old['content_hash'] !== $hash ? $at : $old['source_changed_at']);
            $rows[] = array_merge([self::SOURCE_SN, $tenant, $id], array_values($mirror), [$customerId, $assignment, $note, $hash, $changedAt, $at, $at, $at, $at]);
            $counts['addresses']++;
        }
        foreach (array_chunk($rows, self::BATCH) as $chunk) $this->upsertAddresses($chunk);
        $s = $this->pdo->prepare('UPDATE customer_source_addresses SET missing_since = ?, updated_at = ? WHERE source = ? AND tenant_id = ? AND seen_at < ? AND missing_since IS NULL');
        $s->execute([$at, $at, self::SOURCE_SN, $tenant, $at]);
        $counts['missing'] = $s->rowCount();
        $links = new CustomerSourceLinks($this->pdo);
        if ($links->ready()) $counts += $links->autoLink($now);
        return $counts;
    }

    /** @param list<string> $prefixes */
    private static function excluded(array $data, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            foreach (['AddressName1', 'InternalName'] as $key) {
                if ($prefix !== '' && str_starts_with(mb_strtoupper((string)($data[$key] ?? '')), mb_strtoupper($prefix))) return true;
            }
        }
        return false;
    }

    /** @return array<string,mixed> Reihenfolge = Spalten source_customer_number … payment_json (18 Werte), wie mirror() */
    private static function shippingnetMirror(array $data, string $uid): array
    {
        $uid = self::text($uid, 50);
        $terms = self::text($data['DebitorPaymentTerms'] ?? null, 255);
        return [
            'source_customer_number' => self::text($data['BusinessPartnerNumber'] ?? null, 100),
            'name1' => self::text($data['AddressName1'] ?? null, 255),
            'name2' => self::text($data['AddressName2'] ?? null, 255),
            'street' => self::text($data['AddressLine1'] ?? null, 255),
            'zip' => self::text($data['AddressPostalCode'] ?? null, 20),
            'city' => self::text($data['AddressCity'] ?? null, 150),
            'country_code' => ($c = strtoupper((string)self::text($data['AddressCountryID'] ?? null, 2))) !== '' && preg_match('/^[A-Z]{2}$/', $c) ? $c : null,
            'uid_number' => $uid,
            'uid_key' => TranslogicaSyncComparison::uid((string)$uid),
            'match_code' => self::text($data['InternalName'] ?? null, 100),
            'allocation_type' => null,
            'is_fibu_address' => 0,
            'is_billed' => 0,
            'is_order_customer' => 0,
            'invoice_count' => 0,
            'last_invoice_date' => null,
            'order_count' => 0,
            'payment_json' => $terms !== null ? json_encode(['debitor_payment_terms' => $terms], JSON_UNESCAPED_UNICODE) : null,
        ];
    }

    /**
     * Spiegelt und ordnet zu. Öffentlich für Tests; im Betrieb über runIfDue().
     *
     * @param list<array<string,mixed>> $addresses Zeilen aus TranslogicaPoolSource::addresses()
     * @param list<array<string,mixed>> $contacts Zeilen aus TranslogicaPoolSource::contacts()
     * @return array<string,int>
     */
    public function sync(array $addresses, array $contacts, DateTimeImmutable $now): array
    {
        $at = $now->format('Y-m-d H:i:s');
        $tenants = [];
        foreach ($this->pdo->query('SELECT UPPER(cfg_company_id) AS c, tenant_id FROM translogica_company_tenants')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $tenants[(string)$row['c']] = (int)$row['tenant_id'];
        }
        [$customerIds, $byUid] = $this->customers();
        $mappings = $this->mappings();
        $existing = [];
        $s = $this->pdo->prepare('SELECT tenant_id, source_address_id, content_hash, customer_id, assignment_source, source_changed_at FROM customer_source_addresses WHERE source = ?');
        $s->execute([self::SOURCE_TL]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $existing[(int)$row['tenant_id'].'|'.(string)$row['source_address_id']] = $row;
        }

        $counts = ['addresses' => 0, 'new_rows' => 0, 'changed' => 0, 'missing' => 0, 'skipped_company' => 0,
            'assigned_manual' => 0, 'assigned_created' => 0, 'assigned_mapping' => 0, 'assigned_uid' => 0, 'unassigned_new' => 0, 'unassigned_no_uid' => 0, 'unassigned_ambiguous' => 0,
            'contacts' => 0, 'contacts_assigned' => 0, 'contacts_missing' => 0];
        $rows = [];
        $addressCustomer = [];
        $seen = [];
        foreach ($addresses as $a) {
            $tenant = $tenants[strtoupper((string)($a['cfg_company_id'] ?? ''))] ?? 0;
            $addressId = TranslogicaSyncComparison::guid((string)($a['address_id'] ?? ''));
            if ($tenant <= 0 || $addressId === '') { $counts['skipped_company']++; continue; }
            $key = $tenant.'|'.$addressId;
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $mirror = self::mirror($a);
            $hash = hash('sha256', (string)json_encode($mirror, JSON_UNESCAPED_UNICODE));
            $old = $existing[$key] ?? null;
            [$customerId, $assignment, $note] = $this->assign($old, $tenant, $addressId, (string)$mirror['uid_key'], (int)($mirror['allocation_type'] ?? 0), $customerIds, $byUid, $mappings);
            $counts[$customerId !== null ? 'assigned_'.$assignment : 'unassigned_'.$assignment]++;
            if ($old === null) $counts['new_rows']++;
            elseif ((string)$old['content_hash'] !== $hash) $counts['changed']++;
            $changedAt = $old === null ? null : ((string)$old['content_hash'] !== $hash ? $at : $old['source_changed_at']);
            $rows[] = array_merge([self::SOURCE_TL, $tenant, $addressId], array_values($mirror), [$customerId, $assignment, $note, $hash, $changedAt, $at, $at, $at, $at]);
            if ($customerId !== null && (!isset($addressCustomer[$addressId]) || $tenant < $addressCustomer[$addressId][0])) {
                $addressCustomer[$addressId] = [$tenant, $customerId];
            }
            $counts['addresses']++;
        }
        foreach (array_chunk($rows, self::BATCH) as $chunk) $this->upsertAddresses($chunk);
        $s = $this->pdo->prepare('UPDATE customer_source_addresses SET missing_since = ?, updated_at = ? WHERE source = ? AND seen_at < ? AND missing_since IS NULL');
        $s->execute([$at, $at, self::SOURCE_TL, $at]);
        $counts['missing'] = $s->rowCount();

        $contactRows = [];
        $seenContacts = [];
        foreach ($contacts as $c) {
            $contactId = TranslogicaSyncComparison::guid((string)($c['contact_id'] ?? ''));
            $addressId = TranslogicaSyncComparison::guid((string)($c['address_id'] ?? ''));
            if ($contactId === '' || $addressId === '' || isset($seenContacts[$contactId])) continue;
            $seenContacts[$contactId] = true;
            $mirror = self::contactMirror($c);
            $hash = hash('sha256', (string)json_encode($mirror, JSON_UNESCAPED_UNICODE));
            $customerId = $addressCustomer[$addressId][1] ?? null;
            if ($customerId !== null) $counts['contacts_assigned']++;
            $contactRows[] = array_merge([self::SOURCE_TL, $contactId, $addressId, $customerId], array_values($mirror), [$hash, $at, $at, $at, $at]);
            $counts['contacts']++;
        }
        foreach (array_chunk($contactRows, self::BATCH) as $chunk) $this->upsertContacts($chunk);
        $s = $this->pdo->prepare('UPDATE customer_source_contacts SET missing_since = ?, updated_at = ? WHERE source = ? AND seen_at < ? AND missing_since IS NULL');
        $s->execute([$at, $at, self::SOURCE_TL, $at]);
        $counts['contacts_missing'] = $s->rowCount();
        // Automatische Verknüpfung mit Hauptadresse/Adresse bzw. Ansprechpartner (Paket 3, P3-3/P3-3b; ab Migration 532).
        $links = new CustomerSourceLinks($this->pdo);
        if ($links->ready()) $counts += $links->autoLink($now);
        return $counts;
    }

    /**
     * @param array<int,true> $customerIds
     * @param array<string,list<int>> $byUid
     * @param array<string,list<array{tenant:?int,customer:int}>> $mappings
     * @return array{0:?int,1:string,2:?string}
     */
    private function assign(?array $old, int $tenant, string $addressId, string $uidKey, int $allocation, array $customerIds, array $byUid, array $mappings): array
    {
        // Manuelle Zuordnung und aus dem Pool angelegte Unternehmen (Paket 4a, auch ohne UID) bleiben bestehen.
        if ($old !== null && in_array($old['assignment_source'], ['manual', 'created'], true) && $old['customer_id'] !== null && isset($customerIds[(int)$old['customer_id']])) {
            return [(int)$old['customer_id'], (string)$old['assignment_source'], null];
        }
        $candidates = $mappings[$addressId] ?? [];
        usort($candidates, static fn(array $a, array $b): int => (int)($b['tenant'] === $tenant) <=> (int)($a['tenant'] === $tenant));
        foreach ($candidates as $candidate) {
            if (isset($customerIds[$candidate['customer']])) return [$candidate['customer'], 'mapping', null];
        }
        if ($uidKey === '' || $allocation === 2) return [null, 'no_uid', 'Ohne UID – Prüfung erforderlich'];
        $matches = $byUid[$uidKey] ?? [];
        if (count($matches) === 1) return [$matches[0], 'uid', null];
        if (count($matches) > 1) return [null, 'ambiguous', 'UID bei mehreren Unternehmen: '.implode(', ', array_slice($matches, 0, 10))];
        return [null, 'new', 'UID in WeConnect unbekannt'];
    }

    /** @return array{0:array<int,true>,1:array<string,list<int>>} */
    private function customers(): array
    {
        $ids = [];
        $byUid = [];
        foreach ($this->pdo->query('SELECT id, uid_number FROM customers')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int)$row['id'];
            $ids[$id] = true;
            $uid = TranslogicaSyncComparison::uid((string)($row['uid_number'] ?? ''));
            if ($uid !== '') $byUid[$uid][] = $id;
        }
        return [$ids, $byUid];
    }

    /** @return array<string,list<array{tenant:?int,customer:int}>> */
    private function mappings(): array
    {
        $hasTenant = DatabaseSchema::hasColumn($this->pdo, 'customer_external_ids', 'tenant_id');
        $result = [];
        $sql = 'SELECT '.($hasTenant ? 'tenant_id' : 'NULL AS tenant_id').", customer_id, external_address_id FROM customer_external_ids
            WHERE source = 'translogica' AND is_active = 1 AND customer_id IS NOT NULL AND external_address_id IS NOT NULL AND external_address_id <> '' ORDER BY id";
        foreach ($this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[TranslogicaSyncComparison::guid((string)$row['external_address_id'])][] = ['tenant' => $row['tenant_id'] === null ? null : (int)$row['tenant_id'], 'customer' => (int)$row['customer_id']];
        }
        return $result;
    }

    /** @return array<string,mixed> Reihenfolge = Spalten name1 … payment_json (18 Werte) */
    private static function mirror(array $a): array
    {
        $uid = self::text($a['uid'] ?? null, 50);
        $payment = null;
        if (($a['pay_title'] ?? null) !== null || ($a['pay_net_days'] ?? null) !== null) {
            $payment = json_encode(array_intersect_key($a, array_flip(['pay_title', 'pay_net_days', 'pay_net_months', 'pay_end_of_month', 'pay_days_after_month',
                'pay_d1_days', 'pay_d1_rate', 'pay_d2_days', 'pay_d2_rate', 'pay_immediately'])), JSON_UNESCAPED_UNICODE);
        }
        $lastInvoice = self::text($a['last_invoice'] ?? null, 10);
        return [
            'source_customer_number' => self::text($a['tl_no'] ?? null, 100),
            'name1' => self::text($a['name1'] ?? null, 255),
            'name2' => self::text($a['name2'] ?? null, 255),
            'street' => self::text($a['street'] ?? null, 255),
            'zip' => self::text($a['zip'] ?? null, 20),
            'city' => self::text($a['city'] ?? null, 150),
            'country_code' => ($c = strtoupper((string)self::text($a['country'] ?? null, 2))) !== '' ? $c : null,
            'uid_number' => $uid,
            'uid_key' => TranslogicaSyncComparison::uid((string)$uid),
            'match_code' => self::text($a['match_code'] ?? null, 100),
            'allocation_type' => isset($a['allocation_type']) && $a['allocation_type'] !== null ? (int)$a['allocation_type'] : null,
            'is_fibu_address' => (int)!((int)($a['fibu_locked'] ?? 1)),
            'is_billed' => (int)((int)($a['invoices'] ?? 0) > 0),
            'is_order_customer' => (int)((int)($a['orders'] ?? 0) > 0),
            'invoice_count' => max(0, (int)($a['invoices'] ?? 0)),
            'last_invoice_date' => $lastInvoice !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $lastInvoice) ? $lastInvoice : null,
            'order_count' => max(0, (int)($a['orders'] ?? 0)),
            'payment_json' => $payment,
        ];
    }

    /** @return array<string,mixed> Reihenfolge = Spalten salutation … flags_json (11 Werte) */
    private static function contactMirror(array $c): array
    {
        $flags = [];
        foreach (['is_primary', 'is_invoice_contact', 'is_dunning_contact', 'is_cmr_contact', 'is_payment_advice_contact'] as $flag) {
            if ((int)($c[$flag] ?? 0) === 1) $flags[] = $flag;
        }
        return [
            'salutation' => self::text($c['salutation'] ?? null, 50),
            'title' => self::text($c['title'] ?? null, 100),
            'first_name' => self::text($c['first_name'] ?? null, 150),
            'last_name' => self::text($c['last_name'] ?? null, 150),
            'email' => self::text($c['email'] ?? null, 255),
            'phone' => self::text($c['phone'] ?? null, 100),
            'mobile' => self::text($c['mobile'] ?? null, 100),
            'phone_private' => self::text($c['phone_private'] ?? null, 100),
            'responsible_for' => self::text($c['responsible_for'] ?? null, 255),
            'language_culture' => self::text($c['language_culture'] ?? null, 20),
            'flags_json' => $flags === [] ? null : json_encode($flags),
        ];
    }

    private function upsertAddresses(array $rows): void
    {
        if ($rows === []) return;
        $columns = ['source', 'tenant_id', 'source_address_id', 'source_customer_number', 'name1', 'name2', 'street', 'zip', 'city', 'country_code', 'uid_number', 'uid_key',
            'match_code', 'allocation_type', 'is_fibu_address', 'is_billed', 'is_order_customer', 'invoice_count', 'last_invoice_date', 'order_count', 'payment_json',
            'customer_id', 'assignment_source', 'assignment_note', 'content_hash', 'source_changed_at', 'first_seen_at', 'seen_at', 'created_at', 'updated_at'];
        $update = array_diff($columns, ['source', 'tenant_id', 'source_address_id', 'first_seen_at', 'created_at']);
        $sql = 'INSERT INTO customer_source_addresses ('.implode(', ', $columns).') VALUES '
            .implode(', ', array_fill(0, count($rows), '('.implode(', ', array_fill(0, count($columns), '?')).')'))
            .' ON DUPLICATE KEY UPDATE '.implode(', ', array_map(static fn(string $c): string => $c.' = VALUES('.$c.')', $update)).', missing_since = NULL';
        $params = [];
        foreach ($rows as $row) {
            if (count($row) !== count($columns)) throw new \LogicException('Spaltenzahl Pooladresse stimmt nicht.');
            foreach (array_values($row) as $value) $params[] = $value;
        }
        $this->pdo->prepare($sql)->execute($params);
    }

    private function upsertContacts(array $rows): void
    {
        if ($rows === []) return;
        $columns = ['source', 'source_contact_id', 'source_address_id', 'customer_id', 'salutation', 'title', 'first_name', 'last_name', 'email', 'phone', 'mobile',
            'phone_private', 'responsible_for', 'language_culture', 'flags_json', 'content_hash', 'first_seen_at', 'seen_at', 'created_at', 'updated_at'];
        $update = array_diff($columns, ['source', 'source_contact_id', 'first_seen_at', 'created_at']);
        // Geänderte Quellwerte: source_changed_at nur setzen, wenn sich der Inhalts-Hash ändert (Zuweisung vor content_hash).
        $sql = 'INSERT INTO customer_source_contacts ('.implode(', ', $columns).') VALUES '
            .implode(', ', array_fill(0, count($rows), '('.implode(', ', array_fill(0, count($columns), '?')).')'))
            .' ON DUPLICATE KEY UPDATE source_changed_at = IF(content_hash <> VALUES(content_hash), VALUES(seen_at), source_changed_at), '
            .implode(', ', array_map(static fn(string $c): string => $c.' = VALUES('.$c.')', $update)).', missing_since = NULL';
        $params = [];
        foreach ($rows as $row) {
            if (count($row) !== count($columns)) throw new \LogicException('Spaltenzahl Pool-Ansprechpartner stimmt nicht.');
            foreach ($row as $value) $params[] = $value;
        }
        $this->pdo->prepare($sql)->execute($params);
    }

    private function withoutAudit(callable $callback): mixed
    {
        return method_exists($this->pdo, 'withoutAudit') ? $this->pdo->withoutAudit(static fn() => $callback()) : $callback();
    }

    private static function text(mixed $value, int $max): ?string
    {
        if ($value === null) return null;
        $text = trim((string)preg_replace('/\s+/u', ' ', (string)$value));
        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
