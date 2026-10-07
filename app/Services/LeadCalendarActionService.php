<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;

final class LeadCalendarActionService
{
    public static function pullAll(PDO $pdo, ?int $actorId, array $server): array
    {
        $result = ['updated' => 0, 'unchanged' => 0, 'conflict' => 0, 'deleted' => 0, 'failed' => 0, 'imported' => 0, 'processed' => 0];
        $tenantAccess=\App\Tenancy\LeadRequestContext::access($pdo);
        $connections = $tenantAccess?(new \App\Tenancy\LeadMicrosoftBindings($pdo))->calendarImports($tenantAccess->tenant):$pdo->query('SELECT user_id FROM user_m365_calendar_connections WHERE connection_status="connected" ORDER BY user_id')->fetchAll();
        foreach ($connections as $connection) {
            try {
                $delta = \App\Services\LeadCalendarDeltaService::apply($actorId, $server, $pdo, (int) $connection['user_id'], true, true, (int)($connection['binding_id']??0));
                foreach (array_keys($result) as $key) {
                    if (isset($delta[$key])) {
                        $result[$key] += (int) $delta[$key];
                    }
                }
            } catch (Throwable $exception) {
                $result['failed']++;
            }
        }
        Audit::log('lead.outlook.pull_all', $actorId, 'lead', null, $result);
        return $result;
    }

    public static function syncAll(PDO $pdo, ?int $actorId, array $server): array
    {
        \App\Services\LeadCalendarSchemaService::ensure($pdo);
        $sql = 'SELECT id FROM leads'.(\App\Core\DatabaseSchema::hasColumn($pdo, 'leads', 'deleted_at') ? ' WHERE deleted_at IS NULL' : '').' ORDER BY id ASC';
        $tenantAccess=\App\Tenancy\LeadRequestContext::access($pdo);
        if($tenantAccess){$filter=$tenantAccess->filter(true);$st=$pdo->prepare('SELECT l.id FROM leads l WHERE '.$filter['where'].' ORDER BY l.id');$st->execute($filter['params']);$rows=$st->fetchAll();}
        else $rows=$pdo->query($sql)->fetchAll();
        $synced = 0;
        $failed = 0;
        foreach ($rows as $row) {
            if (\App\Services\LeadCalendarSyncService::sync($actorId, $server, $pdo, (int) $row['id'], false)) {
                $synced++;
            } else {
                $failed++;
            }
        }
        Audit::log('lead.outlook.sync_all', $actorId, 'lead', null, ['synced' => $synced, 'failed' => $failed, 'calendars' => ['Wenzel WeConnect', 'Wenzel WeLead']]);
        return ['synced'=>$synced, 'failed'=>$failed];
    }

    public static function recreate(PDO $pdo, ?int $actorId, array $server, int $leadId): void
    {
            $tenantAccess=\App\Tenancy\LeadRequestContext::access($pdo);
            if($tenantAccess)$tenantAccess->requireRecord($leadId);
            $statement = $pdo->prepare('SELECT id,outlook_event_id,outlook_calendar_id,outlook_sync_status FROM leads WHERE id=:lead_id LIMIT 1');
            $statement->execute([':lead_id' => $leadId]);
            $lead = $statement->fetch();
            if (!$lead) {
                throw new RuntimeException('Lead nicht gefunden.');
            }
            $oldEventId = trim((string) ($lead['outlook_event_id'] ?? ''));
            $oldCalendarId = trim((string) ($lead['outlook_calendar_id'] ?? ''));
            LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_event_id=NULL,outlook_calendar_id=NULL,outlook_event_modified_at=NULL,outlook_sync_status="not_synced",outlook_sync_error=NULL,outlook_conflict_data=NULL,outlook_change_source="wenzel",updated_at=NOW() WHERE id=:lead_id',[':lead_id'=>$leadId]);
            Audit::log('lead.outlook.recreate_requested', $actorId, 'lead', (string) $leadId, ['old_event_id' => $oldEventId, 'old_calendar_id' => $oldCalendarId, 'old_status' => (string) ($lead['outlook_sync_status'] ?? '')]);
            \App\Services\LeadCalendarSyncService::sync($actorId, $server, $pdo, $leadId, true, true);
    }
}
