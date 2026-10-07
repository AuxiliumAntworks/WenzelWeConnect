<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;

/** Existing contact forms and lists, supplied only with the selected tenant's records. */
final class TenantContactSettingsPageData
{
    public function load(PDO $pdo,int $tenant,array $query,string $contactSection): array
    {
        $hasContactSoftDelete=true;
        $contactStatusFilter=trim((string)($query['status']??''));
        if(!in_array($contactStatusFilter,['','active','inactive','pdf','nopdf','deleted'],true))$contactStatusFilter='';
        $showDeletedContacts=$contactStatusFilter==='deleted'&&current_user_is_superadmin();
            $editType = (string)($query['edit'] ?? '');
            $editId = (int)($query['id'] ?? 0);
            $editDepartment = null;
            $editArea = null;
            $editRole = null;
            $editContact = null;

            if ($editType === 'department' && $editId > 0) {
                $stmt = $pdo->prepare('SELECT * FROM wenzel_contact_departments WHERE id=:id');
                $stmt->execute([':id'=>$editId]);
                $editDepartment = $stmt->fetch() ?: null;
            }
            if ($editType === 'area' && $editId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas')) {
                $stmt = $pdo->prepare('SELECT * FROM wenzel_contact_areas WHERE id=:id');
                $stmt->execute([':id'=>$editId]);
                $editArea = $stmt->fetch() ?: null;
            }
            if ($editType === 'role' && $editId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles')) {
                $stmt = $pdo->prepare('SELECT * FROM wenzel_contact_roles WHERE id=:id');
                $stmt->execute([':id'=>$editId]);
                $editRole = $stmt->fetch() ?: null;
            }
            if ($editType === 'contact' && $editId > 0) {
                $stmt = $pdo->prepare(
                    'SELECT * FROM wenzel_contacts WHERE id=:id AND EXISTS(SELECT 1 FROM tenant_contact_settings ts WHERE ts.contact_id=wenzel_contacts.id AND ts.tenant_id='.(int)$tenant.')'
                    .($hasContactSoftDelete && !current_user_is_superadmin() ? ' AND deleted_at IS NULL' : '')
                );
                $stmt->execute([':id'=>$editId]);
                $editContact = $stmt->fetch() ?: null;
            }

            $departments=(new \App\Tenancy\TenantDepartmentContacts($pdo))->departments($tenant);
            $activeDepartments=array_values(array_filter($departments,static fn(array $d):bool=>!empty($d['is_active'])));
            $hasContactAreaTable = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas');
            $hasContactRoleTable = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles');
            $hasContactAreaColumn = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'area_id');
            $hasContactRoleColumn = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'role_id');
            $hasContactFunctionColumn = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'function_title');
            $hasContactPdfDefaultColumn = \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'show_on_pdf_default');
            $allContactAreas = $hasContactAreaTable ? $pdo->query('SELECT * FROM wenzel_contact_areas ORDER BY sort_order,name')->fetchAll() : [];
            $allContactRoles = $hasContactRoleTable ? $pdo->query('SELECT * FROM wenzel_contact_roles ORDER BY sort_order,name')->fetchAll() : [];
            $contactAreas = array_values(array_filter($allContactAreas, static fn($r) => !empty($r['is_active'])));
            $contactRoles = array_values(array_filter($allContactRoles, static fn($r) => !empty($r['is_active'])));
            $contactSelect = 'SELECT wc.*, d.name AS department_name';
            $contactSelect .= ($hasContactAreaTable && $hasContactAreaColumn) ? ', ca.name AS area_name' : ', NULL AS area_name';
            $contactSelect .= ($hasContactRoleTable && $hasContactRoleColumn) ? ', cr.name AS contact_role_name, cr.code AS contact_role_code' : ', NULL AS contact_role_name, NULL AS contact_role_code';
            $contactSelect .= ' FROM wenzel_contacts wc JOIN tenant_contact_settings tenant_contact ON tenant_contact.contact_id=wc.id AND tenant_contact.tenant_id='.(int)$tenant.' LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id';
            if ($hasContactAreaTable && $hasContactAreaColumn) { $contactSelect .= ' LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id'; }
            if ($hasContactRoleTable && $hasContactRoleColumn) { $contactSelect .= ' LEFT JOIN wenzel_contact_roles cr ON cr.id=wc.role_id'; }
            $contactBaseSelect = $contactSelect;
            if ($hasContactSoftDelete) {
                $contactSelect .= $showDeletedContacts
                    ? ' WHERE wc.deleted_at IS NOT NULL'
                    : ' WHERE wc.deleted_at IS NULL';
            }
            $contactOrder = [];
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'last_name')) { $contactOrder[] = 'COALESCE(NULLIF(wc.last_name,""), wc.name)'; }
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'first_name')) { $contactOrder[] = 'COALESCE(NULLIF(wc.first_name,""), "")'; }
            $contactOrder[] = 'wc.name';
            $contacts=$pdo->query($contactSelect . ' ORDER BY ' . implode(', ', $contactOrder))->fetchAll();
            $orderMailWhere = ' WHERE wc.is_active=1 AND TRIM(COALESCE(wc.email,""))<>""';
            if ($hasContactSoftDelete) { $orderMailWhere .= ' AND wc.deleted_at IS NULL'; }
            $orderMailCandidates = $pdo->query($contactBaseSelect.$orderMailWhere.' ORDER BY '.implode(', ', $contactOrder))->fetchAll();
            $orderMailContacts = array_values(array_filter($orderMailCandidates, static function(array $contact): bool {
                return in_array((string)($contact['contact_role_code'] ?? ''), ['mailbox','booking_mailbox'], true);
            }));
            $contactResponsibilityContacts = $contacts;
            if ($showDeletedContacts) {
                $contactResponsibilityContacts = $pdo->query(
                    $contactBaseSelect.' WHERE wc.deleted_at IS NULL ORDER BY '.implode(', ', $contactOrder)
                )->fetchAll();
            }
            $linkedUsersByContact = [];
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'wenzel_contact_id')) {
                try {
                    $linkedUserCols = 'id, name';
                    $linkedUserCols .= \App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'first_name') ? ', first_name' : ', NULL AS first_name';
                    $linkedUserCols .= \App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'last_name') ? ', last_name' : ', NULL AS last_name';
                    $linkedUserCols .= ', email, wenzel_contact_id';
                    if (\App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'signature_text')) { $linkedUserCols .= ', signature_text, status'; }
                    $linkedUserOrder = [];
                    if (\App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'last_name')) { $linkedUserOrder[] = 'last_name'; }
                    if (\App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'first_name')) { $linkedUserOrder[] = 'first_name'; }
                    $linkedUserOrder[] = 'name';
                    $linkedUserSelect = 'SELECT '.$linkedUserCols.' FROM users WHERE wenzel_contact_id IN (SELECT contact_id FROM tenant_contact_settings WHERE tenant_id='.(int)$tenant.') ORDER BY '.implode(', ', $linkedUserOrder);
                    $stmtLinkedUsers = $pdo->query($linkedUserSelect);
                    foreach (($stmtLinkedUsers ? $stmtLinkedUsers->fetchAll() : []) as $linkedUser) {
                        $linkedUsersByContact[(int)$linkedUser['wenzel_contact_id']][] = $linkedUser;
                    }
                } catch (Throwable) { $linkedUsersByContact = []; }
            }

            $departmentForm = $editDepartment ?: ['id'=>0,'name'=>'','sort_order'=>100,'is_active'=>1];
            $contactForm = $editContact ?: ['id'=>0,'department_id'=>'','name'=>'','first_name'=>'','last_name'=>'','salutation'=>'','role_title'=>'','email'=>'','email_secondary'=>'','phone'=>'','mobile'=>'','signature_text'=>'','photo_path'=>'','signature_svg_path'=>'','signature_height_mm'=>8,'signature_offset_y_mm'=>0,'is_sales'=>0,'is_processor'=>1,'is_active'=>1,'sort_order'=>100];
            if (trim((string)($contactForm['first_name'] ?? '')) === '' && trim((string)($contactForm['last_name'] ?? '')) === '' && trim((string)($contactForm['name'] ?? '')) !== '') {
                $contactNameParts = \App\Services\PersonNameService::parts((string)$contactForm['name']);
                $contactForm['first_name'] = $contactNameParts['first_name'];
                $contactForm['last_name'] = $contactNameParts['last_name'];
            }
            if (!isset($contactForm['signature_height_mm']) || (float)$contactForm['signature_height_mm'] <= 0) { $contactForm['signature_height_mm'] = \App\Views\OfferSignatureRenderer::graphicHeightMm($contactForm); }
            if (!isset($contactForm['signature_offset_y_mm']) || (float)$contactForm['signature_offset_y_mm'] < 0) { $contactForm['signature_offset_y_mm'] = 0; }

        $contactDepartmentAssignments = \App\Services\ContactDepartmentService::additional($pdo, (int)$contactForm['id']);
        $contactDepartmentsReady = \App\Services\ContactDepartmentService::ready($pdo);
        $responsibilityMatrix = \App\Services\ContactResponsibilityMatrixService::prepare($pdo, $allContactAreas, $departments, $contactResponsibilityContacts ?? $contacts, (int)($editArea['id'] ?? 0),$tenant);
        if ($editType === 'contact' && $editId > 0) {
            $owned = \App\Tenancy\TenantContactScope::requireContact($pdo,$tenant,$editId,false);
            if(!$editContact)throw new \DomainException('Ansprechpartner ist nicht verfügbar.');
            $contactForm['signature_text'] = $owned['tenant_signature_text'] ?? $contactForm['signature_text'];
            $contactForm['revision'] = (int)$owned['revision'];
        }
        foreach ($departments as &$department) $department['version']=(new \App\Tenancy\TenantDepartmentContacts($pdo))->version($tenant,(int)$department['id']);
        unset($department);
        return get_defined_vars();
    }
}
