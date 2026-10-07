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

    public function pageData(PDO $pdo, array $lead, bool $canEdit): array
    {
        $access=LeadRequestContext::access($pdo);
        $access?->requireRecord((int)$lead['id']);
        if($access)$canEdit=$canEdit && $access->allowed(true);
        $ready = self::ready($pdo);
        $assigned = [];
        if ($ready) {
            $stmt = $pdo->prepare('SELECT m.id,m.customer_id,m.title,m.created_at FROM lead_address_maps a JOIN customer_address_maps m ON m.id=a.map_id WHERE a.lead_id=:lead ORDER BY a.created_at,m.id');
            $stmt->execute([':lead' => (int)$lead['id']]);
            $assigned = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        $canEdit = $ready && $canEdit && empty($lead['deleted_at']);
        $available = $canEdit ? $this->maps->forCustomer($pdo, (int)($lead['customer_id'] ?? 0)) : [];
        $used = array_column($assigned, 'id');
        $available = array_values(array_filter($available, fn($map) => !in_array($map['id'], $used)));
        return compact('ready', 'canEdit', 'assigned', 'available');
    }

    public function selection(PDO $pdo, int $mapId, ?LeadRecordAccess $access=null): array
    {
        if (!self::ready($pdo)) throw new DomainException('Bitte zuerst die Datenbankmigration 320 ausführen.');
        $map = $this->maps->find($pdo, $mapId);
        $access ??= LeadRequestContext::access($pdo);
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
            if (!$remove && (int)$lead['customer_id'] !== (int)$map['customer_id']) throw new DomainException('Karte und Lead müssen zum selben Kunden gehören.');
            if ($remove) {
                $stmt = $pdo->prepare('DELETE FROM lead_address_maps WHERE lead_id=:lead AND map_id=:map');
                $stmt->execute([':lead' => $leadId, ':map' => $mapId]);
            } else {
                $this->maps->imagePath($map);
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
