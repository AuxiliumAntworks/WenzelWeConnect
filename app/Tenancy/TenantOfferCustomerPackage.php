<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Services\OfferApprovalService;
use PDO;
use DomainException;

/** A customer PDF may be reviewed or explicitly exempt by live role/user policy. */
final class TenantOfferCustomerPackage
{
    private TenantOfferArchiveWriter $archive;
    public function __construct(private PDO $pdo,private string $root,private ?\Closure $render=null){$this->archive=new TenantOfferArchiveWriter($pdo,$root);}

    /** Render outside the write transaction; authority and bytes are checked again on binding. */
    public function prepare(int $actor,int $tenant,int $offer,string $action): ?array
    {
        $row=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action);
        $legacy=(new TenantOfferLegacyApprovalTransition($this->pdo))->allowsCurrentPdf($actor,$tenant,$offer,$action);
        if(!$legacy&&(($row['approval_status']??'')==='approved'||$row['status']==='sent'))return null;
        if(!OfferApprovalService::customerSendAllowed($row,$this->pdo,$actor))return null;
        return $this->render?($this->render)($actor,$tenant,$offer,$action):(new TenantOfferPdfOutput($this->pdo,$this->root))->create($actor,$tenant,$offer,$action);
    }

    /** Existing binding storage identifies the immutable PDF; it never creates a reviewer decision. */
    public function bind(int $actor,int $tenant,int $offer,string $action,array $row,array $snapshot,?array $prepared): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Package binding requires transaction.');
        $row=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action,true);
        $liveSnapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);
        if($snapshot!==$liveSnapshot)throw new PermissionConflict('Angebotsstand wurde inzwischen geändert.');
        if(!OfferApprovalService::customerSendAllowed($row,$this->pdo,$actor))throw new DomainException('Vor dem Versand ist eine Freigabe erforderlich.');
        $hash=TenantOfferApprovalWorkflow::businessHash($snapshot);
        $transition=new TenantOfferLegacyApprovalTransition($this->pdo);
        $legacy=$transition->current($tenant,$offer,$snapshot);
        if($legacy||(($row['approval_status']??'')!=='approved'&&$row['status']!=='sent')){
            if($legacy)$transition->verifyPreparedBinding($actor,$tenant,$offer,$action,$snapshot,$this->root);
            if(!$prepared||!hash_equals($prepared['content_hash'],hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR))))throw new PermissionConflict('Angebotsstand während der PDF-Erstellung geändert.');
            $document=$this->archive->append($actor,$tenant,$offer,'prepared',$prepared['binary']);
            $this->pdo->prepare('INSERT INTO tenant_offer_approval_documents(tenant_id,offer_id,document_id,business_hash,requested_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE document_id=VALUES(document_id),business_hash=VALUES(business_hash),requested_by=VALUES(requested_by),created_at=NOW()')->execute([$tenant,$offer,$document,$hash,$actor]);
        }
        $s=$this->pdo->prepare('SELECT document_id,business_hash FROM tenant_offer_approval_documents WHERE tenant_id=? AND offer_id=? FOR UPDATE');$s->execute([$tenant,$offer]);$binding=$s->fetch(PDO::FETCH_ASSOC);
        if(!$binding||!TenantOfferDeliveredState::matches($this->pdo,$tenant,$offer,$snapshot,$binding['business_hash']))throw new PermissionConflict('Kein unveränderter PDF-Stand vorhanden.');
        $binding['binary']=(new TenantOfferArchive($this->pdo,$this->root))->forWorkflow($actor,$tenant,$offer,(int)$binding['document_id'],$action);
        return $binding;
    }
    public function committed():void{$this->archive->committed();}
    public function rollback():void{$this->archive->rollback();}
}
