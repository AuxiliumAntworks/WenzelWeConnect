<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use DateTimeImmutable;
use PDO;

/**
 * Systemadressen/-ansprechpartner im Unternehmen (Konzept _docs/adresspool-konzept.md, Designfreigabe Paket 3 vom 23.11.2026).
 *
 * - Anzeige je Unternehmen mit Rolle, Umsatz (nur mit revenue.view), Status und Aktionen.
 * - Automatische Verknüpfung im täglichen Pool-Lauf (P3-3, P3-3b): Pooladresse mit der UID des Unternehmens und gleicher
 *   Adresse (Schreibweise ausgeglichen) → Hauptadresse bzw. eindeutige Adresse; Pool-Ansprechpartner mit gleicher E-Mail bei
 *   genau einem Ansprechpartner des Unternehmens. Es wird nur verknüpft; Stammdaten bleiben unverändert.
 * - „Übernehmen“ (P3-2/P3-4) befüllt das bestehende Formular vor; die Verknüpfung entsteht erst beim Speichern.
 * - „Zuordnen“ verknüpft manuell; eine manuelle Entscheidung (auch „keine Zuordnung“) überschreibt der Lauf nicht.
 */
final class CustomerSourceLinks
{
    public const SOURCE_TL = CustomerSourcePool::SOURCE_TL;
    public const SOURCE_SN = CustomerSourcePool::SOURCE_SN;
    /** Quellen der Systemadressen (Paket 2: Translogica und Shipping.net); Systemansprechpartner nur aus Translogica. */
    private const ADDRESS_SOURCES = "('translogica','shippingnet')";
    public const SOURCE_LABELS = [self::SOURCE_TL => 'Translogica', self::SOURCE_SN => 'Shipping.net'];
    public const PAGE = 10;
    private const REVENUE_SINCE = '2022-01-01';
    private const CHUNK = 500;

    public function __construct(private readonly PDO $pdo) {}

    public function ready(): bool
    {
        return DatabaseSchema::tableExists($this->pdo, 'customer_source_addresses')
            && DatabaseSchema::hasColumn($this->pdo, 'customer_source_addresses', 'link_target')
            && DatabaseSchema::hasColumn($this->pdo, 'customer_source_contacts', 'link_source');
    }

    /** Sichtbare Mandanten: null = alle (aktiver globaler Sysadmin), sonst Liste (gleiche Regel wie die TL-Abweichungen). */
    public function visibleTenants(int $actor): ?array
    {
        return (new TranslogicaContactDifferences($this->pdo))->visibleTenants($actor);
    }

    // ---------------------------------------------------------------- automatische Verknüpfung (Pool-Lauf)

