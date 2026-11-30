<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class UserReassignmentService
{
    /**
     * Nutzerentscheidung 28.11.2026 (GM-5, alle Mandanten): Ohne aktiven Sysadmin wirkt das Umhängen nur auf Datensätze des
     * Arbeitsmandanten. Tabellen ohne eigene tenant_id werden über ihren Hauptdatensatz begrenzt; Ziele ohne Mandantenbezug
     * entfallen. Der Kundenverantwortliche wird in der Kundenbeziehung des Mandanten umgehängt (Bestandsmandant: Rückspiegel).
     */
    private const PARENTS = [
        'lead_entries'=>['lead_id','leads'], 'lead_documents'=>['lead_id','leads'], 'lead_entry_comments'=>['lead_id','leads'],
        'offer_notes'=>['offer_id','offers'], 'offer_mail_log'=>['offer_id','offers'],
        'tender_documents'=>['tender_id','tenders'], 'tender_activity_log'=>['tender_id','tenders'],
        'spot_price_request_dispatchers'=>['request_id','spot_price_requests'],
    ];

    /** null = active sysadmin (all tenants); otherwise the working tenant (0 = none, nothing matches). */
    public static function onlyTenant(PDO $pdo, ?int $actorId, mixed $requested = null): ?int
    {
        return self::scope($pdo, $actorId, $requested)['tenant'];
    }

    /** ZM-2b (30.11.2026): in the Grundmandant-Kontext „Verwaltung“ the tenant comes from the page tab (own memberships). */
    public static function scope(PDO $pdo, ?int $actorId, mixed $requested = null): array
    {
        if (\App\Auth\SysadminAccess::allows($pdo, (int)$actorId)) { return ['tenant'=>null, 'tabs'=>[]]; }
        return \App\Tenancy\TenantBaseContext::pageTenant($pdo, (int)$actorId, $requested);
    }

    /** SQL condition on alias t restricting a target table to one tenant; null when the table has no tenant reference. */
    private static function tenantCondition(PDO $pdo, string $table, ?int $onlyTenant, array &$params): ?string
    {
        if ($onlyTenant === null) { return ''; }
        $params[':only_tenant'] = $onlyTenant;
        if (DatabaseSchema::hasColumn($pdo, $table, 'tenant_id')) { return ' AND t.tenant_id=:only_tenant'; }
        if (isset(self::PARENTS[$table])) {
            [$foreignKey, $parent] = self::PARENTS[$table];
            if (DatabaseSchema::hasColumn($pdo, $table, $foreignKey) && DatabaseSchema::hasColumn($pdo, $parent, 'tenant_id')) {
                return ' AND EXISTS (SELECT 1 FROM `'.$parent.'` p WHERE p.id=t.`'.$foreignKey.'` AND p.tenant_id=:only_tenant)';
            }
        }
        return null;
    }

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

    public static function targets(PDO $pdo, ?int $onlyTenant = null): array {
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
        if ($onlyTenant !== null) {
            $scoped = [];
            foreach ($targets as $target) {
                if ($target['table'] === 'customers' && $target['column'] === 'responsible_user_id') {
                    if (DatabaseSchema::hasColumn($pdo, 'customer_tenant_relations', 'responsible_user_id')) {
                        $scoped[] = array_merge($target, ['table'=>'customer_tenant_relations']);
                    }
                    continue;
                }
                $params = [];
                if (self::tenantCondition($pdo, (string)$target['table'], $onlyTenant, $params) !== null) { $scoped[] = $target; }
            }
            $targets = $scoped;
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

    public static function count(PDO $pdo, array $target, int $sourceUserId, ?int $onlyTenant = null): int {
        $table = (string)($target['table'] ?? '');
        $column = (string)($target['column'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) { return 0; }
        if (!DatabaseSchema::tableExists($pdo, $table) || !DatabaseSchema::hasColumn($pdo, $table, $column)) { return 0; }
        $params = [':source_user_id'=>$sourceUserId];
        $scope = self::tenantCondition($pdo, $table, $onlyTenant, $params);
        if ($scope === null) { return 0; }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `'.str_replace('`', '``', $table).'` t WHERE t.`'.str_replace('`', '``', $column).'`=:source_user_id'.$scope);
        $stmt->execute($params);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    public static function update(PDO $pdo, array $target, int $sourceUserId, int $targetUserId, ?int $onlyTenant = null): int {
        $table = (string)($target['table'] ?? '');
        $column = (string)($target['column'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) { return 0; }
        if (!DatabaseSchema::tableExists($pdo, $table) || !DatabaseSchema::hasColumn($pdo, $table, $column)) { return 0; }
        $params = [':target_user_id'=>$targetUserId, ':source_user_id'=>$sourceUserId];
        $scope = self::tenantCondition($pdo, $table, $onlyTenant, $params);
        if ($scope === null) { return 0; }
        $mirrored = [];
        if ($table === 'customer_tenant_relations' && $onlyTenant !== null) {
            $ids = $pdo->prepare('SELECT t.customer_id FROM customer_tenant_relations t WHERE t.`'.$column.'`=:source_user_id AND t.tenant_id=:only_tenant');
            $ids->execute([':source_user_id'=>$sourceUserId, ':only_tenant'=>$onlyTenant]);
            $mirrored = array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN));
        }
        $stmt = $pdo->prepare('UPDATE `'.str_replace('`', '``', $table).'` AS t SET `'.str_replace('`', '``', $column).'`=:target_user_id WHERE t.`'.str_replace('`', '``', $column).'`=:source_user_id'.$scope);
        $stmt->execute($params);
        $changed = (int)$stmt->rowCount();
        if ($mirrored && $changed > 0) { \App\Tenancy\TenantLegacyCustomerMirror::reverse($pdo, $onlyTenant, $mirrored); }
        if ($table === 'customers' && $changed > 0) { \App\Tenancy\TenantLegacyCustomerMirror::syncAll($pdo); }
        return $changed;
    }
}
