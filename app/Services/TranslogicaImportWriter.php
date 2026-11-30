<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\TenantCustomerPaymentTerms;
use App\Tenancy\TenantLegacyCustomerMirror;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Translogica-Import Paket B (Nutzerentscheidungen 19.11.2026, `_docs/translogica-import-konzept.md`):
 * schreibt einen frisch verglichenen Datensatz nach WeConnect, je Datensatz in einer kurzen Transaktion,
 * mit Zeilenprotokoll (translogica_import_log: Tabelle, ID, Vor- und Nachwerte) für „Zurücknehmen“.
 *
 * - „new“: Unternehmen neu anlegen (Hauptkundennummer aus der WeConnect-Serie, Kundenbetreuer leer, Kundenart aus TL),
 *   TL-Nummer je Mandant an der Hauptadresse, TL-Niederlassungen als Niederlassung (Rechnungsadresse bei FiBu-Freigabe),
 *   Ansprechpartner, Zahlungsziel/Skonto des Mandanten. Weitere TL-Nummern derselben UID (Plan „cluster“) werden
 *   Niederlassung des im selben Lauf angelegten Unternehmens, die TL-Nummer hängt an dieser Niederlassung (Nr. 22).
 * - „rule“: Regel „Unstrittig“ auf ein vorhandenes Unternehmen anwenden: Name, Zahlungsziel/Skonto und Matchcode aus TL,
 *   Adress-Schreibweise nach VIES, leere Felder auffüllen, fehlende Ansprechpartner anlegen, vorhandene auffüllen.
 * - Seit dem Vergleich in WeConnect geänderte Felder werden nicht überschrieben, sondern als Hinweis gemeldet.
 * - Trockenlauf: derselbe Ablauf, am Ende jeder Transaktion zurückgerollt (gleiche Zahlen, nichts gespeichert).
 * - Niederlassungen derselben TL-Nummer werden über die TL-Adress-ID verknüpft (ohne Nummer, da eine TL-Nummer je
 *   Mandant nur an einer Adresse aktiv sein darf).
 */
final class TranslogicaImportWriter
{
    public const SOURCE_LABEL = 'Translogica-Import';

    /** Tabellen/Spalten, die auf ein Unternehmen, eine Adresse oder einen Kontakt verweisen (Rücknahme nur ohne Verwendung). */
    private const CUSTOMER_USAGE = [
        ['offers', 'customer_id'], ['tenders', 'customer_id'], ['leads', 'customer_id'], ['customer_documents', 'customer_id'],
        ['customer_portal_users', 'customer_id'], ['customer_price_lists', 'customer_id'], ['customer_tag_assignments', 'customer_id'],
        ['customer_tender_originals', 'customer_id'], ['customer_tender_original_events', 'customer_id'], ['revenue_facts', 'customer_id'],
        ['newsletter_recipients', 'customer_id'], ['newsletter_campaigns', 'system_customer_id'], ['shippingnet_orgunit_state', 'customer_id'],
        ['customer_reconciliation_rows', 'customer_id'], ['company_import_rows', 'customer_id'], ['customer_system_numbers', 'customer_id'],
    ];
    private const ADDRESS_USAGE = [
        ['offers', 'customer_address_id'], ['leads', 'customer_address_id'], ['revenue_facts', 'customer_address_id'],
        ['company_import_rows', 'customer_address_id'], ['shippingnet_orgunit_state', 'customer_address_id'],
        ['customer_contacts', 'customer_address_id'], ['customer_external_ids', 'customer_address_id'],
    ];
    private const CONTACT_USAGE = [
        ['lead_contacts', 'customer_contact_id'], ['customer_portal_users', 'customer_contact_id'], ['newsletter_recipients', 'customer_contact_id'],
        ['customer_documents', 'customer_contact_id'], ['offer_public_pdf_access_log', 'customer_contact_id'], ['offers', 'customer_contact_id'],
        ['newsletter_campaigns', 'system_customer_contact_id'],
    ];
    private const IGNORED = ['created_at', 'updated_at', 'created_by', 'updated_by', 'created_tenant_id'];
    /** Adressbezogene Ladedaten (wandern mit der Adresse, Nutzer 20.11.2026). */
    private const LOADING = ['default_delivery_equipment', 'default_loading_time_from', 'default_loading_time_to', 'default_loading_schedule_json', 'default_loading_note'];
    /** Verweise auf eine Niederlassung, die beim Wechsel zur Hauptadresse auf das Unternehmen zeigen (customer_address_id → NULL). */
    private const ADDRESS_REFERENCES = ['customer_contacts', 'customer_external_ids', 'offers', 'leads', 'revenue_facts', 'company_import_rows', 'shippingnet_orgunit_state'];
    private const ENTITIES = ['customers' => 'customer', 'customer_addresses' => 'address', 'customer_contacts' => 'contact'];

    /** @var callable(string,int,string,string,array<string,mixed>):void */
    private $audit;
    private int $runId = 0;
    private int $tenantId = 0;
    private string $tlNo = '';
    private int $actor = 0;
    private bool $dry = false;
    /** @var list<array<string,mixed>> */
    private array $actions = [];
    /** @var list<string> */
    private array $notes = [];

    /** @param null|callable(string,int,string,string,array<string,mixed>):void $audit Audit-Log (Produktiv: App\Core\Audit::log) */
    public function __construct(private readonly PDO $pdo, ?callable $audit = null)
    {
        $this->audit = $audit ?? static function (): void {};
    }

    /**
     * Schreibt einen Datensatz bzw. ein neues Unternehmen mit seinen weiteren TL-Nummern derselben UID (Plan „cluster“)
     * in einer Transaktion. $kind: new | rule. Trockenlauf: dieselben Schritte, danach zurückgerollt.
     *
     * @param list<array<string,mixed>> $rows Ergebniszeilen aus TranslogicaSyncComparison::compare(); bei „new“ zuerst die Hauptnummer
     * @return list<array{tl_no:string,status:string,customer_id:?int,actions:list<array<string,mixed>>,notes:list<string>,message:string}>
     */
    public function import(array $rows, string $kind, int $runId, int $actor, bool $dry): array
    {
        $this->runId = $runId;
        $this->actor = $actor;
        $this->dry = $dry;
        $results = [];
        $this->pdo->beginTransaction();
        try {
            if (!\App\Auth\SysadminAccess::allows($this->pdo, $actor, true)) {
                throw new RuntimeException('Import nur durch aktive Sysadmins.');
            }
            $created = [];
            foreach ($rows as $row) {
                $this->tenantId = (int)$row['tenant_id'];
                $this->tlNo = (string)$row['tl_no'];
                $this->actions = [];
                $this->notes = [];
                // Stammdatenprotokoll und „angelegt von Mandant“ gehören zum Mandanten des Laufs (GM-5, 28.11.2026).
                $customerId = CustomerMasterAudit::within($this->tenantId, fn(): int => match ($kind) {
                    'new' => $this->createNew($row, $created),
                    'new_vies' => $this->createNewVies($row, $created),
                    'change' => $this->applyChange($row),
                    default => $this->applyRule($row),
                });
                if ($kind === 'new' && !isset($created[$this->tlNo])) $created[$this->tlNo] = $customerId;
                if ($kind === 'new_vies') $created['uid:'.(string)($row['payload']['uid'] ?? '')] = $customerId;
                $results[] = ['tl_no' => $this->tlNo, 'status' => $this->actions === [] ? 'unchanged' : ($dry ? 'planned' : 'written'),
                    'customer_id' => $customerId, 'actions' => $this->actions, 'notes' => $this->notes, 'message' => ''];
            }
            if ($dry) {
                $this->pdo->rollBack();
            } else {
                $this->pdo->commit();
            }
            return $results;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            $status = $e instanceof TranslogicaImportSkip ? 'skipped' : 'error';
            $message = mb_substr($e->getMessage(), 0, 500);
            $failed = $this->tlNo;
            return array_map(static fn(array $row): array => ['tl_no' => (string)$row['tl_no'], 'status' => $status, 'customer_id' => null, 'actions' => [], 'notes' => [],
                'message' => (string)$row['tl_no'] === $failed || count($rows) === 1 ? $message : 'Nicht geschrieben: TL-Nr. '.$failed.' derselben UID: '.$message], $rows);
        }
    }

    // ---------------------------------------------------------------- neue Unternehmen

