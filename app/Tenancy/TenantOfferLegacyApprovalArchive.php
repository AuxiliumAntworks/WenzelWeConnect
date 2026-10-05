<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Best-effort archive after a committed historical decision; never rewrites that decision. */
final class TenantOfferLegacyApprovalArchive
{
    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?\Closure $pdf=null) {}

    public function capture(int $actor,int $tenant,int $offer,string $expected,string $decisionRequest): void
    {
        if ($this->pdo->inTransaction()) throw new \LogicException('Historical archive owns transaction.');
        if (!preg_match('/^[a-f0-9]{64}$/D',$expected)||!preg_match('/^[a-f0-9]{32}$/D',$decisionRequest)) throw new \InvalidArgumentException('Ungültiger Archivauftrag.');
        $prepared=$this->pdf?($this->pdf)($actor,$tenant,$offer,'approval.approve'):(new TenantOfferPdfOutput($this->pdo,$this->root))->create($actor,$tenant,$offer,'approval.approve');
        $writer=new TenantOfferArchiveWriter($this->pdo,$this->root);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $row=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'approval.approve',true);
            $s=$this->pdo->prepare("SELECT actor_id,after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND request_key=? AND action_code='approval.approve'");
            $s->execute([$tenant,$offer,$decisionRequest]);$decision=$s->fetch(PDO::FETCH_ASSOC);
            $details=$decision?json_decode($decision['after_values'],true,flags:JSON_THROW_ON_ERROR):null;
            if (!$decision || (int)$decision['actor_id']!==$actor || ($details['outcome']??null)!=='approved' || !isset($details['legacy_transition'])) throw new PermissionConflict('Zugehörige historische Abschlussentscheidung fehlt.');
            $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);
            $hash=hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR));
            if (($row['approval_status']??'')!=='approved' || !hash_equals($expected,$hash) || !hash_equals($hash,$prepared['content_hash'])
                || !(new TenantOfferLegacyApprovalTransition($this->pdo))->matches($tenant,$offer,$snapshot)) throw new PermissionConflict('Freigabestand vor der Archivierung geändert.');
            $key=substr(hash('sha256','legacy.approval.archive:'.$decisionRequest),0,32);
            $s=$this->pdo->prepare('SELECT offer_id,action_code,after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND request_key=?');
            $s->execute([$tenant,$key]);$existing=$s->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $evidence=json_decode($existing['after_values'],true,flags:JSON_THROW_ON_ERROR);
                if ((int)$existing['offer_id']!==$offer || $existing['action_code']!=='legacy.approval.archive' || ($evidence['decision_request']??'')!==$decisionRequest || ($evidence['content_hash']??'')!==$hash) throw new PermissionConflict('Archivauftrag wurde bereits anders verwendet.');
                (new TenantOfferArchive($this->pdo,$this->root))->forWorkflow($actor,$tenant,$offer,(int)$evidence['document_id'],'approval.approve');
            } else {
                $document=$writer->append($actor,$tenant,$offer,'approved',$prepared['binary']);
                $s=$this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES (?,?,?,?,?,NULL,?)');
                $s->execute([$tenant,$offer,$actor,'legacy.approval.archive',$key,json_encode(['decision_request'=>$decisionRequest,'document_id'=>$document,'content_hash'=>$hash,'historical_pdf_content_verified'=>false],JSON_THROW_ON_ERROR)]);
            }
            $this->pdo->commit();$writer->committed();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            $writer->rollback();throw $error;
        }
    }
}
