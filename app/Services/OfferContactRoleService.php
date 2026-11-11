<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferContactRoleService
{
    public static function conditions(PDO $pdo, string $role, string $alias = 'wc'): array {
        $role = in_array($role, ['processor','sales','dispatcher','area_lead','mailbox','warehouse'], true) ? $role : 'processor';
        $conditions = [];
        $joins = '';
        if ($role === 'sales' && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'is_sales')) {
            $conditions[] = $alias.'.is_sales=1';
        }
        if ($role === 'processor' && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'is_processor')) {
            $conditions[] = $alias.'.is_processor=1';
        }
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles') && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'role_id')) {
            $joins = ' LEFT JOIN wenzel_contact_roles cr_role_check ON cr_role_check.id='.$alias.'.role_id';
            $roleCodes = [$role];
            if ($role === 'area_lead') { $roleCodes[] = 'department_head'; }
            if ($role === 'mailbox') { $roleCodes[] = 'booking_mailbox'; }
            $quotedCodes = array_map(static fn(string $code): string => $pdo->quote($code), $roleCodes);
            $activeRoleSql = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contact_roles', 'is_active') ? ' AND COALESCE(cr_role_check.is_active,1)=1' : '';
            $conditions[] = '(cr_role_check.code IN ('.implode(',', $quotedCodes).')'.$activeRoleSql.')';
            if (in_array($role, ['dispatcher','area_lead','warehouse'], true)) {
                return ['joins' => $joins, 'where' => '(' . implode(' OR ', $conditions) . ')'];
            }
            if ($role === 'mailbox') { $conditions[] = '(LOWER(cr_role_check.name) LIKE "%auftrag%" OR LOWER(cr_role_check.name) LIKE "%mail%" OR LOWER(cr_role_check.name) LIKE "%postfach%")'; }
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'function_title')) {
            if ($role === 'dispatcher') { $conditions[] = 'LOWER(COALESCE('.$alias.'.function_title,"")) LIKE "%dispo%"'; }
            if ($role === 'area_lead') { $conditions[] = '(LOWER(COALESCE('.$alias.'.function_title,"")) LIKE "%bereich%" OR LOWER(COALESCE('.$alias.'.function_title,"")) LIKE "%leitung%" OR LOWER(COALESCE('.$alias.'.function_title,"")) LIKE "%leiter%")'; }
            if ($role === 'mailbox') { $conditions[] = '(LOWER(COALESCE('.$alias.'.function_title,"")) LIKE "%auftrag%" OR LOWER(COALESCE('.$alias.'.function_title,"")) LIKE "%mail%" OR LOWER(COALESCE('.$alias.'.function_title,"")) LIKE "%postfach%")'; }
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'role_title')) {
            if ($role === 'dispatcher') { $conditions[] = 'LOWER(COALESCE('.$alias.'.role_title,"")) LIKE "%dispo%"'; }
            if ($role === 'area_lead') { $conditions[] = '(LOWER(COALESCE('.$alias.'.role_title,"")) LIKE "%bereich%" OR LOWER(COALESCE('.$alias.'.role_title,"")) LIKE "%leitung%" OR LOWER(COALESCE('.$alias.'.role_title,"")) LIKE "%leiter%")'; }
            if ($role === 'mailbox') { $conditions[] = '(LOWER(COALESCE('.$alias.'.role_title,"")) LIKE "%auftrag%" OR LOWER(COALESCE('.$alias.'.role_title,"")) LIKE "%mail%" OR LOWER(COALESCE('.$alias.'.role_title,"")) LIKE "%postfach%")'; }
        }
        if ($role === 'mailbox' && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'email')) {
            $conditions[] = '(LOWER(COALESCE('.$alias.'.email,"")) LIKE "%auftrag%" OR LOWER(COALESCE('.$alias.'.email,"")) LIKE "%booking%" OR LOWER(COALESCE('.$alias.'.email,"")) LIKE "%order%")';
        }
        return ['joins' => $joins, 'where' => $conditions ? '(' . implode(' OR ', $conditions) . ')' : '1=1'];
    }

    public static function idForCode(PDO $pdo, string $role): int {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles')) { return 0; }
        $codes = [$role];
        if ($role === 'area_lead') { $codes[] = 'department_head'; }
        try {
            $placeholders = implode(',', array_fill(0, count($codes), '?'));
            $activeSql = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contact_roles', 'is_active') ? ' AND is_active=1' : '';
            $stmt = $pdo->prepare('SELECT id FROM wenzel_contact_roles WHERE code IN ('.$placeholders.')'.$activeSql.' ORDER BY FIELD(code, '.$placeholders.'), sort_order, name LIMIT 1');
            $stmt->execute(array_merge($codes, $codes));
            return (int)($stmt->fetchColumn() ?: 0);
        } catch (Throwable) {
            return 0;
        }
    }

    public static function isValid(PDO $pdo, int $contactId, string $role): bool {
        if ($contactId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) { return false; }
        if (\App\Services\OfferContactAreaService::hasRole($pdo, $contactId, $role)) { return true; }
        $roleCheck = self::conditions($pdo, $role, 'wc');
        try {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM wenzel_contacts wc '.$roleCheck['joins'].' WHERE wc.id=:id AND wc.is_active=1 AND '.$roleCheck['where']);
            $stmt->execute([':id'=>$contactId]);
            return (int)$stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    public static function options(PDO $pdo, string $role, ?int $tenant = null): array {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts')) { return []; }
        $hasContactDepartments = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_departments');
        $hasContactAreas = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas');
        $hasContactRoles = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles');
        $hasDepartmentId = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'department_id');
        $hasAreaId = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'area_id');
        $hasRoleId = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'role_id');
        $hasSortOrder = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'sort_order');
        $select = ['wc.*'];
        $joins = [];
        if ($hasContactDepartments && $hasDepartmentId) { $select[]='d.name AS department_name'; $select[]='d.sort_order AS department_sort_order'; $joins[]='LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id'; }
        else { $select[]='NULL AS department_name'; $select[]='999 AS department_sort_order'; }
        if ($hasContactAreas && $hasAreaId) { $select[]='ca.name AS area_name'; $select[]='ca.sort_order AS area_sort_order'; $joins[]='LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id'; }
        else { $select[]='NULL AS area_name'; $select[]='999 AS area_sort_order'; }
        if ($hasContactRoles && $hasRoleId) { $select[]='cr.name AS contact_role_name'; $select[]='cr.code AS contact_role_code'; $joins[]='LEFT JOIN wenzel_contact_roles cr ON cr.id=wc.role_id'; }
        else { $select[]='NULL AS contact_role_name'; $select[]='NULL AS contact_role_code'; }
        $roleCheck = self::conditions($pdo, $role, 'wc');
        if ($roleCheck['joins'] !== '' && !in_array(trim($roleCheck['joins']), array_map('trim', $joins), true)) { $joins[] = trim($roleCheck['joins']); }
        $where = $roleCheck['where'];
        if (in_array($role, ['dispatcher','area_lead'], true)) {
            \App\Services\OfferContactSchemaService::ensureAreaRoles($pdo);
            if (\App\Services\OfferContactSchemaService::areaRolesReady($pdo)) {
                $select[] = '(SELECT GROUP_CONCAT(ca_rel.name ORDER BY ca_rel.sort_order, ca_rel.name SEPARATOR ", ") FROM wenzel_contact_area_roles car_rel JOIN wenzel_contact_areas ca_rel ON ca_rel.id=car_rel.area_id WHERE car_rel.contact_id=wc.id AND car_rel.role_code='.$pdo->quote($role).' AND car_rel.is_active=1 AND ca_rel.is_active=1) AS assigned_area_names';
                $where = '(' . $where . ' OR EXISTS (SELECT 1 FROM wenzel_contact_area_roles car_role_check WHERE car_role_check.contact_id=wc.id AND car_role_check.role_code='.$pdo->quote($role).' AND car_role_check.is_active=1))';
            }
        }
        $order = ' ORDER BY area_sort_order, department_sort_order'.($hasSortOrder ? ', wc.sort_order' : '').', wc.name';
        try {
            $stmt = $pdo->query('SELECT '.implode(', ', $select).' FROM wenzel_contacts wc '.implode(' ', $joins).' WHERE wc.is_active=1 AND '.$where.\App\Tenancy\TenantContactScope::optionPredicate($pdo,$tenant).$order);
            $rows = $stmt ? ($stmt->fetchAll() ?: []) : [];
            foreach ($rows as &$row) {
                if (empty($row['area_name']) && !empty($row['assigned_area_names'])) { $row['area_name'] = (string)$row['assigned_area_names']; }
            }
            unset($row);
            return array_values(PersonNameService::sorted($rows));
        } catch (Throwable $e) {
            error_log('Wenzel contact options for offer role failed: '.$e->getMessage());
            return [];
        }
    }

    public static function safeOptions(PDO $pdo, string $role, ?int $tenant = null): array {
        try {
            return self::options($pdo, $role, $tenant);
        } catch (Throwable $e) {
            error_log('Wenzel contact options safe fallback for role '.$role.': '.$e->getMessage());
            return [];
        }
    }

    public static function optionLabel(array $contact): string {
        return trim(PersonNameService::listLabel($contact)
            . (($contact['area_name'] ?? '') ? ' · '.(string)$contact['area_name'] : '')
            . (($contact['contact_role_name'] ?? '') ? ' · '.(string)$contact['contact_role_name'] : '')
            . (($contact['function_title'] ?? $contact['role_title'] ?? '') ? ' · '.(string)($contact['function_title'] ?? $contact['role_title']) : '')
        );
    }

    public static function config(PDO $pdo, array $offer = []): array {
        $tenant = isset($offer['tenant_id']) ? (int)$offer['tenant_id'] : null;
        return [
            'processor' => ['label'=>'Innendienst', 'contacts'=>self::safeOptions($pdo, 'processor',$tenant), 'required'=>true],
            'sales' => ['label'=>'Kundenbetreuer', 'contacts'=>self::safeOptions($pdo, 'sales',$tenant), 'required'=>false],
            'dispatcher' => ['label'=>'Disponent', 'contacts'=>self::safeOptions($pdo, 'dispatcher',$tenant), 'required'=>false],
            'area_lead' => ['label'=>'Bereichsleitung', 'contacts'=>self::safeOptions($pdo, 'area_lead',$tenant), 'required'=>false],
            'mailbox' => ['label'=>'Auftragsmail', 'contacts'=>self::safeOptions($pdo, 'mailbox',$tenant), 'required'=>false],
        ] + (self::warehouseReady($pdo) ? ['warehouse' => ['label'=>'Lagerverwaltung', 'contacts'=>self::safeOptions($pdo, 'warehouse',$tenant), 'required'=>false, 'multiple'=>true]] : []);
    }

    /**
     * Ansprechpartner-Kategorie „Lagerverwaltung“ (Nutzerauftrag 10.11.2026) ist erst nach
     * Migration 499 aktiv: Die Migration erweitert zuerst die Zuordnungsrolle und legt danach
     * die Ansprechpartner-Rolle an. Ohne aktive Rolle bleibt der bisherige Ablauf unverändert.
     */
    public static function warehouseReady(PDO $pdo): bool {
        return self::idForCode($pdo, 'warehouse') > 0;
    }

    public static function dailyPriceLibraryId(): int {
        return 45;
    }

    public static function isPrimaryDailyPriceBlock(array $block): bool {
        return (int)($block['block_id'] ?? $block['library_id'] ?? 0) === self::dailyPriceLibraryId();
    }

    public static function countsAgainstPureDailyPrice(array $block, ?OfferStructureLayout $layout = null): bool {
        if (self::isPrimaryDailyPriceBlock($block)) { return false; }
        if (method_exists(\App\Services\OfferPaymentTermsService::class, 'isPaymentTermsBlock') && \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) { return false; }
        if (\App\Services\OfferValidationService::isDailyTermsBlock($block, $layout)) { return false; }
        if (\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($block)) { return false; }
        $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
        $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? $block['library_group_code'] ?? '')));
        $kind = method_exists(\App\Services\OfferBlockEditorRegistry::class, 'kind') ? \App\Services\OfferBlockEditorRegistry::kind($block) : strtolower(trim((string)($block['editor'] ?? '')));
        $area = $layout !== null ? $layout->area($block) : \App\Services\OfferStructureService::area($block);
        $name = strtolower(trim((string)($block['library_name'] ?? $block['title'] ?? $block['name'] ?? '')));
        $blob = $code.' '.$group.' '.$kind.' '.$area.' '.$name;
        if (preg_match('/(?:contact|ansprechpartner|auftrag|company|firma|cover|deckblatt|intro|einleitung|terms|beding|signature|signatur|customer|kunde|container|gruppe|group|placeholder|platzhalter)/u', $blob)) { return false; }
        if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($block)) { return true; }
        if (\App\Services\OfferBlockEditorRegistry::isDestination($block)) { return true; }
        if (\App\Services\OfferBlockEditorRegistry::isAdditionalServices($block)) { return true; }
        if (\App\Services\OfferBlockEditorRegistry::isTransitTime($block)) { return true; }
        if (in_array($kind, ['freight_matrix','destination','warehouse_logistics','intermodal_route','sea_freight'], true)) { return true; }
        return true;
    }

    public static function isPureDailyPriceOffer(PDO $pdo, int $offerId): bool {
        if ($offerId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) { return false; }
        try {
            $stmt = $pdo->prepare('SELECT
                    obi.*,
                    ob.name AS library_name,
                    ob.code AS library_code,
                    ob.block_type,
                    ob.config_json,
                    ob.group_code AS library_group_code
                FROM offer_block_instances obi
                LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
                WHERE obi.offer_id=:offer_id AND obi.is_enabled=1');
            $stmt->execute([':offer_id'=>$offerId]);
            $hasDailyPrice = false;
            foreach ($stmt->fetchAll() ?: [] as $block) {
                if (self::isPrimaryDailyPriceBlock($block)) {
                    $hasDailyPrice = true;
                    continue;
                }
                if (self::countsAgainstPureDailyPrice($block)) { return false; }
            }
            return $hasDailyPrice;
        } catch (Throwable $e) {
            error_log('Pure daily price offer check failed: '.$e->getMessage());
            return false;
        }
    }
}
