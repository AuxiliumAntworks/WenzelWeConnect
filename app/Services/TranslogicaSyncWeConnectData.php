<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Lädt den für den Translogica-Testlauf nötigen WeConnect-Stand mit wenigen gebündelten Abfragen (nur lesend).
 * Kunden-Stammdaten sind mandantenübergreifend; Zahlungsbedingungen je Mandant (customer_tenant_relations).
 */
final class TranslogicaSyncWeConnectData
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string,mixed> */
    public function load(): array
    {
        $customerColumns = DatabaseSchema::columns($this->pdo, 'customers');
        $optional = static fn(string $column, string $alias): string => isset($customerColumns[$column]) ? $column.' AS '.$alias : "'' AS ".$alias;
        $customers = [];
        $byUid = [];
        $sql = 'SELECT id, name, '.$optional('name_addition', 'name_addition').', street, zip, city, country_code, uid_number, '
            .$optional('customer_type_code', 'type_code').', '.$optional('uid_absence_reason', 'uid_absence').', '.$optional('tl_match_code', 'tl_match_code').' FROM customers';
        $hasMatchCode = isset($customerColumns['tl_match_code']);
        foreach ($this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int)$row['id'];
            $uid = TranslogicaSyncComparison::uid((string)$row['uid_number']);
            $customers[$id] = [
                'name' => TranslogicaSyncComparison::text($row['name']),
                'name_addition' => TranslogicaSyncComparison::text($row['name_addition']),
                'street' => TranslogicaSyncComparison::text($row['street']),
                'zip' => TranslogicaSyncComparison::text($row['zip']),
                'city' => TranslogicaSyncComparison::text($row['city']),
                'country_code' => strtoupper(TranslogicaSyncComparison::text($row['country_code'])),
                'uid' => $uid,
                'private' => $row['type_code'] === 'private_person' || $row['uid_absence'] === 'private_person',
            ];
            // Matchcode nur, wenn die Spalte existiert (Migration 525); sonst kein Vergleich.
            if ($hasMatchCode) $customers[$id]['match_code'] = TranslogicaSyncComparison::text($row['tl_match_code']);
            if ($uid !== '') $byUid[$uid][] = $id;
        }

        $addressColumns = DatabaseSchema::columns($this->pdo, 'customer_addresses');
        $branches = [];
        $branchMatchCode = isset($addressColumns['tl_match_code']);
        $sql = 'SELECT id, customer_id, name, '.(isset($addressColumns['name_addition']) ? 'name_addition' : "''").' AS name_addition, street, zip, city, country_code'
            .', '.($branchMatchCode ? 'tl_match_code' : "''").' AS tl_match_code'
            ." FROM customer_addresses WHERE address_type = 'branch'";
        foreach ($this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $branch = [
                'id' => (int)$row['id'],
                'name' => TranslogicaSyncComparison::text($row['name']),
                'name_addition' => TranslogicaSyncComparison::text($row['name_addition']),
                'street' => TranslogicaSyncComparison::text($row['street']),
                'zip' => TranslogicaSyncComparison::text($row['zip']),
                'city' => TranslogicaSyncComparison::text($row['city']),
                'country_code' => strtoupper(TranslogicaSyncComparison::text($row['country_code'])),
            ];
            if ($branchMatchCode) $branch['match_code'] = TranslogicaSyncComparison::text($row['tl_match_code']);
            $branches[(int)$row['customer_id']][] = $branch;
        }

        $byTlNo = [];
        $tlNoByCustomer = [];
        $branchByTlAddress = [];
        // TL-Nummer je Mandant (Migration 527, Nutzerentscheidungen 19.11.2026): Zuordnung über Nummer UND Mandant.
        $tenantScoped = DatabaseSchema::hasColumn($this->pdo, 'customer_external_ids', 'tenant_id');
        $legacyTenant = $tenantScoped ? \App\Tenancy\TenantLegacyOwner::id($this->pdo) : 0;
        $byTlNoTenant = [];
        $tlNoByCustomerTenant = [];
        $stmt = $this->pdo->query("SELECT customer_id, customer_address_id, source_customer_number, external_address_id".($tenantScoped ? ', tenant_id' : '')." FROM customer_external_ids WHERE source = 'translogica' AND is_active = 1");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $customerId = (int)$row['customer_id'];
            $number = TranslogicaSyncComparison::numberKey((string)$row['source_customer_number']);
            if ($number !== '') {
                $byTlNo[$number][] = $customerId;
                $tlNoByCustomer[$customerId][$number] = $number;
                if ($tenantScoped) {
                    $rowTenant = (int)($row['tenant_id'] ?? 0) ?: $legacyTenant;
                    $byTlNoTenant[$rowTenant][$number][] = $customerId;
                    $tlNoByCustomerTenant[$rowTenant][$customerId][$number] = $number;
                }
            }
            if ($row['customer_address_id'] !== null && (string)$row['external_address_id'] !== '') {
                $branchByTlAddress[TranslogicaSyncComparison::guid((string)$row['external_address_id'])] = (int)$row['customer_address_id'];
            }
        }
        foreach ($this->pdo->query("SELECT customer_id, customer_number FROM customer_system_numbers WHERE system_code = 'TL'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $number = TranslogicaSyncComparison::numberKey((string)$row['customer_number']);
            if ($number === '') continue;
            $customerId = (int)$row['customer_id'];
            $byTlNo[$number][] = $customerId;
            $tlNoByCustomer[$customerId][$number] = $number;
            // Alte TL-Systemnummer (ohne Mandant) gilt für den Bestandsmandanten.
            if ($tenantScoped) {
                $byTlNoTenant[$legacyTenant][$number][] = $customerId;
                $tlNoByCustomerTenant[$legacyTenant][$customerId][$number] = $number;
            }
        }
        foreach ($byTlNo as $number => $ids) $byTlNo[$number] = array_values(array_unique($ids));
        foreach ($tlNoByCustomer as $customerId => $numbers) $tlNoByCustomer[$customerId] = array_values($numbers);
        foreach ($byTlNoTenant as $tenantId => $numbers) {
            foreach ($numbers as $number => $ids) $byTlNoTenant[$tenantId][$number] = array_values(array_unique($ids));
        }
        // Eigene Schleifenvariable: $customers enthält die Unternehmensdaten und darf nicht überschrieben werden (Fehler 19.11.2026).
        foreach ($tlNoByCustomerTenant as $tenantId => $numbersByCustomer) {
            foreach ($numbersByCustomer as $customerId => $numbers) $tlNoByCustomerTenant[$tenantId][$customerId] = array_values($numbers);
        }

        $payments = [];
        if (DatabaseSchema::tableExists($this->pdo, 'customer_tenant_relations')) {
            foreach ($this->pdo->query('SELECT tenant_id, customer_id, payment_terms_days FROM customer_tenant_relations')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $payments[(int)$row['tenant_id']][(int)$row['customer_id']] = ['days' => $row['payment_terms_days'] === null ? null : (int)$row['payment_terms_days'], 'tiers' => []];
            }
            if (DatabaseSchema::tableExists($this->pdo, 'customer_tenant_discount_tiers')) {
                foreach ($this->pdo->query('SELECT tenant_id, customer_id, days, discount_percent FROM customer_tenant_discount_tiers ORDER BY tenant_id, customer_id, sort_order')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $payments[(int)$row['tenant_id']][(int)$row['customer_id']]['tiers'][] = ['days' => (int)$row['days'], 'percent' => (float)$row['discount_percent']];
                    $payments[(int)$row['tenant_id']][(int)$row['customer_id']]['days'] ??= null;
                }
            }
        }

        $contacts = [];
        // Position/Telefon/Mobil nur für die Detailansicht des Testlaufs (Nutzerauftrag 19.11.2026).
        $contactColumns = DatabaseSchema::columns($this->pdo, 'customer_contacts');
        $contactOptional = static fn(string $column): string => isset($contactColumns[$column]) ? $column : "'' AS ".$column;
        // Zusatzfelder für den Auffüllplan (Nutzerentscheidung 19.11.2026, Migration 521); fehlende Spalten gelten als leer.
        $contactText = ['salutation', 'title', 'department', 'language_code', 'email_2', 'phone_2', 'phone_private', 'function_label'];
        $contactFlags = TranslogicaContactFill::FLAGS;
        $contactNumeric = static fn(string $column): string => isset($contactColumns[$column]) ? $column : '0 AS '.$column;
        $sql = 'SELECT customer_id, first_name, last_name, email, '.$contactOptional('position').', '.$contactOptional('phone').', '.$contactOptional('mobile')
            .', '.implode(', ', array_map($contactOptional, $contactText))
            .', '.(isset($contactColumns['customer_address_id']) ? 'customer_address_id' : 'NULL AS customer_address_id')
            .', '.implode(', ', array_map($contactNumeric, array_merge($contactFlags, ['is_function_mailbox'])))
            ." FROM customer_contacts WHERE status <> 'archived'";
        foreach ($this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $contact = [
                'first_name' => TranslogicaSyncComparison::text($row['first_name']),
                'last_name' => TranslogicaSyncComparison::text($row['last_name']),
                'email' => TranslogicaSyncComparison::text($row['email']),
                'position' => TranslogicaSyncComparison::text($row['position']),
                'phone' => TranslogicaSyncComparison::text($row['phone']),
                'mobile' => TranslogicaSyncComparison::text($row['mobile']),
            ];
            foreach ($contactText as $column) {
                $value = TranslogicaSyncComparison::text($row[$column]);
                if ($value !== '') $contact[$column] = $value;
            }
            if ((int)($row['customer_address_id'] ?? 0) > 0) $contact['customer_address_id'] = (int)$row['customer_address_id'];
            // Funktionspostfach (Nutzerauftrag 19.11.2026, Migration 522).
            if ((int)($row['is_function_mailbox'] ?? 0) === 1) $contact['is_function_mailbox'] = 1;
            foreach ($contactFlags as $flag) {
                if ((int)($row[$flag] ?? 0) === 1) $contact[$flag] = 1;
            }
            $contacts[(int)$row['customer_id']][] = $contact;
        }

        // Entscheidungen je Mandant und TL-Nummer (Freigeben, Ausschließen, Zuordnen; Migration 527, Nutzer 19.11.2026).
        $decisions = [];
        if (DatabaseSchema::tableExists($this->pdo, 'translogica_row_decisions')) {
            foreach ($this->pdo->query('SELECT tenant_id, tl_customer_no, decision, customer_id FROM translogica_row_decisions')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $decisions[(int)$row['tenant_id']][(string)$row['tl_customer_no']] = ['decision' => (string)$row['decision'], 'customer_id' => $row['customer_id'] === null ? null : (int)$row['customer_id']];
            }
        }

        return [
            'decisions' => $decisions,
            'customers' => $customers,
            'by_uid' => $byUid,
            'by_tl_no' => $byTlNo,
            'tl_no_by_customer' => $tlNoByCustomer,
            'tenant_scoped' => $tenantScoped,
            'by_tl_no_tenant' => $byTlNoTenant,
            'tl_no_by_customer_tenant' => $tlNoByCustomerTenant,
            'branches' => $branches,
            'branch_by_tl_address' => $branchByTlAddress,
            'payments' => $payments,
            'contacts' => $contacts,
            'vies' => TranslogicaViesQueue::latestResults($this->pdo),
            'vies_pending' => (new TranslogicaViesQueue($this->pdo))->pendingUids(),
            'vies_thresholds' => array_intersect_key(TranslogicaViesThresholds::load($this->pdo), ['same' => 0, 'review' => 0]),
        ];
    }

    /** @return array<string,int> CfgCompanyID => tenant_id */
    public function companyTenants(): array
    {
        $map = [];
        foreach ($this->pdo->query('SELECT cfg_company_id, tenant_id FROM translogica_company_tenants')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[TranslogicaSyncComparison::guid((string)$row['cfg_company_id'])] = (int)$row['tenant_id'];
        }
        return $map;
    }
}
