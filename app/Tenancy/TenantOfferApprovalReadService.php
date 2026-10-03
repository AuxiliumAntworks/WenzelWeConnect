<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Historical approval display only: no schema maintenance, backfill or decision. */
final class TenantOfferApprovalReadService
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $id): array
    {
        $access = new TenantOfferAccess($this->pdo);
        $access->requireAction($actor, $tenant, 'approval.view');
        $view = OfferReadFilter::forUser($actor, $tenant);
        $approval = OfferReadFilter::forAction($actor, $tenant, 'action.offers.approval.view', 'approval_');
        $params = $view['params'] + $approval['params'] + [':approval_offer_id'=>$id];
        $where = implode(' AND ', array_merge($view['where'], $approval['where'], [
            'o.id=:approval_offer_id',
            'o.hidden_at IS NULL',
            'EXISTS (SELECT 1 FROM tenant_workspace_releases wr WHERE wr.tenant_id=o.tenant_id AND wr.is_ready=1)',
        ]));
        $query = $this->pdo->prepare('SELECT o.*,c.name AS customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE '.$where);
        $query->execute($params);
        $offer = $query->fetch(PDO::FETCH_ASSOC);
        if (!$offer) { throw new DomainException('Freigabeübersicht für dieses Angebot nicht verfügbar.'); }

        // Every child query repeats the live parent scope, including revocation and release gates.
        $parent = 'SELECT o.id FROM offers o WHERE '.$where;
        $approvalRows = $this->rows('offer_approvals',
            'SELECT a.*,wc.name AS approver_name,wc.email AS approver_email,u.name AS decided_by_name FROM offer_approvals a LEFT JOIN wenzel_contacts wc ON wc.id=a.approver_contact_id LEFT JOIN users u ON u.id=a.decided_by_user_id WHERE a.offer_id IN ('.$parent.') ORDER BY wc.name,a.id', $params);
        $logs = $this->rows('offer_approval_log',
            'SELECT l.*,u.name AS user_name,u.username,wc.name AS responsible_name,wc.email AS responsible_email FROM offer_approval_log l LEFT JOIN users u ON u.id=l.user_id LEFT JOIN wenzel_contacts wc ON wc.id=l.responsible_contact_id WHERE l.offer_id IN ('.$parent.') ORDER BY l.created_at DESC,l.id DESC', $params);
        $mailLogs = $this->rows('offer_mail_log',
            'SELECT l.* FROM offer_mail_log l WHERE l.offer_id IN ('.$parent.') ORDER BY l.created_at DESC,l.id DESC LIMIT 20', $params);
        $historyParams = $params + [':history_tenant'=>$tenant];
        $events = $this->rows('tenant_offer_workflow_audit',
            "SELECT l.*,u.name AS user_name,u.username FROM tenant_offer_workflow_audit l LEFT JOIN users u ON u.id=l.actor_id WHERE l.tenant_id=:history_tenant AND l.offer_id IN (".$parent.") AND l.action_code IN ('approval.request','approval.approve','approval.reject') ORDER BY l.created_at DESC,l.id DESC", $historyParams);
        $contactIds = TenantOfferApprovalHistory::contacts($events);
        $contacts = [];
        if ($contactIds) {
            $contactRows = $this->rows('wenzel_contacts',
                'SELECT wc.id,wc.name,wc.email FROM wenzel_contacts wc WHERE wc.id IN ('.implode(',', $contactIds).') AND EXISTS ('.$parent.')', $params);
            $contacts = array_column($contactRows, null, 'id');
        }
        $logs = TenantOfferApprovalHistory::merge($logs, TenantOfferApprovalHistory::project($events, $contacts));
        // Read stored destinations/statuses, without re-resolving recipients or dispatching any mail.
        // Uses only baseline columns; works before and after the contact-notification add-on.
        $notifications = $this->rows('tenant_offer_approval_notifications',
            "SELECT l.id,l.offer_id,l.created_at,l.status,l.recipient AS to_email,'' AS cc_email,l.subject,l.error_message,'tenant_offer_approval_notifications' AS source FROM tenant_offer_approval_notifications l WHERE l.tenant_id=:history_tenant AND l.offer_id IN (".$parent.') ORDER BY l.created_at DESC,l.id DESC LIMIT 20', $historyParams);
        $mailLogs = TenantOfferApprovalHistory::merge($mailLogs, $notifications, 20);
        // Remaining mail evidence uses the same existing view contract and combined limit.
        // No status/recipient recalculation: revoked links and later inactive recipients remain history.
        foreach ([
            'tenant_offer_deliveries'=>['error'=>'NULL', 'relation'=>''],
            'tenant_offer_internal_deliveries'=>['error'=>'NULL', 'relation'=>''],
            'tenant_offer_customer_link_deliveries'=>['error'=>'NULL', 'relation'=>' AND EXISTS (SELECT 1 FROM tenant_offer_customer_links linked WHERE linked.id=l.link_id AND linked.tenant_id=l.tenant_id AND linked.offer_id=l.offer_id)'],
            'tenant_offer_sent_notifications'=>['error'=>'l.error_message', 'relation'=>' AND EXISTS (SELECT 1 FROM tenant_offer_deliveries delivered WHERE delivered.id=l.delivery_id AND delivered.tenant_id=l.tenant_id AND delivered.offer_id=l.offer_id)'],
        ] as $table=>$source) {
            // Identifiers/expressions are fixed here, never request-controlled.
            $history = $this->rows($table,
                "SELECT l.id,l.offer_id,l.created_at,l.status,l.recipient AS to_email,'' AS cc_email,l.subject,".$source['error']." AS error_message,'".$table."' AS source FROM ".$table.' l WHERE l.tenant_id=:history_tenant AND l.offer_id IN ('.$parent.')'.$source['relation'].' ORDER BY l.created_at DESC,l.id DESC LIMIT 20', $historyParams);
            $mailLogs = TenantOfferApprovalHistory::merge($mailLogs, $history, 20);
        }
        $approvalCounts = ['total'=>count($approvalRows),'pending'=>0,'approved'=>0,'rejected'=>0,'not_required'=>0];
        foreach ($approvalRows as $row) {
            $status = (string)($row['status'] ?? '');
            if (isset($approvalCounts[$status])) { $approvalCounts[$status]++; }
        }
        $approvalMode = in_array($offer['approval_mode'] ?? '', ['all','any'], true) ? $offer['approval_mode'] : 'all';
        return compact('offer','approvalRows','logs','mailLogs','approvalCounts','approvalMode');
    }

    private function rows(string $table, string $sql, array $params): array
    {
        if (!DatabaseSchema::cachedTableExists($this->pdo, $table)) { return []; }
        $query = $this->pdo->prepare($sql);
        $query->execute($params);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }
}
