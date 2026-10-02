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
