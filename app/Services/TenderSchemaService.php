<?php

declare(strict_types=1);

namespace App\Services;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use DateInterval;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class TenderSchemaService
{
    public static function columnExistsRaw(PDO $pdo, string $table, string $column): bool {
        try {
            $stmt = $pdo->query('SHOW COLUMNS FROM `'.str_replace('`','``',$table).'` LIKE '.$pdo->quote($column));
            return $stmt && (bool)$stmt->fetchColumn();
        } catch (Throwable $e) { return false; }
    }

    public static function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, $table) || \App\Services\TenderSchemaService::columnExistsRaw($pdo, $table, $column)) { return; }
        try { $pdo->exec('ALTER TABLE `'.str_replace('`','``',$table).'` ADD COLUMN `'.str_replace('`','``',$column).'` '.$definition); }
        catch (Throwable $e) { error_log('Tender schema repair failed for '.$table.'.'.$column.': '.$e->getMessage()); }
    }

    public static function schemaEnsure(PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS tenders (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_id INT UNSIGNED NOT NULL,
            customer_contact_id INT UNSIGNED NULL,
            title VARCHAR(255) NOT NULL,
            tender_link TEXT NULL,
            portal_username VARCHAR(190) NULL,
            portal_password_encrypted TEXT NULL,
            price_request_mail_text MEDIUMTEXT NULL,
            status_code VARCHAR(40) NOT NULL DEFAULT 'draft',
            category_code VARCHAR(30) NULL,
            priority_code VARCHAR(30) NOT NULL DEFAULT 'normal',
            submission_deadline DATETIME NULL,
            reminder_days_before INT UNSIGNED NOT NULL DEFAULT 3,
            owner_user_id INT UNSIGNED NULL,
            processor_contact_id INT UNSIGNED NULL,
            sales_contact_id INT UNSIGNED NULL,
            description MEDIUMTEXT NULL,
            created_by INT UNSIGNED NULL,
            updated_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_tenders_customer (customer_id),
            INDEX idx_tenders_status_deadline (status_code, submission_deadline),
            INDEX idx_tenders_owner (owner_user_id),
            INDEX idx_tenders_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_statuses (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL,
            name VARCHAR(160) NOT NULL,
            sort_order INT UNSIGNED NOT NULL DEFAULT 100,
            is_final TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_tender_statuses_code (code),
            INDEX idx_tender_statuses_order (is_active, sort_order, name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_documents (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tender_id BIGINT UNSIGNED NOT NULL,
            document_group VARCHAR(30) NOT NULL DEFAULT 'original',
            original_name VARCHAR(255) NOT NULL,
            storage_path VARCHAR(500) NOT NULL,
            mime_type VARCHAR(120) NULL,
            size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
            version_no INT UNSIGNED NOT NULL DEFAULT 1,
            source_message_attachment_id BIGINT UNSIGNED NULL,
            note TEXT NULL,
            uploaded_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_tender_documents_tender (tender_id, document_group, created_at),
            UNIQUE KEY uq_tender_documents_source_attachment (source_message_attachment_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_price_requests (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tender_id BIGINT UNSIGNED NOT NULL,
            request_type VARCHAR(50) NOT NULL DEFAULT 'price_request',
            reference_text VARCHAR(190) NOT NULL,
            assigned_contact_id INT UNSIGNED NULL,
            assigned_user_id INT UNSIGNED NULL,
            status_code VARCHAR(40) NOT NULL DEFAULT 'open',
            internal_due_at DATETIME NULL,
            description MEDIUMTEXT NULL,
            access_token VARCHAR(96) NOT NULL,
            created_by INT UNSIGNED NULL,
            accepted_message_id BIGINT UNSIGNED NULL,
            accepted_by INT UNSIGNED NULL,
            accepted_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_tender_request_token (access_token),
            INDEX idx_tender_price_requests_tender (tender_id, status_code, internal_due_at),
            INDEX idx_tender_price_requests_contact (assigned_contact_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_price_request_documents (
            request_id BIGINT UNSIGNED NOT NULL,
            document_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (request_id, document_id),
            INDEX idx_tender_request_docs_document (document_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_price_request_messages (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_id BIGINT UNSIGNED NOT NULL,
            sender_user_id INT UNSIGNED NULL,
            sender_contact_id INT UNSIGNED NULL,
            sender_name VARCHAR(190) NULL,
            sender_email VARCHAR(190) NULL,
            message_text MEDIUMTEXT NOT NULL,
            is_result TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            INDEX idx_tender_messages_request (request_id, created_at, id),
            INDEX idx_tender_messages_result (request_id, is_result)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_price_request_message_attachments (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            message_id BIGINT UNSIGNED NOT NULL,
            request_id BIGINT UNSIGNED NOT NULL,
            tender_id BIGINT UNSIGNED NOT NULL,
            tender_document_id BIGINT UNSIGNED NULL,
            document_promotion_suppressed TINYINT(1) NOT NULL DEFAULT 0,
            original_name VARCHAR(255) NOT NULL,
            storage_path VARCHAR(500) NOT NULL,
            mime_type VARCHAR(120) NULL,
            size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
            uploaded_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_tender_msg_attach_message (message_id, created_at, id),
            INDEX idx_tender_msg_attach_request (request_id, created_at, id),
            INDEX idx_tender_msg_attach_tender (tender_id, created_at, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_reminders (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tender_id BIGINT UNSIGNED NOT NULL,
            reminder_type VARCHAR(40) NOT NULL DEFAULT 'deadline',
            sent_to VARCHAR(255) NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'planned',
            error_message TEXT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_tender_reminders_tender (tender_id, reminder_type, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_activity_log (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tender_id BIGINT UNSIGNED NOT NULL,
            actor_user_id INT UNSIGNED NULL,
            event_type VARCHAR(80) NOT NULL,
            message TEXT NULL,
            metadata_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_tender_activity_tender (tender_id, created_at, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_mail_log (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tender_id BIGINT UNSIGNED NOT NULL,
            request_id BIGINT UNSIGNED NULL,
            sent_by INT UNSIGNED NULL,
            to_email TEXT NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body LONGTEXT NULL,
            status VARCHAR(30) NOT NULL,
            error_message TEXT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_tender_mail_log_tender (tender_id, created_at, id),
            INDEX idx_tender_mail_log_request (request_id, created_at, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_notes (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tender_id BIGINT UNSIGNED NOT NULL,
            document_id BIGINT UNSIGNED NULL,
            status_code VARCHAR(30) NOT NULL DEFAULT 'note',
            body_html MEDIUMTEXT NOT NULL,
            created_by INT UNSIGNED NULL,
            updated_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            INDEX idx_tender_notes_tender (tender_id, created_at, id),
            INDEX idx_tender_notes_status (tender_id, status_code, created_at),
            INDEX idx_tender_notes_document (document_id),
            INDEX idx_tender_notes_creator (created_by),
            INDEX idx_tender_notes_updater (updated_by)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        foreach ([
            'updated_by'=>'INT UNSIGNED NULL',
            'updated_at'=>'DATETIME NULL',
        ] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tender_notes',$col,$def); }
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_note_images (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tender_id BIGINT UNSIGNED NOT NULL,
            note_id BIGINT UNSIGNED NULL,
            original_name VARCHAR(255) NOT NULL,
            storage_path VARCHAR(500) NOT NULL,
            mime_type VARCHAR(120) NOT NULL,
            size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
            uploaded_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_tender_note_images_tender (tender_id, created_at, id),
            INDEX idx_tender_note_images_note (note_id, id),
            INDEX idx_tender_note_images_uploader (uploaded_by)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
        $pdo->exec("CREATE TABLE IF NOT EXISTS tender_general_reminders (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tender_id BIGINT UNSIGNED NOT NULL,
            reminder_kind VARCHAR(40) NOT NULL DEFAULT 'deadline_before',
            title VARCHAR(190) NOT NULL DEFAULT '',
            offset_value INT UNSIGNED NOT NULL DEFAULT 3,
            offset_unit VARCHAR(20) NOT NULL DEFAULT 'days',
            recipient_mode VARCHAR(40) NOT NULL DEFAULT 'owner',
            status_code VARCHAR(30) NOT NULL DEFAULT 'active',
            last_sent_at DATETIME NULL,
            sent_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NULL,
            updated_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_tender_general_reminders_tender (tender_id, status_code, reminder_kind),
            INDEX idx_tender_general_reminders_due (status_code, last_sent_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    
        // Defensive Schema-Reparatur für Produktivstände, in denen eine Tabelle bereits existiert,
        // aber einzelne Spalten aus einem früheren Teilstand fehlen. CREATE TABLE IF NOT EXISTS
        // ergänzt solche Spalten nicht automatisch.
        foreach ([
            'customer_id'=>'BIGINT UNSIGNED NULL','customer_contact_id'=>'BIGINT UNSIGNED NULL','title'=>'VARCHAR(255) NOT NULL DEFAULT \'\'','tender_link'=>'TEXT NULL','portal_username'=>'VARCHAR(190) NULL','portal_password_encrypted'=>'TEXT NULL','price_request_mail_text'=>'MEDIUMTEXT NULL','status_code'=>'VARCHAR(40) NOT NULL DEFAULT \'draft\'','priority_code'=>'VARCHAR(30) NOT NULL DEFAULT \'normal\'','submission_deadline'=>'DATETIME NULL','reminder_days_before'=>'INT UNSIGNED NOT NULL DEFAULT 3','owner_user_id'=>'INT UNSIGNED NULL','processor_contact_id'=>'INT UNSIGNED NULL','sales_contact_id'=>'INT UNSIGNED NULL','description'=>'MEDIUMTEXT NULL','created_by'=>'INT UNSIGNED NULL','updated_by'=>'INT UNSIGNED NULL','created_at'=>'DATETIME NULL','updated_at'=>'DATETIME NULL'
        ] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tenders',$col,$def); }
        foreach ([
            'tender_id'=>'BIGINT UNSIGNED NULL','document_group'=>'VARCHAR(30) NOT NULL DEFAULT \'original\'','original_name'=>'VARCHAR(255) NOT NULL DEFAULT \'\'','storage_path'=>'VARCHAR(500) NOT NULL DEFAULT \'\'','mime_type'=>'VARCHAR(120) NULL','size_bytes'=>'BIGINT UNSIGNED NOT NULL DEFAULT 0','version_no'=>'INT UNSIGNED NOT NULL DEFAULT 1','source_message_attachment_id'=>'BIGINT UNSIGNED NULL','note'=>'TEXT NULL','uploaded_by'=>'INT UNSIGNED NULL','created_at'=>'DATETIME NULL'
        ] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tender_documents',$col,$def); }
        foreach ([
            'tender_id'=>'BIGINT UNSIGNED NULL','request_type'=>'VARCHAR(50) NOT NULL DEFAULT \'price_request\'','reference_text'=>'VARCHAR(190) NOT NULL DEFAULT \'\'','assigned_contact_id'=>'INT UNSIGNED NULL','assigned_user_id'=>'INT UNSIGNED NULL','status_code'=>'VARCHAR(40) NOT NULL DEFAULT \'open\'','internal_due_at'=>'DATETIME NULL','description'=>'MEDIUMTEXT NULL','access_token'=>'VARCHAR(96) NULL','created_by'=>'INT UNSIGNED NULL','accepted_message_id'=>'BIGINT UNSIGNED NULL','accepted_by'=>'INT UNSIGNED NULL','accepted_at'=>'DATETIME NULL','created_at'=>'DATETIME NULL','updated_at'=>'DATETIME NULL'
        ] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tender_price_requests',$col,$def); }
        foreach (['request_id'=>'BIGINT UNSIGNED NULL','document_id'=>'BIGINT UNSIGNED NULL'] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tender_price_request_documents',$col,$def); }
        foreach ([
            'request_id'=>'BIGINT UNSIGNED NULL','sender_user_id'=>'INT UNSIGNED NULL','sender_contact_id'=>'INT UNSIGNED NULL','sender_name'=>'VARCHAR(190) NULL','sender_email'=>'VARCHAR(190) NULL','message_text'=>'MEDIUMTEXT NULL','is_result'=>'TINYINT(1) NOT NULL DEFAULT 0','created_at'=>'DATETIME NULL'
        ] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tender_price_request_messages',$col,$def); }
        foreach (['message_id'=>'BIGINT UNSIGNED NULL','request_id'=>'BIGINT UNSIGNED NULL','tender_id'=>'BIGINT UNSIGNED NULL','tender_document_id'=>'BIGINT UNSIGNED NULL','document_promotion_suppressed'=>'TINYINT(1) NOT NULL DEFAULT 0','original_name'=>'VARCHAR(255) NOT NULL DEFAULT \'\'','storage_path'=>'VARCHAR(500) NOT NULL DEFAULT \'\'','mime_type'=>'VARCHAR(120) NULL','size_bytes'=>'BIGINT UNSIGNED NOT NULL DEFAULT 0','uploaded_by'=>'INT UNSIGNED NULL','created_at'=>'DATETIME NULL'] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tender_price_request_message_attachments',$col,$def); }
        try {
            $pdo->exec('UPDATE tender_documents d JOIN tender_price_request_message_attachments a ON a.tender_document_id=d.id SET d.source_message_attachment_id=a.id WHERE d.source_message_attachment_id IS NULL');
            $sourceIndex=$pdo->query("SHOW INDEX FROM tender_documents WHERE Key_name='uq_tender_documents_source_attachment'");
            if(!$sourceIndex || !$sourceIndex->fetch()){
                $pdo->exec('ALTER TABLE tender_documents ADD UNIQUE KEY uq_tender_documents_source_attachment (source_message_attachment_id)');
            }
        } catch(Throwable $e) { error_log('Tender source document index ensure failed: '.$e->getMessage()); }
        foreach (['tender_id'=>'BIGINT UNSIGNED NULL','reminder_type'=>'VARCHAR(40) NOT NULL DEFAULT \'deadline\'','rule_id'=>'BIGINT UNSIGNED NULL','title'=>'VARCHAR(190) NULL','scheduled_for'=>'DATETIME NULL','sent_to'=>'VARCHAR(255) NULL','status'=>'VARCHAR(30) NOT NULL DEFAULT \'planned\'','error_message'=>'TEXT NULL','created_at'=>'DATETIME NULL'] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tender_reminders',$col,$def); }
        foreach (['tender_id'=>'BIGINT UNSIGNED NULL','reminder_kind'=>'VARCHAR(40) NOT NULL DEFAULT \'deadline_before\'','title'=>'VARCHAR(190) NOT NULL DEFAULT \'\'','offset_value'=>'INT UNSIGNED NOT NULL DEFAULT 3','offset_unit'=>'VARCHAR(20) NOT NULL DEFAULT \'days\'','recipient_mode'=>'VARCHAR(40) NOT NULL DEFAULT \'owner\'','status_code'=>'VARCHAR(30) NOT NULL DEFAULT \'active\'','last_sent_at'=>'DATETIME NULL','sent_count'=>'INT UNSIGNED NOT NULL DEFAULT 0','created_by'=>'INT UNSIGNED NULL','updated_by'=>'INT UNSIGNED NULL','created_at'=>'DATETIME NULL','updated_at'=>'DATETIME NULL'] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tender_general_reminders',$col,$def); }
        foreach (['tender_id'=>'BIGINT UNSIGNED NULL','actor_user_id'=>'INT UNSIGNED NULL','event_type'=>'VARCHAR(80) NOT NULL DEFAULT \'system\'','message'=>'TEXT NULL','metadata_json'=>'LONGTEXT NULL','created_at'=>'DATETIME NULL'] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tender_activity_log',$col,$def); }
        foreach (['tender_id'=>'BIGINT UNSIGNED NULL','request_id'=>'BIGINT UNSIGNED NULL','sent_by'=>'INT UNSIGNED NULL','to_email'=>'TEXT NULL','subject'=>'VARCHAR(255) NOT NULL DEFAULT \'\'','body'=>'LONGTEXT NULL','status'=>'VARCHAR(30) NOT NULL DEFAULT \'pending\'','error_message'=>'TEXT NULL','created_at'=>'DATETIME NULL'] as $col=>$def) { \App\Services\TenderSchemaService::addColumnIfMissing($pdo,'tender_mail_log',$col,$def); }
        // Auch teilweise befüllte Bestandsinstallationen reparieren. INSERT IGNORE
        // ergänzt nur fehlende Standards und lässt Bezeichnungen/Aktiv-Flags bereits
        // konfigurierter Stati unangetastet.
        $seedStatus = $pdo->prepare('INSERT IGNORE INTO tender_statuses (code,name,sort_order,is_final,is_active,created_at,updated_at) VALUES (:code,:name,:sort_order,:is_final,1,NOW(),NOW())');
        foreach (\App\Services\TenderCatalogService::statusDefaults() as $code=>$status) {
            $seedStatus->execute([':code'=>$code, ':name'=>$status['name'], ':sort_order'=>$status['sort_order'], ':is_final'=>$status['is_final']]);
        }
    }
}
