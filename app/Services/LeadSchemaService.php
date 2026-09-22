<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class LeadSchemaService
{
    public static function ensure(\PDO $pdo): bool
    {
        static $states;
        $states ??= new \WeakMap();
        if (isset($states[$pdo])) { return $states[$pdo]; }
    
        $state = false;
        $errors = [];
    
        // Jede Tabelle separat behandeln. Eine bereits vorhandene, ältere
        // Stammdatentabelle darf den eigentlichen Lead-Bereich nicht blockieren.
        $statements = [
            "CREATE TABLE IF NOT EXISTS lead_types (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(40) NOT NULL UNIQUE,
                name VARCHAR(100) NOT NULL,
                icon VARCHAR(60) NULL,
                sort_order INT UNSIGNED NOT NULL DEFAULT 100,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS lead_statuses (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(40) NOT NULL UNIQUE,
                name VARCHAR(100) NOT NULL,
                sort_order INT UNSIGNED NOT NULL DEFAULT 100,
                is_closed TINYINT(1) NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS leads (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                customer_id INT UNSIGNED NOT NULL,
                customer_contact_id INT UNSIGNED NULL,
                offer_id INT UNSIGNED NULL,
                responsible_user_id INT UNSIGNED NOT NULL,
                created_by INT UNSIGNED NULL,
                updated_by INT UNSIGNED NULL,
                lead_type_code VARCHAR(40) NOT NULL,
                status_code VARCHAR(40) NOT NULL DEFAULT 'open',
                subject VARCHAR(255) NOT NULL,
                location VARCHAR(255) NULL,
                description LONGTEXT NULL,
                result_text LONGTEXT NULL,
                start_at DATETIME NULL,
                end_at DATETIME NULL,
                follow_up_at DATETIME NULL,
                completed_at DATETIME NULL,
                source VARCHAR(40) NOT NULL DEFAULT 'manual',
                source_reference VARCHAR(190) NULL,
                metadata_json LONGTEXT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uq_leads_source_reference (source, source_reference),
                INDEX idx_leads_customer (customer_id, created_at),
                INDEX idx_leads_offer (offer_id),
                INDEX idx_leads_user (responsible_user_id, status_code, follow_up_at),
                INDEX idx_leads_type (lead_type_code),
                INDEX idx_leads_status (status_code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS lead_entries (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                lead_id BIGINT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NULL,
                entry_text LONGTEXT NOT NULL,
                result_code VARCHAR(40) NULL,
                follow_up_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_lead_entries_lead (lead_id, created_at, id),
                INDEX idx_lead_entries_user (user_id),
                CONSTRAINT fk_lead_entries_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS lead_entry_comments (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                lead_entry_id BIGINT UNSIGNED NOT NULL,
                lead_id BIGINT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NULL,
                comment_text LONGTEXT NOT NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_lead_entry_comments_entry (lead_entry_id, created_at, id),
                INDEX idx_lead_entry_comments_lead (lead_id, created_at, id),
                INDEX idx_lead_entry_comments_user (user_id),
                CONSTRAINT fk_lead_entry_comments_entry FOREIGN KEY (lead_entry_id) REFERENCES lead_entries(id) ON DELETE CASCADE,
                CONSTRAINT fk_lead_entry_comments_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS lead_documents (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                lead_id BIGINT UNSIGNED NOT NULL,
                uploaded_by INT UNSIGNED NULL,
                original_name VARCHAR(255) NOT NULL,
                stored_name VARCHAR(255) NOT NULL,
                mime_type VARCHAR(150) NOT NULL,
                file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
                storage_path VARCHAR(500) NOT NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_lead_documents_lead (lead_id, created_at, id),
                CONSTRAINT fk_lead_documents_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS lead_mail_log (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                lead_id BIGINT UNSIGNED NOT NULL,
                sent_by INT UNSIGNED NULL,
                to_email TEXT NOT NULL,
                cc_email TEXT NULL,
                subject VARCHAR(255) NOT NULL,
                body LONGTEXT NULL,
                attachment_names LONGTEXT NULL,
                status VARCHAR(30) NOT NULL,
                error_message TEXT NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_lead_mail_log_lead (lead_id, created_at, id),
                CONSTRAINT fk_lead_mail_log_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
    
        foreach ($statements as $sql) {
            try { $pdo->exec($sql); }
            catch (Throwable $e) { $errors[] = $e->getMessage(); }
        }
    
        // Stammdaten nur dann aktualisieren, wenn die konkrete Tabelle auch die
        // erwarteten Spalten besitzt. Dadurch verursachen ältere Tabellenstände
        // keinen Fatal Error vor /system/leads/create.
        try {
            $cols = DatabaseSchema::columns($pdo, 'lead_types');
            if (isset($cols['code'], $cols['name'], $cols['icon'], $cols['sort_order'], $cols['is_active'], $cols['created_at'], $cols['updated_at'])) {
                $pdo->exec("INSERT INTO lead_types (code,name,icon,sort_order,is_active,created_at,updated_at) VALUES
                    ('phone','Telefonat','receiver',10,1,NOW(),NOW()),
                    ('appointment','Termin','calendar',20,1,NOW(),NOW()),
                    ('mail','Mail','mail',30,1,NOW(),NOW()),
                    ('request','Anfrage','file-text',40,1,NOW(),NOW()),
                    ('comment','Kommentar','comment',45,1,NOW(),NOW()),
                    ('introduction','Vorstellung','mail',50,1,NOW(),NOW())
                    ON DUPLICATE KEY UPDATE name=VALUES(name),icon=VALUES(icon),sort_order=VALUES(sort_order),is_active=1,updated_at=NOW()");
            }
        } catch (Throwable $e) { $errors[] = $e->getMessage(); }
    
        try {
            $cols = DatabaseSchema::columns($pdo, 'lead_statuses');
            if (isset($cols['code'], $cols['name'], $cols['sort_order'], $cols['is_closed'], $cols['is_active'], $cols['created_at'], $cols['updated_at'])) {
                $pdo->exec("INSERT INTO lead_statuses (code,name,sort_order,is_closed,is_active,created_at,updated_at) VALUES
                    ('open','Offen',10,0,1,NOW(),NOW()),
                    ('planned','Geplant',20,0,1,NOW(),NOW()),
                    ('waiting_customer','Warte auf Kunde',25,0,1,NOW(),NOW()),
                    ('completed','Erledigt',30,1,1,NOW(),NOW()),
                    ('cancelled','Abgesagt',40,1,1,NOW(),NOW()),
                    ('no_response','Keine Rückmeldung',50,0,1,NOW(),NOW())
                    ON DUPLICATE KEY UPDATE code=code");
            }
        } catch (Throwable $e) { $errors[] = $e->getMessage(); }
    
        $leadCols = DatabaseSchema::columns($pdo, 'leads');
        if (!isset($leadCols['location'])) {
            try { $pdo->exec("ALTER TABLE leads ADD COLUMN location VARCHAR(255) NULL AFTER subject"); }
            catch (Throwable $e) { $errors[] = $e->getMessage(); }
            $leadCols = DatabaseSchema::columns($pdo, 'leads');
        }
        // v1198: Leads werden nicht hart gelöscht. Soft-Delete-Spalten ermöglichen
        // nachvollziehbares Löschen ohne Verlust von Verlauf, Dokumenten und Outlook-Bezug.
        if (!isset($leadCols['deleted_at'])) {
            try { $pdo->exec("ALTER TABLE leads ADD COLUMN deleted_at DATETIME NULL AFTER updated_at"); }
            catch (Throwable $e) { $errors[] = $e->getMessage(); }
            $leadCols = DatabaseSchema::columns($pdo, 'leads');
        }
        if (!isset($leadCols['deleted_by'])) {
            try { $pdo->exec("ALTER TABLE leads ADD COLUMN deleted_by INT UNSIGNED NULL AFTER deleted_at"); }
            catch (Throwable $e) { $errors[] = $e->getMessage(); }
            $leadCols = DatabaseSchema::columns($pdo, 'leads');
        }
        if (!isset($leadCols['delete_reason'])) {
            try { $pdo->exec("ALTER TABLE leads ADD COLUMN delete_reason VARCHAR(255) NULL AFTER deleted_by"); }
            catch (Throwable $e) { $errors[] = $e->getMessage(); }
            $leadCols = DatabaseSchema::columns($pdo, 'leads');
        }
        $required = ['id','customer_id','responsible_user_id','lead_type_code','status_code','subject','created_at','updated_at'];
        $missing = array_values(array_filter($required, static fn(string $c): bool => !isset($leadCols[$c])));
        $entryCols = DatabaseSchema::columns($pdo, 'lead_entries');
        if (!isset($entryCols['result_code'])) {
            try { $pdo->exec("ALTER TABLE lead_entries ADD COLUMN result_code VARCHAR(40) NULL AFTER entry_text"); }
            catch (Throwable $e) { $errors[] = $e->getMessage(); }
        }
        if (!isset($entryCols['follow_up_at'])) {
            try { $pdo->exec("ALTER TABLE lead_entries ADD COLUMN follow_up_at DATETIME NULL AFTER result_code"); }
            catch (Throwable $e) { $errors[] = $e->getMessage(); }
        }
        $entryCols = DatabaseSchema::columns($pdo, 'lead_entries');
        $entryRequired = ['id','lead_id','entry_text','result_code','follow_up_at','created_at','updated_at'];
        $entryMissing = array_values(array_filter($entryRequired, static fn(string $c): bool => !isset($entryCols[$c])));
        $state = !$missing && !$entryMissing;
    
        if ($errors) { error_log('Lead schema warnings: '.implode(' | ', array_unique($errors))); }
        if ($missing) { error_log('Lead schema missing columns: '.implode(', ', $missing)); }
        if ($entryMissing) { error_log('Lead entry schema missing columns: '.implode(', ', $entryMissing)); }
        $states[$pdo]=$state;
        return $state;
    }

    public static function ensureDocuments(\PDO $pdo): void
    {
        // Tabellen werden auch vom allgemeinen Lead-Bootstrap angelegt. Diese Funktion
        // hält neue Installationen und direkte Dokument-Routen zusätzlich robust.
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_documents (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            lead_id BIGINT UNSIGNED NOT NULL,
            uploaded_by INT UNSIGNED NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(255) NOT NULL,
            mime_type VARCHAR(150) NOT NULL,
            file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            storage_path VARCHAR(500) NOT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_lead_documents_lead (lead_id, created_at, id),
            CONSTRAINT fk_lead_documents_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_mail_log (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            lead_id BIGINT UNSIGNED NOT NULL,
            sent_by INT UNSIGNED NULL,
            to_email TEXT NOT NULL,
            cc_email TEXT NULL,
            subject VARCHAR(255) NOT NULL,
            body LONGTEXT NULL,
            attachment_names LONGTEXT NULL,
            status VARCHAR(30) NOT NULL,
            error_message TEXT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_lead_mail_log_lead (lead_id, created_at, id),
            CONSTRAINT fk_lead_mail_log_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}
