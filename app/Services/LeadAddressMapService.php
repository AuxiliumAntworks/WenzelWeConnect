<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use Throwable;
use App\Tenancy\{LeadRecordAccess,LeadRequestContext};

final class LeadAddressMapService
{
    public function __construct(private AddressMapSnapshotService $maps = new AddressMapSnapshotService()) {}

    public static function ready(PDO $pdo): bool
    {
        return AddressMapSnapshotService::ready($pdo) && DatabaseSchema::tableExists($pdo, 'lead_address_maps');
    }

    /**
     * Fachbereich Leads (25.11.2026): maps belong to a tenant (migration 461). A lead uses maps of its own tenant; maps
     * without tenant (pre-tenancy stock) only for the legacy owner. No restriction without tenant mode.
     */
    public static function mapAllowed(PDO $pdo, ?LeadRecordAccess $access, array $map): bool
    {
        if (!$access || !array_key_exists('tenant_id', $map)) return true;
        if ($map['tenant_id'] !== null && $map['tenant_id'] !== '') return (int)$map['tenant_id'] === $access->tenant;
        return $access->tenant === (new \App\Tenancy\LeadTenantOwnership($pdo))->legacyTenant();
    }

    public function pageData(PDO $pdo, array $lead, bool $canEdit): array
    {
        $access=LeadRequestContext::access($pdo);
        $access?->requireRecord((int)$lead['id']);
        if($access)$canEdit=$canEdit && $access->allowed(true);
        $ready = self::ready($pdo);
        $assigned = [];
        if ($ready) {
            $tenantColumn = DatabaseSchema::hasColumn($pdo, 'customer_address_maps', 'tenant_id') ? ',m.tenant_id' : '';
            $stmt = $pdo->prepare('SELECT m.id,m.customer_id,m.title,m.created_at'.$tenantColumn.' FROM lead_address_maps a JOIN customer_address_maps m ON m.id=a.map_id WHERE a.lead_id=:lead ORDER BY a.created_at,m.id');
            $stmt->execute([':lead' => (int)$lead['id']]);
            $assigned = array_values(array_filter($stmt->fetchAll(PDO::FETCH_ASSOC), fn(array $map): bool => self::mapAllowed($pdo, $access, $map)));
        }
        $canEdit = $ready && $canEdit && empty($lead['deleted_at']);
        $available = $canEdit ? $this->maps->forCustomer($pdo, (int)($lead['customer_id'] ?? 0)) : [];
        if ($access && $available && DatabaseSchema::hasColumn($pdo, 'customer_address_maps', 'tenant_id')) {
            // forCustomer() returns no tenant column; one query for the tenant of the listed maps.
            $ids = array_map(static fn(array $m): int => (int)$m['id'], $available);
            $s = $pdo->prepare('SELECT id,tenant_id FROM customer_address_maps WHERE id IN ('.implode(',', array_fill(0, count($ids), '?')).')');
            $s->execute($ids);
            $tenants = $s->fetchAll(PDO::FETCH_KEY_PAIR);
            $available = array_values(array_filter($available, fn(array $m): bool => self::mapAllowed($pdo, $access, ['tenant_id' => $tenants[(int)$m['id']] ?? null])));
        }
        $used = array_column($assigned, 'id');
        $available = array_values(array_filter($available, fn($map) => !in_array($map['id'], $used)));
        return compact('ready', 'canEdit', 'assigned', 'available');
    }

    public function selection(PDO $pdo, int $mapId, ?LeadRecordAccess $access=null): array
    {
        if (!self::ready($pdo)) throw new DomainException('Bitte zuerst die Datenbankmigration 320 ausführen.');
        $map = $this->maps->find($pdo, $mapId);
        $access ??= LeadRequestContext::access($pdo);
        // Lead-Zuordnung aus dem Kartenwerkzeug im Mandantenweg (26.11.2026): nur Karten des eigenen Mandanten (wie assign()).
        if (!self::mapAllowed($pdo, $access, $map)) throw new DomainException('Gespeicherte Karte nicht gefunden.');
        $filter=$access?->filter(true) ?? ['where'=>'l.deleted_at IS NULL','params'=>[]];
        $stmt = $pdo->prepare('SELECT l.id,l.subject FROM leads l WHERE l.customer_id=:customer AND '.$filter['where'].' AND NOT EXISTS (SELECT 1 FROM lead_address_maps a WHERE a.lead_id=l.id AND a.map_id=:map) ORDER BY l.subject,l.id');
        $stmt->execute([':customer' => $map['customer_id'], ':map' => $mapId]+$filter['params']);
        return ['map' => $map, 'leads' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    }

    public function assign(PDO $pdo, int $leadId, int $mapId, int $actorId, bool $remove = false, ?LeadRecordAccess $access=null): void
    {
        if (!self::ready($pdo)) throw new DomainException('Bitte zuerst die Datenbankmigration 320 ausführen.');
        $pdo->beginTransaction();
        try {
            $access ??= LeadRequestContext::access($pdo);
            if($access && $access->actor!==$actorId)throw new DomainException('Ungültiger Benutzerbezug.');
            $access?->requireRecord($leadId,true);
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $stmt = $pdo->prepare('SELECT id,customer_id,deleted_at FROM leads WHERE id=:id'.$lock);
            $stmt->execute([':id' => $leadId]);
            $lead = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$lead || !empty($lead['deleted_at'])) throw new DomainException('Lead nicht gefunden oder gelöscht.');
            // Same map lock as deletion: a referenced image cannot disappear during assignment.
            $map = $this->maps->find($pdo, $mapId, true);
            if (!$remove && !self::mapAllowed($pdo, $access, $map)) throw new DomainException('Gespeicherte Karte nicht gefunden.');
            if (!$remove && (int)$lead['customer_id'] !== (int)$map['customer_id']) throw new DomainException('Karte und Lead müssen zum selben Kunden gehören.');
            if ($remove) {
                $stmt = $pdo->prepare('DELETE FROM lead_address_maps WHERE lead_id=:lead AND map_id=:map');
                $stmt->execute([':lead' => $leadId, ':map' => $mapId]);
            } else {
                // Mandanten-Karten liegen unter tenants/<Mandant>/ (TenantAddressMapFiles); gleiche Prüfung wie bei der
                // Angebotszuordnung. Karten ohne Mandant prüft weiterhin der bisherige Speicher.
                if ($access && isset($map['tenant_id']) && $map['tenant_id'] !== null && $map['tenant_id'] !== '') {
                    if ((new \App\Tenancy\TenantAddressMapFiles(dirname($this->maps->root(), 2)))->existing((int)$map['tenant_id'], (string)$map['image_name']) === null) {
                        throw new DomainException('Die Kartendatei fehlt. Bitte die Karte im Werkzeug erneut speichern.');
                    }
                } else {
                    $this->maps->imagePath($map);
                }
                $stmt = $pdo->prepare('SELECT map_id FROM lead_address_maps WHERE lead_id=:lead AND map_id=:map');
                $stmt->execute([':lead' => $leadId, ':map' => $mapId]);
                if ($stmt->fetchColumn() === false) {
                    $stmt = $pdo->prepare('INSERT INTO lead_address_maps (lead_id,map_id,created_by,created_at) VALUES (:lead,:map,:actor,NOW())');
                    $stmt->execute([':lead' => $leadId, ':map' => $mapId, ':actor' => $actorId]);
                }
            }
            $pdo->prepare('UPDATE leads SET updated_at=NOW(),updated_by=:actor WHERE id=:id')->execute([':actor' => $actorId, ':id' => $leadId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
