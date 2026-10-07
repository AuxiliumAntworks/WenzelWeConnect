<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferContactAreaService
{
    public static function roleRows(PDO $pdo, string $role, int $areaId = 0, ?int $tenant = null): array {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts') || !\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'area_id')) { return []; }
        $role = in_array($role, ['dispatcher','area_lead'], true) ? $role : 'dispatcher';
        \App\Services\OfferContactSchemaService::ensureAreaRoles($pdo);
        if (\App\Services\OfferContactSchemaService::areaRolesReady($pdo)) {
            $select = 'car.area_id, car.contact_id, wc.name, wc.email';
            $select .= \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'department_id') ? ', wc.department_id' : ', NULL AS department_id';
            $select .= \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'first_name') ? ', wc.first_name' : ', NULL AS first_name';
            $select .= \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'last_name') ? ', wc.last_name' : ', NULL AS last_name';
            $select .= \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'function_title') ? ', wc.function_title' : ', NULL AS function_title';
            $select .= \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'role_title') ? ', wc.role_title' : ', NULL AS role_title';
            $where = 'car.is_active=1 AND wc.is_active=1 AND car.role_code=:role';
            if ($tenant !== null) $where .= ' AND EXISTS(SELECT 1 FROM tenant_contact_settings tcs WHERE tcs.contact_id=wc.id AND tcs.tenant_id='.(int)$tenant.')';
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'deleted_at')) { $where .= ' AND wc.deleted_at IS NULL'; }
            $params = [':role' => $role];
            if ($areaId > 0) {
                $where .= ' AND car.area_id=:area_id';
                $params[':area_id'] = $areaId;
            }
            try {
                $stmt = $pdo->prepare('SELECT '.$select.'
                    FROM wenzel_contact_area_roles car
                    JOIN wenzel_contacts wc ON wc.id=car.contact_id
                    WHERE '.$where.'
                    ORDER BY car.area_id, car.sort_order, wc.name');
                $stmt->execute($params);
                return $stmt->fetchAll() ?: [];
            } catch (Throwable $e) {
                error_log('Wenzel contact area role relation rows failed: '.$e->getMessage());
            }
        }
        $roleCheck = \App\Services\OfferContactRoleService::conditions($pdo, $role, 'wc');
        $select = 'wc.id AS contact_id, wc.name, wc.email, wc.area_id';
        $select .= \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'department_id') ? ', wc.department_id' : ', NULL AS department_id';
        $select .= \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'first_name') ? ', wc.first_name' : ', NULL AS first_name';
        $select .= \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'last_name') ? ', wc.last_name' : ', NULL AS last_name';
        $select .= \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'function_title') ? ', wc.function_title' : ', NULL AS function_title';
        $select .= \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'role_title') ? ', wc.role_title' : ', NULL AS role_title';
        $where = 'wc.is_active=1 AND wc.area_id IS NOT NULL AND '.$roleCheck['where'];
        if ($tenant !== null) $where .= ' AND EXISTS(SELECT 1 FROM tenant_contact_settings tcs WHERE tcs.contact_id=wc.id AND tcs.tenant_id='.(int)$tenant.')';
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'deleted_at')) { $where .= ' AND wc.deleted_at IS NULL'; }
        $params = [];
        if ($areaId > 0) {
            $where .= ' AND wc.area_id=:area_id';
            $params[':area_id'] = $areaId;
        }
        $orderParts = [];
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'sort_order')) { $orderParts[] = 'wc.sort_order'; }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'last_name')) { $orderParts[] = 'COALESCE(NULLIF(wc.last_name,""), wc.name)'; }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'first_name')) { $orderParts[] = 'COALESCE(NULLIF(wc.first_name,""), "")'; }
        $orderParts[] = 'wc.name';
        try {
            $stmt = $pdo->prepare('SELECT '.$select.' FROM wenzel_contacts wc '.$roleCheck['joins'].' WHERE '.$where.' ORDER BY '.implode(', ', $orderParts));
            $stmt->execute($params);
            return $stmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            error_log('Wenzel contact area role rows failed: '.$e->getMessage());
            return [];
        }
    }

    public static function dispatcherAreaIds(PDO $pdo, array $dispatcherContactIds, array $departments = []): array {
        $dispatcherContactIds = array_values(array_unique(array_filter(array_map('intval', $dispatcherContactIds), static fn(int $id): bool => $id > 0)));
        if (!$dispatcherContactIds || !\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'area_id')) { return []; }

        $areaIds = [];
        $departmentAssignments = DepartmentResponsibilityService::assignments($pdo);
        if (($departmentAssignments || $departments) && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','department_id')) {
            $notDeleted = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','deleted_at') ? ' AND deleted_at IS NULL' : '';
            $stmt=$pdo->prepare('SELECT wc.id,wc.department_id AS primary_department_id,'.OfferContactDepartmentService::departmentSql($departments,'wc').' AS department_id FROM wenzel_contacts wc WHERE is_active=1'.$notDeleted.' AND id IN ('.implode(',',array_fill(0,count($dispatcherContactIds),'?')).')');
            $stmt->execute($dispatcherContactIds);
            $handled=[];
            foreach ($stmt->fetchAll() as $contact) {
                $assignment=$departmentAssignments[(int)$contact['department_id']]??null;
                if (!$assignment) {
                    // An extra department without an area must not inherit the home department's area.
                    if ((int)$contact['department_id'] !== (int)$contact['primary_department_id']) $handled[(int)$contact['id']]=true;
                    continue;
                }
                $handled[(int)$contact['id']]=true;
                if (!empty($assignment['area_active']) && !empty($assignment['department_active'])) $areaIds[(int)$assignment['area_id']]=true;
            }
            $dispatcherContactIds=array_values(array_filter($dispatcherContactIds,static fn(int $id): bool => !isset($handled[$id])));
            if (!$dispatcherContactIds) { $ids=array_keys($areaIds); sort($ids,SORT_NUMERIC); return $ids; }
        }
        $contactsWithAreaRelation = [];
        \App\Services\OfferContactSchemaService::ensureAreaRoles($pdo);
        if (\App\Services\OfferContactSchemaService::areaRolesReady($pdo)) {
            try {
                $placeholders = implode(',', array_fill(0, count($dispatcherContactIds), '?'));
                $relationStmt = $pdo->prepare('SELECT contact_id, area_id
                    FROM wenzel_contact_area_roles
                    WHERE role_code="dispatcher" AND is_active=1 AND contact_id IN ('.$placeholders.')');
                $relationStmt->execute($dispatcherContactIds);
                foreach ($relationStmt->fetchAll() ?: [] as $relation) {
                    $contactId = (int)($relation['contact_id'] ?? 0);
                    $areaId = (int)($relation['area_id'] ?? 0);
                    if ($contactId > 0) { $contactsWithAreaRelation[$contactId] = true; }
                    if ($areaId > 0) { $areaIds[$areaId] = true; }
                }
            } catch (Throwable $e) {
                error_log('Dispatcher area relation lookup failed: '.$e->getMessage());
            }
        }

        // Rückwärtskompatibilität: Nur Disponenten ohne gepflegte Mehrfachrelation
        // verwenden weiterhin ihren Hauptbereich aus wenzel_contacts.area_id.
        $fallbackContactIds = array_values(array_filter($dispatcherContactIds, static fn(int $id): bool => empty($contactsWithAreaRelation[$id])));
        if ($fallbackContactIds) {
            try {
                $placeholders = implode(',', array_fill(0, count($fallbackContactIds), '?'));
                $fallbackStmt = $pdo->prepare('SELECT area_id FROM wenzel_contacts
                    WHERE is_active=1 AND area_id IS NOT NULL AND id IN ('.$placeholders.')');
                $fallbackStmt->execute($fallbackContactIds);
                foreach ($fallbackStmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $areaId) {
                    $areaId = (int)$areaId;
                    if ($areaId > 0) { $areaIds[$areaId] = true; }
                }
            } catch (Throwable $e) {
                error_log('Dispatcher primary area lookup failed: '.$e->getMessage());
            }
        }

        $ids = array_map('intval', array_keys($areaIds));
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    public static function leadContextsForDispatchers(PDO $pdo, array $dispatcherContactIds, array $departments = [], ?int $tenant = null): array {
        $tenant = \App\Tenancy\TenantContactScope::forContacts($pdo, $dispatcherContactIds, $tenant);
        $areaIds = self::dispatcherAreaIds($pdo, $dispatcherContactIds, $departments);
        $configured = DepartmentAreaLeadService::configured($pdo, $tenant);
        if (!$areaIds && !$configured) { return []; }

        // Configured leadership belongs to the dispatcher's department in every area.
        // An empty department/leader assignment must never fall back to an unrelated leader.
        $departmentAreas = [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $dispatcherContactIds), static fn(int $id): bool => $id > 0)));
        if (!$ids) { return []; }
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'department_id') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_departments')) { return []; }
        $notDeleted = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'deleted_at') ? ' AND wc.deleted_at IS NULL' : '';
        $stmt = $pdo->prepare('SELECT wc.id, '.OfferContactDepartmentService::departmentSql($departments,'wc').' AS department_id FROM wenzel_contacts wc JOIN wenzel_contact_departments d ON d.id='.OfferContactDepartmentService::departmentSql($departments,'wc').' AND d.is_active=1 WHERE wc.is_active=1'.$notDeleted.' AND wc.id IN ('.implode(',',array_fill(0,count($ids),'?')).')');
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() ?: [] as $dispatcher) {
            foreach (self::dispatcherAreaIds($pdo, [(int)$dispatcher['id']], $departments) ?: [0] as $areaId) {
                $departmentAreas[$areaId][(int)$dispatcher['department_id']] = true;
            }
        }

        $areaMeta = [];
        if ($areaIds && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas')) {
            try {
                $placeholders = implode(',', array_fill(0, count($areaIds), '?'));
                $metaStmt = $pdo->prepare('SELECT id, name, COALESCE(sort_order,999) AS sort_order
                    FROM wenzel_contact_areas WHERE id IN ('.$placeholders.')');
                $metaStmt->execute($areaIds);
                foreach ($metaStmt->fetchAll() ?: [] as $area) {
                    $areaId = (int)($area['id'] ?? 0);
                    if ($areaId <= 0) { continue; }
                    $areaMeta[$areaId] = [
                        'id' => $areaId,
                        'name' => trim((string)($area['name'] ?? '')) ?: ('Bereich #'.$areaId),
                        'sort_order' => (int)($area['sort_order'] ?? 999),
                    ];
                }
            } catch (Throwable $e) {
                error_log('Area lead context metadata lookup failed: '.$e->getMessage());
            }
        }

        $contexts = [];
        foreach (array_keys($departmentAreas) as $areaId) {
            $meta = $areaMeta[$areaId] ?? ['id'=>$areaId, 'name'=>'Bereich #'.$areaId, 'sort_order'=>999];
            $legacy = $areaId > 0 ? self::roleRows($pdo, 'area_lead', $areaId, $tenant) : [];
            $leadContacts = [];
            foreach (array_keys($departmentAreas[$areaId] ?? []) as $departmentId) {
                $rows = array_key_exists($departmentId, $configured) ? $configured[$departmentId]
                    : array_filter($legacy, static fn(array $row): bool => (int)($row['department_id'] ?? 0) === $departmentId);
                foreach ($rows as $row) $leadContacts[(int)$row['contact_id']] = $row;
            }
            foreach ($leadContacts as $leadContact) {
                $leadContactId = (int)($leadContact['contact_id'] ?? 0);
                if ($leadContactId <= 0 || !\App\Services\OfferContactRoleService::isValid($pdo, $leadContactId, 'area_lead')) { continue; }
                if (!isset($contexts[$leadContactId])) {
                    $leadName = \App\Services\PersonNameService::display(
                        (string)($leadContact['first_name'] ?? ''),
                        (string)($leadContact['last_name'] ?? ''),
                        (string)($leadContact['name'] ?? '')
                    );
                    $contexts[$leadContactId] = [
                        'contact_id'=>$leadContactId,
                        'name'=>$leadName !== '' ? $leadName : ('Kontakt #'.$leadContactId),
                        'email'=>trim((string)($leadContact['email'] ?? '')),
                        'areas'=>[],
                    ];
                }
                if ($areaId > 0) $contexts[$leadContactId]['areas'][$areaId] = $meta;
            }
        }

        foreach ($contexts as &$context) {
            uasort($context['areas'], static function(array $a, array $b): int {
                return ((int)$a['sort_order'] <=> (int)$b['sort_order']) ?: strnatcasecmp((string)$a['name'], (string)$b['name']);
            });
            $context['areas'] = array_values($context['areas']);
        }
        unset($context);
        return $contexts;
    }

    public static function orderMailContextsForDispatchers(PDO $pdo, array $dispatcherContactIds, bool $includeMissing = false, array $departments = [], ?int $tenant = null): array {
        $tenant = \App\Tenancy\TenantContactScope::forContacts($pdo, $dispatcherContactIds, $tenant);
        $mailSource = $tenant === null ? 'd.order_mail_contact_id' : 'tenant_mail.order_mail_contact_id';
        $tenantJoin = $tenant === null ? '' : ' LEFT JOIN tenant_department_contact_settings tenant_mail ON tenant_mail.department_id=d.id AND tenant_mail.tenant_id='.(int)$tenant;
        $dispatcherContactIds = array_values(array_unique(array_filter(array_map('intval', $dispatcherContactIds))));
        if (!$dispatcherContactIds
            || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_departments')
            || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')
            || !\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contact_departments', 'order_mail_contact_id')
            || !\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'department_id')) {
            return [];
        }
        try {
            $placeholders = implode(',', array_fill(0, count($dispatcherContactIds), '?'));
            $stmt = $pdo->prepare('SELECT DISTINCT mail.id, mail.name, mail.first_name, mail.last_name,
                    mail.email, mail.phone, mail.mobile, d.id AS department_id, d.name AS department_name,
                    COALESCE(d.sort_order,999) AS department_sort
                FROM wenzel_contacts dispatcher
                JOIN wenzel_contact_departments d ON d.id='.OfferContactDepartmentService::departmentSql($departments,'dispatcher').' AND d.is_active=1
                '.$tenantJoin.'
                '.($includeMissing ? 'LEFT JOIN' : 'JOIN').' wenzel_contacts mail ON mail.id='.$mailSource.' AND mail.is_active=1
                  AND TRIM(COALESCE(mail.email,""))<>""
                WHERE dispatcher.id IN ('.$placeholders.') AND dispatcher.is_active=1
                ORDER BY COALESCE(d.sort_order,999), d.name, mail.name, mail.id');
            $stmt->execute($dispatcherContactIds);
            $contexts = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $contactId = (int)($row['id'] ?? 0);
                if ($contactId <= 0 && !$includeMissing) { continue; }
                $row['display_name'] = \App\Services\PersonNameService::display(
                    (string)($row['first_name'] ?? ''),
                    (string)($row['last_name'] ?? ''),
                    (string)($row['name'] ?? '')
                ) ?: 'Auftragsmail';
                $contexts[$includeMissing ? (int)$row['department_id'] : $contactId] = $row;
            }
            return $contexts;
        } catch (Throwable $e) {
            error_log('Order mail context lookup failed: '.$e->getMessage());
            return [];
        }
    }

    public static function hasRole(PDO $pdo, int $contactId, string $role): bool {
        if ($contactId <= 0 || !in_array($role, ['dispatcher','area_lead'], true)) { return false; }
        if ($role === 'area_lead' && DepartmentAreaLeadService::hasRole($pdo, $contactId)) { return true; }
        \App\Services\OfferContactSchemaService::ensureAreaRoles($pdo);
        if (!\App\Services\OfferContactSchemaService::areaRolesReady($pdo)) { return false; }
        try {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM wenzel_contact_area_roles WHERE contact_id=:contact_id AND role_code=:role AND is_active=1');
            $stmt->execute([':contact_id'=>$contactId, ':role'=>$role]);
            return (int)$stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    public static function syncPrimary(PDO $pdo, int $contactId, int $areaId, int $roleId): void {
        if ($contactId <= 0 || $areaId <= 0 || $roleId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles')) { return; }
        \App\Services\OfferContactSchemaService::ensureAreaRoles($pdo);
        if (!\App\Services\OfferContactSchemaService::areaRolesReady($pdo)) { return; }
        try {
            $stmt = $pdo->prepare('SELECT code FROM wenzel_contact_roles WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$roleId]);
            $roleCode = (string)($stmt->fetchColumn() ?: '');
            if ($roleCode === 'department_head') { $roleCode = 'area_lead'; }
            if (!in_array($roleCode, ['dispatcher','area_lead'], true)) { return; }
            $sortOrder = 100;
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'sort_order')) {
                $sortStmt = $pdo->prepare('SELECT COALESCE(sort_order,100) FROM wenzel_contacts WHERE id=:id LIMIT 1');
                $sortStmt->execute([':id'=>$contactId]);
                $sortOrder = (int)($sortStmt->fetchColumn() ?: 100);
            }
            $insert = $pdo->prepare('INSERT INTO wenzel_contact_area_roles (area_id, contact_id, role_code, source, sort_order, is_active, created_at, updated_at)
                VALUES (:area_id,:contact_id,:role,"contact",:sort_order,1,NOW(),NOW())
                ON DUPLICATE KEY UPDATE sort_order=VALUES(sort_order), is_active=1, updated_at=NOW()');
            $insert->execute([':area_id'=>$areaId, ':contact_id'=>$contactId, ':role'=>$roleCode, ':sort_order'=>$sortOrder]);
        } catch (Throwable $e) {
            error_log('Wenzel contact primary area role sync failed: '.$e->getMessage());
        }
    }

    public static function saveAreaRoles(PDO $pdo, int $areaId, array $areaLeadIds, array $dispatcherIds, bool $strict = false): void {
        if ($areaId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) { return; }
        if (!$strict) { \App\Services\OfferContactSchemaService::ensureAreaRoles($pdo); }
        if (!\App\Services\OfferContactSchemaService::areaRolesReady($pdo)) { if ($strict) throw new \RuntimeException('Verantwortungszuordnung nicht verfügbar.'); return; }
        $normalize = static function(array $ids): array {
            return array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        };
        $roles = [
            'area_lead' => $normalize($areaLeadIds),
            'dispatcher' => $normalize($dispatcherIds),
        ];
        try {
            foreach ($roles as $role => $ids) {
                $pdo->prepare('UPDATE wenzel_contact_area_roles SET is_active=0, updated_at=NOW() WHERE area_id=:area_id AND role_code=:role')->execute([':area_id'=>$areaId, ':role'=>$role]);
                if ($ids) {
                    $placeholders = implode(',', array_fill(0, count($ids), '?'));
                    $activeStmt = $pdo->prepare('SELECT id FROM wenzel_contacts WHERE is_active=1 AND id IN ('.$placeholders.')');
                    $activeStmt->execute($ids);
                    $activeIds = array_values(array_unique(array_filter(array_map('intval', $activeStmt->fetchAll(PDO::FETCH_COLUMN) ?: []))));
                    $sort = 10;
                    $insert = $pdo->prepare('INSERT INTO wenzel_contact_area_roles (area_id, contact_id, role_code, source, sort_order, is_active, created_at, updated_at)
                        VALUES (:area_id,:contact_id,:role,"area",:sort_order,1,NOW(),NOW())
                        ON DUPLICATE KEY UPDATE source="area", sort_order=VALUES(sort_order), is_active=1, updated_at=NOW()');
                    if ($activeIds) {
                        foreach ($activeIds as $contactId) {
                            $insert->execute([':area_id'=>$areaId, ':contact_id'=>(int)$contactId, ':role'=>$role, ':sort_order'=>$sort]);
                            $sort += 10;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            if ($strict) { throw $e; }
            error_log('Wenzel contact area role save failed: '.$e->getMessage());
        }
    }

    public static function saveResponsibilities(PDO $pdo, int $contactId, array $areaLeadAreaIds, array $dispatcherAreaIds, bool $strict=false): void {
        if ($contactId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas')) { return; }
        \App\Services\OfferContactSchemaService::ensureAreaRoles($pdo);
        if (!\App\Services\OfferContactSchemaService::areaRolesReady($pdo)) { return; }
        $normalize = static function(array $ids): array {
            return array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        };
        $roles = [
            'area_lead' => $normalize($areaLeadAreaIds),
            'dispatcher' => $normalize($dispatcherAreaIds),
        ];
        try {
            $contactStmt = $pdo->prepare('SELECT id FROM wenzel_contacts WHERE id=:id AND is_active=1 LIMIT 1');
            $contactStmt->execute([':id'=>$contactId]);
            if (!$contactStmt->fetchColumn()) { return; }
            foreach ($roles as $role => $areaIds) {
                $pdo->prepare('UPDATE wenzel_contact_area_roles SET is_active=0, updated_at=NOW() WHERE contact_id=:contact_id AND role_code=:role')->execute([':contact_id'=>$contactId, ':role'=>$role]);
                if (!$areaIds) { continue; }
                $placeholders = implode(',', array_fill(0, count($areaIds), '?'));
                $activeStmt = $pdo->prepare('SELECT id FROM wenzel_contact_areas WHERE is_active=1 AND id IN ('.$placeholders.')');
                $activeStmt->execute($areaIds);
                $activeAreaIds = array_values(array_unique(array_filter(array_map('intval', $activeStmt->fetchAll(PDO::FETCH_COLUMN) ?: []))));
                $sort = 10;
                $insert = $pdo->prepare('INSERT INTO wenzel_contact_area_roles (area_id, contact_id, role_code, source, sort_order, is_active, created_at, updated_at)
                    VALUES (:area_id,:contact_id,:role,"contact",:sort_order,1,NOW(),NOW())
                    ON DUPLICATE KEY UPDATE source="contact", sort_order=VALUES(sort_order), is_active=1, updated_at=NOW()');
                foreach ($activeAreaIds as $areaId) {
                    $insert->execute([':area_id'=>(int)$areaId, ':contact_id'=>$contactId, ':role'=>$role, ':sort_order'=>$sort]);
                    $sort += 10;
                }
            }
        } catch (Throwable $e) {
            if ($strict) throw $e;
            error_log('Wenzel contact responsibilities save failed: '.$e->getMessage());
        }
    }

    public static function applyLeadAssignments(PDO $pdo, array $assignments, bool $allowAreaLead): array {
        $assignments = array_values(array_filter($assignments, static fn(array $row): bool => (string)($row['role'] ?? '') !== 'area_lead'));
        if (!$allowAreaLead) {
            return $assignments;
        }
        if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'area_id')) { return $assignments; }
        $dispatcherContactIds = [];
        foreach ($assignments as $row) {
            if ((string)($row['role'] ?? '') === 'dispatcher') {
                $dispatcherContactIds[] = (int)($row['contact_id'] ?? 0);
            }
        }
        $dispatcherContactIds = array_values(array_unique(array_filter($dispatcherContactIds)));
        if (!$dispatcherContactIds) { return $assignments; }
        try {
            foreach (self::leadContextsForDispatchers($pdo, $dispatcherContactIds, OfferContactDepartmentService::dispatcherMap($assignments)) as $contactId => $context) {
                $contactId = (int)$contactId;
                if ($contactId > 0) {
                    $assignments[] = ['contact_id'=>$contactId, 'role'=>'area_lead', 'show_on_pdf'=>1];
                }
            }
        } catch (Throwable $e) {
            error_log('Offer area lead assignment failed: '.$e->getMessage());
        }
        return $assignments;
    }
}
