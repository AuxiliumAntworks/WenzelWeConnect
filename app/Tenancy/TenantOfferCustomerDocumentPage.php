<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Complete existing detail data and form bindings from one database snapshot; no rendering. */
final class TenantOfferCustomerDocumentPage
{
    public function __construct(private readonly PDO $pdo) {}

    /** Controller must establish the current actor/workspace and a session-owned secret. */
    public function data(int $actor,int $tenant,int $offer,int $document,string $workspace,string $secret): array
    {
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled() || (min($actor,$tenant,$document)<1 || $offer<0)
            || $workspace==='' || strlen($workspace)>128 || strlen($secret)<32) {
            throw new DomainException('Dokumentseite ist nicht verfügbar.');
        }
        if ($this->pdo->inTransaction()) throw new LogicException('Dokumentseite benötigt eine eigene Lesemomentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $data=(new TenantOfferCustomerDocumentDetail($this->pdo))->inSnapshot($actor,$tenant,$offer,$document);
            $data['users']=(new TenantOfferCustomerDocumentPeople($this->pdo))->inSnapshot($actor,$tenant,$offer,$document);
            $sysadmin=SysadminAccess::allows($this->pdo,$actor);
            $access=new TenantCustomerDocumentAccess($this->pdo);
            $rights=[];
            foreach (array_keys(TenantOfferCustomerDocumentActionCatalog::LABELS) as $right) {
                try { $access->document($actor,$tenant,$document,$right);$rights[$right]=true; }
                catch (DomainException) { $rights[$right]=false; }
            }
            $pending=false;
            foreach ($data['approvals'] as $approval) {
                if ((int)$approval['approver_user_id']===$actor && $approval['status']==='pending') $pending=true;
            }
            $row=$data['document'];$status=$row['status'];
            $reviewReady=array_key_exists('approval_mode',$row);
            $available=[
                'request_review'=>$reviewReady && in_array($status,['draft','rejected'],true),
                'approve'=>$reviewReady && $status==='internal_review' && ($pending || $sysadmin),
                'reject'=>$reviewReady && $status==='internal_review' && ($pending || $sysadmin),
                'restore_version'=>$row['document_type']==='letter' && \App\Core\DatabaseSchema::cachedTableExists($this->pdo,'customer_document_versions'),
                'release'=>$status==='approved',
                'release_and_send'=>$status==='approved',
                // UI retains its existing released-state revoke button; backend can revoke other states.
                'revoke'=>$status==='released',
                'send_contact'=>$status==='released' && !empty($row['public_enabled']),
                'send_internal'=>true,
            ];
            foreach (TenantOfferCustomerDocumentActionCatalog::FORM_ACTIONS as $action=>$required) {
                foreach ($required as $right) $available[$action]=$available[$action] && $rights[$right];
            }
            $forms=[];$actions=new TenantOfferCustomerDocumentActions($this->pdo);
            foreach (array_keys(TenantOfferCustomerDocumentActionCatalog::FORM_ACTIONS) as $action) {
                if (!$available[$action]) continue;
                $state=$actions->stateInSnapshot($actor,$tenant,$offer,$document,$action);
                $forms[$action]=TenantOfferCustomerDocumentForm::sign($actor,$tenant,$offer,$document,$action,$workspace,$state['expected'],$secret);
            }
            // Availability describes existing business rules, not operational readiness of pending handlers.
            $data['documentActionAvailability']=$available;
            $data['documentRights']=$rights;
            $data['documentActionForms']=$forms;
            $data['documentIsGlobalSysadmin']=$sysadmin;
            $data['documentReviewReceipt']=(new TenantCustomerDocumentReviewReceipt($this->pdo))->inSnapshot($actor,$tenant,$offer,$document);
            $data['documentPublicUrl']=trim((string)$row['public_token'])!==''?preg_replace('~/system/documents/show\?.*$~','/dokument?token='.rawurlencode((string)$row['public_token']),TenantCustomerDocumentUrl::internal($this->pdo,$document)):'';
            $data['documentCanDownload']=false;
            try {(new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document,'documents.download');$data['documentCanDownload']=true;}catch (DomainException) {}
            $data['documentDeliveryRows']=[];$data['documentDeliveryCounts']=[];
            if (\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'tenant_document_deliveries')) {
                $q=$this->pdo->prepare('SELECT status,COUNT(*) total FROM tenant_document_deliveries WHERE tenant_id=? AND document_id=? GROUP BY status');$q->execute([$tenant,$document]);$data['documentDeliveryCounts']=$q->fetchAll(PDO::FETCH_KEY_PAIR);
                if ($rights['documents.delivery.reconcile']) {
                    $data['documentDeliveryRows']=(new TenantCustomerDocumentReconciliation($this->pdo))->inSnapshot($actor,$tenant,$document);
                    foreach ($data['documentDeliveryRows'] as &$delivery) {
                        if ($delivery['reconcilable']) $delivery['form']=TenantCustomerDocumentForm::sign(['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace],'reconcile',$document,$delivery['payload_sha256'],$secret,['kind'=>$delivery['kind'],'delivery_id'=>(int)$delivery['id'],'offer'=>$offer]);
                    }
                    unset($delivery);
                }
            }
            $this->pdo->commit();
            return $data;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
