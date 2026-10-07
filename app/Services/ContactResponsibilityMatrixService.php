<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/** Prepared department groups for the existing area/contact responsibilities. */
final class ContactResponsibilityMatrixService
{
    public static function departments(array $people, array $departments): array
    {
        $groups = [];
        foreach ($departments as $department) {
            $id = (int)$department['id'];
            $groups[$id] = ['id'=>$id, 'name'=>(string)$department['name'], 'active'=>!empty($department['is_active']), 'people'=>[]];
        }
        foreach (PersonNameService::sorted($people) as $person) {
            $id = (int)($person['department_id'] ?? 0);
            if (!isset($groups[$id])) $groups[$id] = ['id'=>$id, 'name'=>$id > 0 ? 'Unbekannte Abteilung #'.$id : 'Ohne Abteilung', 'active'=>false, 'people'=>[]];
            $groups[$id]['people'][] = $person;
        }
        return array_values(array_filter($groups, static fn(array $group): bool => (bool)$group['people']));
    }

    public static function prepare(PDO $pdo, array $areas, array $departments, array $contacts, int $editAreaId, ?int $tenant = null): array
    {
        $roles = ['area_lead'=>OfferContactAreaService::roleRows($pdo,'area_lead',0,$tenant), 'dispatcher'=>OfferContactAreaService::roleRows($pdo,'dispatcher',0,$tenant)];
        $rolesByArea = [];
        $selected = ['area_lead'=>[], 'dispatcher'=>[]];
        $departmentLeads = [];
        $ready = DepartmentAreaLeadService::ready($pdo);
        $overview = [];
        $configured = DepartmentAreaLeadService::configured($pdo,$tenant);
        $versions = [];
        foreach ($departments as $department) $versions[(int)$department['id']] = DepartmentAreaLeadService::version($configured,(int)$department['id']);
        foreach ($areas as $area) {
            $people = [];
            $areaDepartments = [];
            foreach ($roles as $role => $rows) foreach ($rows as $row) {
                if ((int)$row['area_id'] !== (int)$area['id']) continue;
                $areaDepartments[(int)($row['department_id']??0)] = true;
                $row['matrix_role'] = $role;
                if ($role !== 'area_lead' || !array_key_exists((int)($row['department_id']??0),$configured)) $people[] = $row;
                if ((int)$area['id'] === $editAreaId) $selected[$role][] = (int)$row['contact_id'];
            }
            foreach ($configured as $departmentId => $rows) {
                if (!isset($areaDepartments[$departmentId])) continue;
                foreach ($rows as $row) { $row['matrix_role']='area_lead'; $row['area_id']=(int)$area['id']; $people[]=$row; }
            }
            foreach ($people as $person) $rolesByArea[(int)$area['id']][$person['matrix_role']][] = $person;
            $groups = self::departments($people,$departments);
            if ((int)$area['id'] === $editAreaId) {
                foreach ($groups as $group) $departmentLeads[$group['id']] = array_values(array_unique(array_map(static fn(array $person): int => (int)$person['contact_id'],array_filter($group['people'],static fn(array $person): bool => $person['matrix_role']==='area_lead'))));
                foreach ($configured as $departmentId => $rows) $departmentLeads[$departmentId] = array_map(static fn(array $person): int => (int)$person['contact_id'],$rows);
            }
            $overview[] = ['area'=>$area, 'departments'=>$groups];
        }
        foreach ($configured as $departmentId => $rows) $departmentLeads[$departmentId] = array_column($rows,'contact_id');
        $contacts = PersonNameService::sorted(array_values(array_filter($contacts,static fn(array $row): bool => !empty($row['is_active']) && empty($row['deleted_at']))));
        $candidates = self::departments($contacts,$departments);
        if ($ready) foreach ($departments as $department) {
            if (!empty($department['is_active']) && !in_array((int)$department['id'],array_column($candidates,'id'),true)) $candidates[] = ['id'=>(int)$department['id'],'name'=>$department['name'],'active'=>true,'people'=>[]];
        }
        return ['hierarchy'=>DepartmentResponsibilityService::prepare($pdo,$areas,$departments,$contacts,$roles,$tenant), 'candidates'=>$candidates, 'selected'=>$selected, 'overview'=>$overview, 'roles_by_area'=>$rolesByArea, 'department_leads'=>$departmentLeads, 'leader_candidates'=>$contacts, 'department_leads_ready'=>$ready, 'department_lead_versions'=>$versions];
    }
}
