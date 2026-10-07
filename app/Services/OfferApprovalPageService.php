<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\DatabaseSchema;
use PDO;
use Throwable;

final class OfferApprovalPageService
{
    public function data(PDO $pdo, int $id, array $user, bool $currentUserIsSuperadmin): ?array
    {
        OfferApprovalSchemaService::ensure($pdo);
        $stmt=$pdo->prepare('SELECT o.*, c.name AS customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:id');
        $stmt->execute([':id'=>$id]); $offer=$stmt->fetch();
        if (!$offer) { return null; }
        $approvalStatus=\App\Services\OfferApprovalService::status($offer);
        $approvalMeta=\App\Services\OfferApprovalService::statusMeta($approvalStatus);
        $approvalContacts=\App\Services\OfferApprovalDataService::contacts($pdo,isset($offer['tenant_id'])?(int)$offer['tenant_id']:null);
        $approvalRows=\App\Services\OfferApprovalDataService::rows($pdo,$id);
        $selectedApproverIds=array_values(array_unique(array_map('intval',array_column($approvalRows,'approver_contact_id'))));
        $approvalMode=in_array((string)($offer['approval_mode'] ?? ''),['all','any'],true)?(string)$offer['approval_mode']:'all';
        $currentUserApprovalContactIds=\App\Services\OfferApprovalDataService::userContactIds($pdo,$user);
        $currentApproval=null;
        foreach ($approvalRows as $approvalRow) {
            if ((string)($approvalRow['status'] ?? '') === 'pending' && in_array((int)($approvalRow['approver_contact_id'] ?? 0),$currentUserApprovalContactIds,true)) {
                $currentApproval=$approvalRow;
                break;
            }
        }
        $currentUserCanDecide=$approvalStatus==='requested' && ($currentApproval !== null || $currentUserIsSuperadmin);
        $approvalCounts=['total'=>count($approvalRows),'pending'=>0,'approved'=>0,'rejected'=>0,'not_required'=>0];
        foreach ($approvalRows as $approvalRow) {
            $rowStatus=(string)($approvalRow['status'] ?? '');
            if (isset($approvalCounts[$rowStatus])) { $approvalCounts[$rowStatus]++; }
        }
        $fmtDateTime = static function($value): string { $value=trim((string)$value); if($value===''||$value==='0000-00-00 00:00:00'){return '—';} $ts=strtotime($value); return $ts?date('d.m.Y H:i',$ts):$value; };
        $logs=[];
        try {
            if (DatabaseSchema::tableExists($pdo,'offer_approval_log')) {
                $logSql='SELECT l.*, u.name AS user_name, u.username AS username, wc.name AS responsible_name, wc.email AS responsible_email FROM offer_approval_log l LEFT JOIN users u ON u.id=l.user_id LEFT JOIN wenzel_contacts wc ON wc.id=l.responsible_contact_id WHERE l.offer_id=:id ORDER BY l.created_at DESC, l.id DESC';
                $ls=$pdo->prepare($logSql); $ls->execute([':id'=>$id]); $logs=$ls->fetchAll();
            }
        } catch(Throwable $e) { $logs=[]; }
        $mailLogs=[];
        try {
            if (DatabaseSchema::tableExists($pdo,'offer_mail_log')) {
                $ms=$pdo->prepare('SELECT * FROM offer_mail_log WHERE offer_id=:id ORDER BY created_at DESC, id DESC LIMIT 20');
                $ms->execute([':id'=>$id]); $mailLogs=$ms->fetchAll();
            }
        } catch(Throwable $e) { $mailLogs=[]; }
    
        unset($pdo);
        return get_defined_vars();
    }
}
