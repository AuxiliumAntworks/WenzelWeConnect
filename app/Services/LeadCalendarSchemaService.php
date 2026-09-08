<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;

final class LeadCalendarSchemaService
{
    public static function ensure(\PDO $pdo): void {
        M365CalendarSchemaService::ensure($pdo);
        $cols=DatabaseSchema::columns($pdo,'leads');
        $adds=[];
        if(!isset($cols['outlook_calendar_id'])) $adds[]='ADD COLUMN outlook_calendar_id VARCHAR(255) NULL AFTER metadata_json';
        if(!isset($cols['outlook_event_id'])) $adds[]='ADD COLUMN outlook_event_id VARCHAR(255) NULL AFTER outlook_calendar_id';
        if(!isset($cols['outlook_sync_status'])) $adds[]="ADD COLUMN outlook_sync_status VARCHAR(30) NOT NULL DEFAULT 'not_synced' AFTER outlook_event_id";
        if(!isset($cols['outlook_last_synced_at'])) $adds[]='ADD COLUMN outlook_last_synced_at DATETIME NULL AFTER outlook_sync_status';
        if(!isset($cols['outlook_sync_error'])) $adds[]='ADD COLUMN outlook_sync_error TEXT NULL AFTER outlook_last_synced_at';
        if(!isset($cols['outlook_event_modified_at'])) $adds[]='ADD COLUMN outlook_event_modified_at DATETIME NULL AFTER outlook_last_synced_at';
        if(!isset($cols['outlook_last_pulled_at'])) $adds[]='ADD COLUMN outlook_last_pulled_at DATETIME NULL AFTER outlook_event_modified_at';
        if(!isset($cols['outlook_change_source'])) $adds[]='ADD COLUMN outlook_change_source VARCHAR(30) NULL AFTER outlook_last_pulled_at';
        if(!isset($cols['outlook_conflict_data'])) $adds[]='ADD COLUMN outlook_conflict_data MEDIUMTEXT NULL AFTER outlook_sync_error';
        if(!isset($cols['is_teams_meeting'])) $adds[]='ADD COLUMN is_teams_meeting TINYINT(1) NOT NULL DEFAULT 0 AFTER location';
        if(!isset($cols['teams_join_url'])) $adds[]='ADD COLUMN teams_join_url TEXT NULL AFTER is_teams_meeting';
        if(!isset($cols['teams_online_meeting_id'])) $adds[]='ADD COLUMN teams_online_meeting_id VARCHAR(255) NULL AFTER teams_join_url';
        if($adds){ $pdo->exec('ALTER TABLE leads '.implode(', ',$adds)); }
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_calendar_subscriptions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            subscription_id VARCHAR(255) NULL,
            calendar_id VARCHAR(255) NOT NULL,
            client_state VARCHAR(255) NOT NULL,
            expiration_at DATETIME NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            last_notification_at DATETIME NULL,
            last_renewed_at DATETIME NULL,
            last_error TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY uq_lead_calendar_subscription_user (user_id),
            KEY idx_lead_calendar_subscription_id (subscription_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_calendar_sync_states (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            calendar_id VARCHAR(255) NOT NULL,
            delta_link MEDIUMTEXT NULL,
            window_start DATETIME NULL,
            window_end DATETIME NULL,
            last_delta_at DATETIME NULL,
            last_full_at DATETIME NULL,
            last_status VARCHAR(30) NULL,
            last_error TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY uq_lead_calendar_sync_state_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_outlook_inbox (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            calendar_id VARCHAR(255) NOT NULL,
            outlook_event_id VARCHAR(255) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body_preview TEXT NULL,
            start_at DATETIME NULL,
            end_at DATETIME NULL,
            outlook_modified_at DATETIME NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            converted_lead_id BIGINT UNSIGNED NULL,
            ignored_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_lead_outlook_inbox_event (user_id,calendar_id,outlook_event_id),
            KEY idx_lead_outlook_inbox_status (status,start_at),
            KEY idx_lead_outlook_inbox_converted (converted_lead_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_attendees (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            lead_id BIGINT UNSIGNED NOT NULL,
            attendee_type VARCHAR(30) NOT NULL DEFAULT 'external',
            reference_id BIGINT UNSIGNED NULL,
            display_name VARCHAR(190) NULL,
            email VARCHAR(190) NOT NULL,
            response_status VARCHAR(30) NULL,
            source VARCHAR(30) NOT NULL DEFAULT 'wenzel',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_lead_attendee_email (lead_id,email),
            KEY idx_lead_attendee_lead (lead_id),
            KEY idx_lead_attendee_reference (attendee_type,reference_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_follow_up_outlook_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            lead_id BIGINT UNSIGNED NOT NULL,
            source_type VARCHAR(20) NOT NULL,
            source_id BIGINT UNSIGNED NOT NULL,
            responsible_user_id BIGINT UNSIGNED NOT NULL,
            follow_up_at DATETIME NOT NULL,
            calendar_id VARCHAR(255) NULL,
            outlook_event_id VARCHAR(255) NULL,
            outlook_event_modified_at DATETIME NULL,
            sync_status VARCHAR(30) NOT NULL DEFAULT 'not_synced',
            sync_error TEXT NULL,
            last_synced_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_lead_follow_up_source (source_type,source_id),
            KEY idx_lead_follow_up_lead (lead_id),
            KEY idx_lead_follow_up_user (responsible_user_id,follow_up_at),
            KEY idx_lead_follow_up_outlook (calendar_id,outlook_event_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS lead_calendar_sync_runs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NULL,
            run_type VARCHAR(30) NOT NULL,
            status VARCHAR(30) NOT NULL,
            processed_count INT NOT NULL DEFAULT 0,
            updated_count INT NOT NULL DEFAULT 0,
            conflict_count INT NOT NULL DEFAULT 0,
            deleted_count INT NOT NULL DEFAULT 0,
            failed_count INT NOT NULL DEFAULT 0,
            message TEXT NULL,
            started_at DATETIME NOT NULL,
            finished_at DATETIME NULL,
            PRIMARY KEY (id), KEY idx_lead_calendar_runs_started (started_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}
