<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use Throwable;

final class ContactSettingsController extends AbstractController
{
    public function offerContacts(): void { $this->dispatch('contacts', true); }

    public function orderMail(): void { $this->index('order-mail'); }
    public function departments(): void { $this->index('departments'); }
    public function responsibilities(): void { $this->index('responsibilities'); }
    public function roles(): void { $this->index('contact-roles'); }

    public function index(string $contactSection = 'contacts'): void
    {
        $this->dispatch($contactSection, false);
    }

    private function dispatch(string $contactSection, bool $offerRoute): void
    {
        require_login();
        $pdo=Database::pdo();
        \App\Tenancy\TenantContactScope::lockRollout($pdo);
        // Redirects terminate PHP; shutdown also releases the connection-owned lock.
        register_shutdown_function(static fn()=>\App\Tenancy\TenantContactScope::unlockRollout($pdo));
        try {
            // Decide under the rollout lock: tenant offer routes must never fall back
            // to global contact writes when contact tenancy is disabled.
            if (\App\Tenancy\TenantContactScope::enabled($pdo)) (new TenantContactSettingsController())->index($contactSection);
            elseif (!$offerRoute || \App\Http\TenantOfferRouteBoundary::enforce(
                (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), '/system/offers/contacts'
            )) $this->legacyIndex($contactSection);
        } finally { \App\Tenancy\TenantContactScope::unlockRollout($pdo); }
    }

