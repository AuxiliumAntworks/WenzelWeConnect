<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Services\OfferApprovalService;
use PDO;

/** Existing approval view contract. No schema maintenance or business-state changes. */
final class TenantOfferApprovalPageData
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $id, string $workspace, string $secret): array
    {
        $ownsTransaction = !$this->pdo->inTransaction();
        if ($ownsTransaction) {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $this->pdo->beginTransaction();
        }
        try {
            // Displayed content and signed fingerprint must describe the same database snapshot.
            $data = $this->build($actor, $tenant, $id, $workspace, $secret);
            if ($ownsTransaction) { $this->pdo->commit(); }
            return $data;
        } catch (\Throwable $error) {
            if ($ownsTransaction && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $error;
        }
    }

    private function build(int $actor, int $tenant, int $id, string $workspace, string $secret): array
    {
        $read = (new TenantOfferApprovalReadService($this->pdo))->data($actor, $tenant, $id);
        $offer = $read['offer'];
        $approvalStatus = OfferApprovalService::status($offer);
        $permission = new OfferObjectPermission($this->pdo);
        $allowed = [];
        foreach (['approval.request','approval.approve','approval.reject','pdf.open','internal.send'] as $action) {
            $allowed[$action] = $permission->permits($actor, $tenant, $id, 'action.offers.'.$action);
        }
        $currentUserIsSysadmin = SysadminAccess::allows($this->pdo, $actor);
        $query = $this->pdo->prepare("SELECT w.id FROM users u JOIN wenzel_contacts w ON w.id=u.wenzel_contact_id AND w.is_active=1 JOIN tenant_internal_contacts tc ON tc.contact_id=w.id AND tc.tenant_id=? WHERE u.id=? AND u.status='active'");
        $query->execute([$tenant, $actor]);
        $contact = (int)$query->fetchColumn();
        $currentApproval = null;
        foreach ($read['approvalRows'] as $row) {
            if ($contact > 0 && (int)$row['approver_contact_id'] === $contact && $row['status'] === 'pending') {
                $currentApproval = $row;
                break;
            }
        }
        $canDecide = $approvalStatus === 'requested' && ($currentUserIsSysadmin || $currentApproval !== null);
        $canApprove = $canDecide && $allowed['approval.approve'];
        $canReject = $canDecide && $allowed['approval.reject'];
        $forms = [];
        $actions = array_filter([
            'approval.request'=>$allowed['approval.request'],
            'approval.approve'=>$canApprove,
            'approval.reject'=>$canReject,
        ]);
        if ($actions) {
            $expected = (new TenantOfferContentSnapshot($this->pdo))->fingerprint($tenant, $id);
            foreach (array_keys($actions) as $action) {
                $forms[$action] = PermissionFormContext::sign([
                    'actor'=>$actor, 'tenant'=>$tenant, 'subject'=>$id, 'type'=>'offer_operation',
                    'action'=>$action, 'workspace'=>$workspace, 'request'=>bin2hex(random_bytes(16)), 'expected'=>$expected,
                ], $secret);
            }
        }
        $suffix = '?'.http_build_query(['id'=>$id,'tenant'=>$tenant]);
        return $read + [
            'id'=>$id, 'tenant'=>$tenant, 'tenantApprovalPage'=>true,
            'approvalContacts'=>(new TenantOfferApprovalContacts($this->pdo))->forOffer($actor,$tenant,$id),
            'approvalStatus'=>$approvalStatus, 'approvalMeta'=>OfferApprovalService::statusMeta($approvalStatus),
            'selectedApproverIds'=>array_values(array_unique(array_map('intval',array_column($read['approvalRows'],'approver_contact_id')))),
            'currentApproval'=>$currentApproval, 'currentUserIsSysadmin'=>$currentUserIsSysadmin,
            // The legacy Superadmin flag must never create global authority in the tenant view.
            'currentUserIsSuperadmin'=>false, 'currentUserCanDecide'=>$canApprove || $canReject,
            'canRequestApproval'=>$allowed['approval.request'], 'canApprove'=>$canApprove, 'canReject'=>$canReject,
            'canViewApprovalPdf'=>$allowed['pdf.open'], 'canSendApprovalInternally'=>$allowed['internal.send'],
            'approvalForms'=>$forms,
            'approvalUrls'=>[
                'show'=>'/system/offers/show'.$suffix, 'pdf'=>'/system/offers/pdf'.$suffix,
                'internal'=>'/system/offers/send-internal-mail'.$suffix,
                'request'=>'/system/offers/approval/request'.$suffix,
                'approve'=>'/system/offers/approval/approve'.$suffix,
                'reject'=>'/system/offers/approval/reject'.$suffix,
            ],
            'fmtDateTime'=>static function(mixed $value): string {
                $value=trim((string)$value);
                if ($value==='' || $value==='0000-00-00 00:00:00') { return '—'; }
                $timestamp=strtotime($value);
                return $timestamp ? date('d.m.Y H:i',$timestamp) : $value;
            },
        ];
    }
}
