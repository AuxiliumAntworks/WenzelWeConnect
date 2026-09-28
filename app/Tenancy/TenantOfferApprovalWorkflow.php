<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;

final class TenantOfferApprovalWorkflow
{
    private string $notificationStatus='none';

    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?\Closure $pdf=null,private readonly ?TenantOfferApprovalNotification $notifications=null) {}

    public function notificationStatus(): string {return $this->notificationStatus;}

    public static function businessHash(array $snapshot): string
    {
        unset($snapshot['offer_approvals']);
        foreach(array_keys($snapshot['offer']) as $field) {
            if(str_starts_with($field,'approval_')||in_array($field,['status','updated_at','updated_by','sent_at'],true))unset($snapshot['offer'][$field]);
        }
        return hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR));
    }

    public function execute(int $actor,int $tenant,int $offer,string $action,string $expected,string $request,array $input): string
    {
        $prepared=null;
        if($action==='request')$prepared=$this->pdf!==null?($this->pdf)($actor,$tenant,$offer,'approval.request'):(new TenantOfferPdfOutput($this->pdo,$this->root))->create($actor,$tenant,$offer,'approval.request');
        $archive=new TenantOfferArchiveWriter($this->pdo,$this->root);$notifications=$this->notifications??new TenantOfferApprovalNotification($this->pdo);
        $effect=function(array $before,array $after,string $action,string $outcome) use($actor,$tenant,$offer,$prepared,$expected,$archive,$notifications,$request): void {
            $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);
            $hash=self::businessHash($snapshot);
            if($action==='request') {
                if(!hash_equals($expected,$prepared['content_hash']))throw new PermissionConflict('PDF und Freigabe beziehen sich auf unterschiedliche Angebotsstände.');
                $document=$archive->append($actor,$tenant,$offer,'approval_requested',$prepared['binary']);
                $s=$this->pdo->prepare('INSERT INTO tenant_offer_approval_documents(tenant_id,offer_id,document_id,business_hash,requested_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE document_id=VALUES(document_id),business_hash=VALUES(business_hash),requested_by=VALUES(requested_by),created_at=NOW()');
                $s->execute([$tenant,$offer,$document,$hash,$actor]);
            }else{
                $s=$this->pdo->prepare('SELECT * FROM tenant_offer_approval_documents WHERE tenant_id=? AND offer_id=? FOR UPDATE');$s->execute([$tenant,$offer]);$binding=$s->fetch(PDO::FETCH_ASSOC);
                if(!$binding||!hash_equals($binding['business_hash'],$hash))throw new PermissionConflict('Freigabedokument fehlt oder Angebotsinhalt wurde geändert. Freigabe neu anfordern.');
                $binary=(new TenantOfferArchive($this->pdo,$this->root))->forWorkflow($actor,$tenant,$offer,(int)$binding['document_id'],'approval.'.$action);
                if($outcome==='approved') {
                    $document=$archive->append($actor,$tenant,$offer,'approved',$binary);
                    $this->pdo->prepare('UPDATE tenant_offer_approval_documents SET document_id=? WHERE tenant_id=? AND offer_id=?')->execute([$document,$tenant,$offer]);
                }
            }
            $notifications->plan($actor,$tenant,$offer,$action,$outcome,$request);
        };
        try {
            $result=(new TenantOfferApproval($this->pdo,$effect))->execute($actor,$tenant,$offer,$action,$expected,$request,$input);
            $archive->committed();
        }catch(\Throwable $error){$archive->rollback();throw $error;}
        try{$this->notificationStatus=$notifications->dispatchRequest($tenant,$offer,$request);}catch(\Throwable $error){$this->notificationStatus='failed';error_log('Tenant offer approval notification dispatch failed: '.$tenant.'/'.$offer.' '.get_class($error));}
        return $result;
    }
}