    private function legacyIndex(string $contactSection): void
    {
            require_login(); Auth::requirePermission('offers.blocks'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); $pdo=Database::pdo();

            if ($contactSection === 'contacts' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
                $legacySection = ['area'=>'responsibilities', 'department_assignment'=>'responsibilities', 'department'=>'departments', 'role'=>'contact-roles'][$_GET['edit'] ?? ''] ?? null;
                if ($legacySection !== null) $this->redirect('/system/settings/'.$legacySection.'?'.http_build_query($_GET), 303);
            }

            // Self-healing guard: Die Ansprechpartner-Einstellungen muessen auch funktionieren,
            // wenn Migration 094 auf einem MySQL/MariaDB-Server mit eingeschraenkter IF-NOT-EXISTS-Syntax
            // nur teilweise ausgefuehrt wurde.
            try {
                \App\Services\WenzelContactEmailService::ensureSchema($pdo);
                if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas')) {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS wenzel_contact_areas (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE KEY uq_wenzel_contact_areas_name (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                }
                if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles')) {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS wenzel_contact_roles (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(80) NOT NULL, name VARCHAR(150) NOT NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100, is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE KEY uq_wenzel_contact_roles_code (code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                }
                \App\Services\OfferContactSchemaService::ensureAreaRoles($pdo);
                \App\Services\ContactAreaSeedService::ensureDefaults($pdo);
                $pdo->exec("INSERT IGNORE INTO wenzel_contact_roles (code, name, sort_order, is_active, created_at, updated_at) VALUES ('processor','Innendienst',10,1,NOW(),NOW()),('sales','Kundenbetreuer',20,1,NOW(),NOW()),('dispatcher','Disponent',30,1,NOW(),NOW()),('area_lead','Bereichsleitung',40,1,NOW(),NOW()),('mailbox','Auftragsmail',50,1,NOW(),NOW()),('department_head','Bereichsleitung',60,1,NOW(),NOW()),('management','Geschäftsführung',70,1,NOW(),NOW())");
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'first_name')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN first_name VARCHAR(120) NULL AFTER name"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'last_name')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN last_name VARCHAR(120) NULL AFTER first_name"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'salutation')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN salutation VARCHAR(40) NULL AFTER last_name"); }
                if (\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'first_name') && \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'last_name')) {
                    $pdo->exec("UPDATE wenzel_contacts
                        SET first_name = CASE
                                WHEN LOCATE(' ', TRIM(name)) > 0 THEN TRIM(SUBSTRING(TRIM(name), 1, LENGTH(TRIM(name)) - LENGTH(SUBSTRING_INDEX(TRIM(name), ' ', -1)) - 1))
                                ELSE TRIM(name)
                            END,
                            last_name = CASE
                                WHEN LOCATE(' ', TRIM(name)) > 0 THEN TRIM(SUBSTRING_INDEX(TRIM(name), ' ', -1))
                                ELSE ''
                            END
                        WHERE COALESCE(first_name,'')='' AND COALESCE(last_name,'')='' AND TRIM(COALESCE(name,''))<>''");
                }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'area_id')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN area_id INT UNSIGNED NULL AFTER department_id"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'role_id')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN role_id INT UNSIGNED NULL AFTER area_id"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'function_title')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN function_title VARCHAR(180) NULL AFTER role_title"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'show_on_pdf_default')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN show_on_pdf_default TINYINT(1) NOT NULL DEFAULT 1 AFTER function_title"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'photo_path')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN photo_path VARCHAR(500) NULL AFTER signature_text"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'signature_svg_path')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN signature_svg_path VARCHAR(500) NULL AFTER photo_path"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'signature_height_mm')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN signature_height_mm DECIMAL(6,2) NULL AFTER signature_svg_path"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'signature_offset_y_mm')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN signature_offset_y_mm DECIMAL(6,2) NULL AFTER signature_height_mm"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'deleted_at')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN deleted_at DATETIME NULL AFTER updated_at"); }
                if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'deleted_by')) { $pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN deleted_by INT UNSIGNED NULL AFTER deleted_at"); }
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_departments') && !\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contact_departments', 'order_mail_contact_id')) {
                    $pdo->exec("ALTER TABLE wenzel_contact_departments ADD COLUMN order_mail_contact_id INT UNSIGNED NULL AFTER sort_order");
                }
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments') && !\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'offer_contact_assignments', 'show_on_pdf')) { $pdo->exec("ALTER TABLE offer_contact_assignments ADD COLUMN show_on_pdf TINYINT(1) NOT NULL DEFAULT 1 AFTER show_on_offer"); }
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && !\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'users', 'signature_text')) { $pdo->exec("ALTER TABLE users ADD COLUMN signature_text TEXT NULL AFTER name"); }
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && !\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'users', 'first_name')) { $pdo->exec("ALTER TABLE users ADD COLUMN first_name VARCHAR(120) NULL AFTER name"); }
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && !\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'users', 'last_name')) { $pdo->exec("ALTER TABLE users ADD COLUMN last_name VARCHAR(120) NULL AFTER first_name"); }
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'users', 'first_name') && \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'users', 'last_name')) {
                    $pdo->exec("UPDATE users
                        SET first_name = CASE
                                WHEN LOCATE(' ', TRIM(name)) > 0 THEN TRIM(SUBSTRING(TRIM(name), 1, LENGTH(TRIM(name)) - LENGTH(SUBSTRING_INDEX(TRIM(name), ' ', -1)) - 1))
                                ELSE TRIM(name)
                            END,
                            last_name = CASE
                                WHEN LOCATE(' ', TRIM(name)) > 0 THEN TRIM(SUBSTRING_INDEX(TRIM(name), ' ', -1))
                                ELSE ''
                            END
                        WHERE COALESCE(first_name,'')='' AND COALESCE(last_name,'')='' AND TRIM(COALESCE(name,''))<>''");
                }
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas')) {
                    if (\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'area_id')) {
                        $pdo->exec('UPDATE wenzel_contacts wc JOIN wenzel_contact_areas ca ON ca.id=wc.area_id SET wc.area_id=NULL WHERE ca.is_active=0');
                    }
                    $pdo->exec('DELETE FROM wenzel_contact_areas WHERE is_active=0');
                }
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_departments')) {
                    if (\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'department_id')) {
                        $pdo->exec('UPDATE wenzel_contacts wc JOIN wenzel_contact_departments d ON d.id=wc.department_id SET wc.department_id=NULL WHERE d.is_active=0');
                    }
                    $pdo->exec('DELETE FROM wenzel_contact_departments WHERE is_active=0');
                }
            } catch (Throwable $contactSchemaException) {
                $_SESSION['contact_schema_warning'] = $contactSchemaException->getMessage();
            }
            $hasContactSoftDelete = \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'deleted_at')
                && \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'wenzel_contacts', 'deleted_by');
            $contactStatusFilter = trim((string)($_GET['status'] ?? ''));
            if (!in_array($contactStatusFilter, ['', 'active', 'inactive', 'pdf', 'nopdf', 'deleted'], true)) {
                $contactStatusFilter = '';
            }
            if ($contactStatusFilter === 'deleted' && !current_user_is_superadmin()) {
                $contactStatusFilter = '';
            }
            $showDeletedContacts = $hasContactSoftDelete
                && current_user_is_superadmin()
                && $contactStatusFilter === 'deleted';

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $action = (string)($_POST['action'] ?? '');

                if ($action === 'delete_contact') {
                    csrf_check();
                    $contactId = (int)($_POST['id'] ?? 0);
                    if (!current_user_is_superadmin()) {
                        $_SESSION['contact_delete_error'] = 'Nur Superadmins dürfen Ansprechpartner löschen.';
                        redirect('/system/settings/contacts?edit=contact&id='.$contactId.'&error=delete#contact-editor');
                    }
                    try {
                        if ($contactId <= 0) { throw new RuntimeException('Ansprechpartner fehlt.'); }
                        if (!$hasContactSoftDelete) { throw new RuntimeException('Die Löschfunktion ist noch nicht vollständig eingerichtet.'); }
                        $stmt = $pdo->prepare('SELECT * FROM wenzel_contacts WHERE id=:id AND deleted_at IS NULL LIMIT 1');
                        $stmt->execute([':id'=>$contactId]);
                        $before = $stmt->fetch(PDO::FETCH_ASSOC);
                        if (!$before) { throw new RuntimeException('Ansprechpartner wurde nicht gefunden oder bereits gelöscht.'); }

                        $pdo->beginTransaction();
                        $pdo->prepare('UPDATE wenzel_contacts SET is_active=0, deleted_at=NOW(), deleted_by=:deleted_by, updated_at=NOW() WHERE id=:id AND deleted_at IS NULL')
                            ->execute([':deleted_by'=>(int)(current_user_id() ?: 0) ?: null, ':id'=>$contactId]);
                        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_area_roles')) {
                            $pdo->prepare('UPDATE wenzel_contact_area_roles SET is_active=0, updated_at=NOW() WHERE contact_id=:id')
                                ->execute([':id'=>$contactId]);
                        }
                        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers')) {
                            foreach (['default_processor_contact_id','default_sales_contact_id'] as $column) {
                                if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', $column)) {
                                    $pdo->prepare('UPDATE customers SET '.$column.'=NULL WHERE '.$column.'=:id')->execute([':id'=>$contactId]);
                                }
                            }
                        }
                        // The contact is deleted globally: no tenant keeps it as default (incl. the mirrored legacy owner).
                        \App\Tenancy\TenantContactEditor::clearCustomerDefaults($pdo, $contactId);
                        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_departments') && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contact_departments', 'order_mail_contact_id')) {
                            $pdo->prepare('UPDATE wenzel_contact_departments SET order_mail_contact_id=NULL, updated_at=NOW() WHERE order_mail_contact_id=:id')
                                ->execute([':id'=>$contactId]);
                        }
                        $pdo->commit();

                        $after = $before;
                        $after['is_active'] = 0;
                        $after['deleted_at'] = date('Y-m-d H:i:s');
                        $after['deleted_by'] = (int)(current_user_id() ?: 0) ?: null;
                        Audit::change('wenzel_contact',(string)$contactId,$before,$after,current_user_id(),'contact.deleted',['table_name'=>'wenzel_contacts','record_id'=>(string)$contactId]);
                        $_SESSION['contact_delete_notice'] = 'Der Ansprechpartner wurde gelöscht. Historische Angebotszuordnungen bleiben erhalten.';
                        redirect('/system/settings/contacts?deleted=1#contacts');
                    } catch (Throwable $contactDeleteException) {
                        if ($pdo->inTransaction()) { $pdo->rollBack(); }
                        $_SESSION['contact_delete_error'] = $contactDeleteException->getMessage();
                        redirect('/system/settings/contacts?edit=contact&id='.$contactId.'&error=delete#contact-editor');
                    }
                }

                if ($action === 'save_department') {
                    csrf_check();
                    \App\Services\ContactDepartmentSettingsService::save($pdo, $_POST, $contactSection);
                    redirect('/system/settings/'.($contactSection === 'order-mail' ? 'order-mail' : 'departments').'?saved=1#departments');
                }


                if ($action === 'save_department_responsibility') {
                    try {
                        $departmentId=\App\Services\DepartmentResponsibilityService::save($pdo,$_POST);
                    } catch (Throwable $error) {
                        $_SESSION['contact_save_error']=$error instanceof \DomainException ? $error->getMessage() : 'Die Zuordnung konnte nicht gespeichert werden.';
                        error_log('Department responsibility save failed: '.$error->getMessage());
                        redirect('/system/settings/responsibilities?edit=department_assignment&id='.(int)($_POST['department_id']??0).'&error=assignment#department-assignment-editor');
                    }
                    Audit::log('contact.department_responsibility_saved',current_user_id(),'wenzel_contact_department',(string)$departmentId,['area_id'=>(int)($_POST['area_id']??0)]);
                    redirect('/system/settings/responsibilities?edit=department_assignment&id='.$departmentId.'&saved=1#department-assignment-editor');
                }

                if ($action === 'save_area' && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas')) {
                    try {
                        $id = \App\Services\DepartmentAreaLeadService::saveArea($pdo, $_POST);
                        Audit::log('contact.area_responsibilities_saved', current_user_id(), 'wenzel_contact_area', (string)$id, ['department_ids'=>array_values($_POST['department_lead_scopes'] ?? [])]);
                    } catch (Throwable $error) {
                        $_SESSION['contact_save_error'] = $error instanceof \DomainException ? $error->getMessage() : 'Die Zuordnung konnte nicht gespeichert werden. Bitte erneut versuchen.';
                        error_log('Contact responsibility matrix save failed: '.$error->getMessage());
                        redirect('/system/settings/responsibilities?edit=area&id='.(int)($_POST['id'] ?? 0).'&error=matrix#areas');
                    }
                    redirect('/system/settings/responsibilities?saved=1#areas');
                }

                if ($action === 'save_contact_responsibilities') {
                    $contactId = (int)($_POST['contact_id'] ?? 0);
                    if ($contactId > 0 && $hasContactSoftDelete) {
                        $responsibilityContactStmt = $pdo->prepare('SELECT deleted_at FROM wenzel_contacts WHERE id=:id LIMIT 1');
                        $responsibilityContactStmt->execute([':id'=>$contactId]);
                        if (trim((string)($responsibilityContactStmt->fetchColumn() ?: '')) !== '') {
                            if (!current_user_is_superadmin()) {
                                http_response_code(403);
                                exit('Gelöschte Ansprechpartner dürfen ausschließlich von Superadmins bearbeitet werden.');
                            }
                            $_SESSION['contact_save_error'] = 'Für gelöschte Ansprechpartner können keine aktiven Verantwortlichkeiten gespeichert werden.';
                            redirect('/system/settings/contacts?status=deleted&edit=contact&id='.$contactId.'&error=deleted#contact-editor');
                        }
                    }
                    if ($contactId > 0) {
                        \App\Services\OfferContactAreaService::saveResponsibilities($pdo, $contactId, is_array($_POST['responsibility_area_leads'] ?? null) ? $_POST['responsibility_area_leads'] : [], is_array($_POST['responsibility_dispatchers'] ?? null) ? $_POST['responsibility_dispatchers'] : []);
                    }
                    redirect('/system/settings/contacts?edit=contact&id='.$contactId.'&saved=1#contact-responsibilities');
                }

                if ($action === 'save_role' && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles')) {
                    $id = (int)($_POST['id'] ?? 0);
                    $name = trim((string)($_POST['name'] ?? ''));
                    $code = trim((string)($_POST['code'] ?? ''));
                    if ($code === '' && $name !== '') { $code = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name) ?: $name), '_')); }
                    $data = [':code'=>$code, ':name'=>$name, ':sort_order'=>(int)($_POST['sort_order'] ?? 100), ':is_active'=>isset($_POST['is_active']) ? 1 : 0];
                    if ($data[':name'] !== '' && $data[':code'] !== '') {
                        if ($id > 0) { $data[':id']=$id; $pdo->prepare('UPDATE wenzel_contact_roles SET code=:code, name=:name, sort_order=:sort_order, is_active=:is_active, updated_at=NOW() WHERE id=:id')->execute($data); }
                        else { $pdo->prepare('INSERT INTO wenzel_contact_roles (code, name, sort_order, is_active, created_at, updated_at) VALUES (:code,:name,:sort_order,:is_active,NOW(),NOW())')->execute($data); }
                    }
                    redirect('/system/settings/contact-roles?saved=1#roles');
                }

                if ($action === 'save_contact') {
                    $id = (int)($_POST['id'] ?? 0);
                    $editingDeletedContact = false;
                    if ($id > 0 && $hasContactSoftDelete) {
                        $deletedContactStmt = $pdo->prepare('SELECT deleted_at FROM wenzel_contacts WHERE id=:id LIMIT 1');
                        $deletedContactStmt->execute([':id'=>$id]);
                        $deletedContactAt = $deletedContactStmt->fetchColumn();
                        $editingDeletedContact = $deletedContactAt !== false && trim((string)$deletedContactAt) !== '';
                        if ($editingDeletedContact && !current_user_is_superadmin()) {
                            http_response_code(403);
                            exit('Gelöschte Ansprechpartner dürfen ausschließlich von Superadmins bearbeitet werden.');
                        }
                    }
                    $deletedContactReturn = $editingDeletedContact ? 'status=deleted&' : '';
                    $firstName = trim((string)($_POST['first_name'] ?? ''));
                    $lastName = trim((string)($_POST['last_name'] ?? ''));
                    $displayName = \App\Services\PersonNameService::display($firstName, $lastName, trim((string)($_POST['name'] ?? '')));
                    $data = [
                        ':department_id' => (int)($_POST['department_id'] ?? 0) ?: null,
                        ':area_id' => (int)($_POST['area_id'] ?? 0) ?: null,
                        ':role_id' => (int)($_POST['role_id'] ?? 0) ?: null,
                        ':name' => $displayName,
                        ':first_name' => $firstName,
                        ':last_name' => $lastName,
                        ':salutation' => trim((string)($_POST['salutation'] ?? '')),
                        ':role_title' => trim((string)($_POST['role_title'] ?? '')),
                        ':function_title' => trim((string)($_POST['function_title'] ?? '')),
                        ':show_on_pdf_default' => isset($_POST['show_on_pdf_default']) ? 1 : 0,
                        ':email' => '', // Validated together with the second address below.
                        ':phone' => trim((string)($_POST['phone'] ?? '')),
                        ':mobile' => trim((string)($_POST['mobile'] ?? '')),
                        ':signature_text' => trim((string)($_POST['signature_text'] ?? '')),
                        ':photo_path' => trim((string)($_POST['existing_photo_path'] ?? '')),
                        ':signature_svg_path' => trim((string)($_POST['existing_signature_svg_path'] ?? '')),
                        ':signature_height_mm' => max(4, min(50, (float)str_replace(',', '.', (string)($_POST['signature_height_mm'] ?? '8')))),
                        ':signature_offset_y_mm' => max(0, min(30, (float)str_replace(',', '.', (string)($_POST['signature_offset_y_mm'] ?? '0')))),
                        ':is_sales' => isset($_POST['is_sales']) ? 1 : 0,
                        ':is_processor' => isset($_POST['is_processor']) ? 1 : 0,
                        ':is_active' => isset($_POST['is_active']) ? 1 : 0,
                        ':sort_order' => (int)($_POST['sort_order'] ?? 100),
                    ];
                    if ($editingDeletedContact) {
                        $data[':is_active'] = 0;
                    }
                    if (!empty($data[':role_id']) && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles')) {
                        try {
                            $roleStmt = $pdo->prepare('SELECT code FROM wenzel_contact_roles WHERE id=:id LIMIT 1');
                            $roleStmt->execute([':id'=>$data[':role_id']]);
                            $roleCode = (string)($roleStmt->fetchColumn() ?: '');
                            if ($roleCode === 'processor') { $data[':is_processor'] = 1; }
                            if ($roleCode === 'sales') { $data[':is_sales'] = 1; }
                        } catch (Throwable) {}
                    }
                    try {
                        $emails = \App\Services\WenzelContactEmailService::normalize($_POST);
                        \App\Services\WenzelContactEmailService::ensureSchema($pdo);
                        $data[':email'] = $emails['email'];
                        $data[':email_secondary'] = $emails['email_secondary'];
                    } catch (Throwable $emailError) {
                        $_SESSION['contact_save_error'] = $emailError instanceof \InvalidArgumentException
                            ? $emailError->getMessage() : 'Die E-Mail-Felder konnten nicht vorbereitet werden. Bitte Datenbankmigration 331 prüfen.';
                        redirect('/system/settings/contacts?'.$deletedContactReturn.($id>0?'edit=contact&id='.$id.'&':'open=contact&').'error=email_invalid#contact-editor');
                    }
                    try {
                        if (isset($_FILES['photo_file'])) {
                            $uploaded = (new \App\Services\CustomerContactImageService())->store($_FILES['photo_file'], 'photo');
                            if ($uploaded) { $data[':photo_path'] = $uploaded; }
                        }
                        if (isset($_FILES['signature_svg_file'])) {
                            $uploaded = (new \App\Services\CustomerContactImageService())->store($_FILES['signature_svg_file'], 'signature');
                            if ($uploaded) { $data[':signature_svg_path'] = $uploaded; }
                        }
                    } catch (Throwable $uploadException) {
                        $_SESSION['contact_upload_error'] = $uploadException->getMessage();
                        redirect('/system/settings/contacts?'.$deletedContactReturn.'error=upload#contacts');
                    }
                    if ($data[':name'] !== '') {
                        try {
                            $departmentAssignments = \App\Services\ContactDepartmentService::validate($pdo, $_POST);
                            $pdo->beginTransaction();
                            $contactCols = \App\Core\DatabaseSchema::cachedColumns($pdo, 'wenzel_contacts');
                            $keep = [];
                            $map = [
                                ':department_id'=>'department_id', ':area_id'=>'area_id', ':role_id'=>'role_id', ':name'=>'name', ':first_name'=>'first_name', ':last_name'=>'last_name',
                                ':salutation'=>'salutation', ':role_title'=>'role_title',
                                ':function_title'=>'function_title', ':show_on_pdf_default'=>'show_on_pdf_default', ':email'=>'email', ':email_secondary'=>'email_secondary', ':phone'=>'phone', ':mobile'=>'mobile',
                                ':signature_text'=>'signature_text', ':photo_path'=>'photo_path', ':signature_svg_path'=>'signature_svg_path',
                                ':signature_height_mm'=>'signature_height_mm', ':signature_offset_y_mm'=>'signature_offset_y_mm', ':is_sales'=>'is_sales', ':is_processor'=>'is_processor',
                                ':is_active'=>'is_active', ':sort_order'=>'sort_order'
                            ];
                            foreach ($map as $placeholder => $column) {
                                if (isset($contactCols[$column]) && array_key_exists($placeholder, $data)) { $keep[$placeholder] = $data[$placeholder]; }
                            }
                            if (!isset($keep[':name'])) { throw new RuntimeException('Pflichtspalte wenzel_contacts.name fehlt.'); }
                            if ($id > 0) {
                                $sets = [];
                                $exec = [];
                                foreach ($map as $placeholder => $column) {
                                    if ($column === 'name') { continue; }
                                    if (array_key_exists($placeholder, $keep)) {
                                        $sets[] = $column . '=' . $placeholder;
                                        $exec[$placeholder] = $keep[$placeholder];
                                    }
                                }
                                $sets[] = 'name=:name';
                                $exec[':name'] = $keep[':name'];
                                if (isset($contactCols['updated_at'])) { $sets[] = 'updated_at=NOW()'; }
                                $exec[':id'] = $id;
                                $pdo->prepare('UPDATE wenzel_contacts SET ' . implode(', ', $sets) . ' WHERE id=:id')->execute($exec);
                                if (!$editingDeletedContact) {
                                    \App\Services\OfferContactAreaService::syncPrimary($pdo, $id, (int)($keep[':area_id'] ?? 0), (int)($keep[':role_id'] ?? 0));
                                }
                            } else {
                                // Neue Ansprechpartner robust und nachvollziehbar anlegen.
                                // Fremdschlüssel nur übernehmen, wenn der referenzierte Datensatz tatsächlich existiert.
                                foreach ([[':department_id','wenzel_contact_departments'], [':area_id','wenzel_contact_areas'], [':role_id','wenzel_contact_roles']] as [$ph, $table]) {
                                    $fk = (int)($keep[$ph] ?? 0);
                                    if ($fk > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, $table)) {
                                        $fkStmt = $pdo->prepare('SELECT id FROM `' . str_replace('`','``',$table) . '` WHERE id=:id LIMIT 1');
                                        $fkStmt->execute([':id'=>$fk]);
                                        if (!$fkStmt->fetchColumn()) { $keep[$ph] = null; }
                                    } elseif ($fk <= 0) {
                                        $keep[$ph] = null;
                                    }
                                }

                                $columns = [];
                                $placeholders = [];
                                $exec = [];
                                foreach ($map as $placeholder => $column) {
                                    if (array_key_exists($placeholder, $keep)) {
                                        $columns[] = '`' . str_replace('`','``',$column) . '`';
                                        $placeholders[] = $placeholder;
                                        $exec[$placeholder] = $keep[$placeholder];
                                    }
                                }
                                if (isset($contactCols['created_at'])) { $columns[] = '`created_at`'; $placeholders[] = 'NOW()'; }
                                if (isset($contactCols['updated_at'])) { $columns[] = '`updated_at`'; $placeholders[] = 'NOW()'; }
                                if (!$columns || !in_array('`name`', $columns, true)) {
                                    throw new RuntimeException('Der neue Ansprechpartner konnte nicht vorbereitet werden: Pflichtfeld Name fehlt.');
                                }

                                // Der zentrale SQL-Audit-Layer führt nach einem INSERT selbst weitere
                                // INSERTs aus. Dadurch ist PDO::lastInsertId() außerhalb des eigentlichen
                                // Statements nicht stabil. Der Ansprechpartner wird deshalb gezielt ohne
                                // automatischen SQL-Audit geschrieben, unmittelbar über seine echte ID
                                // verifiziert und anschließend fachlich protokolliert.
                                $sql = 'INSERT INTO `wenzel_contacts` (' . implode(',', $columns) . ') VALUES (' . implode(',', $placeholders) . ')';
                                $newContactId = 0;
                                $pdo->withoutAudit(function ($plainPdo) use ($sql, $exec, &$newContactId): void {
                                    $insertStmt = $plainPdo->prepare($sql);
                                    if (!$insertStmt->execute($exec)) {
                                        $error = $insertStmt->errorInfo();
                                        throw new RuntimeException('Datenbankfehler beim Anlegen des Ansprechpartners: ' . (string)($error[2] ?? 'unbekannter Fehler'));
                                    }
                                    $newContactId = (int)$plainPdo->lastInsertId();
                                });

                                if ($newContactId <= 0) {
                                    throw new RuntimeException('Der neue Ansprechpartner wurde angelegt, aber es konnte keine Datensatz-ID ermittelt werden.');
                                }

                                $verifyStmt = $pdo->prepare('SELECT * FROM `wenzel_contacts` WHERE id=:id LIMIT 1');
                                $verifyStmt->execute([':id'=>$newContactId]);
                                $savedContact = $verifyStmt->fetch(PDO::FETCH_ASSOC);
                                if (!$savedContact || trim((string)($savedContact['name'] ?? '')) === '') {
                                    throw new RuntimeException('Der neue Ansprechpartner konnte nach dem Speichern nicht verifiziert werden.');
                                }

                                Audit::change(
                                    'wenzel_contact',
                                    (string)$newContactId,
                                    null,
                                    $savedContact,
                                    current_user_id(),
                                    'contact.created',
                                    ['table_name'=>'wenzel_contacts','record_id'=>(string)$newContactId]
                                );
                                \App\Services\OfferContactAreaService::syncPrimary($pdo, $newContactId, (int)($keep[':area_id'] ?? 0), (int)($keep[':role_id'] ?? 0));
                            }
                            \App\Services\ContactDepartmentService::save($pdo, $id > 0 ? $id : $newContactId, $departmentAssignments);
                            $pdo->commit();
                            redirect('/system/settings/contacts?'.$deletedContactReturn.'saved=1#contacts');
                        } catch (Throwable $contactSaveException) {
                            if ($pdo->inTransaction()) $pdo->rollBack();
                            $_SESSION['contact_save_error'] = $contactSaveException->getMessage();
                            redirect('/system/settings/contacts?'.$deletedContactReturn.'error=save#contact-editor');
                        }
                    }
                    $_SESSION['contact_save_error'] = 'Name fehlt. Der Ansprechpartner wurde nicht gespeichert.';
                    redirect('/system/settings/contacts?'.$deletedContactReturn.'error=validation#contact-editor');
                }
            }

            $editType = (string)($_GET['edit'] ?? '');
            $editId = (int)($_GET['id'] ?? 0);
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
                    'SELECT * FROM wenzel_contacts WHERE id=:id'
                    .($hasContactSoftDelete && !current_user_is_superadmin() ? ' AND deleted_at IS NULL' : '')
                );
                $stmt->execute([':id'=>$editId]);
                $editContact = $stmt->fetch() ?: null;
            }

            $departments=$pdo->query('SELECT * FROM wenzel_contact_departments ORDER BY sort_order,name')->fetchAll();
            $activeDepartments=$pdo->query('SELECT * FROM wenzel_contact_departments WHERE is_active=1 ORDER BY sort_order,name')->fetchAll();
            $hasContactAreaTable = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas');
            $hasContactRoleTable = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles');
            $hasContactAreaColumn = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contacts', 'area_id');
            $hasContactRoleColumn = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contacts', 'role_id');
            $hasContactFunctionColumn = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contacts', 'function_title');
            $hasContactPdfDefaultColumn = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contacts', 'show_on_pdf_default');
            $allContactAreas = $hasContactAreaTable ? $pdo->query('SELECT * FROM wenzel_contact_areas ORDER BY sort_order,name')->fetchAll() : [];
            $allContactRoles = $hasContactRoleTable ? $pdo->query('SELECT * FROM wenzel_contact_roles ORDER BY sort_order,name')->fetchAll() : [];
            $contactAreas = array_values(array_filter($allContactAreas, static fn($r) => !empty($r['is_active'])));
            $contactRoles = array_values(array_filter($allContactRoles, static fn($r) => !empty($r['is_active'])));
            $contactSelect = 'SELECT wc.*, d.name AS department_name';
            $contactSelect .= ($hasContactAreaTable && $hasContactAreaColumn) ? ', ca.name AS area_name' : ', NULL AS area_name';
            $contactSelect .= ($hasContactRoleTable && $hasContactRoleColumn) ? ', cr.name AS contact_role_name, cr.code AS contact_role_code' : ', NULL AS contact_role_name, NULL AS contact_role_code';
            $contactSelect .= ' FROM wenzel_contacts wc LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id';
            if ($hasContactAreaTable && $hasContactAreaColumn) { $contactSelect .= ' LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id'; }
            if ($hasContactRoleTable && $hasContactRoleColumn) { $contactSelect .= ' LEFT JOIN wenzel_contact_roles cr ON cr.id=wc.role_id'; }
            $contactBaseSelect = $contactSelect;
            if ($hasContactSoftDelete) {
                $contactSelect .= $showDeletedContacts
                    ? ' WHERE wc.deleted_at IS NOT NULL'
                    : ' WHERE wc.deleted_at IS NULL';
            }
            $contactOrder = [];
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contacts', 'last_name')) { $contactOrder[] = 'COALESCE(NULLIF(wc.last_name,""), wc.name)'; }
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contacts', 'first_name')) { $contactOrder[] = 'COALESCE(NULLIF(wc.first_name,""), "")'; }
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
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'wenzel_contact_id')) {
                try {
                    $linkedUserCols = 'id, name';
                    $linkedUserCols .= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'first_name') ? ', first_name' : ', NULL AS first_name';
                    $linkedUserCols .= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'last_name') ? ', last_name' : ', NULL AS last_name';
                    $linkedUserCols .= ', email, wenzel_contact_id';
                    if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'signature_text')) { $linkedUserCols .= ', signature_text, status'; }
                    $linkedUserOrder = [];
                    if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'last_name')) { $linkedUserOrder[] = 'last_name'; }
                    if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'first_name')) { $linkedUserOrder[] = 'first_name'; }
                    $linkedUserOrder[] = 'name';
                    $linkedUserSelect = 'SELECT '.$linkedUserCols.' FROM users WHERE wenzel_contact_id IS NOT NULL ORDER BY '.implode(', ', $linkedUserOrder);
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
        $responsibilityMatrix = \App\Services\ContactResponsibilityMatrixService::prepare($pdo, $allContactAreas, $departments, $contactResponsibilityContacts ?? $contacts, (int)($editArea['id'] ?? 0));
        echo $this->render('settings/contacts', get_defined_vars());
    }
}
