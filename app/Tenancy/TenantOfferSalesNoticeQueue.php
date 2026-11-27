<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\MailMessage;
use PDO;

/** Immutable contact/message plan and atomic per-message claims. No external I/O. */
final class TenantOfferSalesNoticeQueue
{
    public function __construct(private readonly PDO $pdo) {}

    public function stage(int $actor,int $tenant,int $offer,int $delivery,string $expected,array $prepared,string $profile): void
    {
        if($this->pdo->inTransaction())throw new \LogicException('Notice staging owns its transaction.');
        $message=$prepared['message']??null;
        if(!$message instanceof MailMessage||$message->tenantId!==$tenant)throw new \DomainException('Ungültiger Kundenversand für die Kundenbetreuerinformation.');
        $hash=TenantOfferDispatchGuard::messageHash($message);
        $proof=$this->parent($actor,$tenant,$offer,$delivery,$hash);
        if(($proof['sender']??null)!==($prepared['sender_evidence']??null))throw new PermissionConflict('Absenderbeleg der Kundenbetreuerinformation stimmt nicht überein.');
        if($existing=$this->load($tenant,$offer,$delivery)){
            if(!hash_equals($existing['parent_message_sha256'],$hash))throw new PermissionConflict('Kundenbetreuerinformation gehört zu einem anderen Versand.');
            return;
        }
        $mode=($prepared['mail_mode']??'pdf')==='link'?'link':'pdf';
        $plan=(new TenantOfferSalesNoticePreparation($this->pdo))->prepare($actor,$tenant,$offer,$message,$mode);
        if(!hash_equals($expected,$plan['content_hash']))throw new PermissionConflict('Angebotsstand während der Kundenbetreuervorbereitung geändert.');
        foreach($plan['messages']as&$item)$item['message']=get_object_vars($item['message']);unset($item);
        $plan['source']=['profile_hash'=>$profile,'sender'=>$prepared['sender_evidence']??null,'transport'=>$prepared['transport']??'personal'];
        $json=json_encode($plan,JSON_THROW_ON_ERROR);$progress=array_fill(0,count($plan['messages']),['status'=>'pending']);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->parent($actor,$tenant,$offer,$delivery,$hash,true);
            (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,TenantOfferMailMode::action($mode),true);
            if(!$this->load($tenant,$offer,$delivery,true)){
                $this->pdo->prepare('INSERT INTO tenant_offer_sales_notice_batches(delivery_id,tenant_id,offer_id,actor_id,parent_message_sha256,plan_sha256,plan_json,progress_json,status) VALUES(?,?,?,?,?,?,?,?,?)')
                    ->execute([$delivery,$tenant,$offer,$actor,$hash,hash('sha256',$json),$json,json_encode($progress,JSON_THROW_ON_ERROR),$progress?'pending':'complete']);
            }
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    private function parent(int $actor,int $tenant,int $offer,int $delivery,string $hash,bool $lock=false): array
    {
        $s=$this->pdo->prepare("SELECT d.status,d.request_key,a.after_values FROM tenant_offer_deliveries d
            JOIN tenant_offer_workflow_audit a ON a.tenant_id=d.tenant_id AND a.offer_id=d.offer_id AND a.actor_id=d.actor_id
                AND a.action_code='pdf.send.prepared' AND JSON_UNQUOTE(JSON_EXTRACT(a.after_values,'$.delivery_id'))=d.id
            WHERE d.id=? AND d.tenant_id=? AND d.offer_id=? AND d.actor_id=?".($lock?' FOR UPDATE':''));
        $s->execute([$delivery,$tenant,$offer,$actor]);$row=$s->fetch(PDO::FETCH_ASSOC);
        $proof=$row?json_decode($row['after_values'],true,512,JSON_THROW_ON_ERROR):[];
        if(!$row||$row['status']!=='sending'||($proof['sales_notice_mode']??'')!=='contacts_v1'
            ||!is_string($proof['message_sha256']??null)||!hash_equals($proof['message_sha256'],$hash)){
            throw new PermissionConflict('Kundenbetreuerinformation benötigt den ursprünglichen vorbereiteten Kundenversand.');
        }
        return $proof;
    }

    public function load(int $tenant,int $offer,int $delivery,bool $lock=false): ?array
    {
        if($lock&&!$this->pdo->inTransaction())throw new \LogicException('Notice lock requires transaction.');
        $s=$this->pdo->prepare('SELECT b.*,d.status customer_status FROM tenant_offer_sales_notice_batches b
            JOIN tenant_offer_deliveries d ON d.id=b.delivery_id AND d.tenant_id=b.tenant_id AND d.offer_id=b.offer_id AND d.actor_id=b.actor_id
            WHERE b.tenant_id=? AND b.offer_id=? AND b.delivery_id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$tenant,$offer,$delivery]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)return null;
        if(!hash_equals($row['plan_sha256'],hash('sha256',$row['plan_json'])))throw new PermissionConflict('Gespeicherte Kundenbetreuerinformation wurde verändert.');
        $row['plan']=json_decode($row['plan_json'],true,512,JSON_THROW_ON_ERROR);
        $row['progress']=json_decode($row['progress_json'],true,512,JSON_THROW_ON_ERROR);
        if(count($row['plan']['messages'])!==count($row['progress'])||(int)$row['plan']['actor_id']!==(int)$row['actor_id']
            ||(int)$row['plan']['tenant_id']!==$tenant||(int)$row['plan']['offer_id']!==$offer)throw new PermissionConflict('Ungültiger Benachrichtigungsplan.');
        return $row;
    }

    /** Caller holds the batch lock. A started claim is never reset to pending. */
    public function progress(array $batch,int $index,string $status,string $reason=''): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Notice progress requires transaction.');
        $before=$batch['progress'][$index]['status']??null;
        if(!(($before==='pending'&&in_array($status,['sending','skipped','blocked'],true))
            ||($before==='sending'&&in_array($status,['sent','uncertain','blocked'],true))))throw new PermissionConflict('Benachrichtigungsversuch ist bereits abgeschlossen.');
        $item=$batch['progress'][$index];$item['status']=$status;$item['reason']=$reason;
        $item[$status==='sending'?'started_at':'completed_at']=(string)$this->pdo->query('SELECT NOW(6)')->fetchColumn();
        $batch['progress'][$index]=$item;$states=array_column($batch['progress'],'status');
        $state=in_array('pending',$states,true)?'pending':(array_intersect($states,['sending','uncertain'])?'review':'complete');
        $this->pdo->prepare('UPDATE tenant_offer_sales_notice_batches SET progress_json=?,status=?,updated_at=NOW(6) WHERE delivery_id=? AND tenant_id=? AND offer_id=?')
            ->execute([json_encode($batch['progress'],JSON_THROW_ON_ERROR),$state,$batch['delivery_id'],$batch['tenant_id'],$batch['offer_id']]);
    }