    /** @param array<string,int> $created */
    private function createNew(array $row, array $created): int
    {
        $payload = (array)$row['payload'];
        $plan = (array)($payload['plan'] ?? []);
        $tl = (array)($payload['details']['tl'] ?? []);
        $main = null;
        foreach ($tl as $entry) {
            if (($entry['role'] ?? '') === 'main') { $main = $entry; break; }
        }
        if ($main === null) {
            throw new TranslogicaImportSkip('Keine eindeutige Hauptadresse.');
        }
        if ($this->tlNumberTaken()) {
            throw new TranslogicaImportSkip('TL-Nummer ist in diesem Mandanten inzwischen einem Unternehmen zugeordnet.');
        }
        $source = (string)($plan['main_source'] ?? '');
        $branchIds = [];
        if (in_array($source, ['tl', 'tl_provisional'], true) && ($plan['tl_role'] ?? '') === 'main') {
            $uid = (string)($payload['uid'] ?? '');
            if ($uid !== '' && ($existing = $this->customerByUid($uid)) !== null) {
                throw new TranslogicaImportSkip('Ein Unternehmen mit dieser UID gibt es inzwischen in WeConnect (ID '.$existing.').');
            }
            $target = is_array($plan['target'] ?? null) ? $plan['target']
                : ['street' => (string)$main['street'], 'zip' => (string)$main['zip'], 'city' => (string)$main['city'], 'country_code' => (string)$main['country']];
            $customerId = $this->insertCustomer($main, $target, !empty($plan['main_billing']));
            $this->insertExternal($customerId, null, $this->tlNo, (string)$main['address_id'], (string)$main['name1']);
            $payment = (array)($payload['payment'] ?? []);
            if (($payment['review'] ?? '') === '' && ($payment['title'] ?? '') !== '') {
                $this->setPayment($customerId, (int)$payment['days'], (array)($payment['tiers'] ?? []));
            }
        } elseif ($source === 'cluster' && ($plan['tl_role'] ?? '') === 'branch') {
            $mainNo = (string)($plan['main_tl_no'] ?? '');
            $customerId = (int)($created[$mainNo] ?? 0);
            if ($customerId <= 0) {
                throw new TranslogicaImportSkip('Hauptadresse liegt bei TL-Nr. '.$mainNo.', die in diesem Lauf nicht angelegt wurde.');
            }
            $this->lockCustomer($customerId);
            $branchId = $this->insertBranch($customerId, $main, !empty($plan['tl_billing']));
            $branchIds[(string)$main['address_id']] = $branchId;
            $this->insertExternal($customerId, $branchId, $this->tlNo, (string)$main['address_id'], (string)$main['name1']);
            $this->notes[] = 'Niederlassung des Unternehmens von TL-Nr. '.$mainNo.' (gleiche UID); Zahlungsziel bleibt beim Unternehmen.';
        } else {
            throw new TranslogicaImportSkip('Plan ist in dieser Ausbaustufe nicht importierbar (Hauptadresse: '.($source !== '' ? $source : 'unklar').').');
        }
        foreach ($tl as $entry) {
            if (($entry['role'] ?? '') !== 'branch') continue;
            $branchId = $this->insertBranch($customerId, $entry, !($entry['fibu_locked'] ?? false));
            $branchIds[(string)$entry['address_id']] = $branchId;
            $this->insertExternal($customerId, $branchId, '', (string)$entry['address_id'], (string)$entry['name1']);
        }
        foreach ($tl as $i => $entry) {
            $tl[$i]['wc_branch_id'] = $branchIds[(string)($entry['address_id'] ?? '')] ?? null;
            if (($entry['role'] ?? '') === 'other') unset($tl[$i]);
        }
        $this->writeContacts($customerId, array_values($tl));
        if ($source !== 'cluster') {
            $this->mirror($customerId);
        }
        return $customerId;
    }

    private function insertCustomer(array $main, array $target, bool $billing): int
    {
        $cols = DatabaseSchema::columns($this->pdo, 'customers');
        $allocation = (int)($main['allocation'] ?? (($main['private'] ?? false) ? 2 : 0));
        $type = $allocation === 2 ? 'private_person' : ($allocation === 1 ? 'intercompany' : 'company');
        $uid = (string)($main['uid'] ?? '');
        $data = [
            'main_customer_number' => CustomerNumberService::reserveUnique($this->pdo),
            'name' => (string)$main['name1'],
            'legal_name' => (string)$main['name1'],
            'name_addition' => $this->nullable((string)($main['name2'] ?? '')),
            'street' => $this->nullable((string)($target['street'] ?? '')),
            'zip' => $this->nullable((string)($target['zip'] ?? '')),
            'city' => $this->nullable((string)($target['city'] ?? '')),
            'country_code' => strtoupper((string)($target['country_code'] ?? $main['country'] ?? '')) ?: 'AT',
            'uid_number' => $this->nullable($uid),
            'uid_absence_reason' => $uid === '' && $type === 'private_person' ? 'private_person' : null,
            'customer_type_code' => $type,
            'status' => 'active',
            'source' => 'import',
            'tl_match_code' => $this->nullable((string)($main['match_code'] ?? '')),
            'is_billing' => $billing ? 1 : 0,
            'created_by' => $this->actor,
            'updated_by' => $this->actor,
        ];
        if ($data['name'] === '') {
            throw new TranslogicaImportSkip('Name fehlt in Translogica.');
        }
        $id = $this->insert('customers', array_intersect_key($data, $cols));
        $id = CustomerNumberService::resolveCreated($this->pdo, $id, (string)$data['main_customer_number'], (string)$data['name']);
        if ($id <= 0) throw new RuntimeException('Neue Unternehmens-ID nicht ermittelbar.');
        CustomerMasterAudit::created($this->pdo, 'customer', $id, $id, $this->actor);
        if (!$this->dry) ($this->audit)('customer.created', $this->actor, 'customer', (string)$id, ['name' => $data['name'], 'main_customer_number' => $data['main_customer_number'], 'source' => self::SOURCE_LABEL, 'run_id' => $this->runId]);
        $this->log('customers', $id, $id, 'insert', null, $this->row('customers', $id));
        $this->action('customer_created', $id, ['name' => $data['name'], 'number' => $data['main_customer_number']]);
        return $id;
    }

    private function insertBranch(int $customerId, array $address, bool $billing, array $loading = []): int
    {
        $cols = DatabaseSchema::columns($this->pdo, 'customer_addresses');
        $data = [
            'customer_id' => $customerId,
            'address_type' => 'branch',
            'name' => $this->nullable((string)($address['name1'] ?? '')),
            'name_addition' => $this->nullable((string)($address['name2'] ?? '')),
            'street' => $this->nullable((string)($address['street'] ?? '')),
            'zip' => $this->nullable((string)($address['zip'] ?? '')),
            'city' => $this->nullable((string)($address['city'] ?? '')),
            'country_code' => strtoupper((string)($address['country'] ?? '')) ?: 'AT',
            'tl_match_code' => $this->nullable((string)($address['match_code'] ?? '')),
            'is_billing' => $billing ? 1 : 0,
            'created_by' => $this->actor,
            'updated_by' => $this->actor,
        ] + array_intersect_key($loading, array_flip(self::LOADING));
        $id = $this->insert('customer_addresses', array_intersect_key($data, $cols));
        CustomerMasterAudit::created($this->pdo, 'address', $id, $customerId, $this->actor);
        $this->log('customer_addresses', $id, $customerId, 'insert', null, $this->row('customer_addresses', $id));
        $this->action('branch_created', $customerId, ['name' => (string)($address['name1'] ?? ''), 'city' => (string)($address['city'] ?? ''), 'billing' => $billing]);
        return $id;
    }

    /** TL-Nummer bzw. TL-Adress-Verknüpfung je Mandant. Ohne Nummer nur Verknüpfung einer Niederlassung. */
    private function insertExternal(int $customerId, ?int $addressId, string $number, string $tlAddressId, string $name): void
    {
        if ($tlAddressId !== '') {
            $s = $this->pdo->prepare("SELECT id FROM customer_external_ids WHERE source='translogica' AND is_active=1 AND customer_id=? AND external_address_id=? AND "
                .($addressId === null ? 'customer_address_id IS NULL' : 'customer_address_id=?').' AND (tenant_id=? OR tenant_id IS NULL) LIMIT 1');
            $s->execute(array_values(array_filter([$customerId, $tlAddressId, $addressId, $this->tenantId], static fn($v) => $v !== null)));
            if ($s->fetchColumn() !== false && $number === '') return;
        }
        if ($number !== '') {
            CustomerExternalMappingService::assertSourceCustomerNumberAvailable($this->pdo, 'translogica', $number, $customerId, $addressId, 0, $this->tenantId);
        }
        $id = $this->insert('customer_external_ids', [
            'source' => 'translogica',
            'tenant_id' => $this->tenantId,
            'external_address_id' => $tlAddressId !== '' ? $tlAddressId : null,
            'customer_id' => $customerId,
            'customer_address_id' => $addressId,
            'source_customer_number' => $number !== '' ? $number : null,
            'source_customer_name' => $this->nullable($name),
            'is_active' => 1,
            'created_by' => $this->actor,
            'updated_by' => $this->actor,
        ]);
        $this->log('customer_external_ids', $id, $customerId, 'insert', null, $this->row('customer_external_ids', $id));
        if ($number !== '') $this->action('tl_number', $customerId, ['number' => $number, 'branch' => $addressId !== null]);
    }

