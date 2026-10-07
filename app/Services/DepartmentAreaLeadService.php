<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use Throwable;

/** Department leadership, called Bereichsleitung in the user interface. */
final class DepartmentAreaLeadService
{
    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo,'wenzel_department_lead_scopes') && DatabaseSchema::tableExists($pdo,'wenzel_department_leads');
    }

    /** A present department with an empty array deliberately has no leader. */
    public static function configured(PDO $pdo, ?int $tenant = null): array
    {
        if ($tenant !== null) return (new \App\Tenancy\TenantDepartmentContacts($pdo))->leaders($tenant);
        if (!self::ready($pdo)) return [];
        $stmt = $pdo->prepare('SELECT department_id FROM wenzel_department_lead_scopes');
        $stmt->execute();
        $groups = array_fill_keys(array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN)), []);
        $notDeleted = DatabaseSchema::hasColumn($pdo,'wenzel_contacts','deleted_at') ? ' AND wc.deleted_at IS NULL' : '';
        $stmt = $pdo->prepare('SELECT wc.*, wc.id AS contact_id, m.department_id FROM wenzel_department_leads m JOIN wenzel_contacts wc ON wc.id=m.contact_id WHERE wc.is_active=1'.$notDeleted.' ORDER BY wc.name,wc.id');
        $stmt->execute();
        foreach ($stmt->fetchAll() as $row) $groups[(int)$row['department_id']][] = $row;
        foreach ($groups as &$rows) $rows = PersonNameService::sorted($rows);
        unset($rows);
        return $groups;
    }

    public static function hasRole(PDO $pdo, int $contactId): bool
    {
        if (\App\Tenancy\TenantContactScope::enabled($pdo)) {
            $tenant = \App\Tenancy\TenantContactScope::forContacts($pdo, [$contactId]);
            foreach ((new \App\Tenancy\TenantDepartmentContacts($pdo))->leaders($tenant) as $department=>$rows) {
                $active=$pdo->prepare('SELECT is_active FROM wenzel_contact_departments WHERE id=?');$active->execute([$department]);
                if (!(int)$active->fetchColumn()) continue;
                foreach ($rows as $row) if ((int)$row['contact_id'] === $contactId) return true;
            }
            return false;
        }
        if (!self::ready($pdo)) return false;
        $notDeleted = DatabaseSchema::hasColumn($pdo,'wenzel_contacts','deleted_at') ? ' AND wc.deleted_at IS NULL' : '';
        $stmt = $pdo->prepare('SELECT 1 FROM wenzel_department_leads m JOIN wenzel_contacts wc ON wc.id=m.contact_id AND wc.is_active=1 JOIN wenzel_contact_departments d ON d.id=m.department_id AND d.is_active=1 WHERE m.contact_id=?'.$notDeleted.' LIMIT 1');
        $stmt->execute([$contactId]);
        return (bool)$stmt->fetchColumn();
    }

    public static function version(array $configured, int $departmentId): string
    {
        $ids = array_key_exists($departmentId,$configured) ? array_map(static fn(array $row): int => (int)$row['contact_id'],$configured[$departmentId]) : null;
        if (is_array($ids)) sort($ids, SORT_NUMERIC);
        return hash('sha256',json_encode($ids,JSON_THROW_ON_ERROR));
    }

    private static function ids(mixed $values): array
    {
        if (!is_array($values)) throw new DomainException('Ungültige Verantwortungszuordnung.');
        $ids = [];
        foreach ($values as $value) {
            if ((!is_int($value) && !is_string($value)) || !ctype_digit((string)$value) || (int)$value <= 0) throw new DomainException('Ungültiger Ansprechpartner oder ungültige Abteilung.');
            $ids[(int)$value] = (int)$value;
        }
        return array_values($ids);
    }

    /** Save the area, leadership matrix and dispatcher roles atomically. */
    public static function saveArea(PDO $pdo, array $post): int
    {
        $id = (int)($post['id'] ?? 0);
        $name = trim((string)($post['name'] ?? ''));
        if ($name === '' || mb_strlen($name)>150) throw new DomainException('Bitte einen Bereichsnamen mit höchstens 150 Zeichen eingeben.');
        $hasMatrix = isset($post['department_lead_matrix']);
        if ($hasMatrix && !self::ready($pdo)) throw new DomainException('Für abteilungsübergreifende Bereichsleitung ist Migration 323 erforderlich.');
        $departmentIds = $hasMatrix ? self::ids($post['department_lead_scopes'] ?? []) : [];
        $map = $post['department_area_leads'] ?? [];
        if (!is_array($map)) throw new DomainException('Ungültige Bereichsleiter-Auswahl.');
        foreach ($map as $departmentId => $values) if (!in_array((int)$departmentId,$departmentIds,true)) throw new DomainException('Bereichsleiter einer nicht ausgewählten Abteilung.');
        sort($departmentIds, SORT_NUMERIC);
        $selections = [];
        foreach ($departmentIds as $departmentId) $selections[$departmentId] = self::ids($map[$departmentId] ?? []);
        $dispatchers = self::ids($post['area_dispatchers'] ?? []);
        OfferContactSchemaService::ensureAreaRoles($pdo);
        if (!OfferContactSchemaService::areaRolesReady($pdo)) throw new DomainException('Die Verantwortungszuordnung ist noch nicht verfügbar.');
        $legacyLeaders = $hasMatrix && $id > 0 ? array_column(OfferContactAreaService::roleRows($pdo,'area_lead',$id),'contact_id') : [];
        $pdo->beginTransaction();
        try {
            if ($id > 0) {
                $stmt = $pdo->prepare('SELECT id FROM wenzel_contact_areas WHERE id=? FOR UPDATE'); $stmt->execute([$id]);
                if (!$stmt->fetchColumn()) throw new DomainException('Bereich nicht gefunden.');
                $pdo->prepare('UPDATE wenzel_contact_areas SET name=?,sort_order=?,is_active=?,updated_at=NOW() WHERE id=?')->execute([$name,max(0,(int)($post['sort_order']??100)),isset($post['is_active'])?1:0,$id]);
            } else {
                $pdo->prepare('INSERT INTO wenzel_contact_areas(name,sort_order,is_active,created_at,updated_at) VALUES(?,?,?,NOW(),NOW())')->execute([$name,max(0,(int)($post['sort_order']??100)),isset($post['is_active'])?1:0]);
                $id = (int)$pdo->lastInsertId();
            }
            // Lock all departments in a stable order before reading the shared configuration.
            foreach ($departmentIds as $departmentId) {
                $check = $pdo->prepare('SELECT id FROM wenzel_contact_departments WHERE id=? FOR UPDATE'); $check->execute([$departmentId]);
                if (!$check->fetchColumn()) throw new DomainException('Abteilung nicht gefunden.');
            }
            $current = self::configured($pdo);
            foreach ($selections as $departmentId => $contactIds) {
                if (isset($post['department_lead_versions'][$departmentId]) && !hash_equals(self::version($current,$departmentId),(string)$post['department_lead_versions'][$departmentId])) throw new DomainException('Die Bereichsleitung wurde zwischenzeitlich geändert. Bitte die Matrix neu laden.');
                foreach ($contactIds as $contactId) {
                    $notDeleted = DatabaseSchema::hasColumn($pdo,'wenzel_contacts','deleted_at') ? ' AND deleted_at IS NULL' : '';
                    $check = $pdo->prepare('SELECT id FROM wenzel_contacts WHERE id=? AND is_active=1'.$notDeleted); $check->execute([$contactId]);
                    if (!$check->fetchColumn()) throw new DomainException('Ein ausgewählter Bereichsleiter ist nicht mehr aktiv. Bitte die Matrix neu laden.');
                }
                $check = $pdo->prepare('SELECT 1 FROM wenzel_department_lead_scopes WHERE department_id=?'); $check->execute([$departmentId]);
                if (!$check->fetchColumn()) $pdo->prepare('INSERT INTO wenzel_department_lead_scopes(department_id) VALUES(?)')->execute([$departmentId]);
                $pdo->prepare('DELETE FROM wenzel_department_leads WHERE department_id=?')->execute([$departmentId]);
                foreach ($contactIds as $contactId) $pdo->prepare('INSERT INTO wenzel_department_leads(department_id,contact_id) VALUES(?,?)')->execute([$departmentId,$contactId]);
            }
            // Preserve legacy rows; readers use them only for departments not yet configured.
            $leaders = $hasMatrix
                ? $legacyLeaders
                : self::ids($post['area_leads'] ?? []);
            if (!isset($post['area_metadata_only'])) OfferContactAreaService::saveAreaRoles($pdo,$id,array_values(array_unique($leaders)),$dispatchers,true);
            $pdo->commit();
            return $id;
        } catch (Throwable $error) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $error; }
    }
}
