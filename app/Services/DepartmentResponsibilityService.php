<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use Throwable;

/** Area > department > leadership, independent of individual employees' area roles. */
final class DepartmentResponsibilityService
{
    public static function ready(PDO $pdo): bool
    {
        return DepartmentAreaLeadService::ready($pdo) && DatabaseSchema::tableExists($pdo,'wenzel_department_area_assignment');
    }

    public static function assignments(PDO $pdo): array
    {
        if (!DatabaseSchema::tableExists($pdo,'wenzel_department_area_assignment')) return [];
        $rows=$pdo->query('SELECT m.department_id,m.area_id,a.is_active AS area_active,d.is_active AS department_active FROM wenzel_department_area_assignment m JOIN wenzel_contact_areas a ON a.id=m.area_id JOIN wenzel_contact_departments d ON d.id=m.department_id')->fetchAll();
        $result=[];
        foreach ($rows as $row) $result[(int)$row['department_id']]=$row;
        return $result;
    }

    public static function version(array $assignments,array $leaders,int $departmentId): string
    {
        return hash('sha256',json_encode([(int)($assignments[$departmentId]['area_id']??0),DepartmentAreaLeadService::version($leaders,$departmentId)],JSON_THROW_ON_ERROR));
    }

    public static function save(PDO $pdo,array $post): int
    {
        if (!self::ready($pdo)) throw new DomainException('Für diese Zuordnung sind die Migrationen 323 und 324 erforderlich.');
        $departmentId=self::id($post['department_id']??null);
        $areaId=self::id($post['area_id']??null);
        $values=$post['lead_contact_ids']??[];
        if (!is_array($values)) throw new DomainException('Ungültige Bereichsleitung.');
        $ids=[];
        foreach ($values as $value) {
            if ($value === '') continue; // Optional empty selection means no leadership.
            $id=self::id($value); $ids[$id]=$id;
        }
        if (!is_string($post['version']??null)) throw new DomainException('Bitte die Zuordnung neu öffnen.');
        $pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare('SELECT id FROM wenzel_contact_departments WHERE id=? AND is_active=1 FOR UPDATE');$stmt->execute([$departmentId]);
            if (!$stmt->fetchColumn()) throw new DomainException('Bitte eine aktive Abteilung wählen.');
            $assignments=self::assignments($pdo);$leaders=DepartmentAreaLeadService::configured($pdo);
            if (!hash_equals(self::version($assignments,$leaders,$departmentId),$post['version'])) throw new DomainException('Die Zuordnung wurde zwischenzeitlich geändert. Bitte neu prüfen und speichern.');
            $stmt=$pdo->prepare('SELECT id FROM wenzel_contact_areas WHERE id=? AND is_active=1');$stmt->execute([$areaId]);
            if (!$stmt->fetchColumn()) throw new DomainException('Bitte einen aktiven Bereich wählen.');
            $notDeleted=DatabaseSchema::hasColumn($pdo,'wenzel_contacts','deleted_at')?' AND deleted_at IS NULL':'';
            foreach ($ids as $id) {
                $stmt=$pdo->prepare('SELECT id FROM wenzel_contacts WHERE id=? AND is_active=1'.$notDeleted);$stmt->execute([$id]);
                if (!$stmt->fetchColumn()) throw new DomainException('Eine ausgewählte Bereichsleitung ist nicht mehr verfügbar. Bitte neu wählen.');
            }
            if (isset($assignments[$departmentId])) $pdo->prepare('UPDATE wenzel_department_area_assignment SET area_id=? WHERE department_id=?')->execute([$areaId,$departmentId]);
            else $pdo->prepare('INSERT INTO wenzel_department_area_assignment(department_id,area_id) VALUES(?,?)')->execute([$departmentId,$areaId]);
            if (!array_key_exists($departmentId,$leaders)) $pdo->prepare('INSERT INTO wenzel_department_lead_scopes(department_id) VALUES(?)')->execute([$departmentId]);
            $pdo->prepare('DELETE FROM wenzel_department_leads WHERE department_id=?')->execute([$departmentId]);
            foreach ($ids as $id) $pdo->prepare('INSERT INTO wenzel_department_leads(department_id,contact_id) VALUES(?,?)')->execute([$departmentId,$id]);
            $pdo->commit();
            return $departmentId;
        } catch (Throwable $error) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $error; }
    }

    private static function id(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || !ctype_digit((string)$value) || (int)$value<=0) throw new DomainException('Bitte Bereich und Abteilung auswählen.');
        return (int)$value;
    }

    public static function prepare(PDO $pdo,array $areas,array $departments,array $contacts,array $roleRows,?int $tenant=null): array
    {
        $assignments=self::assignments($pdo);$leaders=DepartmentAreaLeadService::configured($pdo,$tenant);
        $areaNames=[];foreach ($areas as $area) $areaNames[(int)$area['id']]=$area;
        $dispatchers=[];$legacyLeads=[];
        foreach ($roleRows as $role=>$rows) foreach ($rows as $row) {
            $departmentId=(int)($row['department_id']??0);$contactId=(int)$row['contact_id'];
            if ($role==='dispatcher') $dispatchers[$departmentId][$contactId]=$row;
            if ($role==='area_lead') $legacyLeads[$departmentId][$contactId]=$row;
        }
        foreach ($contacts as $contact) {
            if (empty($contact['is_active']) || !empty($contact['deleted_at']) || ($contact['contact_role_code']??'')!=='dispatcher') continue;
            $contact['contact_id']=(int)$contact['id'];
            $dispatchers[(int)($contact['department_id']??0)][(int)$contact['id']]=$contact;
        }
        $processors=[];
        if (ContactDepartmentService::ready($pdo)) {
            $dispatchers=[];
            $allowedContactIds=array_fill_keys(array_map('intval',array_column($contacts,'id')),true);
            foreach (['dispatcher','processor'] as $role) foreach (OfferContactRoleService::options($pdo,$role,$tenant) as $contact) {
                if (!isset($allowedContactIds[(int)$contact['id']]) || !empty($contact['deleted_at'])) continue;
                $contact['contact_id']=(int)$contact['id'];
                foreach (ContactDepartmentService::options($pdo,(int)$contact['id'],$role) as $department) {
                    if ($role==='dispatcher') $dispatchers[(int)$department['id']][(int)$contact['id']]=$contact;
                    else $processors[(int)$department['id']][(int)$contact['id']]=$contact;
                }
            }
        }
        $rows=[];
        foreach ($departments as $department) {
            $id=(int)$department['id'];$areaId=(int)($assignments[$id]['area_id']??0);
            $area=$areaNames[$areaId]??null;
            $rows[]=['department'=>$department,'area_id'=>$areaId,'area_name'=>$area['name']??($areaId?'Inaktiver Bereich':'Noch nicht zugeordnet'),
                'leaders'=>array_key_exists($id,$leaders)?$leaders[$id]:PersonNameService::sorted(array_values($legacyLeads[$id]??[])),
                'legacy_leaders'=>!array_key_exists($id,$leaders),'dispatchers'=>PersonNameService::sorted(array_values($dispatchers[$id]??[])),
                'processors'=>PersonNameService::sorted(array_values($processors[$id]??[])),
                'version'=>$tenant===null?self::version($assignments,$leaders,$id):(new \App\Tenancy\TenantDepartmentContacts($pdo))->version($tenant,$id)];
        }
        usort($rows,static fn(array $a,array $b): int => (($a['area_id']===0)<=>($b['area_id']===0)) ?: strnatcasecmp($a['area_name'],$b['area_name']) ?: strnatcasecmp($a['department']['name'],$b['department']['name']));
        return ['ready'=>self::ready($pdo),'rows'=>$rows,'areas'=>$areas,'assignments'=>$assignments,
            'people'=>PersonNameService::sorted(array_values(array_filter($contacts,static fn(array $row): bool => !empty($row['is_active']) && empty($row['deleted_at']))))];
    }
}
