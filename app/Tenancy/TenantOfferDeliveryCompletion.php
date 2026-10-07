<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Customer transport confirmation is committed before independently recorded bookkeeping. */
final class TenantOfferDeliveryCompletion
{
    private const STEPS = ['status','lead','archive','audit'];
    public function __construct(private readonly PDO $pdo, private readonly string $root, private readonly TenantOfferSentLead $leads, private readonly ?TenantOfferLeadFollowUp $leadFollowUp=null) {}

    public function confirm(int $actor, int $tenant, int $offer, int $delivery, string $request): void
    {
        if ($this->pdo->inTransaction()) throw new \LogicException('Transport confirmation requires autocommit.');
        $s=$this->pdo->prepare("UPDATE tenant_offer_deliveries SET status='sent',completed_at=COALESCE(completed_at,NOW()) WHERE id=? AND tenant_id=? AND offer_id=? AND actor_id=? AND request_key=? AND status='sending'");
        $s->execute([$delivery,$tenant,$offer,$actor,$request]);
        $s=$this->pdo->prepare('SELECT status FROM tenant_offer_deliveries WHERE id=? AND tenant_id=? AND offer_id=? AND actor_id=? AND request_key=?');
        $s->execute([$delivery,$tenant,$offer,$actor,$request]);
        if ($s->fetchColumn()!=='sent') throw new \RuntimeException('Bestätigter Transport konnte nicht gespeichert werden.');
    }

    private static function key(int $delivery,string $step): string {return substr(hash('sha256','pdf.send.completion:'.$delivery.':'.$step),0,32);}

    public static function results(PDO $pdo,int $tenant,int $offer,int $delivery): array
    {
        $out=[];
        foreach(self::STEPS as $step){
            $s=$pdo->prepare('SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code=? AND request_key=?');
            $s->execute([$tenant,$offer,'pdf.send.completion.'.$step,self::key($delivery,$step)]);
            $row=json_decode((string)($s->fetchColumn()?:'{}'),true);
            $out[$step]=is_array($row)&&(int)($row['delivery_id']??0)===$delivery?($row['status']??'missing'):'missing';
        }
        return $out;
    }

    /** No transport here. Failed/missing follow-ups cannot roll back the persisted customer result. */
    public function complete(int $actor,int $tenant,int $offer,int $delivery,string $pdf): void
    {
        if($this->pdo->inTransaction())throw new \LogicException('Completion owns transaction.');
        foreach(self::STEPS as $step){
            $identified=false;
            $archive=new TenantOfferArchiveWriter($this->pdo,$this->root);
            try{
                if($this->pdo->inTransaction())throw new \LogicException('Completion owns transaction.');
                $this->pdo->beginTransaction();
                $s=$this->pdo->prepare("SELECT d.actor_id,d.recipient,d.document_id,d.request_key,d.reconciliation,a.sha256,a.is_immutable FROM tenant_offer_deliveries d JOIN offer_documents a ON a.id=d.document_id AND a.offer_id=d.offer_id WHERE d.id=? AND d.tenant_id=? AND d.offer_id=? AND d.status='sent' FOR UPDATE");
                $s->execute([$delivery,$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
                if(!$row||!(int)$row['is_immutable']||!hash_equals($row['sha256'],hash('sha256',$pdf)))throw new PermissionConflict('Bestätigter Versand und gespeichertes PDF stimmen nicht überein.');
                $identified=true;
                $s=$this->pdo->prepare('SELECT id FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code=? AND request_key=?');
                $s->execute([$tenant,$offer,'pdf.send.completion.'.$step,self::key($delivery,$step)]);
                if($s->fetchColumn()){$this->pdo->commit();continue;}
                $values=['delivery_id'=>$delivery,'status'=>'done'];
                if($step==='status')TenantOfferDeliveredState::apply($this->pdo,$actor,$tenant,$offer);
                elseif($step==='lead')$values['lead_id']=$this->leads->recordComposed((int)$row['actor_id'],$tenant,$offer,$delivery);
                elseif($step==='archive'){
                    $document=$archive->append($actor,$tenant,$offer,'sent',$pdf);
                    $this->pdo->prepare("UPDATE tenant_offer_deliveries SET document_id=? WHERE id=? AND tenant_id=? AND offer_id=? AND status='sent'")->execute([$document,$delivery,$tenant,$offer]);
                    $values+=['document_id'=>$document,'sha256'=>hash('sha256',$pdf)];
                }
                if($step==='audit'&&empty($row['reconciliation'])){
                    $s=$this->pdo->prepare('SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code=? AND request_key=?');
                    $s->execute([$tenant,$offer,'pdf.send.completion.lead',self::key($delivery,'lead')]);$lead=json_decode((string)($s->fetchColumn()?:'{}'),true);
                    $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')
                        ->execute([$tenant,$offer,$actor,'pdf.send',$row['request_key'],json_encode(['recipient'=>$row['recipient'],'document_id'=>(int)$row['document_id'],'sha256'=>hash('sha256',$pdf),'lead_id'=>$lead['lead_id']??null],JSON_THROW_ON_ERROR)]);
                }
                $this->record($actor,$tenant,$offer,$delivery,$step,$values);
                $this->pdo->commit();$archive->committed();
                if($step==='lead')($this->leadFollowUp??new TenantOfferLeadFollowUp($this->pdo))->run((int)$row['actor_id'],$tenant,$offer,$delivery,(int)$values['lead_id']);
            }catch(\Throwable $error){
                if($this->pdo->inTransaction())$this->pdo->rollBack();$archive->rollback();
                error_log('Offer delivery completion failed: '.$tenant.'/'.$offer.'/'.$delivery.'/'.$step.' '.get_class($error));
                if(!$identified)continue;
                try{$this->record($actor,$tenant,$offer,$delivery,$step,['delivery_id'=>$delivery,'status'=>'failed','error_class'=>get_class($error)]);}
                catch(\Throwable $auditError){error_log('Offer delivery completion result unavailable: '.$delivery.'/'.$step.' '.get_class($auditError));}
            }
        }
    }

    private function record(int $actor,int $tenant,int $offer,int $delivery,string $step,array $values): void
    {
        $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')
            ->execute([$tenant,$offer,$actor,'pdf.send.completion.'.$step,self::key($delivery,$step),json_encode($values,JSON_THROW_ON_ERROR)]);
    }
}