    public static function message(array $item): MailMessage
    {
        $message=new MailMessage(...$item['message']);
        if($message->attachments!==[]||$message->cc!==''||$message->bcc!==''||$message->format!=='text')throw new PermissionConflict('Ungültige Kundenbetreuernachricht.');
        return $message;
    }

    public function result(int $tenant,int $offer,int $delivery): array
    {
        $batch=$this->load($tenant,$offer,$delivery);
        if(!$batch)return ['status'=>'missing','result'=>['assigned'=>0,'sent'=>0,'failed'=>1,'already_informed'=>0,'missing_email'=>0]];
        $result=$batch['plan']['result'];$states=[];
        foreach($batch['progress']as$item){
            $states[]=$item['status'];
            if($item['status']==='sent')$result['sent']++;
            elseif($item['status']==='skipped'&&($item['reason']??'')==='preference')$result['disabled']=($result['disabled']??0)+1;
            elseif(in_array($item['status'],['blocked','uncertain','sending','skipped'],true))$result['failed']++;
        }
        $status=match(true){in_array('sending',$states,true),in_array('uncertain',$states,true)=>'uncertain',in_array('pending',$states,true)=>'pending',
            $result['sent']>0&&$result['failed']>0=>'partial',$result['failed']>0=>'failed',$result['sent']>0=>'sent',!$states=>'none',default=>'skipped'};
        return ['status'=>$status,'result'=>$result];
    }
}
