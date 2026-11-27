<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Preserve existing success flags; never label an uncertain transport as a failed mail. */
final class TenantOfferMailResult
{
    public function __construct(private readonly PDO $pdo) {}

    public function redirect(int $actor,int $tenant,int $offer,string $request,string $mode='pdf'): string
    {
        $action=TenantOfferMailMode::action($mode);
        return TenantOfferMailReadSnapshot::run($this->pdo,$actor,$tenant,$offer,$action,function()use($actor,$tenant,$offer,$request,$mode,$action):string{
            (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action);
            $s=$this->pdo->prepare('SELECT id,status,document_id,actor_id,request_key FROM tenant_offer_deliveries WHERE tenant_id=? AND offer_id=? AND actor_id=? AND request_key=?');
            $s->execute([$tenant,$offer,$actor,$request]);$delivery=$s->fetch(PDO::FETCH_ASSOC);
            if(!$delivery)throw new PermissionConflict('Gespeicherter Versandnachweis fehlt.');
            $query=['id'=>$offer,'tenant'=>$tenant];
            if(in_array($delivery['status'],['sending','uncertain'],true))return ($mode==='link'?'/system/offers/send-link-mail?':'/system/offers/send-mail?').http_build_query($query);
            return '/system/offers/show?'.http_build_query($query+$this->feedback($tenant,$offer,$delivery));
        });
    }

    /** Read the persisted clarification result under the current reviewer's authority, not the sender's session. */
    public function reconciliation(int $actor,int $tenant,int $offer,int $delivery): array
    {
        if($delivery<1)throw new \InvalidArgumentException('Ungültiger Versandversuch.');
        return TenantOfferMailReadSnapshot::run($this->pdo,$actor,$tenant,$offer,'pdf.send',function()use($actor,$tenant,$offer,$delivery):array{
            if(!(new TenantOfferDelivery($this->pdo,dirname(__DIR__,2)))->allowedToReconcile($actor,$tenant,$offer))throw new \DomainException('Kein Recht, einen Angebotsversand zu klären.');
            $s=$this->pdo->prepare('SELECT id,status,document_id,actor_id,request_key,reconciliation FROM tenant_offer_deliveries WHERE id=? AND tenant_id=? AND offer_id=?');
            $s->execute([$delivery,$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row||!in_array($row['reconciliation'],['confirmed_sent','confirmed_failed'],true))throw new \DomainException('Gespeicherte Versandklärung nicht verfügbar.');
            if(($row['reconciliation']==='confirmed_sent'&&$row['status']!=='sent')||($row['reconciliation']==='confirmed_failed'&&$row['status']!=='failed'))throw new PermissionConflict('Versandklärung und Ergebnis stimmen nicht überein.');
            // Historical plain attempts never promised the composed follow-ups; do not reclassify them.
            $s=$this->pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code='pdf.send.prepared' AND request_key=?");
            $s->execute([$tenant,$offer,substr(hash('sha256','pdf.send.prepared:'.$row['request_key']),0,32)]);
            $prepared=json_decode((string)($s->fetchColumn()?:'{}'),true);
            return ['result'=>$row['status'],'feedback'=>($prepared['sales_notice_mode']??'')==='contacts_v1'?$this->feedback($tenant,$offer,$row):[]];
        });
    }

    /** Caller has acquired the matching read snapshot and current sender/reviewer access. */
    private function feedback(int $tenant,int $offer,array $delivery): array
    {
            if($delivery['status']==='failed')return ['mail_error'=>1];
            if($delivery['status']!=='sent')throw new PermissionConflict('Unbekannter Versandstatus.');
            $actor=(int)$delivery['actor_id'];$request=(string)$delivery['request_key'];$query=[];
            $query['mail_sent']=1;
            $s=$this->pdo->prepare('SELECT archive_event,is_immutable FROM offer_documents WHERE id=? AND offer_id=?');
            $s->execute([$delivery['document_id'],$offer]);$document=$s->fetch(PDO::FETCH_ASSOC);
            $query[$document&&$document['archive_event']==='sent'&&(int)$document['is_immutable']===1?'pdf_archived':'pdf_archive_error']=1;
            $s=$this->pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code='pdf.send.prepared' AND request_key=?");
            $s->execute([$tenant,$offer,substr(hash('sha256','pdf.send.prepared:'.$request),0,32)]);
            $prepared=json_decode((string)($s->fetchColumn()?:'{}'),true);
            if(($prepared['completion_mode']??'')==='isolated_v1'){
                $steps=TenantOfferDeliveryCompletion::results($this->pdo,$tenant,$offer,(int)$delivery['id']);
                if(count(array_filter($steps,static fn($status)=>$status!=='done'))>0)$query['mail_followup_error']=1;
            }
            if(($prepared['lead_event_mode']??'')==='existing_v1'&&count(array_filter(TenantOfferLeadFollowUp::results($this->pdo,$tenant,$offer,(int)$delivery['id']),static fn($status)=>$status!=='processed'))>0)$query['mail_followup_error']=1;
            $notice=\App\Core\DatabaseSchema::tableExists($this->pdo,'tenant_offer_sales_notice_batches')
                ?(new TenantOfferSalesNoticeQueue($this->pdo))->result($tenant,$offer,(int)$delivery['id'])
                :['status'=>'missing','result'=>['assigned'=>0,'sent'=>0,'failed'=>1,'already_informed'=>0,'missing_email'=>0]];
            $counts=$notice['result'];
            $query+=['sales_notice_sent'=>$counts['sent'],'sales_notice_failed'=>$counts['failed'],'sales_notice_already_informed'=>$counts['already_informed']];
            if($notice['status']!=='missing'&&($counts['assigned']===0||$counts['missing_email']>0))$query['sales_notice_missing']=1;
            $s=$this->pdo->prepare("SELECT action_code,after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND actor_id=? AND action_code IN ('pdf.send.copy','pdf.send.copy.result')");
            $s->execute([$tenant,$offer,$actor]);$copy=null;$copyResult=null;
            foreach($s->fetchAll(PDO::FETCH_ASSOC)as$row){$v=json_decode($row['after_values'],true,512,JSON_THROW_ON_ERROR);if((int)($v['delivery_id']??0)!==(int)$delivery['id'])continue;
                if($row['action_code']==='pdf.send.copy')$copy=$v;else $copyResult=$v;}
            if(in_array($notice['status'],['missing','pending','uncertain','failed','partial'],true)
                ||$copy===null||!in_array($copyResult['status']??'uncertain',['sent','skipped'],true))$query['mail_followup_error']=1;
            return $query;
    }
}
