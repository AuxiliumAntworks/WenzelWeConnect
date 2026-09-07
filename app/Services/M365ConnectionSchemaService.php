<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class M365ConnectionSchemaService
{
    public static function ensure(PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_m365_connections (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        tenant_id VARCHAR(100) NOT NULL DEFAULT '',
        microsoft_user_id VARCHAR(190) NOT NULL,
        microsoft_email VARCHAR(190) NOT NULL,
        display_name VARCHAR(190) NULL,
        access_token_cipher MEDIUMTEXT NULL,
        refresh_token_cipher MEDIUMTEXT NULL,
        token_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
        granted_scopes TEXT NULL,
        connection_status VARCHAR(30) NOT NULL DEFAULT 'connected',
        is_default_mail TINYINT(1) NOT NULL DEFAULT 0,
        is_default_calendar TINYINT(1) NOT NULL DEFAULT 0,
        last_error TEXT NULL,
        connected_at DATETIME NULL,
        last_used_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_user_m365_connection_identity (user_id,tenant_id,microsoft_user_id),
        KEY idx_user_m365_connections_user (user_id,connection_status,is_default_mail,is_default_calendar)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $connectionCols=\App\Core\DatabaseSchema::columns($pdo,'user_m365_connections');
        if(!isset($connectionCols['is_default_calendar'])){try{$pdo->exec('ALTER TABLE user_m365_connections ADD COLUMN is_default_calendar TINYINT(1) NOT NULL DEFAULT 0 AFTER is_default_mail');}catch(Throwable $e){error_log('user_m365_connections calendar flag migration: '.$e->getMessage());}}
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_m365_mailboxes (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        connection_id BIGINT UNSIGNED NOT NULL,
        mailbox_address VARCHAR(190) NOT NULL,
        graph_mailbox_id VARCHAR(190) NULL,
        display_name VARCHAR(190) NULL,
        mailbox_type VARCHAR(30) NOT NULL DEFAULT 'personal',
        can_read TINYINT(1) NOT NULL DEFAULT 1,
        can_read_attachments TINYINT(1) NOT NULL DEFAULT 1,
        can_mark_read TINYINT(1) NOT NULL DEFAULT 0,
        can_send TINYINT(1) NOT NULL DEFAULT 0,
        send_mode VARCHAR(30) NOT NULL DEFAULT 'own',
        is_default_sender TINYINT(1) NOT NULL DEFAULT 0,
        reply_to_address VARCHAR(190) NULL,
        last_send_at DATETIME NULL,
        last_send_error TEXT NULL,
        is_enabled TINYINT(1) NOT NULL DEFAULT 1,
        verification_status VARCHAR(30) NOT NULL DEFAULT 'pending',
        verified_at DATETIME NULL,
        last_error TEXT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_user_m365_mailbox (connection_id,mailbox_address),
        KEY idx_user_m365_mailboxes_connection (connection_id,is_enabled,can_read)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $mailboxCols=\App\Core\DatabaseSchema::columns($pdo,'user_m365_mailboxes');
        foreach([
            'can_send'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN can_send TINYINT(1) NOT NULL DEFAULT 0 AFTER can_mark_read',
            'send_mode'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN send_mode VARCHAR(30) NOT NULL DEFAULT "own" AFTER can_send',
            'is_default_sender'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN is_default_sender TINYINT(1) NOT NULL DEFAULT 0 AFTER send_mode',
            'reply_to_address'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN reply_to_address VARCHAR(190) NULL AFTER is_default_sender',
            'last_send_at'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN last_send_at DATETIME NULL AFTER reply_to_address',
            'last_send_error'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN last_send_error TEXT NULL AFTER last_send_at',
            'graph_mailbox_id'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN graph_mailbox_id VARCHAR(190) NULL AFTER mailbox_address'
        ] as $column=>$sql){if(!isset($mailboxCols[$column])){try{$pdo->exec($sql);}catch(Throwable $e){error_log('M365 mailbox schema '.$column.': '.$e->getMessage());}}}
        // Persönliche Postfächer erhalten nur jene Fähigkeiten, die im konkreten
        // OAuth-Token tatsächlich freigegeben wurden. Mail.Send.Shared darf nicht
        // fälschlich als Mail.Send interpretiert werden.
        try{$pdo->exec("UPDATE user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id SET m.can_read=IF(FIND_IN_SET('Mail.Read',REPLACE(TRIM(COALESCE(c.granted_scopes,'')),' ',','))>0,1,0),m.can_read_attachments=IF(FIND_IN_SET('Mail.Read',REPLACE(TRIM(COALESCE(c.granted_scopes,'')),' ',','))>0,1,0),m.can_send=IF(FIND_IN_SET('Mail.Send',REPLACE(TRIM(COALESCE(c.granted_scopes,'')),' ',','))>0,1,0),m.send_mode='own' WHERE m.mailbox_type='personal'");}catch(Throwable $ignored){}
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_m365_mail_preferences (
        user_id BIGINT UNSIGNED NOT NULL,
        default_connection_id BIGINT UNSIGNED NULL,
        default_mailbox_id BIGINT UNSIGNED NULL,
        default_folder_id VARCHAR(255) NULL,
        default_folder_name VARCHAR(190) NULL,
        default_sender_mailbox_id BIGINT UNSIGNED NULL,
        last_sender_mailbox_id BIGINT UNSIGNED NULL,
        remember_last_selection TINYINT(1) NOT NULL DEFAULT 1,
        last_connection_id BIGINT UNSIGNED NULL,
        last_mailbox_id BIGINT UNSIGNED NULL,
        last_folder_id VARCHAR(255) NULL,
        last_folder_name VARCHAR(190) NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $prefCols=\App\Core\DatabaseSchema::columns($pdo,'user_m365_mail_preferences');
        if(!isset($prefCols['default_sender_mailbox_id'])){try{$pdo->exec('ALTER TABLE user_m365_mail_preferences ADD COLUMN default_sender_mailbox_id BIGINT UNSIGNED NULL AFTER default_folder_name');}catch(Throwable $e){error_log('M365 sender preference migration: '.$e->getMessage());}}
        if(!isset($prefCols['last_sender_mailbox_id'])){try{$pdo->exec('ALTER TABLE user_m365_mail_preferences ADD COLUMN last_sender_mailbox_id BIGINT UNSIGNED NULL AFTER default_sender_mailbox_id');}catch(Throwable $e){error_log('M365 sender preference migration: '.$e->getMessage());}}
        foreach(['offer_mail_log'=>['sender_connection_id'=>'BIGINT UNSIGNED NULL','sender_mailbox_id'=>'BIGINT UNSIGNED NULL','from_email'=>'VARCHAR(190) NULL'], 'lead_mail_log'=>['sender_connection_id'=>'BIGINT UNSIGNED NULL','sender_mailbox_id'=>'BIGINT UNSIGNED NULL','from_email'=>'VARCHAR(190) NULL']] as $table=>$columns){
            if(!\App\Core\DatabaseSchema::tableExists($pdo,$table))continue;$cols=\App\Core\DatabaseSchema::columns($pdo,$table);
            foreach($columns as $column=>$definition){if(!isset($cols[$column])){try{$pdo->exec('ALTER TABLE '.$table.' ADD COLUMN '.$column.' '.$definition);}catch(Throwable $e){error_log('M365 log schema '.$table.'.'.$column.': '.$e->getMessage());}}}
        }
    }
}