    /** @return array{links_removed:int,links_mapping:int,links_mapping_removed:int,links_auto:int,contact_links_removed:int,contact_links_auto:int} */
    public function autoLink(DateTimeImmutable $now): array
    {
        $at = $now->format('Y-m-d H:i:s');
        $result = ['links_removed' => 0, 'links_auto' => 0, 'contact_links_removed' => 0, 'contact_links_auto' => 0];

        // Ungültig gewordene Verknüpfungen lösen (Adresse gelöscht, anderes Unternehmen, Pooleintrag ohne Unternehmen).
        $s = $this->pdo->prepare("UPDATE customer_source_addresses csa LEFT JOIN customer_addresses ca ON ca.id = csa.customer_address_id
            SET csa.link_target = NULL, csa.customer_address_id = NULL, csa.link_source = NULL, csa.linked_hash = NULL, csa.linked_at = NULL, csa.linked_by = NULL, csa.updated_at = ?
            WHERE csa.source IN ".self::ADDRESS_SOURCES." AND csa.link_target IS NOT NULL
              AND (csa.customer_id IS NULL OR (csa.link_target = 'address' AND (ca.id IS NULL OR ca.customer_id <> csa.customer_id)))");
        $s->execute([$at]);
        $result['links_removed'] = $s->rowCount();

        // Bestehende Verknüpfungen (customer_external_ids) abbilden (Nutzerentscheidung 23.11.2026, Paket 2):
        // Rang manuell > Verknüpfung > automatisch (UID + gleiche Adresse).
        $result += $this->linkFromMappings($at);

        $s = $this->pdo->prepare("SELECT id, customer_id, uid_key, street, zip, city, country_code, content_hash FROM customer_source_addresses
            WHERE source IN ".self::ADDRESS_SOURCES." AND customer_id IS NOT NULL AND link_source IS NULL AND link_target IS NULL AND missing_since IS NULL AND uid_key IS NOT NULL AND uid_key <> ''");
        $s->execute();
        $candidates = $s->fetchAll(PDO::FETCH_ASSOC);
        $customerIds = array_values(array_unique(array_map(static fn(array $r): int => (int)$r['customer_id'], $candidates)));
        [$customers, $addresses] = $this->targets($customerIds);
        $update = $this->pdo->prepare("UPDATE customer_source_addresses SET link_target = ?, customer_address_id = ?, link_source = 'auto', linked_hash = ?, linked_at = ?, linked_by = NULL, updated_at = ?
            WHERE id = ? AND link_source IS NULL AND link_target IS NULL");
        foreach ($candidates as $row) {
            $customer = $customers[(int)$row['customer_id']] ?? null;
            if ($customer === null || TranslogicaSyncComparison::uid((string)($customer['uid_number'] ?? '')) !== (string)$row['uid_key']) continue;
            if (self::sameAddress($row, $customer)) {
                $update->execute(['main', null, $row['content_hash'], $at, $at, (int)$row['id']]);
                $result['links_auto'] += $update->rowCount();
                continue;
            }
            $matches = array_values(array_filter($addresses[(int)$row['customer_id']] ?? [], static fn(array $a): bool => self::sameAddress($row, $a)));
            if (count($matches) === 1) {
                $update->execute(['address', (int)$matches[0]['id'], $row['content_hash'], $at, $at, (int)$row['id']]);
                $result['links_auto'] += $update->rowCount();
            }
        }

        $contactColumns = DatabaseSchema::columns($this->pdo, 'customer_contacts');
        $s = $this->pdo->prepare("UPDATE customer_source_contacts csc LEFT JOIN customer_contacts cc ON cc.id = csc.customer_contact_id
            SET csc.customer_contact_id = NULL, csc.link_source = NULL, csc.linked_hash = NULL, csc.linked_at = NULL, csc.linked_by = NULL, csc.updated_at = ?
            WHERE csc.source = ? AND csc.customer_contact_id IS NOT NULL
              AND (csc.customer_id IS NULL OR cc.id IS NULL OR cc.customer_id <> csc.customer_id".(isset($contactColumns['status']) ? " OR cc.status = 'archived'" : '').')');
        $s->execute([$at, self::SOURCE_TL]);
        $result['contact_links_removed'] = $s->rowCount();

        $s = $this->pdo->prepare("SELECT id, customer_id, LOWER(TRIM(email)) AS email, content_hash FROM customer_source_contacts
            WHERE source = ? AND customer_id IS NOT NULL AND customer_contact_id IS NULL AND link_source IS NULL AND missing_since IS NULL AND email IS NOT NULL AND email <> ''");
        $s->execute([self::SOURCE_TL]);
        $contactCandidates = $s->fetchAll(PDO::FETCH_ASSOC);
        $byEmail = $this->contactEmails(array_values(array_unique(array_map(static fn(array $r): int => (int)$r['customer_id'], $contactCandidates))), $contactColumns);
        $update = $this->pdo->prepare("UPDATE customer_source_contacts SET customer_contact_id = ?, link_source = 'auto', linked_hash = ?, linked_at = ?, linked_by = NULL, updated_at = ?
            WHERE id = ? AND customer_contact_id IS NULL AND link_source IS NULL");
        foreach ($contactCandidates as $row) {
            $ids = $byEmail[(int)$row['customer_id'].'|'.(string)$row['email']] ?? [];
            if (count($ids) !== 1) continue;
            $update->execute([array_key_first($ids), $row['content_hash'], $at, $at, (int)$row['id']]);
            $result['contact_links_auto'] += $update->rowCount();
        }
        return $result;
    }

    /**
     * Systemadresse = WeConnect-Adresse der bestehenden Verknüpfung (customer_external_ids, Translogica/Shipping.net):
     * Verknüpfung an einer Adresse des Unternehmens → diese Adresse, ohne Adresse → Hauptadresse. Gesucht über die Quell-ID;
     * ältere Verknüpfungen ohne Quell-ID über die Quellnummer, nur wenn genau eine Systemadresse des Unternehmens passt.
     * Manuelle Entscheidungen bleiben; verschwundene Verknüpfungen werden gelöst (danach greift wieder die automatische Regel).
     * Nur die Pooltabelle wird geändert.
     *
     * @return array{links_mapping:int,links_mapping_removed:int}
     */
    private function linkFromMappings(string $at): array
    {
        $result = ['links_mapping' => 0, 'links_mapping_removed' => 0];
        $hasTenant = DatabaseSchema::hasColumn($this->pdo, 'customer_external_ids', 'tenant_id');
        $byId = [];
        $byNumber = [];
        $s = $this->pdo->query('SELECT source, '.($hasTenant ? 'tenant_id' : 'NULL AS tenant_id').", customer_id, customer_address_id, external_address_id, source_customer_number
            FROM customer_external_ids WHERE source IN ".self::ADDRESS_SOURCES.' AND is_active = 1 AND customer_id IS NOT NULL ORDER BY id');
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $id = strtoupper(trim((string)($m['external_address_id'] ?? ''), " {}\t\n\r"));
            $entry = ['tenant' => $m['tenant_id'] === null ? null : (int)$m['tenant_id'], 'address' => $m['customer_address_id'] === null ? null : (int)$m['customer_address_id']];
            if ($id !== '') $byId[$m['source'].'|'.(int)$m['customer_id'].'|'.$id][] = $entry;
            elseif (($number = trim((string)($m['source_customer_number'] ?? ''))) !== '') $byNumber[$m['source'].'|'.(int)$m['customer_id'].'|'.$number][] = $entry;
        }
        $s = $this->pdo->query('SELECT id, source, tenant_id, source_address_id, source_customer_number, customer_id, link_target, customer_address_id, link_source, content_hash
            FROM customer_source_addresses WHERE source IN '.self::ADDRESS_SOURCES." AND customer_id IS NOT NULL AND missing_since IS NULL AND (link_source IS NULL OR link_source <> 'manual')");
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        $numberCount = [];
        foreach ($rows as $row) {
            $number = trim((string)($row['source_customer_number'] ?? ''));
            if ($number !== '') $numberCount[$row['source'].'|'.(int)$row['customer_id'].'|'.$number.'|'.(int)$row['tenant_id']] = ($numberCount[$row['source'].'|'.(int)$row['customer_id'].'|'.$number.'|'.(int)$row['tenant_id']] ?? 0) + 1;
        }
        $customers = [];
        foreach (array_chunk(array_values(array_unique(array_map(static fn(array $r): int => (int)$r['customer_id'], $rows))), self::CHUNK) as $chunk) {
            $s = $this->pdo->prepare('SELECT id, customer_id FROM customer_addresses WHERE customer_id IN ('.implode(',', array_fill(0, count($chunk), '?')).')');
            $s->execute($chunk);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $a) $customers[(int)$a['id']] = (int)$a['customer_id'];
        }
        $link = $this->pdo->prepare("UPDATE customer_source_addresses SET link_target = ?, customer_address_id = ?, link_source = 'mapping', linked_hash = ?, linked_at = ?, linked_by = NULL, updated_at = ?
            WHERE id = ? AND (link_source IS NULL OR link_source <> 'manual')");
        $unlink = $this->pdo->prepare("UPDATE customer_source_addresses SET link_target = NULL, customer_address_id = NULL, link_source = NULL, linked_hash = NULL, linked_at = NULL, linked_by = NULL, updated_at = ?
            WHERE id = ? AND link_source = 'mapping'");
        foreach ($rows as $row) {
            $customer = (int)$row['customer_id'];
            $candidates = $byId[$row['source'].'|'.$customer.'|'.strtoupper((string)$row['source_address_id'])] ?? [];
            if ($candidates === []) {
                $number = trim((string)($row['source_customer_number'] ?? ''));
                $key = $row['source'].'|'.$customer.'|'.$number;
                if ($number !== '' && isset($byNumber[$key]) && ($numberCount[$key.'|'.(int)$row['tenant_id']] ?? 0) === 1) $candidates = $byNumber[$key];
            }
            // Eigener Mandant zuerst, dann ohne Mandant, dann andere.
            usort($candidates, static fn(array $a, array $b): int => [(int)($a['tenant'] !== (int)$row['tenant_id']), (int)($a['tenant'] !== null)]
                <=> [(int)($b['tenant'] !== (int)$row['tenant_id']), (int)($b['tenant'] !== null)]);
            $mapping = $candidates[0] ?? null;
            if ($mapping === null) {
                if ($row['link_source'] === 'mapping') { $unlink->execute([$at, (int)$row['id']]); $result['links_mapping_removed'] += $unlink->rowCount(); }
                continue;
            }
            // Verknüpfung an einer Adresse, die (nicht mehr) zu diesem Unternehmen gehört: nicht abbilden.
            if ($mapping['address'] !== null && ($customers[$mapping['address']] ?? 0) !== $customer) {
                if ($row['link_source'] === 'mapping') { $unlink->execute([$at, (int)$row['id']]); $result['links_mapping_removed'] += $unlink->rowCount(); }
                continue;
            }
            $address = $mapping['address'];
            $target = $address !== null ? 'address' : 'main';
            if ($row['link_source'] === 'mapping' && $row['link_target'] === $target && (int)($row['customer_address_id'] ?? 0) === (int)($address ?? 0)) continue;
            $link->execute([$target, $address, $row['content_hash'], $at, $at, (int)$row['id']]);
            $result['links_mapping'] += $link->rowCount();
        }
        return $result;
    }

    /**
     * @param list<int> $customerIds
     * @return array{0:array<int,array<string,mixed>>,1:array<int,list<array<string,mixed>>>}
     */
    private function targets(array $customerIds): array
    {
        $customers = [];
        $addresses = [];
        $active = DatabaseSchema::hasColumn($this->pdo, 'customer_addresses', 'is_active') ? ' AND COALESCE(is_active,1)=1' : '';
        foreach (array_chunk($customerIds, self::CHUNK) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $s = $this->pdo->prepare("SELECT id, uid_number, street, zip, city, country_code FROM customers WHERE id IN ($in)");
            $s->execute($chunk);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) $customers[(int)$row['id']] = $row;
            $s = $this->pdo->prepare("SELECT id, customer_id, street, zip, city, country_code FROM customer_addresses WHERE customer_id IN ($in)".$active);
            $s->execute($chunk);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) $addresses[(int)$row['customer_id']][] = $row;
        }
        return [$customers, $addresses];
    }

    /**
     * @param list<int> $customerIds
     * @param array<string,mixed> $columns Spalten nach DatabaseSchema::columns() (Name => Definition)
     * @return array<string,array<int,true>> "Kunde|E-Mail" => Ansprechpartner-IDs
     */
    private function contactEmails(array $customerIds, array $columns): array
    {
        $result = [];
        $hasSecond = isset($columns['email_2']);
        $status = isset($columns['status']) ? " AND COALESCE(status,'active') <> 'archived'" : '';
        foreach (array_chunk($customerIds, self::CHUNK) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $s = $this->pdo->prepare('SELECT id, customer_id, email'.($hasSecond ? ', email_2' : '')." FROM customer_contacts WHERE customer_id IN ($in)".$status);
            $s->execute($chunk);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
                foreach ([$row['email'] ?? '', $row['email_2'] ?? ''] as $email) {
                    $email = mb_strtolower(trim((string)$email), 'UTF-8');
                    if ($email !== '') $result[(int)$row['customer_id'].'|'.$email][(int)$row['id']] = true;
                }
            }
        }
        return $result;
    }

    /** Gleiche Adresse: Straße per Schreibvergleich, gleicher Ort (PLZ bzw. Ort), gleiches Land, falls beide gesetzt. */
    public static function sameAddress(array $a, array $b): bool
    {
        $countryA = strtoupper(trim((string)($a['country_code'] ?? '')));
        $countryB = strtoupper(trim((string)($b['country_code'] ?? '')));
        return trim((string)($a['street'] ?? '')) !== '' && TranslogicaViesMatch::keysEqual((string)$a['street'], (string)($b['street'] ?? ''))
            && TranslogicaViesMatch::samePlace($a, $b) && ($countryA === '' || $countryB === '' || $countryA === $countryB);
    }

    // ---------------------------------------------------------------- Anzeige im Unternehmen

    /**
     * @param array<string,mixed> $customer Datensatz aus customers (Hauptadresse)
     * @param list<array<string,mixed>> $addresses Adressen des Unternehmens (customer_addresses)
     * @param list<int>|null $tenants
     * @return array{rows:list<array<string,mixed>>,total:int,linked:int,hints:int,updated_at:?string,revenue:bool}
     */
    public function addressesFor(int $customerId, array $customer, array $addresses, ?array $tenants, bool $withRevenue, bool $all): array
    {
        $empty = ['rows' => [], 'total' => 0, 'linked' => 0, 'hints' => 0, 'updated_at' => null, 'revenue' => $withRevenue, 'tl_main_differs' => []];
        if ($customerId <= 0 || $tenants === [] || !$this->ready()) return $empty;
        [$where, $params] = self::tenantFilter('csa.tenant_id', $tenants);
        $s = $this->pdo->prepare('SELECT csa.*, t.name AS tenant_name FROM customer_source_addresses csa LEFT JOIN app_tenants t ON t.id = csa.tenant_id
            WHERE csa.customer_id = ? AND csa.source IN '.self::ADDRESS_SOURCES.$where);
        $s->execute([$customerId, ...$params]);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) return $empty;

        $revenue = $this->revenue(array_values(array_filter($rows, static fn(array $r): bool => $r['source'] === self::SOURCE_TL)));
        $mainIds = self::mainAddresses($rows);
        $byId = [];
        foreach ($addresses as $address) $byId[(int)$address['id']] = $address;
        $typeLabels = CustomerAddressService::typeLabels();
        $linked = 0;
        $hints = 0;
        foreach ($rows as &$row) {
            // Umsätze liegen nur für Translogica vor (Shipping.net: keine Umsatzdaten in revenue_facts).
            $key = (int)$row['tenant_id'].'|'.strtoupper((string)$row['source_address_id']);
            $isTl = $row['source'] === self::SOURCE_TL;
            $row['revenue_eur'] = $isTl ? ($revenue[$key]['revenue'] ?? 0.0) : 0.0;
            $row['revenue_orders'] = $isTl ? ($revenue[$key]['orders'] ?? 0) : 0;
            $row['source_label'] = self::SOURCE_LABELS[$row['source']] ?? (string)$row['source'];
            $row['is_main'] = isset($mainIds[(int)$row['id']]);
            $row['roles'] = self::roles($row);
            $row += self::addressStatus($row, $customer, $byId, $typeLabels);
            if (in_array($row['status'], ['linked', 'changed', 'differs'], true) && $row['link_target'] !== null) $linked++;
            if (in_array($row['status'], ['changed', 'differs'], true)) $hints++;
        }
        unset($row);
        // Hauptadresse zuerst, dann Umsatz (ohne Umsatzrecht: Rechnungen und Aufträge), dann Name (P3-6).
        usort($rows, static function (array $a, array $b) use ($withRevenue): int {
            return [(int)!$a['is_main'], (int)($a['missing_since'] !== null),
                    $withRevenue ? -(float)$a['revenue_eur'] : -((int)$a['invoice_count'] + (int)$a['order_count']), mb_strtolower((string)$a['name1'], 'UTF-8')]
                <=> [(int)!$b['is_main'], (int)($b['missing_since'] !== null),
                    $withRevenue ? -(float)$b['revenue_eur'] : -((int)$b['invoice_count'] + (int)$b['order_count']), mb_strtolower((string)$b['name1'], 'UTF-8')];
        });
        // Hinweis „Hauptadresse weicht von Translogica ab“ (Entscheidungen 9/16/23, Paket 4b): TL-Hauptadresse je Mandant und
        // TL-Nummer, Schreibweise ausgeglichen wie die VIES-Regel; über alle Zeilen, nicht nur die angezeigten.
        $tlMainDiffers = array_values(array_filter($rows, static fn(array $r): bool => $r['source'] === self::SOURCE_TL && $r['is_main']
            && $r['missing_since'] === null && !self::sameAddress($r, $customer)));
        return ['rows' => $all ? $rows : array_slice($rows, 0, self::PAGE), 'total' => count($rows), 'linked' => $linked, 'hints' => $hints,
            'updated_at' => $this->lastRun(), 'revenue' => $withRevenue, 'tl_main_differs' => $tlMainDiffers];
    }

    /**
     * @param list<array<string,mixed>> $contacts Ansprechpartner des Unternehmens (für Name/Link)
     * @param list<int>|null $tenants
     * @return array{rows:list<array<string,mixed>>,total:int,linked:int,updated_at:?string}
     */
    public function contactsFor(int $customerId, array $contacts, ?array $tenants, bool $all): array
    {
        $empty = ['rows' => [], 'total' => 0, 'linked' => 0, 'updated_at' => null];
        if ($customerId <= 0 || $tenants === [] || !$this->ready()) return $empty;
        [$where, $params] = self::tenantFilter('csa.tenant_id', $tenants);
        // Systemadresse des Ansprechpartners: Pooleintrag derselben TL-Adresse beim selben Unternehmen (kleinster sichtbarer Mandant).
        $s = $this->pdo->prepare('SELECT csc.*, a.tenant_id, a.source_customer_number, a.street AS address_street, a.zip AS address_zip, a.city AS address_city,
                a.customer_address_id AS address_link_id, t.name AS tenant_name
            FROM customer_source_contacts csc
            JOIN customer_source_addresses a ON a.id = (
                SELECT csa.id FROM customer_source_addresses csa
                WHERE csa.source = csc.source AND csa.source_address_id = csc.source_address_id AND csa.customer_id = csc.customer_id'.$where.'
                ORDER BY csa.tenant_id, csa.id LIMIT 1)
            LEFT JOIN app_tenants t ON t.id = a.tenant_id
            WHERE csc.customer_id = ? AND csc.source = ?');
        $s->execute([...$params, $customerId, self::SOURCE_TL]);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) return $empty;
        $byId = [];
        foreach ($contacts as $contact) $byId[(int)$contact['id']] = $contact;
        $linked = 0;
        foreach ($rows as &$row) {
            $row['flags'] = array_values(array_filter((array)json_decode((string)($row['flags_json'] ?? '[]'), true), 'is_string'));
            $target = $row['customer_contact_id'] !== null ? ($byId[(int)$row['customer_contact_id']] ?? null) : null;
            $row['target_label'] = $target !== null ? PersonNameService::listLabel($target) : '';
            if ($row['missing_since'] !== null) $row['status'] = 'removed';
            elseif ($row['customer_contact_id'] === null) $row['status'] = 'open';
            elseif ((string)$row['linked_hash'] !== (string)$row['content_hash']) $row['status'] = 'changed';
            else $row['status'] = 'linked';
            if (in_array($row['status'], ['linked', 'changed'], true)) $linked++;
        }
        unset($row);
        usort($rows, static fn(array $a, array $b): int =>
            [(int)($a['missing_since'] !== null), (int)!in_array('is_primary', $a['flags'], true), mb_strtolower((string)$a['last_name'].' '.(string)$a['first_name'], 'UTF-8')]
            <=> [(int)($b['missing_since'] !== null), (int)!in_array('is_primary', $b['flags'], true), mb_strtolower((string)$b['last_name'].' '.(string)$b['first_name'], 'UTF-8')]);
        return ['rows' => $all ? $rows : array_slice($rows, 0, self::PAGE), 'total' => count($rows), 'linked' => $linked, 'updated_at' => $this->lastRun()];
    }

    /** @param list<array<string,mixed>> $rows @return array<string,array{revenue:float,orders:int}> */
    private function revenue(array $rows): array
    {
        if (!DatabaseSchema::tableExists($this->pdo, 'revenue_facts') || !DatabaseSchema::hasColumn($this->pdo, 'revenue_facts', 'tenant_id')) return [];
        $ids = array_values(array_unique(array_map(static fn(array $r): string => (string)$r['source_address_id'], $rows)));
        $result = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $s = $this->pdo->prepare("SELECT tenant_id, UPPER(external_address_id) AS address_id, SUM(revenue) AS revenue, COUNT(*) AS orders FROM revenue_facts
                WHERE source = 'translogica' AND external_address_id IN (".implode(',', array_fill(0, count($chunk), '?')).") AND period_month >= ? AND tenant_id IS NOT NULL
                GROUP BY tenant_id, UPPER(external_address_id)");
            $s->execute([...$chunk, self::REVENUE_SINCE]);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $result[(int)$row['tenant_id'].'|'.(string)$row['address_id']] = ['revenue' => (float)$row['revenue'], 'orders' => (int)$row['orders']];
            }
        }
        return $result;
    }

    /**
     * TL-Hauptadresse je Mandant und TL-Nummer wie im bisherigen Abgleich: die einzige für den FiBu-Export freigegebene Adresse
     * mit Rechnung, sonst die einzige freigegebene ohne Rechnung.
     *
     * @param list<array<string,mixed>> $rows @return array<int,true>
     */
    public static function mainAddresses(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $number = trim((string)($row['source_customer_number'] ?? ''));
            if ($number !== '' && $row['source'] === self::SOURCE_TL) $groups[(int)$row['tenant_id'].'|'.$number][] = $row;
        }
        $main = [];
        foreach ($groups as $members) {
            $open = array_values(array_filter($members, static fn(array $r): bool => (int)$r['is_fibu_address'] === 1));
            $openBilled = array_values(array_filter($open, static fn(array $r): bool => (int)$r['invoice_count'] > 0));
            if (count($openBilled) === 1) $main[(int)$openBilled[0]['id']] = true;
            elseif ($openBilled === [] && count($open) === 1) $main[(int)$open[0]['id']] = true;
        }
        return $main;
    }

    /** @return list<string> */
    private static function roles(array $row): array
    {
        $roles = [];
        // Shipping.net liefert keine Rollen (Haupt-/Niederlassung, Rechnungen, Aufträge).
        if (($row['source'] ?? self::SOURCE_TL) !== self::SOURCE_TL) return $roles;
        if ($row['is_main']) $roles[] = 'Hauptadresse';
        elseif (trim((string)($row['source_customer_number'] ?? '')) !== '') $roles[] = 'Niederlassung';
        if ((int)$row['invoice_count'] > 0) $roles[] = 'Rechnungsadresse';
        if ((int)$row['is_order_customer'] === 1) $roles[] = 'Auftraggeber';
        return $roles;
    }

    /**
     * @param array<int,array<string,mixed>> $addresses
     * @param array<string,string> $typeLabels
     * @return array{status:string,status_detail:string,target_label:string,target_address_id:int}
     */
    private static function addressStatus(array $row, array $customer, array $addresses, array $typeLabels): array
    {
        $result = ['status' => 'open', 'status_detail' => '', 'target_label' => '', 'target_address_id' => 0];
        if ($row['missing_since'] !== null) {
            return ['status' => 'removed', 'status_detail' => 'in '.(self::SOURCE_LABELS[$row['source'] ?? ''] ?? 'der Quelle').' seit '.date('d.m.Y', (int)strtotime((string)$row['missing_since']))] + $result;
        }
        $target = null;
        if ($row['link_target'] === 'main') {
            $target = $customer;
            $result['target_label'] = 'Hauptadresse';
        } elseif ($row['link_target'] === 'address' && isset($addresses[(int)$row['customer_address_id']])) {
            $target = $addresses[(int)$row['customer_address_id']];
            $type = (string)($target['address_type'] ?? 'other');
            $label = trim((string)($target['label'] ?? '')) !== '' ? (string)$target['label'] : trim((string)($target['name'] ?? ''));
            $result['target_label'] = ($typeLabels[$type] ?? 'Adresse').($label !== '' ? ' „'.$label.'“' : '');
            $result['target_address_id'] = (int)$target['id'];
        }
        if ($target !== null) {
            if ((string)$row['linked_hash'] !== (string)$row['content_hash']) {
                $changed = $row['source_changed_at'] !== null ? ' seit '.date('d.m.Y', (int)strtotime((string)$row['source_changed_at'])) : '';
                return ['status' => 'changed', 'status_detail' => 'in '.(self::SOURCE_LABELS[$row['source'] ?? ''] ?? 'der Quelle').$changed] + $result;
            }
            if (!self::sameAddress($row, $target)) {
                return ['status' => 'differs', 'status_detail' => $row['link_target'] === 'main' ? 'von der Hauptadresse' : 'von der verknüpften Adresse'] + $result;
            }
            return ['status' => 'linked'] + $result;
        }
        if ($row['is_main'] && !self::sameAddress($row, $customer)) {
            return ['status' => 'differs', 'status_detail' => 'von der Hauptadresse'] + $result;
        }
        return $result;
    }

    private function lastRun(): ?string
    {
        $s = $this->pdo->prepare("SELECT MAX(finished_at) FROM customer_source_pool_runs WHERE source IN ".self::ADDRESS_SOURCES." AND status = 'done'");
        $s->execute();
        $value = $s->fetchColumn();
        return $value === false || $value === null ? null : (string)$value;
    }

    /** @param list<int>|null $tenants @return array{0:string,1:list<int>} */
    private static function tenantFilter(string $column, ?array $tenants): array
    {
        if ($tenants === null) return ['', []];
        $tenants = array_values(array_map('intval', $tenants));
        return [' AND '.$column.' IN ('.implode(',', array_fill(0, count($tenants), '?')).')', $tenants];
    }

    // ---------------------------------------------------------------- Übernehmen / Zuordnen

    /** Sichtbarer Pooleintrag (Adresse) des Unternehmens oder null. */
    public function address(int $poolId, int $customerId, ?array $tenants): ?array
    {
        if ($poolId <= 0 || $customerId <= 0 || $tenants === [] || !$this->ready()) return null;
        [$where, $params] = self::tenantFilter('csa.tenant_id', $tenants);
        $s = $this->pdo->prepare('SELECT csa.*, t.name AS tenant_name FROM customer_source_addresses csa LEFT JOIN app_tenants t ON t.id = csa.tenant_id
            WHERE csa.id = ? AND csa.customer_id = ? AND csa.source IN '.self::ADDRESS_SOURCES.$where.' LIMIT 1');
        $s->execute([$poolId, $customerId, ...$params]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Sichtbarer Pool-Ansprechpartner des Unternehmens oder null (sichtbar über eine Pooladresse eines sichtbaren Mandanten). */
    public function contact(int $poolId, int $customerId, ?array $tenants): ?array
    {
        if ($poolId <= 0 || $customerId <= 0 || $tenants === [] || !$this->ready()) return null;
        [$where, $params] = self::tenantFilter('csa.tenant_id', $tenants);
        $s = $this->pdo->prepare('SELECT csc.* FROM customer_source_contacts csc WHERE csc.id = ? AND csc.customer_id = ? AND csc.source = ?
            AND EXISTS (SELECT 1 FROM customer_source_addresses csa WHERE csa.source = csc.source AND csa.source_address_id = csc.source_address_id AND csa.customer_id = csc.customer_id'.$where.') LIMIT 1');
        $s->execute([$poolId, $customerId, self::SOURCE_TL, ...$params]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Formularwerte einer Adresse aus dem Pooleintrag (neue Niederlassung bzw. Aktualisierung der verknüpften Adresse).
     *
     * @param array<string,mixed> $addressData aktuelle Formularwerte
     * @return array<string,mixed>
     */
    public static function prefillAddress(array $addressData, array $pool, bool $new): array
    {
        $values = [
            'name' => (string)($pool['name1'] ?? ''),
            'name_addition' => (string)($pool['name2'] ?? ''),
            'street' => (string)($pool['street'] ?? ''),
            'zip' => (string)($pool['zip'] ?? ''),
            'city' => (string)($pool['city'] ?? ''),
            'country_code' => (string)($pool['country_code'] ?? '') !== '' ? (string)$pool['country_code'] : (string)($addressData['country_code'] ?? 'AT'),
        ];
        if ($new) $values['address_type'] = 'branch';
        return array_replace($addressData, $values);
    }

    /**
     * Formularwerte eines Ansprechpartners aus dem Pooleintrag. Neu: alle TL-Werte; verknüpft: TL-Werte ergänzen leere Felder
     * und ersetzen abweichende (Übernahme auf Klick, Speichern durch den Benutzer).
     *
     * @param array<string,mixed> $contact aktuelle Formularwerte
     * @return array<string,mixed>
     */
    public function prefillContact(array $contact, array $pool, int $customerId, bool $new): array
    {
        $flags = array_values(array_filter((array)json_decode((string)($pool['flags_json'] ?? '[]'), true), 'is_string'));
        $tl = TranslogicaContactFill::fromSource([
            'first_name' => $pool['first_name'] ?? '', 'last_name' => $pool['last_name'] ?? '', 'email' => $pool['email'] ?? '',
            'phone' => $pool['phone'] ?? '', 'mobile' => $pool['mobile'] ?? '', 'phone_private' => $pool['phone_private'] ?? '',
            'responsible_for' => $pool['responsible_for'] ?? '', 'salutation' => $pool['salutation'] ?? '', 'title' => $pool['title'] ?? '',
            'language_culture' => $pool['language_culture'] ?? '',
        ] + array_fill_keys($flags, 1));
        $branch = null;
        $s = $this->pdo->prepare("SELECT customer_address_id FROM customer_source_addresses WHERE source = ? AND source_address_id = ? AND customer_id = ? AND link_target = 'address' ORDER BY tenant_id LIMIT 1");
        $s->execute([self::SOURCE_TL, (string)$pool['source_address_id'], $customerId]);
        $branchId = $s->fetchColumn();
        if ($branchId !== false && $branchId !== null) $branch = (int)$branchId;
        $plan = TranslogicaContactFill::plan($tl, $new ? null : $contact, ['wc_branch_id' => $branch, 'label' => '']);
        $values = $plan['fill'];
        foreach ($plan['differences'] as $field => $difference) $values[$field] = $difference['tl'];
        foreach ($values as $field => $value) {
            if (array_key_exists($field, $contact)) $contact[$field] = $value;
        }
        return $contact;
    }

    /** Verknüpfung nach dem Speichern über das Formular (P3-2/P3-4); innerhalb der Speichertransaktion aufrufen. */
    public function linkAddress(int $poolId, int $customerId, int $addressId, int $actor): void
    {
        $at = date('Y-m-d H:i:s');
        $this->pdo->prepare("UPDATE customer_source_addresses SET link_target = 'address', customer_address_id = ?, link_source = 'manual', linked_hash = content_hash,
            linked_at = ?, linked_by = ?, updated_at = ? WHERE id = ? AND customer_id = ? AND source IN ".self::ADDRESS_SOURCES)
            ->execute([$addressId, $at, $actor, $at, $poolId, $customerId]);
    }

    public function linkContact(int $poolId, int $customerId, int $contactId, int $actor): void
    {
        $at = date('Y-m-d H:i:s');
        $this->pdo->prepare("UPDATE customer_source_contacts SET customer_contact_id = ?, link_source = 'manual', linked_hash = content_hash,
            linked_at = ?, linked_by = ?, updated_at = ? WHERE id = ? AND customer_id = ? AND source = ?")
            ->execute([$contactId, $at, $actor, $at, $poolId, $customerId, self::SOURCE_TL]);
    }

    /**
     * „Zuordnen“: Hauptadresse (`main`), Adress-ID oder leer (keine Zuordnung). Manuelle Entscheidung; der Pool-Lauf ändert sie nicht.
     */
    public function assign(int $poolId, int $customerId, string $choice, int $actor, ?array $tenants): void
    {
        $pool = $this->address($poolId, $customerId, $tenants);
        if ($pool === null) throw new \RuntimeException('Die Systemadresse ist nicht mehr verfügbar.');
        $target = null;
        $addressId = null;
        if ($choice === 'main') {
            $target = 'main';
        } elseif ($choice !== '') {
            $addressId = (int)$choice;
            $s = $this->pdo->prepare('SELECT id FROM customer_addresses WHERE id = ? AND customer_id = ? LIMIT 1');
            $s->execute([$addressId, $customerId]);
            if ($s->fetchColumn() === false) throw new \RuntimeException('Die gewählte Adresse gehört nicht zu diesem Unternehmen.');
            $target = 'address';
        }
        $at = date('Y-m-d H:i:s');
        $this->pdo->prepare("UPDATE customer_source_addresses SET link_target = ?, customer_address_id = ?, link_source = 'manual', linked_hash = ?, linked_at = ?, linked_by = ?, updated_at = ?
            WHERE id = ? AND customer_id = ? AND source IN ".self::ADDRESS_SOURCES)
            ->execute([$target, $addressId, $target === null ? null : (string)$pool['content_hash'], $at, $actor, $at, $poolId, $customerId]);
    }
}