    // ---------------------------------------------------------------- Regel „Unstrittig“

    private function applyRule(array $row): int
    {
        $customerId = (int)($row['customer_id'] ?? 0);
        if ($customerId <= 0) throw new TranslogicaImportSkip('Kein eindeutiges WeConnect-Unternehmen.');
        $payload = (array)$row['payload'];
        $plan = (array)($payload['plan'] ?? []);
        $current = $this->lockCustomer($customerId);
        $cols = DatabaseSchema::columns($this->pdo, 'customers');
        $map = ['name' => 'name', 'name_addition' => 'name_addition', 'street' => 'street', 'zip' => 'zip', 'city' => 'city',
            'country_code' => 'country_code', 'uid' => 'uid_number', 'match_code' => 'tl_match_code'];
        $set = [];
        foreach ((array)($payload['differences'] ?? []) as $field => $diff) {
            $column = $map[$field] ?? null;
            if ($column === null || !isset($cols[$column])) continue;
            // Translogica korrigiert das Unternehmen immer (Nutzerentscheidung 20.11.2026), auch wenn es seit dem Vergleich in
            // WeConnect geändert wurde; nur die UID wird nie überschrieben.
            $now = $this->text($current[$column] ?? '', $field === 'country_code');
            $was = $this->text($diff['wc'] ?? '', $field === 'country_code');
            if ($field === 'uid') {
                if (TranslogicaSyncComparison::uid($now) !== '') { if ($was === '') $this->notes[] = 'UID wurde in WeConnect inzwischen eingetragen und bleibt.'; continue; }
            } elseif ($field !== 'name' && $field !== 'match_code' && $was !== '' && !in_array($field, ['street', 'zip', 'city'], true)) {
                continue; // Regel: nur Auffüllen (Schutz, falls sich die Regel ändert)
            }
            $value = (string)($diff['tl'] ?? '');
            $value = $field === 'country_code' ? strtoupper($value) : $value;
            if ($now === $this->text($value, $field === 'country_code')) continue;
            $set[$column] = $field === 'country_code' ? $value : ($value === '' && $column !== 'name' ? null : $value);
        }
        if (!empty($plan['main_billing']) && isset($cols['is_billing']) && (int)($current['is_billing'] ?? 0) === 0) {
            $set['is_billing'] = 1;
        }
        if ($set !== []) {
            $this->update('customers', $customerId, $customerId, $current, $set, 'customer');
        }
        $differences = (array)($payload['differences'] ?? []);
        if (isset($differences['tl_no']) && trim((string)$differences['tl_no']['wc']) === '') {
            if ($this->tlNumberTaken()) {
                $this->notes[] = 'TL-Nummer ist in diesem Mandanten inzwischen vergeben und wurde nicht ergänzt.';
            } else {
                $mainAddress = (string)($payload['main']['address_id'] ?? '');
                $this->insertExternal($customerId, null, $this->tlNo, $mainAddress, (string)($payload['name'] ?? ''));
            }
        }
        $payment = (array)($payload['payment'] ?? []);
        if ((isset($differences['payment_days']) || isset($differences['discount'])) && ($payment['review'] ?? '') === '') {
            $this->setPayment($customerId, (int)$payment['days'], (array)($payment['tiers'] ?? []), $differences);
        }
        foreach ((array)($payload['branches'] ?? []) as $branch) {
            $addressId = (int)($branch['wc_address_id'] ?? 0);
            if ($addressId <= 0) continue;
            $tlAddressId = (string)($branch['tl']['address_id'] ?? '');
            if (($branch['status'] ?? '') === 'change' && isset($branch['differences']['match_code'])) {
                $address = $this->lockRow('customer_addresses', $addressId, $customerId);
                if ($address !== null && $this->text($address['tl_match_code'] ?? '') !== $this->text($branch['differences']['match_code']['tl'])) {
                    $this->update('customer_addresses', $addressId, $customerId, $address, ['tl_match_code' => $this->nullable((string)$branch['differences']['match_code']['tl'])], 'address');
                }
            }
            if ($tlAddressId !== '' && in_array($branch['status'] ?? '', ['same', 'change'], true) && ($branch['role'] ?? '') === '') {
                $this->insertExternal($customerId, $addressId, '', $tlAddressId, (string)($branch['tl']['name1'] ?? ''));
            }
        }
        $this->writeContacts($customerId, (array)($payload['details']['tl'] ?? []));
        return $customerId;
    }

    // ---------------------------------------------------------------- Paket E: VIES abweichend (neu) und Ändern

    /**
     * Neues Unternehmen mit VIES-Hauptadresse (Nr. 24/27): Name aus TL, Anschrift aus VIES; die TL-Hauptadresse wird
     * Niederlassung (+ Rechnungsadresse bei FiBu-Freigabe) mit der TL-Nummer (Nr. 22). Weitere TL-Nummern derselben UID im
     * selben Lauf werden Niederlassungen desselben Unternehmens.
     *
     * @param array<string,int> $created
     */
    private function createNewVies(array $row, array $created): int
    {
        $payload = (array)$row['payload'];
        $plan = (array)($payload['plan'] ?? []);
        $tl = (array)($payload['details']['tl'] ?? []);
        $main = null;
        foreach ($tl as $entry) {
            if (($entry['role'] ?? '') === 'main') { $main = $entry; break; }
        }
        $target = is_array($plan['target'] ?? null) ? $plan['target'] : (is_array($payload['vies']['fields'] ?? null) ? $payload['vies']['fields'] : null);
        if ($main === null || $target === null || ($plan['tl_role'] ?? '') !== 'branch') {
            throw new TranslogicaImportSkip('Plan ist nicht importierbar (keine VIES-Hauptadresse).');
        }
        if ($this->tlNumberTaken()) {
            throw new TranslogicaImportSkip('TL-Nummer ist in diesem Mandanten inzwischen einem Unternehmen zugeordnet.');
        }
        $uid = (string)($payload['uid'] ?? '');
        $customerId = (int)($created['uid:'.$uid] ?? 0);
        if ($customerId > 0) {
            $this->lockCustomer($customerId);
            $this->notes[] = 'Niederlassung des im selben Lauf angelegten Unternehmens (gleiche UID); Zahlungsziel bleibt beim Unternehmen.';
        } else {
            if ($uid !== '' && ($existing = $this->customerByUid($uid)) !== null) {
                throw new TranslogicaImportSkip('Ein Unternehmen mit dieser UID gibt es inzwischen in WeConnect (ID '.$existing.').');
            }
            $customerId = $this->insertCustomer($main, $target, false);
            $payment = (array)($payload['payment'] ?? []);
            if (($payment['review'] ?? '') === '' && ($payment['title'] ?? '') !== '') {
                $this->setPayment($customerId, (int)$payment['days'], (array)($payment['tiers'] ?? []));
            }
        }
        $branchIds = [];
        $branchId = $this->insertBranch($customerId, $main, !empty($plan['tl_billing']));
        $branchIds[(string)$main['address_id']] = $branchId;
        $this->insertExternal($customerId, $branchId, $this->tlNo, (string)$main['address_id'], (string)$main['name1']);
        foreach ($tl as $entry) {
            if (($entry['role'] ?? '') !== 'branch') continue;
            $id = $this->insertBranch($customerId, $entry, !($entry['fibu_locked'] ?? false));
            $branchIds[(string)$entry['address_id']] = $id;
            $this->insertExternal($customerId, $id, '', (string)$entry['address_id'], (string)$entry['name1']);
        }
        foreach ($tl as $i => $entry) $tl[$i]['wc_branch_id'] = $branchIds[(string)($entry['address_id'] ?? '')] ?? null;
        $this->writeContacts($customerId, $tl);
        if (!isset($created['uid:'.$uid])) $this->mirror($customerId);
        return $customerId;
    }

