<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class UserReassignmentService
{
    public static function definitions(): array {
        return [
            ['table'=>'customers','column'=>'responsible_user_id','table_label'=>'Kunden','column_label'=>'Verantwortlicher Benutzer','group'=>'Aktive Zuordnungen','default'=>true],
            ['table'=>'leads','column'=>'responsible_user_id','table_label'=>'Leads','column_label'=>'Verantwortlicher Benutzer','group'=>'Aktive Zuordnungen','default'=>true],
            ['table'=>'tenders','column'=>'owner_user_id','table_label'=>'Ausschreibungen','column_label'=>'Owner','group'=>'Aktive Zuordnungen','default'=>true],
            ['table'=>'lead_outlook_inbox','column'=>'user_id','table_label'=>'Outlook-Leads Eingang','column_label'=>'Bearbeiter','group'=>'Aktive Zuordnungen','default'=>true],
            ['table'=>'spot_price_request_dispatchers','column'=>'user_id','table_label'=>'Tagespreis-Anfragen','column_label'=>'Dispatcher','group'=>'Aktive Zuordnungen','default'=>true],
            ['table'=>'spot_price_requests','column'=>'locked_by','table_label'=>'Tagespreis-Anfragen','column_label'=>'Gesperrt durch','group'=>'Workflow','default'=>false],
            ['table'=>'spot_price_requests','column'=>'responded_by','table_label'=>'Tagespreis-Anfragen','column_label'=>'Beantwortet durch','group'=>'Workflow','default'=>false],
            ['table'=>'offers','column'=>'approval_requested_by','table_label'=>'Angebote','column_label'=>'Freigabe angefragt von','group'=>'Workflow','default'=>false],
            ['table'=>'offers','column'=>'hidden_by','table_label'=>'Angebote','column_label'=>'Ausgeblendet durch','group'=>'Workflow','default'=>false],
            ['table'=>'lead_entries','column'=>'user_id','table_label'=>'Lead-Historie','column_label'=>'Eintrag von','group'=>'Historie','default'=>false],
            ['table'=>'lead_entry_comments','column'=>'user_id','table_label'=>'Lead-Kommentare','column_label'=>'Kommentar von','group'=>'Historie','default'=>false],
            ['table'=>'lead_documents','column'=>'uploaded_by','table_label'=>'Lead-Dokumente','column_label'=>'Hochgeladen von','group'=>'Historie','default'=>false],
            ['table'=>'offer_notes','column'=>'user_id','table_label'=>'Angebotsnotizen','column_label'=>'Notiz von','group'=>'Historie','default'=>false],
            ['table'=>'offer_mail_log','column'=>'sent_by','table_label'=>'Angebotsmail-Protokoll','column_label'=>'Gesendet von','group'=>'Historie','default'=>false],
            ['table'=>'tender_documents','column'=>'uploaded_by','table_label'=>'Ausschreibungsdokumente','column_label'=>'Hochgeladen von','group'=>'Historie','default'=>false],
            ['table'=>'tender_activity_log','column'=>'actor_user_id','table_label'=>'Ausschreibungsaktivität','column_label'=>'Aktion von','group'=>'Historie','default'=>false],
            ['table'=>'created_by','column'=>'created_by','table_label'=>'Systemweit','column_label'=>'Erstellt von','group'=>'Audit','default'=>false],
            ['table'=>'updated_by','column'=>'updated_by','table_label'=>'Systemweit','column_label'=>'Aktualisiert von','group'=>'Audit','default'=>false],
        ];
    }

    public static function targets(PDO $pdo): array {
        $targets = [];
        foreach (\App\Services\UserReassignmentService::definitions() as $def) {
            if (($def['table'] ?? '') === 'created_by' || ($def['table'] ?? '') === 'updated_by') {
                $column = (string)$def['column'];
                try {
                    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) ?: [];
                } catch (Throwable) {
                    $tables = [];
                }
                foreach ($tables as $table) {
                    $table = (string)$table;
                    if ($table === 'users' || $table === 'roles' || $table === 'role_permissions' || $table === 'permissions' || str_starts_with($table, 'user_') || str_contains($table, 'role') || str_contains($table, 'permission') || str_contains($table, 'audit') || str_contains($table, 'log')) { continue; }
                    if (DatabaseSchema::hasColumn($pdo, $table, $column)) {
                        $targets[] = array_merge($def, ['table'=>$table, 'table_label'=>$table]);
                    }
                }
                continue;
            }
            if (DatabaseSchema::tableExists($pdo, (string)$def['table']) && DatabaseSchema::hasColumn($pdo, (string)$def['table'], (string)$def['column'])) {
                $targets[] = $def;
            }
        }
        $seen = [];
        return array_values(array_filter($targets, static function(array $target) use (&$seen): bool {
            $key = (string)$target['table'].'.'.(string)$target['column'];
            if (isset($seen[$key])) { return false; }
            $seen[$key] = true;
            return true;
        }));
    }

    public static function key(array $target): string {
        return (string)$target['table'].'.'.(string)$target['column'];
    }

    public static function count(PDO $pdo, array $target, int $sourceUserId): int {
        $table = (string)($target['table'] ?? '');
        $column = (string)($target['column'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) { return 0; }
        if (!DatabaseSchema::tableExists($pdo, $table) || !DatabaseSchema::hasColumn($pdo, $table, $column)) { return 0; }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `'.str_replace('`', '``', $table).'` WHERE `'.str_replace('`', '``', $column).'`=:source_user_id');
        $stmt->execute([':source_user_id'=>$sourceUserId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    public static function update(PDO $pdo, array $target, int $sourceUserId, int $targetUserId): int {
        $table = (string)($target['table'] ?? '');
        $column = (string)($target['column'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) { return 0; }
        if (!DatabaseSchema::tableExists($pdo, $table) || !DatabaseSchema::hasColumn($pdo, $table, $column)) { return 0; }
        $stmt = $pdo->prepare('UPDATE `'.str_replace('`', '``', $table).'` SET `'.str_replace('`', '``', $column).'`=:target_user_id WHERE `'.str_replace('`', '``', $column).'`=:source_user_id');
        $stmt->execute([':target_user_id'=>$targetUserId, ':source_user_id'=>$sourceUserId]);
        $changed = (int)$stmt->rowCount();
        if ($table === 'customers' && $changed > 0) { \App\Tenancy\TenantLegacyCustomerMirror::syncAll($pdo); }
        return $changed;
    }
}
