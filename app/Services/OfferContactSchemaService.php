<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferContactSchemaService
{
    public static function ensureCustomerDefaults(PDO $pdo): void {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers')) { return; }
        $columns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'customers');
        $alter = [];
        if (!isset($columns['industry'])) {
            $alter[] = 'ADD COLUMN industry VARCHAR(120) NULL AFTER website';
        }
        if (!isset($columns['company_register_number'])) {
            $alter[] = 'ADD COLUMN company_register_number VARCHAR(80) NULL AFTER industry';
        }
        if (!isset($columns['zvr_number'])) {
            $alter[] = 'ADD COLUMN zvr_number VARCHAR(20) NULL AFTER company_register_number';
        }
        if (!isset($columns['bmd_debitor_number'])) {
            $alter[] = 'ADD COLUMN bmd_debitor_number VARCHAR(80) NULL AFTER zvr_number';
        }
        if (!isset($columns['invoice_cycle'])) {
            $alter[] = 'ADD COLUMN invoice_cycle VARCHAR(120) NULL AFTER payment_terms_days';
        }
        if (!isset($columns['general_info'])) {
            $alter[] = 'ADD COLUMN general_info TEXT NULL AFTER internal_note';
        }
        if (!isset($columns['cas_notes'])) {
            $alter[] = 'ADD COLUMN cas_notes TEXT NULL AFTER internal_note';
        }
        if (!isset($columns['financial_data'])) {
            $alter[] = 'ADD COLUMN financial_data TEXT NULL AFTER general_info';
        }
        if (!isset($columns['financial_data_source'])) {
            $alter[] = 'ADD COLUMN financial_data_source VARCHAR(120) NULL AFTER financial_data';
        }
        if (!isset($columns['financial_data_updated_at'])) {
            $alter[] = 'ADD COLUMN financial_data_updated_at DATETIME NULL AFTER financial_data_source';
        }
        if (!isset($columns['default_processor_contact_id'])) {
            $alter[] = 'ADD COLUMN default_processor_contact_id INT UNSIGNED NULL AFTER financial_data_updated_at';
        }
        if (!isset($columns['default_sales_contact_id'])) {
            $alter[] = 'ADD COLUMN default_sales_contact_id INT UNSIGNED NULL AFTER default_processor_contact_id';
        }
        if ($alter) {
            try { $pdo->exec('ALTER TABLE customers ' . implode(', ', $alter)); \App\Core\DatabaseSchema::cachedColumns($pdo, 'customers', true); }
            catch (Throwable $e) { error_log('Customer default offer contacts schema failed: '.$e->getMessage()); }
        }
        try {
            $idx = $pdo->query("SHOW INDEX FROM customers WHERE Key_name='idx_customers_default_processor_contact'");
            if (!$idx || !$idx->fetch()) { $pdo->exec('ALTER TABLE customers ADD INDEX idx_customers_default_processor_contact (default_processor_contact_id)'); }
        } catch (Throwable) {}
        try {
            $idx = $pdo->query("SHOW INDEX FROM customers WHERE Key_name='idx_customers_default_sales_contact'");
            if (!$idx || !$idx->fetch()) { $pdo->exec('ALTER TABLE customers ADD INDEX idx_customers_default_sales_contact (default_sales_contact_id)'); }
        } catch (Throwable) {}
    }

    public static function areaRolesReady(PDO $pdo): bool {
        try {
            $stmt = $pdo->query("SHOW TABLES LIKE ".$pdo->quote('wenzel_contact_area_roles'));
            return $stmt && (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    public static function ensureAreaRoles(PDO $pdo): void {
        // Contact/offer writes must not be implicitly committed by MySQL DDL.
        if ($pdo->inTransaction()) {
            if (!self::areaRolesReady($pdo)) throw new \RuntimeException("Bereichsrollen müssen vor dem Speichern eingerichtet sein.");
            return;
        }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_areas')) { return; }
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS wenzel_contact_area_roles (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                area_id INT UNSIGNED NOT NULL,
                contact_id INT UNSIGNED NOT NULL,
                role_code VARCHAR(40) NOT NULL,
                source VARCHAR(30) NOT NULL DEFAULT 'area',
                sort_order INT UNSIGNED NOT NULL DEFAULT 100,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uq_wenzel_contact_area_role (area_id, contact_id, role_code),
                KEY idx_wenzel_contact_area_role_area (area_id, role_code, is_active),
                KEY idx_wenzel_contact_area_role_contact (contact_id, role_code, is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contact_area_roles', 'source')) { $pdo->exec("ALTER TABLE wenzel_contact_area_roles ADD COLUMN source VARCHAR(30) NOT NULL DEFAULT 'area' AFTER role_code"); }
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contact_roles') && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'area_id') && \App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'role_id')) {
                $pdo->exec("INSERT IGNORE INTO wenzel_contact_area_roles (area_id, contact_id, role_code, source, sort_order, is_active, created_at, updated_at)
                    SELECT wc.area_id, wc.id,
                        CASE WHEN cr.code IN ('area_lead','department_head') THEN 'area_lead' ELSE 'dispatcher' END,
                        'contact',
                        COALESCE(wc.sort_order,100),
                        1,
                        NOW(),
                        NOW()
                    FROM wenzel_contacts wc
                    JOIN wenzel_contact_roles cr ON cr.id=wc.role_id
                    WHERE wc.is_active=1
                      AND wc.area_id IS NOT NULL
                      AND cr.code IN ('area_lead','department_head','dispatcher')");
            }
        } catch (Throwable $e) {
            error_log('Wenzel contact area roles schema failed: '.$e->getMessage());
        }
    }

    public static function ensureAssignments(PDO $pdo): void {
        if(\App\Tenancy\OfferReadMode::enabled() || $pdo->inTransaction()){
            if(!\App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_contact_assignments'))throw new \RuntimeException('Angebotsschema muss vor dem Mandantenbetrieb installiert werden.');
            return;
        }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments')) { return; }
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM offer_contact_assignments LIKE 'assignment_role'");
            $row = $stmt ? $stmt->fetch() : null;
            $type = strtolower((string)($row['Type'] ?? ''));
            $requiredRoles = ['processor','sales','contact','signature','dispatcher','area_lead','mailbox'];
            $missing = false;
            foreach ($requiredRoles as $role) {
                if (!str_contains($type, "'".$role."'")) { $missing = true; break; }
            }
            if ($missing) {
                // Bestehender Reparaturpfad: „warehouse“ (Migration 499) nicht wieder entfernen.
                $pdo->exec("ALTER TABLE offer_contact_assignments MODIFY COLUMN assignment_role ENUM('processor','sales','contact','signature','dispatcher','area_lead','mailbox','warehouse') NOT NULL DEFAULT 'contact'");
            }
            if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'sort_order')) {
                $pdo->exec('ALTER TABLE offer_contact_assignments ADD COLUMN sort_order INT NOT NULL DEFAULT 100 AFTER show_on_offer');
                \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_contact_assignments', true);
            }
            if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'show_on_pdf')) {
                $afterColumn = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_contact_assignments', 'sort_order') ? 'sort_order' : 'show_on_offer';
                $pdo->exec('ALTER TABLE offer_contact_assignments ADD COLUMN show_on_pdf TINYINT(1) NOT NULL DEFAULT 1 AFTER '.$afterColumn);
                $pdo->exec('UPDATE offer_contact_assignments SET show_on_pdf = show_on_offer WHERE show_on_offer IS NOT NULL');
                \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_contact_assignments', true);
            }
        } catch (Throwable $e) {
            error_log('Offer contact assignment schema ensure failed: '.$e->getMessage());
        }
    }

    public static function supportedAssignmentRoles(PDO $pdo): array {
        $fallback = ['processor'=>true,'sales'=>true,'contact'=>true,'signature'=>true];
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_contact_assignments')) { return $fallback; }
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM offer_contact_assignments LIKE 'assignment_role'");
            $row = $stmt ? $stmt->fetch() : null;
            $type = strtolower((string)($row['Type'] ?? ''));
            if ($type === '' || !str_starts_with($type, 'enum(')) {
                return ['processor'=>true,'sales'=>true,'contact'=>true,'signature'=>true,'dispatcher'=>true,'area_lead'=>true,'mailbox'=>true,'warehouse'=>true];
            }
            $supported = [];
            foreach (['processor','sales','contact','signature','dispatcher','area_lead','mailbox','warehouse'] as $role) {
                if (str_contains($type, "'".$role."'")) { $supported[$role] = true; }
            }
            return $supported ?: $fallback;
        } catch (Throwable $e) {
            error_log('Offer contact assignment role support check failed: '.$e->getMessage());
            return $fallback;
        }
    }
}