    /**
     * „Ändern“ und „VIES abweichend“ bei vorhandenem Unternehmen (Nutzerentscheidungen 19./20.11.2026):
     * Name, Name 2, Matchcode, Zahlungsziel/Skonto aus TL; Hauptadresse nach Plan (VIES bzw. TL am selben Ort);
     * bisherige Hauptadresse wird Niederlassung, eine Niederlassung an der VIES-Adresse wird Hauptadresse (Nr. 32);
     * TL-Hauptadresse an anderem Ort wird Niederlassung + Rechnungsadresse mit der TL-Nummer (Nr. 21/22);
     * Niederlassungen: neue anlegen, abweichende mit TL überschreiben; Ladedaten wandern mit der Adresse; UID nie ändern.
     */
    private function applyChange(array $row): int
    {
        $customerId = (int)($row['customer_id'] ?? 0);
        if ($customerId <= 0) throw new TranslogicaImportSkip('Kein eindeutiges WeConnect-Unternehmen.');
        $payload = (array)$row['payload'];
        $plan = (array)($payload['plan'] ?? []);
        $differences = (array)($payload['differences'] ?? []);
        if (isset($differences['uid']) && trim((string)$differences['uid']['wc']) !== '') {
            throw new TranslogicaImportSkip('UID weicht ab – Prüfliste, kein Import.');
        }
        $old = $this->lockCustomer($customerId);
        $cols = DatabaseSchema::columns($this->pdo, 'customers');
        $addressCols = DatabaseSchema::columns($this->pdo, 'customer_addresses');
        $loading = array_values(array_filter(self::LOADING, static fn(string $c): bool => isset($cols[$c]) && isset($addressCols[$c])));
        $map = ['name' => 'name', 'name_addition' => 'name_addition', 'street' => 'street', 'zip' => 'zip', 'city' => 'city', 'country_code' => 'country_code', 'uid' => 'uid_number', 'match_code' => 'tl_match_code'];
        $set = [];
        foreach ($differences as $field => $diff) {
            $column = $map[$field] ?? null;
            if ($field === 'private') { $this->notes[] = 'Kundenart weicht ab und bleibt (nicht entschieden).'; continue; }
            if ($column === null || !isset($cols[$column])) continue;
            // Translogica korrigiert immer (Nutzerentscheidung 20.11.2026); die UID wird nur aufgefüllt, nie überschrieben.
            $now = $this->text($old[$column] ?? '', $field === 'country_code');
            if ($field === 'uid' && TranslogicaSyncComparison::uid($now) !== '') {
                if (TranslogicaSyncComparison::uid($this->text($diff['wc'] ?? '')) === '') $this->notes[] = 'UID wurde in WeConnect inzwischen eingetragen und bleibt.';
                continue;
            }
            $value = (string)($diff['tl'] ?? '');
            $value = $field === 'country_code' ? strtoupper($value) : $value;
            if ($now === $this->text($value, $field === 'country_code')) continue;
            $set[$column] = $field === 'country_code' ? $value : ($value === '' && $column !== 'name' ? null : $value);
        }
        if (!empty($plan['main_billing']) && isset($cols['is_billing']) && (int)($old['is_billing'] ?? 0) === 0) $set['is_billing'] = 1;

        $tlAddressBranch = [];
        $promoteId = (int)($plan['promote_branch_id'] ?? 0);
        if (!empty($plan['wc_main_to_branch'])) {
            // Bisherige Hauptadresse → Niederlassung (eigene Zeile oder zusammengeführt mit einer neuen TL-Niederlassung).
            $oldMain = ['name1' => (string)$old['name'], 'name2' => (string)($old['name_addition'] ?? ''), 'street' => (string)($old['street'] ?? ''), 'zip' => (string)($old['zip'] ?? ''),
                'city' => (string)($old['city'] ?? ''), 'country' => (string)($old['country_code'] ?? ''), 'match_code' => ''];
            $oldLoading = array_intersect_key($old, array_flip($loading));
            $handled = false;
            foreach ((array)($payload['branches'] ?? []) as $branch) {
                if (($branch['role'] ?? '') === 'wc_main' && ($branch['status'] ?? '') === 'new') {
                    $id = $this->insertBranch($customerId, $oldMain, false, $oldLoading);
                    $this->notes[] = 'Bisherige Hauptadresse ist jetzt Niederlassung.';
                    $handled = true;
                } elseif (($branch['role'] ?? '') === 'wc_main' && ($branch['status'] ?? '') === 'same') {
                    $this->fillLoading($customerId, (int)$branch['wc_address_id'], $oldLoading);
                    $handled = true;
                } elseif (!empty($branch['wc_main'])) {
                    $tl = (array)($branch['tl'] ?? []);
                    $id = $this->insertBranch($customerId, $this->tlAddress($payload, (string)($tl['address_id'] ?? '')) ?? ($tl + ['match_code' => '']), false, $oldLoading);
                    $tlAddressBranch[(string)($tl['address_id'] ?? '')] = $id;
                    $this->insertExternal($customerId, $id, '', (string)($tl['address_id'] ?? ''), (string)($tl['name1'] ?? ''));
                    $handled = true;
                }
            }
            if (!$handled) $this->notes[] = 'Bisherige Hauptadresse liegt bereits als Niederlassung vor.';
            $newLoading = array_fill_keys($loading, null);
            if ($promoteId > 0) {
                $promoted = $this->lockRow('customer_addresses', $promoteId, $customerId);
                if ($promoted === null) throw new TranslogicaImportSkip('Die Niederlassung an der VIES-Adresse existiert nicht mehr.');
                $newLoading = array_intersect_key($promoted, array_flip($loading));
                $this->promote($customerId, $promoted, $old);
            }
            foreach ($newLoading as $column => $value) {
                if ((string)($old[$column] ?? '') !== (string)($value ?? '')) $set[$column] = $value;
            }
            if (!$handled && $promoteId === 0) foreach ($loading as $column) unset($set[$column]);
        }
        if ($set !== []) $this->update('customers', $customerId, $customerId, $old, $set, 'customer');

        // TL-Hauptadresse als Niederlassung (+ Rechnungsadresse), TL-Nummer an dieser Adresse (Nr. 21/22).
        foreach ((array)($payload['branches'] ?? []) as $branch) {
            if (($branch['role'] ?? '') !== 'tl_main') continue;
            $tl = (array)($branch['tl'] ?? []);
            $billing = !empty($branch['billing']);
            if (($branch['status'] ?? '') === 'new') {
                $id = $this->insertBranch($customerId, $tl + ['match_code' => (string)($payload['main']['match_code'] ?? '')], $billing);
            } else {
                $id = (int)$branch['wc_address_id'];
                $current = $this->lockRow('customer_addresses', $id, $customerId);
                if ($current !== null && $billing && isset($addressCols['is_billing']) && (int)($current['is_billing'] ?? 0) === 0) {
                    $this->update('customer_addresses', $id, $customerId, $current, ['is_billing' => 1], 'address');
                }
            }
            $tlAddressBranch[(string)($tl['address_id'] ?? '')] = $id;
            $this->numberAtAddress($customerId, $id, (string)($tl['address_id'] ?? ''), (string)($tl['name1'] ?? ''));
        }
        if (isset($differences['tl_no']) && trim((string)$differences['tl_no']['wc']) === '' && ($plan['tl_role'] ?? '') === 'main') {
            if ($this->tlNumberTaken()) $this->notes[] = 'TL-Nummer ist in diesem Mandanten inzwischen vergeben und wurde nicht ergänzt.';
            else $this->insertExternal($customerId, null, $this->tlNo, (string)($payload['main']['address_id'] ?? ''), (string)($payload['name'] ?? ''));
        }
        $payment = (array)($payload['payment'] ?? []);
        if ((isset($differences['payment_days']) || isset($differences['discount'])) && ($payment['review'] ?? '') === '') {
            $this->setPayment($customerId, (int)$payment['days'], (array)($payment['tiers'] ?? []), $differences);
        }
        // Niederlassungen aus TL: neue anlegen, abweichende überschreiben, erkannte verknüpfen.
        $fieldMap = ['name' => 'name', 'name_addition' => 'name_addition', 'street' => 'street', 'zip' => 'zip', 'city' => 'city', 'country_code' => 'country_code', 'match_code' => 'tl_match_code'];
        foreach ((array)($payload['branches'] ?? []) as $branch) {
            if (($branch['role'] ?? '') !== '' || !empty($branch['wc_main'])) continue;
            $tl = (array)($branch['tl'] ?? []);
            $tlAddressId = (string)($tl['address_id'] ?? '');
            if (($branch['status'] ?? '') === 'new') {
                $source = $this->tlAddress($payload, $tlAddressId) ?? $tl;
                $id = $this->insertBranch($customerId, $source, !($source['fibu_locked'] ?? true));
                $tlAddressBranch[$tlAddressId] = $id;
                $this->insertExternal($customerId, $id, '', $tlAddressId, (string)($tl['name1'] ?? ''));
                continue;
            }
            $id = (int)($branch['wc_address_id'] ?? 0);
            if ($id <= 0) continue;
            $tlAddressBranch[$tlAddressId] = $id;
            if (($branch['status'] ?? '') === 'change') {
                $current = $this->lockRow('customer_addresses', $id, $customerId);
                if ($current === null) { $this->notes[] = 'Niederlassung '.$id.' existiert nicht mehr.'; continue; }
                $branchSet = [];
                foreach ((array)($branch['differences'] ?? []) as $field => $diff) {
                    $column = $fieldMap[$field] ?? null;
                    if ($column === null || !isset($addressCols[$column])) continue;
                    $value = (string)($diff['tl'] ?? '');
                    if ($this->text($current[$column] ?? '', $field === 'country_code') === $this->text($value, $field === 'country_code')) continue;
                    $branchSet[$column] = $field === 'country_code' ? strtoupper($value) : ($value === '' ? null : $value);
                }
                if ($branchSet !== []) $this->update('customer_addresses', $id, $customerId, $current, $branchSet, 'address');
            }
            if ($tlAddressId !== '') $this->insertExternal($customerId, $id, '', $tlAddressId, (string)($tl['name1'] ?? ''));
        }
        $tl = (array)($payload['details']['tl'] ?? []);
        foreach ($tl as $i => $entry) {
            $key = (string)($entry['address_id'] ?? '');
            if (isset($tlAddressBranch[$key])) $tl[$i]['wc_branch_id'] = $tlAddressBranch[$key];
            // Übernommene Niederlassung ist jetzt die Hauptadresse: Kontakte dort ohne Niederlassung.
            if ($promoteId > 0 && (int)($tl[$i]['wc_branch_id'] ?? 0) === $promoteId) unset($tl[$i]['wc_branch_id']);
            if (($entry['role'] ?? '') === 'main' && ($plan['tl_role'] ?? '') === 'branch' && isset($tlAddressBranch[$key])) $tl[$i]['role'] = 'branch';
        }
        $this->writeContacts($customerId, $tl);
        return $customerId;
    }

