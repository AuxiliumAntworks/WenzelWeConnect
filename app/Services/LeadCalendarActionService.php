<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Auth\Auth;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class LeadCalendarActionService
{
    public function pullAll(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        csrf_check();
        $pdo = Database::pdo();
        $result = ['updated' => 0, 'unchanged' => 0, 'conflict' => 0, 'deleted' => 0, 'failed' => 0, 'imported' => 0, 'processed' => 0];
        $connections = $pdo->query('SELECT user_id FROM user_m365_calendar_connections WHERE connection_status="connected" ORDER BY user_id')->fetchAll();
        foreach ($connections as $connection) {
            try {
                $delta = wenzel_lead_calendar_apply_delta($pdo, (int) $connection['user_id'], true, true);
                foreach (array_keys($result) as $key) {
                    if (isset($delta[$key])) {
                        $result[$key] += (int) $delta[$key];
                    }
                }
            } catch (Throwable $exception) {
                $result['failed']++;
            }
        }
        Audit::log('lead.outlook.pull_all', current_user_id(), 'lead', null, $result);
        redirect('/admin/system/oauth-login?calendar_pull_all=1&calendar_imported='.(int) $result['imported'].'&calendar_updated='.(int) $result['updated'].'&calendar_unchanged='.(int) $result['unchanged'].'&calendar_conflicts='.(int) $result['conflict'].'&calendar_deleted='.(int) $result['deleted'].'&calendar_failed='.(int) $result['failed']);
    }

    public function pull(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        $leadId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
        try {
            $status = wenzel_lead_calendar_pull(Database::pdo(), $leadId, true);
            redirect('/admin/leads/show?id='.$leadId.'&calendar_pulled='.urlencode($status));
        } catch (Throwable $exception) {
            redirect('/admin/leads/show?id='.$leadId.'&calendar_error='.urlencode($exception->getMessage()));
        }
    }

    public function syncAll(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        csrf_check();
        $pdo = Database::pdo();
        wenzel_lead_calendar_schema_ensure($pdo);
        $sql = 'SELECT id FROM leads'.(db_column_exists('leads', 'deleted_at') ? ' WHERE deleted_at IS NULL' : '').' ORDER BY id ASC';
        $rows = $pdo->query($sql)->fetchAll();
        $synced = 0;
        $failed = 0;
        foreach ($rows as $row) {
            if (wenzel_lead_calendar_sync($pdo, (int) $row['id'], false)) {
                $synced++;
            } else {
                $failed++;
            }
        }
        Audit::log('lead.outlook.sync_all', current_user_id(), 'lead', null, ['synced' => $synced, 'failed' => $failed, 'calendars' => ['Wenzel WeConnect', 'Wenzel WeLead']]);
        redirect('/admin/system/oauth-login?calendar_sync_all=1&calendar_synced='.$synced.'&calendar_failed='.$failed);
    }

    public function resyncAppointments(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        csrf_check();
        try {
            $result = wenzel_lead_calendar_resync_existing_appointments(Database::pdo(), null);
            redirect('/admin/system/oauth-login?calendar_resync_appointments=1&calendar_resync_processed='.(int) $result['processed'].'&calendar_resync_moved='.(int) $result['moved'].'&calendar_resync_resynced='.(int) $result['resynced'].'&calendar_resync_recreated='.(int) $result['recreated'].'&calendar_resync_old_deleted='.(int) $result['old_deleted'].'&calendar_resync_skipped='.(int) $result['skipped'].'&calendar_resync_failed='.(int) $result['failed']);
        } catch (Throwable $exception) {
            redirect('/admin/system/oauth-login?calendar_error='.urlencode($exception->getMessage()));
        }
    }

    public function sync(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        $leadId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
        try {
            wenzel_lead_calendar_sync(Database::pdo(), $leadId, true, true);
            redirect('/admin/leads/show?id='.$leadId.'&calendar_synced=1');
        } catch (Throwable $exception) {
            redirect('/admin/leads/show?id='.$leadId.'&calendar_error='.urlencode($exception->getMessage()));
        }
    }

    public function recreateOutlook(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        csrf_check();
        $pdo = Database::pdo();
        wenzel_lead_calendar_schema_ensure($pdo);
        $leadId = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
        if ($leadId < 1) {
            http_response_code(400);
            exit('Lead-ID fehlt.');
        }
        try {
            $statement = $pdo->prepare('SELECT id,outlook_event_id,outlook_calendar_id,outlook_sync_status FROM leads WHERE id=:lead_id LIMIT 1');
            $statement->execute([':lead_id' => $leadId]);
            $lead = $statement->fetch();
            if (!$lead) {
                throw new RuntimeException('Lead nicht gefunden.');
            }
            $oldEventId = trim((string) ($lead['outlook_event_id'] ?? ''));
            $oldCalendarId = trim((string) ($lead['outlook_calendar_id'] ?? ''));
            $pdo->prepare('UPDATE leads SET outlook_event_id=NULL,outlook_calendar_id=NULL,outlook_event_modified_at=NULL,outlook_sync_status="not_synced",outlook_sync_error=NULL,outlook_conflict_data=NULL,outlook_change_source="wenzel",updated_at=NOW() WHERE id=:lead_id')->execute([':lead_id' => $leadId]);
            Audit::log('lead.outlook.recreate_requested', current_user_id(), 'lead', (string) $leadId, ['old_event_id' => $oldEventId, 'old_calendar_id' => $oldCalendarId, 'old_status' => (string) ($lead['outlook_sync_status'] ?? '')]);
            wenzel_lead_calendar_sync($pdo, $leadId, true, true);
            redirect('/admin/leads/show?id='.$leadId.'&calendar_recreated=1');
        } catch (Throwable $exception) {
            try {
                $pdo->prepare('UPDATE leads SET outlook_sync_status="error",outlook_sync_error=:error WHERE id=:lead_id')->execute([':error' => mb_substr($exception->getMessage(), 0, 2000), ':lead_id' => $leadId]);
            } catch (Throwable $ignored) {
            }
            redirect('/admin/leads/show?id='.$leadId.'&calendar_error='.urlencode($exception->getMessage()));
        }
    }
}
