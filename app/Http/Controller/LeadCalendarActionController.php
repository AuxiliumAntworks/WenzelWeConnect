<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\LeadCalendarActionService;

use App\Core\Audit;
use App\Auth\Auth;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class LeadCalendarActionController
{
    public function pullAll(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        csrf_check();
        $pdo = Database::pdo();
        $result = LeadCalendarActionService::pullAll($pdo, current_user_id(), $_SERVER);
        redirect('/system/system/oauth-login?calendar_pull_all=1&calendar_imported='.(int) $result['imported'].'&calendar_updated='.(int) $result['updated'].'&calendar_unchanged='.(int) $result['unchanged'].'&calendar_conflicts='.(int) $result['conflict'].'&calendar_deleted='.(int) $result['deleted'].'&calendar_failed='.(int) $result['failed']);
    }

    public function pull(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        $leadId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
        try {
            \App\Tenancy\LeadRequestContext::access(Database::pdo())?->requireRecord($leadId);
            $status = \App\Services\LeadCalendarSyncService::pull(\current_user_id(), $_SERVER, Database::pdo(), $leadId, true);
            redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&calendar_pulled='.urlencode($status)));
        } catch (Throwable $exception) {
            redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&calendar_error='.urlencode($exception->getMessage())));
        }
    }

    public function syncAll(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        csrf_check();
        $pdo = Database::pdo();
        $counts = LeadCalendarActionService::syncAll($pdo, current_user_id(), $_SERVER);
        $synced = $counts['synced']; $failed = $counts['failed'];
        redirect('/system/system/oauth-login?calendar_sync_all=1&calendar_synced='.$synced.'&calendar_failed='.$failed);
    }

    public function resyncAppointments(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        csrf_check();
        try {
            $result = \App\Services\LeadCalendarSyncService::resyncAppointments(\current_user_id(), Database::pdo(), null);
            redirect('/system/system/oauth-login?calendar_resync_appointments=1&calendar_resync_processed='.(int) $result['processed'].'&calendar_resync_moved='.(int) $result['moved'].'&calendar_resync_resynced='.(int) $result['resynced'].'&calendar_resync_recreated='.(int) $result['recreated'].'&calendar_resync_old_deleted='.(int) $result['old_deleted'].'&calendar_resync_skipped='.(int) $result['skipped'].'&calendar_resync_failed='.(int) $result['failed']);
        } catch (Throwable $exception) {
            redirect('/system/system/oauth-login?calendar_error='.urlencode($exception->getMessage()));
        }
    }

    public function sync(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        $leadId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
        try {
            \App\Tenancy\LeadRequestContext::access(Database::pdo())?->requireRecord($leadId);
            \App\Services\LeadCalendarSyncService::sync(\current_user_id(), $_SERVER, Database::pdo(), $leadId, true, true);
            redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&calendar_synced=1'));
        } catch (Throwable $exception) {
            redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&calendar_error='.urlencode($exception->getMessage())));
        }
    }

    public function recreateOutlook(): void
    {
        require_login();
        Auth::requirePermission('customers.edit');
        csrf_check();
        $pdo = Database::pdo();
        \App\Services\LeadCalendarSchemaService::ensure($pdo);
        $leadId = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
        if ($leadId < 1) {
            http_response_code(400);
            exit('Lead-ID fehlt.');
        }
        try {
            LeadCalendarActionService::recreate($pdo, current_user_id(), $_SERVER, $leadId);
            redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&calendar_recreated=1'));
        } catch (Throwable $exception) {
            try {
                // Only a lead of the authorized request tenant may be marked (Fachbereich Leads, 25.11.2026).
                \App\Tenancy\LeadRequestContext::access($pdo)?->requireRecord($leadId,true);
                \App\Services\LeadCalendarMutation::execute($pdo,current_user_id(),$leadId,'UPDATE leads SET outlook_sync_status="error",outlook_sync_error=:error WHERE id=:lead_id',[':error'=>mb_substr($exception->getMessage(),0,2000),':lead_id'=>$leadId]);
            } catch (Throwable $ignored) {
            }
            redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&calendar_error='.urlencode($exception->getMessage())));
        }
    }
}