    /** Niederlassung an der VIES-Adresse wird Hauptadresse (Nr. 32): Verweise auf das Unternehmen umhängen, Notiz übernehmen, Datensatz entfernen. */
    private function promote(int $customerId, array $branch, array $customer): void
    {
        $branchId = (int)$branch['id'];
        foreach (self::ADDRESS_REFERENCES as $table) {
            if (!DatabaseSchema::tableExists($this->pdo, $table) || !DatabaseSchema::hasColumn($this->pdo, $table, 'customer_address_id')) continue;
            if (!DatabaseSchema::hasColumn($this->pdo, $table, 'id')) throw new TranslogicaImportSkip('Niederlassung wird in '.$table.' verwendet und kann nicht umgehängt werden.');
            $s = $this->pdo->prepare('SELECT * FROM '.$table.' WHERE customer_address_id=? FOR UPDATE');
            $s->execute([$branchId]);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $ref) {
                $this->update($table, (int)$ref['id'], $customerId, $ref, ['customer_address_id' => null], self::ENTITIES[$table] ?? null);
            }
        }
        $note = trim((string)($branch['note'] ?? ''));
        if ($note !== '' && DatabaseSchema::hasColumn($this->pdo, 'customers', 'internal_note')) {
            $current = $this->lockCustomer($customerId);
            $line = 'Notiz Niederlassung '.trim((string)($branch['name'] ?? '').' '.(string)($branch['city'] ?? '')).': '.$note;
            if (!str_contains((string)($current['internal_note'] ?? ''), $note)) {
                $this->update('customers', $customerId, $customerId, $current, ['internal_note' => trim((string)($current['internal_note'] ?? '')."\n".$line)], 'customer');
                TenantLegacyCustomerMirror::sync($this->pdo, [$customerId]);
            }
        }
        $this->pdo->prepare('DELETE FROM customer_addresses WHERE id=?')->execute([$branchId]);
        CustomerMasterAudit::deleted($this->pdo, 'address', $branchId, $customerId, $this->actor, $branch);
        $this->log('customer_addresses', $branchId, $customerId, 'delete', $branch, null);
        $this->action('branch_promoted', $customerId, ['name' => (string)($branch['name'] ?? ''), 'city' => (string)($branch['city'] ?? '')]);
    }

    /** TL-Nummer des Mandanten an eine Adresse hängen: vorhandene Zuordnung am Unternehmen umhängen, sonst neu. */
    private function numberAtAddress(int $customerId, int $addressId, string $tlAddressId, string $name): void
    {
        $s = $this->pdo->prepare("SELECT * FROM customer_external_ids WHERE source='translogica' AND is_active=1 AND customer_id=? AND tenant_id=? AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=? FOR UPDATE");
        $s->execute([$customerId, $this->tenantId, strtoupper(str_replace(' ', '', trim($this->tlNo)))]);
        $existing = $s->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            if ((int)($existing['customer_address_id'] ?? 0) !== $addressId) {
                $this->update('customer_external_ids', (int)$existing['id'], $customerId, $existing, ['customer_address_id' => $addressId, 'external_address_id' => $tlAddressId !== '' ? $tlAddressId : $existing['external_address_id']], null);
                $this->action('tl_number', $customerId, ['number' => $this->tlNo, 'branch' => true]);
            }
            return;
        }
        if ($this->tlNumberTaken()) { $this->notes[] = 'TL-Nummer ist in diesem Mandanten inzwischen vergeben und wurde nicht ergänzt.'; return; }
        $this->insertExternal($customerId, $addressId, $this->tlNo, $tlAddressId, $name);
    }

    /** Ladedaten in leere Felder einer vorhandenen Niederlassung übernehmen. */
    private function fillLoading(int $customerId, int $addressId, array $loading): void
    {
        $current = $this->lockRow('customer_addresses', $addressId, $customerId);
        if ($current === null) return;
        $set = [];
        foreach ($loading as $column => $value) {
            if ($value !== null && (string)$value !== '' && trim((string)($current[$column] ?? '')) === '') $set[$column] = $value;
        }
        if ($set !== []) $this->update('customer_addresses', $addressId, $customerId, $current, $set, 'address');
    }

    private function tlAddress(array $payload, string $addressId): ?array
    {
        foreach ((array)($payload['details']['tl'] ?? []) as $entry) {
            if ((string)($entry['address_id'] ?? '') === $addressId) return $entry;
        }
        return null;
    }

    // ---------------------------------------------------------------- Ansprechpartner

    /**
     * Fehlende TL-Kontakte anlegen, vorhandene auffüllen (TranslogicaContactFill). Abweichungen belegter Felder kommen in das
     * Info-Feld des Ansprechpartners (customer_contact_tl_differences, Nutzerentscheidung 20.11.2026).
     */
    private function writeContacts(int $customerId, array $tlAddresses): void
    {
        $tlAddresses = array_values(array_filter($tlAddresses, static fn(array $a): bool => ($a['role'] ?? '') !== 'other'));
        $s = $this->pdo->prepare("SELECT * FROM customer_contacts WHERE customer_id=? AND status<>'archived' ORDER BY id");
        $s->execute([$customerId]);
        $existing = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $contact) {
            foreach ($contact as $key => $value) {
                if ($value === null) unset($contact[$key]);
            }
            $existing[] = $contact;
        }
        foreach (TranslogicaSyncComparison::contactPairs($tlAddresses, $existing) as $pair) {
            if ($pair['status'] === 'tl_only') {
                $this->insertContact($customerId, (array)$pair['plan']['fill']);
            } elseif ($pair['status'] === 'both') {
                if ($pair['plan']['fill'] !== []) $this->fillContact($customerId, (int)$pair['wc']['id'], (array)$pair['plan']['fill']);
                $this->recordDifferences($customerId, $pair['wc'], (array)($pair['plan']['differences'] ?? []));
            }
        }
    }

    private function insertContact(int $customerId, array $fill): void
    {
        $cols = DatabaseSchema::columns($this->pdo, 'customer_contacts');
        if (trim((string)($fill['first_name'] ?? '').(string)($fill['last_name'] ?? '').(string)($fill['email'] ?? '')) === '') {
            return; // Kontakte ohne Name und E-Mail werden nicht importiert (Nutzerentscheidung 19.11.2026).
        }
        $data = ['customer_id' => $customerId, 'status' => 'active', 'created_by' => $this->actor, 'updated_by' => $this->actor] + $fill;
        if (isset($data['salutation']) && !in_array($data['salutation'], ['frau', 'herr', 'divers', 'firma', ''], true)) unset($data['salutation']);
        $id = $this->insert('customer_contacts', array_intersect_key($data, $cols));
        CustomerMasterAudit::created($this->pdo, 'contact', $id, $customerId, $this->actor);
        $this->log('customer_contacts', $id, $customerId, 'insert', null, $this->row('customer_contacts', $id));
        $this->action('contact_created', $customerId, ['name' => trim((string)($fill['first_name'] ?? '').' '.(string)($fill['last_name'] ?? '')) ?: (string)($fill['function_label'] ?? $fill['email'] ?? '')]);
    }

    private function fillContact(int $customerId, int $contactId, array $fill): void
    {
        $contact = $this->lockRow('customer_contacts', $contactId, $customerId);
        if ($contact === null) return;
        $cols = DatabaseSchema::columns($this->pdo, 'customer_contacts');
        $set = [];
        foreach ($fill as $field => $value) {
            if (!isset($cols[$field])) continue;
            $now = $contact[$field] ?? null;
            $empty = $now === null || trim((string)$now) === '' || (in_array($field, TranslogicaContactFill::FLAGS, true) && (int)$now === 0)
                || ($field === 'customer_address_id' && (int)$now === 0);
            if ($empty) $set[$field] = $value;
        }
        if ($set === []) return;
        $this->update('customer_contacts', $contactId, $customerId, $contact, $set, 'contact');
        $this->action('contact_filled', $customerId, ['name' => trim((string)($contact['first_name'] ?? '').' '.(string)($contact['last_name'] ?? '')), 'fields' => array_keys($set)]);
    }

    /**
     * Abweichungen eines vorhandenen Ansprechpartners je Mandant und Feld vormerken: neu → offen; offen mit neuen Werten →
     * aktualisiert; abgelehnt bleibt abgelehnt, bis sich der TL-Wert ändert (Nutzerentscheidung 20.11.2026); offene
     * Abweichungen, die nicht mehr bestehen, werden erledigt. Alles im Importprotokoll (Rücknahme).
     *
     * @param array<string,array{wc:string,tl:string,text:string}> $differences
     */
    private function recordDifferences(int $customerId, array $contact, array $differences): void
    {
        $contactId = (int)($contact['id'] ?? 0);
        if ($contactId <= 0 || !DatabaseSchema::tableExists($this->pdo, TranslogicaContactDifferences::TABLE)) return;
        $s = $this->pdo->prepare('SELECT * FROM '.TranslogicaContactDifferences::TABLE.' WHERE contact_id=? AND tenant_id=? FOR UPDATE');
        $s->execute([$contactId, $this->tenantId]);
        $existing = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) $existing[(string)$row['field']] = $row;
        $fields = [];
        foreach ($differences as $field => $difference) {
            $values = ['wc_value' => mb_substr((string)$difference['wc'], 0, 500), 'tl_value' => mb_substr((string)$difference['tl'], 0, 500),
                'tl_text' => mb_substr((string)($difference['text'] ?? ''), 0, 500)];
            $row = $existing[(string)$field] ?? null;
            if ($row === null) {
                $id = $this->insert(TranslogicaContactDifferences::TABLE, ['tenant_id' => $this->tenantId, 'customer_id' => $customerId, 'contact_id' => $contactId,
                    'tl_customer_no' => $this->tlNo, 'field' => (string)$field, 'status' => 'open', 'run_id' => $this->runId ?: null] + $values);
                $this->log(TranslogicaContactDifferences::TABLE, $id, $customerId, 'insert', null, $this->row(TranslogicaContactDifferences::TABLE, $id));
            } elseif ($row['status'] === 'rejected' && (string)$row['tl_value'] === $values['tl_value']) {
                continue;
            } elseif ($row['status'] !== 'open' || (string)$row['tl_value'] !== $values['tl_value'] || (string)$row['wc_value'] !== $values['wc_value']) {
                $this->update(TranslogicaContactDifferences::TABLE, (int)$row['id'], $customerId, $row, ['status' => 'open', 'decided_by' => null, 'decided_at' => null,
                    'tl_customer_no' => $this->tlNo, 'run_id' => $this->runId ?: null] + $values, null);
            } else {
                continue;
            }
            $fields[] = TranslogicaContactFill::LABELS[$field] ?? (string)$field;
        }
        foreach ($existing as $field => $row) {
            if ($row['status'] === 'open' && !isset($differences[$field])) {
                $this->update(TranslogicaContactDifferences::TABLE, (int)$row['id'], $customerId, $row, ['status' => 'resolved'], null);
            }
        }
        if ($fields !== []) {
            $this->action('contact_difference', $customerId, ['name' => trim((string)($contact['first_name'] ?? '').' '.(string)($contact['last_name'] ?? '')) ?: (string)($contact['function_label'] ?? $contact['email'] ?? ''), 'fields' => $fields]);
        }
    }

    // ---------------------------------------------------------------- Zahlungsziel je Mandant

    /** @param list<array{days:int,percent:string}> $tiers */
    private function setPayment(int $customerId, int $days, array $tiers, array $differences = []): void
    {
        $terms = new TenantCustomerPaymentTerms($this->pdo);
        if (!$terms->enabled()) throw new RuntimeException('Zahlungsbedingungen je Mandant sind nicht aktiviert.');
        $before = $terms->read($this->tenantId, $customerId);
        // Translogica korrigiert Zahlungsziel/Skonto immer, auch nach einer Änderung seit dem Vergleich (Nutzerentscheidung 20.11.2026).
        $auditBefore = $this->maxTenantAuditId();
        $input = array_map(static fn(array $t): array => ['days' => (int)$t['days'], 'discount_percent' => (float)str_replace(',', '.', (string)$t['percent'])], $tiers);
        $context = ['tenant' => $this->tenantId, 'actor' => $this->actor, 'expected' => TenantCustomerPaymentTerms::version($before)];
        $terms->save($context, $customerId, $days, (string)$before['invoice_cycle'], $input);
        $after = $terms->read($this->tenantId, $customerId);
        $pick = static fn(array $p): array => ['tenant_id' => null, 'payment_terms_days' => $p['payment_terms_days'], 'invoice_cycle' => $p['invoice_cycle'], 'tiers' => $p['tiers']];
        if ($pick($before) === $pick($after)) return;
        $this->log('customer_tenant_relations', $customerId, $customerId, $before['exists'] ? 'update' : 'insert',
            $before['exists'] ? ['tenant_id' => $this->tenantId] + $pick($before) : null, ['tenant_id' => $this->tenantId] + $pick($after));
        $s = $this->pdo->prepare('SELECT id FROM customer_tenant_audit WHERE id>? AND tenant_id=? AND customer_id=? ORDER BY id');
        $s->execute([$auditBefore, $this->tenantId, $customerId]);
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $auditId) {
            $this->log('customer_tenant_audit', (int)$auditId, $customerId, 'insert', null, ['tenant_id' => $this->tenantId]);
        }
        $this->action('payment', $customerId, ['days' => $days, 'discount' => TranslogicaSyncComparison::tiersText($tiers)]);
        $this->noteLateDiscount($customerId, $days, $tiers);
    }

    /**
     * Skontofrist am oder nach dem Netto-Zahlungsziel wird übernommen und als interne Notiz zur Prüfung vermerkt
     * (Nutzerentscheidung 20.11.2026); die Notiz wird protokolliert und bei der Rücknahme entfernt.
     */
    private function noteLateDiscount(int $customerId, int $days, array $tiers): void
    {
        $late = array_values(array_filter($tiers, static fn(array $t): bool => (int)$t['days'] >= $days));
        if ($late === [] || !DatabaseSchema::hasColumn($this->pdo, 'customers', 'internal_note')) return;
        $s = $this->pdo->prepare('SELECT name FROM app_tenants WHERE id=?');
        $s->execute([$this->tenantId]);
        $tenant = trim((string)$s->fetchColumn()) ?: 'Mandant '.$this->tenantId;
        $finding = 'Skonto '.TranslogicaSyncComparison::tiersText($late).' liegt nicht vor dem Netto-Zahlungsziel '.$days.' Tage';
        $current = $this->lockCustomer($customerId);
        $existing = trim((string)($current['internal_note'] ?? ''));
        if (str_contains($existing, '('.$tenant.'): '.$finding)) return;
        $line = 'Translogica-Import '.date('d.m.Y').' ('.$tenant.'): '.$finding.' – bitte in Translogica und WeConnect prüfen.';
        $this->update('customers', $customerId, $customerId, $current, ['internal_note' => trim($existing."\n".$line)], 'customer');
        TenantLegacyCustomerMirror::sync($this->pdo, [$customerId]);
        $this->notes[] = $finding.'; als interne Notiz vermerkt.';
    }

    /** Bestandsmandanten-Spiegel wie beim Anlegen im Formular; neu entstandene Beziehungszeilen werden protokolliert. */
    private function mirror(int $customerId): void
    {
        $before = $this->relationTenants($customerId);
        TenantLegacyCustomerMirror::sync($this->pdo, [$customerId]);
        foreach (array_diff($this->relationTenants($customerId), $before) as $tenant) {
            $this->log('customer_tenant_relations', $customerId, $customerId, 'insert', null, ['tenant_id' => (int)$tenant, 'mirror' => true]);
        }
    }

    // ---------------------------------------------------------------- Rücknahme

    /**
     * Nimmt einen Schreiblauf zurück: angelegte Zeilen werden entfernt, geänderte auf die Vorwerte gesetzt – nur, wenn sie
     * seitdem unverändert und (bei Unternehmen/Adressen/Kontakten) nicht anderweitig verwendet sind. Neu angelegte
     * Unternehmen werden nur vollständig oder gar nicht zurückgenommen (Nutzerentscheidung 19.11.2026).
     *
     * @return array{undone:int,kept:int,notes:list<string>}
     */
    public function undo(int $runId, int $undoRunId, int $actor): array
    {
        $this->actor = $actor;
        $this->runId = $undoRunId;
        $s = $this->pdo->prepare('SELECT tenant_id FROM translogica_import_runs WHERE id=?');
        $s->execute([$runId]);
        $runTenant = (int)$s->fetchColumn();
        if ($runTenant < 1) throw new RuntimeException('Mandant des zurückzunehmenden Laufs fehlt.');
        return CustomerMasterAudit::within($runTenant, fn(): array => $this->undoRun($runId, $undoRunId, $actor));
    }

    /** @return array{undone:int,kept:int,notes:list<string>} */
    private function undoRun(int $runId, int $undoRunId, int $actor): array
    {
        $s = $this->pdo->prepare('SELECT * FROM translogica_import_log WHERE run_id=? AND undone_at IS NULL ORDER BY id');
        $s->execute([$runId]);
        $groups = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $entry) {
            $groups[(int)$entry['customer_id']][] = $entry;
        }
        $result = ['undone' => 0, 'kept' => 0, 'notes' => []];
        foreach (array_reverse($groups, true) as $customerId => $entries) {
            $created = array_filter($entries, static fn(array $e): bool => $e['table_name'] === 'customers' && $e['action'] === 'insert');
            $this->pdo->beginTransaction();
            try {
                if (!\App\Auth\SysadminAccess::allows($this->pdo, $actor, true)) throw new RuntimeException('Rücknahme nur durch aktive Sysadmins.');
                $kept = [];
                if ($created !== []) {
                    $conflict = $this->customerConflict($customerId, $entries);
                    if ($conflict !== '') throw new TranslogicaImportSkip($conflict);
                }
                foreach (array_reverse($entries) as $entry) {
                    $note = $this->undoEntry($entry);
                    if ($note !== '') {
                        if ($created !== []) throw new TranslogicaImportSkip($note);
                        $kept[(int)$entry['id']] = $note;
                    }
                }
                $mark = $this->pdo->prepare('UPDATE translogica_import_log SET undone_at=NOW(), undo_note=? WHERE id=?');
                foreach ($entries as $entry) {
                    $note = $kept[(int)$entry['id']] ?? null;
                    if ($note === null) { $mark->execute(['Rücknahme Lauf #'.$undoRunId, (int)$entry['id']]); $result['undone']++; }
                }
                $keepNote = $this->pdo->prepare('UPDATE translogica_import_log SET undo_note=? WHERE id=?');
                foreach ($kept as $id => $note) { $keepNote->execute([mb_substr($note, 0, 500), $id]); $result['kept']++; $result['notes'][] = 'Unternehmen '.$customerId.': '.$note; }
                $this->pdo->commit();
                if ($created !== []) {
                    ($this->audit)('translogica.import_undone', $actor, 'customer', (string)$customerId, ['run_id' => $runId, 'undo_run_id' => $undoRunId, 'deleted' => true]);
                }
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                $note = $e instanceof TranslogicaImportSkip ? $e->getMessage() : 'Fehler: '.mb_substr($e->getMessage(), 0, 300);
                $keepNote = $this->pdo->prepare('UPDATE translogica_import_log SET undo_note=? WHERE id=?');
                foreach ($entries as $entry) $keepNote->execute([mb_substr($note, 0, 500), (int)$entry['id']]);
                $result['kept'] += count($entries);
                $result['notes'][] = 'Unternehmen '.$customerId.': '.$note;
            }
        }
        return $result;
    }

    /** @return string leer = zurückgenommen bzw. bereits entfernt, sonst Grund */
    private function undoEntry(array $entry): string
    {
        $table = (string)$entry['table_name'];
        $id = (int)$entry['row_id'];
        $customerId = (int)$entry['customer_id'];
        $before = json_decode((string)($entry['before_json'] ?? ''), true);
        $after = json_decode((string)($entry['after_json'] ?? ''), true) ?: [];
        if ($table === 'customer_tenant_relations') {
            return $this->undoRelation($entry['action'], $customerId, is_array($before) ? $before : null, $after);
        }
        if ($table === 'customer_tenant_audit') {
            $this->pdo->prepare('DELETE FROM customer_tenant_audit WHERE id=?')->execute([$id]);
            return '';
        }
        $current = $this->row($table, $id, true);
        if ($entry['action'] === 'delete') {
            if ($current !== null) return $this->label($table).' '.$id.' existiert wieder bzw. noch – nicht wiederhergestellt.';
            $row = (array)$before;
            $this->pdo->prepare('INSERT INTO '.$table.' (`'.implode('`,`', array_keys($row)).'`) VALUES ('.implode(',', array_fill(0, count($row), '?')).')')->execute(array_values($row));
            if (isset(self::ENTITIES[$table])) CustomerMasterAudit::created($this->pdo, self::ENTITIES[$table], $id, $customerId, $this->actor);
            return '';
        }
        if ($entry['action'] === 'insert') {
            if ($current === null) return '';
            if ($this->changed($current, $after)) return $this->label($table).' wurde nach dem Import geändert.';
            $usage = $this->usage($table, $id);
            if ($usage !== '') return $this->label($table).' wird inzwischen verwendet ('.$usage.').';
            $entity = ['customers' => 'customer', 'customer_addresses' => 'address', 'customer_contacts' => 'contact'][$table] ?? null;
            $this->pdo->prepare('DELETE FROM '.$table.' WHERE id=?')->execute([$id]);
            if ($entity !== null) CustomerMasterAudit::deleted($this->pdo, $entity, $id, $customerId, $this->actor, $current);
            return '';
        }
        if ($current === null) return $this->label($table).' existiert nicht mehr.';
        if ($this->changed($current, $after)) return $this->label($table).' wurde nach dem Import geändert.';
        $entity = self::ENTITIES[$table] ?? null;
        $cols = DatabaseSchema::columns($this->pdo, $table);
        $sets = implode(', ', array_map(static fn(string $c): string => '`'.$c.'`=?', array_keys((array)$before)));
        $params = array_values((array)$before);
        if (isset($cols['updated_by'])) { $sets .= ', updated_by=?'; $params[] = $this->actor ?: null; }
        if (isset($cols['updated_at'])) $sets .= ', updated_at=NOW()';
        $this->pdo->prepare('UPDATE '.$table.' SET '.$sets.' WHERE id=?')->execute([...$params, $id]);
        if ($entity !== null) CustomerMasterAudit::updated($this->pdo, $entity, $id, $customerId, $this->actor, $current);
        if ($table === 'customers' && array_key_exists('internal_note', (array)$before)) TenantLegacyCustomerMirror::sync($this->pdo, [$customerId]);
        return '';
    }

    private function undoRelation(string $action, int $customerId, ?array $before, array $after): string
    {
        $tenant = (int)($after['tenant_id'] ?? 0);
        $terms = new TenantCustomerPaymentTerms($this->pdo);
        $current = $terms->read($tenant, $customerId);
        if (!empty($after['mirror'])) {
            $this->pdo->prepare('DELETE FROM customer_tenant_discount_tiers WHERE tenant_id=? AND customer_id=?')->execute([$tenant, $customerId]);
            $this->pdo->prepare('DELETE FROM customer_tenant_relations WHERE tenant_id=? AND customer_id=?')->execute([$tenant, $customerId]);
            return '';
        }
        if (!$current['exists']) return '';
        if ($current['payment_terms_days'] !== $after['payment_terms_days'] || $current['tiers'] !== $after['tiers']) {
            return 'Zahlungsziel/Skonto wurde nach dem Import geändert.';
        }
        if ($action === 'insert') {
            $this->pdo->prepare('DELETE FROM customer_tenant_discount_tiers WHERE tenant_id=? AND customer_id=?')->execute([$tenant, $customerId]);
            $this->pdo->prepare('DELETE FROM customer_tenant_relations WHERE tenant_id=? AND customer_id=?')->execute([$tenant, $customerId]);
            return '';
        }
        $context = ['tenant' => $tenant, 'actor' => $this->actor, 'expected' => TenantCustomerPaymentTerms::version($current)];
        $terms->save($context, $customerId, $before['payment_terms_days'] ?? null, (string)($before['invoice_cycle'] ?? ''), (array)($before['tiers'] ?? []));
        return '';
    }

    /** Neu angelegtes Unternehmen: nur ohne fremde Verwendung und ohne nicht protokollierte Zeilen zurücknehmbar. */
    private function customerConflict(int $customerId, array $entries): string
    {
        $logged = [];
        foreach ($entries as $entry) $logged[$entry['table_name']][(int)$entry['row_id']] = true;
        $usage = $this->usage('customers', $customerId);
        if ($usage !== '') return 'Unternehmen wird inzwischen verwendet ('.$usage.') und bleibt erhalten.';
        foreach (['customer_addresses', 'customer_contacts', 'customer_external_ids'] as $table) {
            $s = $this->pdo->prepare('SELECT id FROM '.$table.' WHERE customer_id=?');
            $s->execute([$customerId]);
            foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $id) {
                if (!isset($logged[$table][(int)$id])) return 'Unternehmen wurde nach dem Import ergänzt ('.$this->label($table).') und bleibt erhalten.';
            }
        }
        if (DatabaseSchema::tableExists($this->pdo, 'customer_tenant_audit')) {
            $s = $this->pdo->prepare('SELECT id FROM customer_tenant_audit WHERE customer_id=?');
            $s->execute([$customerId]);
            foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $id) {
                if (!isset($logged['customer_tenant_audit'][(int)$id])) return 'Mandantendaten wurden nach dem Import geändert; Unternehmen bleibt erhalten.';
            }
        }
        return '';
    }

    private function usage(string $table, int $id): string
    {
        $checks = ['customers' => self::CUSTOMER_USAGE, 'customer_addresses' => self::ADDRESS_USAGE, 'customer_contacts' => self::CONTACT_USAGE][$table] ?? [];
        $found = [];
        foreach ($checks as [$refTable, $column]) {
            if (!DatabaseSchema::tableExists($this->pdo, $refTable) || !DatabaseSchema::hasColumn($this->pdo, $refTable, $column)) continue;
            $s = $this->pdo->prepare('SELECT COUNT(*) FROM '.$refTable.' WHERE '.$column.'=?');
            $s->execute([$id]);
            if ((int)$s->fetchColumn() > 0) $found[] = $refTable;
        }
        return implode(', ', $found);
    }

    // ---------------------------------------------------------------- Hilfen

    private function tlNumberTaken(): bool
    {
        $s = $this->pdo->prepare("SELECT COUNT(*) FROM customer_external_ids WHERE source='translogica' AND is_active=1 AND tenant_id=? AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=?");
        $s->execute([$this->tenantId, strtoupper(str_replace(' ', '', trim($this->tlNo)))]);
        return (int)$s->fetchColumn() > 0;
    }

    private function customerByUid(string $uid): ?int
    {
        $s = $this->pdo->prepare("SELECT id, uid_number FROM customers WHERE uid_number IS NOT NULL AND uid_number<>'' AND REPLACE(REPLACE(REPLACE(UPPER(uid_number),' ',''),'-',''),'.','')=?");
        $s->execute([TranslogicaSyncComparison::uid($uid)]);
        $id = $s->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    private function lockCustomer(int $customerId): array
    {
        $s = $this->pdo->prepare('SELECT * FROM customers WHERE id=? FOR UPDATE');
        $s->execute([$customerId]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new TranslogicaImportSkip('Unternehmen '.$customerId.' existiert nicht mehr.');
        return $row;
    }

    private function lockRow(string $table, int $id, int $customerId): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM '.$table.' WHERE id=? AND customer_id=? FOR UPDATE');
        $s->execute([$id, $customerId]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function row(string $table, int $id, bool $lock = false): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM '.$table.' WHERE id=?'.($lock ? ' FOR UPDATE' : ''));
        $s->execute([$id]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @param array<string,mixed> $data */
    private function insert(string $table, array $data): int
    {
        $cols = DatabaseSchema::columns($this->pdo, $table);
        foreach (['created_at', 'updated_at'] as $ts) {
            if (isset($cols[$ts])) $data[$ts] = date('Y-m-d H:i:s');
        }
        $data = array_intersect_key($data, $cols);
        $this->pdo->prepare('INSERT INTO '.$table.' (`'.implode('`,`', array_keys($data)).'`) VALUES ('.implode(',', array_fill(0, count($data), '?')).')')->execute(array_values($data));
        $id = $this->pdo instanceof \App\Core\AuditedPDO ? $this->pdo->lastInsertIdForTable($table) : $this->pdo->lastInsertId();
        return (int)$id;
    }

    /** @param array<string,mixed> $current @param array<string,mixed> $set */
    private function update(string $table, int $id, int $customerId, array $current, array $set, ?string $entity): void
    {
        $before = array_intersect_key($current, $set);
        $cols = DatabaseSchema::columns($this->pdo, $table);
        $sets = implode(', ', array_map(static fn(string $c): string => '`'.$c.'`=?', array_keys($set)));
        $params = array_values($set);
        if (isset($cols['updated_by'])) { $sets .= ', updated_by=?'; $params[] = $this->actor ?: null; }
        if (isset($cols['updated_at'])) $sets .= ', updated_at=NOW()';
        $this->pdo->prepare('UPDATE '.$table.' SET '.$sets.' WHERE id=?')->execute([...$params, $id]);
        if ($entity !== null) CustomerMasterAudit::updated($this->pdo, $entity, $id, $customerId, $this->actor, $current);
        $after = array_intersect_key($this->row($table, $id) ?? [], $set);
        $this->log($table, $id, $customerId, 'update', $before, $after);
        foreach ($set as $column => $value) {
            if (in_array($table, ['customers', 'customer_addresses'], true)) $this->action('field', $customerId, ['table' => $table, 'field' => $column, 'old' => (string)($current[$column] ?? ''), 'new' => (string)($value ?? '')]);
        }
    }

    private function log(string $table, int $rowId, int $customerId, string $action, ?array $before, ?array $after): void
    {
        $this->pdo->prepare('INSERT INTO translogica_import_log (run_id, tenant_id, tl_customer_no, customer_id, table_name, row_id, action, before_json, after_json, created_at) VALUES (?,?,?,?,?,?,?,?,?,NOW())')
            ->execute([$this->runId, $this->tenantId, $this->tlNo, $customerId, $table, $rowId, $action,
                $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
                $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)]);
    }

    private function action(string $type, int $customerId, array $data): void
    {
        $this->actions[] = ['type' => $type, 'customer_id' => $customerId] + $data;
    }

    /** Vergleich mit dem protokollierten Stand (ohne Zeitstempel/Bearbeiter). */
    private function changed(array $current, array $after): bool
    {
        foreach ($after as $key => $value) {
            if (in_array($key, self::IGNORED, true) || !array_key_exists($key, $current)) continue;
            if ((string)($current[$key] ?? '') !== (string)($value ?? '')) return true;
        }
        return false;
    }

    private function relationTenants(int $customerId): array
    {
        if (!DatabaseSchema::tableExists($this->pdo, 'customer_tenant_relations')) return [];
        $s = $this->pdo->prepare('SELECT tenant_id FROM customer_tenant_relations WHERE customer_id=?');
        $s->execute([$customerId]);
        return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
    }

    private function maxTenantAuditId(): int
    {
        if (!DatabaseSchema::tableExists($this->pdo, 'customer_tenant_audit')) return 0;
        return (int)$this->pdo->query('SELECT COALESCE(MAX(id),0) FROM customer_tenant_audit')->fetchColumn();
    }

    private function label(string $table): string
    {
        return ['customers' => 'Unternehmen', 'customer_addresses' => 'Niederlassung', 'customer_contacts' => 'Ansprechpartner',
            'customer_external_ids' => 'TL-Nummer', 'customer_tenant_relations' => 'Zahlungsziel', TranslogicaContactDifferences::TABLE => 'Abweichung beim Ansprechpartner'][$table] ?? $table;
    }

    private function text(mixed $value, bool $upper = false): string
    {
        $text = TranslogicaSyncComparison::text($value ?? '');
        return $upper ? strtoupper($text) : $text;
    }

    private function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
