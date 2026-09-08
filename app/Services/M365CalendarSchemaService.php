<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class M365CalendarSchemaService
{
    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_m365_calendar_connections (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            microsoft_email VARCHAR(190) NULL,
            access_token MEDIUMTEXT NULL,
            refresh_token MEDIUMTEXT NULL,
            token_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
            calendar_id VARCHAR(255) NULL,
            calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel Offer',
            appointment_calendar_id VARCHAR(255) NULL,
            appointment_calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel WeConnect',
            lead_calendar_id VARCHAR(255) NULL,
            lead_calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel WeLead',
            connection_status VARCHAR(30) NOT NULL DEFAULT 'connected',
            last_error TEXT NULL,
            connected_at DATETIME NULL,
            last_synced_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY uq_user_m365_calendar_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $connCols=DatabaseSchema::columns($pdo,'user_m365_calendar_connections');
        $connAdds=[];
        if(!isset($connCols['appointment_calendar_id'])) $connAdds[]='ADD COLUMN appointment_calendar_id VARCHAR(255) NULL AFTER calendar_name';
        if(!isset($connCols['appointment_calendar_name'])) $connAdds[]="ADD COLUMN appointment_calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel WeConnect' AFTER appointment_calendar_id";
        if(!isset($connCols['lead_calendar_id'])) $connAdds[]='ADD COLUMN lead_calendar_id VARCHAR(255) NULL AFTER appointment_calendar_name';
        if(!isset($connCols['lead_calendar_name'])) $connAdds[]="ADD COLUMN lead_calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel WeLead' AFTER lead_calendar_id";
        if($connAdds){ try { $pdo->exec('ALTER TABLE user_m365_calendar_connections '.implode(', ',$connAdds)); } catch (Throwable $e) { error_log('Lead calendar connection schema repair failed: '.$e->getMessage()); } }
    }
}
