<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use App\Core\DatabaseSchema;

final class LeadMailImportSchemaService
{
    public static function ensure(\PDO $pdo): void
    {
        \App\Services\LeadSchemaService::ensureDocuments($pdo);
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_email_imports (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            lead_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            graph_message_id VARCHAR(255) NOT NULL,
            internet_message_id VARCHAR(500) NULL,
            mail_subject VARCHAR(500) NULL,
            mail_from VARCHAR(500) NULL,
            mail_to LONGTEXT NULL,
            mail_cc LONGTEXT NULL,
            mail_date DATETIME NULL,
            body_preview TEXT NULL,
            body_html LONGTEXT NULL,
            body_text LONGTEXT NULL,
            attachment_count INT UNSIGNED NOT NULL DEFAULT 0,
            imported_at DATETIME NOT NULL,
            UNIQUE KEY uq_lead_email_imports_lead_graph (lead_id, graph_message_id),
            INDEX idx_lead_email_imports_lead (lead_id, imported_at, id),
            INDEX idx_lead_email_imports_user (user_id, imported_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $importCols=DatabaseSchema::columns($pdo,'lead_email_imports');
        $importAdds=[];
        if(!isset($importCols['source_connection_id'])) $importAdds[]='ADD COLUMN source_connection_id BIGINT UNSIGNED NULL AFTER user_id';
        if(!isset($importCols['source_mailbox_id'])) $importAdds[]='ADD COLUMN source_mailbox_id BIGINT UNSIGNED NULL AFTER source_connection_id';
        if(!isset($importCols['source_folder_id'])) $importAdds[]='ADD COLUMN source_folder_id VARCHAR(255) NULL AFTER source_mailbox_id';
        if(!isset($importCols['source_mailbox_address'])) $importAdds[]='ADD COLUMN source_mailbox_address VARCHAR(190) NULL AFTER source_folder_id';
        if(!isset($importCols['conversation_id'])) $importAdds[]='ADD COLUMN conversation_id VARCHAR(255) NULL AFTER internet_message_id';
        if($importAdds){ try{$pdo->exec('ALTER TABLE lead_email_imports '.implode(', ',$importAdds));}catch(Throwable $e){error_log('lead_email_imports source migration: '.$e->getMessage());} }
        $docCols=DatabaseSchema::columns($pdo,'lead_documents');
        if(!isset($docCols['source_type'])){ try{$pdo->exec("ALTER TABLE lead_documents ADD COLUMN source_type VARCHAR(60) NULL AFTER storage_path");}catch(Throwable $e){error_log('lead_documents source_type migration: '.$e->getMessage());} }
        $docCols=DatabaseSchema::columns($pdo,'lead_documents');
        if(!isset($docCols['source_email_import_id'])){ try{$pdo->exec("ALTER TABLE lead_documents ADD COLUMN source_email_import_id BIGINT UNSIGNED NULL AFTER source_type");}catch(Throwable $e){error_log('lead_documents source_email_import_id migration: '.$e->getMessage());} }
        if(!isset($docCols['source_meta_json'])){ try{$pdo->exec("ALTER TABLE lead_documents ADD COLUMN source_meta_json LONGTEXT NULL AFTER source_email_import_id");}catch(Throwable $e){error_log('lead_documents source_meta_json migration: '.$e->getMessage());} }
    }
}
