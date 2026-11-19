<?php

declare(strict_types=1);

namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use App\Tenancy\TenantLegacyOwner;
use PDO;
use RuntimeException;

/**
 * TL-Kundennummer je Mandant (Nutzerentscheidungen 19.11.2026, `_docs/translogica-import-konzept.md`).
 *
 * - Gespeichert in `customer_external_ids` (source = translogica) mit `tenant_id` (Migration 527).
 * - Angezeigt werden immer alle Mandanten mit Translogica-Firma (`translogica_company_tenants`) als eigene Felder.
 * - Ändern darf ein Benutzer nur die Nummer seines Mandanten im aktuellen Kontext (ohne Mandantenkontext: Bestandsmandant);
 *   aktive globale Sysadmins alle (gemeinsame Live-Prüfung `SysadminAccess`).
 * - Eindeutigkeit „nur bei einer Adresse aktiv“ gilt je Mandant.
 * Ohne Migration 527 oder ohne Mandantenzuordnung ist der Dienst ausgeschaltet; dann gilt das bisherige Einzelfeld.
 */
final class TranslogicaTenantNumbers
{
    public function __construct(private readonly PDO $pdo) {}

    public function enabled(): bool
    {
        return DatabaseSchema::hasColumn($this->pdo, 'customer_external_ids', 'tenant_id') && $this->tenants() !== [];
    }

    /** @return array<int,string> tenant_id => Anzeigename, in Mandantenreihenfolge */
    public function tenants(): array
    {
        if (!DatabaseSchema::tableExists($this->pdo, 'translogica_company_tenants') || !DatabaseSchema::tableExists($this->pdo, 'app_tenants')) {
            return [];
        }
        $rows = $this->pdo->query('SELECT DISTINCT t.id, t.name FROM translogica_company_tenants m JOIN app_tenants t ON t.id = m.tenant_id ORDER BY t.id')->fetchAll(PDO::FETCH_ASSOC);
        $tenants = [];
        foreach ($rows as $row) $tenants[(int)$row['id']] = (string)$row['name'];
        return $tenants;
    }

    /**
     * Mandanten, deren Nummer der Benutzer ändern darf.
     *
     * @param array<string,mixed>|null $tenantContext Ergebnis von TenantCustomerRelation::context() (null = Bestandspfad)
     * @return list<int>
     */
    public function editableTenants(?array $tenantContext, int $actorId): array
    {
        $tenants = array_keys($this->tenants());
        if ($actorId > 0 && SysadminAccess::allows($this->pdo, $actorId)) {
            return $tenants;
        }
        $own = $tenantContext !== null ? (int)($tenantContext['tenant'] ?? 0) : TenantLegacyOwner::id($this->pdo);
        return in_array($own, $tenants, true) ? [$own] : [];
    }

    /**
     * Aktive TL-Zuordnung je Mandant für Hauptadresse (null) oder Niederlassung.
     *
     * @return array<int,array{id:int,source_customer_number:string,external_address_id:string}>
     */
    public function load(int $customerId, ?int $customerAddressId): array
    {
        $result = [];
        if ($customerId <= 0 || !$this->enabled()) return $result;
        foreach (array_keys($this->tenants()) as $tenantId) {
            $row = CustomerExternalMappingService::addressMapping($this->pdo, 'translogica', $customerId, $customerAddressId, $tenantId);
            if ($row !== null && (int)($row['is_active'] ?? 0) === 1) {
                $result[$tenantId] = ['id' => (int)$row['id'], 'source_customer_number' => (string)($row['source_customer_number'] ?? ''), 'external_address_id' => (string)($row['external_address_id'] ?? '')];
            }
        }
        return $result;
    }

    /**
     * Prüft die geposteten Nummern der änderbaren Mandanten auf Eindeutigkeit je Mandant (vor dem Speichern, ohne Schreiben).
     *
     * @param array<int|string,mixed> $posted tenant_id => Nummer
     */
    public function assertAvailable(int $customerId, ?int $customerAddressId, array $posted, array $editable): void
    {
        foreach ($editable as $tenantId) {
            $number = trim((string)($posted[$tenantId] ?? ''));
            if ($number === '') continue;
            $existing = CustomerExternalMappingService::addressMapping($this->pdo, 'translogica', $customerId, $customerAddressId, $tenantId);
            CustomerExternalMappingService::assertSourceCustomerNumberAvailable($this->pdo, 'translogica', $number, $customerId, $customerAddressId, (int)($existing['id'] ?? 0), $tenantId);
        }
    }

    /**
     * Speichert die Nummern der änderbaren Mandanten; andere Mandanten bleiben unverändert. Leeres Feld deaktiviert die Zuordnung.
     *
     * @param array<int|string,mixed> $posted tenant_id => Nummer
     * @param list<int> $editable
     */
    public function save(int $customerId, ?int $customerAddressId, array $posted, array $editable, string $customerName, int $actorId): void
    {
        if (!$this->enabled()) throw new RuntimeException('TL-Nummern je Mandant benötigen Migration 527.');
        foreach ($editable as $tenantId) {
            if (!array_key_exists($tenantId, $posted) && !array_key_exists((string)$tenantId, $posted)) continue;
            $number = trim((string)($posted[$tenantId] ?? $posted[(string)$tenantId] ?? ''));
            $existing = CustomerExternalMappingService::addressMapping($this->pdo, 'translogica', $customerId, $customerAddressId, $tenantId);
            if ($number === '') {
                CustomerExternalMappingService::clearAddressMapping($this->pdo, 'translogica', $customerId, $customerAddressId, $actorId, $tenantId);
                continue;
            }
            if ($existing !== null && (int)$existing['is_active'] === 1 && CustomerExternalMappingService::sameNumber((string)$existing['source_customer_number'], $number)) {
                continue;
            }
            CustomerExternalMappingService::saveMapping($this->pdo, 'translogica', (string)($existing['external_address_id'] ?? ''), $customerId, $customerAddressId, $number, $customerName, $actorId, false, false, $tenantId);
        }
    }
}
