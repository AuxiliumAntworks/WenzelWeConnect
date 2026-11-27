<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Stored mail evidence for the unchanged five-column mail form; never re-resolves historic senders. */
final class TenantOfferMailHistory
{
    public function __construct(private readonly PDO $pdo) {}

    public function inSnapshot(int $actor,int $tenant,int $offer,string $action='pdf.send'): array
    {
        TenantOfferMailReadSnapshot::assertCurrent($this->pdo,$actor,$tenant,$offer,$action);
        $s=$this->pdo->prepare('SELECT l.*,u.name user_name FROM offer_mail_log l JOIN offers o ON o.id=l.offer_id AND o.tenant_id=? LEFT JOIN users u ON u.id=l.sent_by WHERE o.id=? ORDER BY l.created_at DESC,l.id DESC');$s->execute([$tenant,$offer]);$logs=$s->fetchAll(PDO::FETCH_ASSOC);
        foreach($logs as &$row)$row['source']='legacy';unset($row);
        $s=$this->pdo->prepare("SELECT a.*,u.name user_name FROM tenant_offer_workflow_audit a JOIN offers o ON o.id=a.offer_id AND o.tenant_id=a.tenant_id LEFT JOIN users u ON u.id=a.actor_id WHERE a.tenant_id=? AND a.offer_id=? AND a.action_code IN ('pdf.send.prepared','pdf.send.copy','pdf.send.copy.result') ORDER BY a.id");$s->execute([$tenant,$offer]);$prepared=[];$copies=[];$results=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC)as$row){
            $values=json_decode((string)$row['after_values'],true,512,JSON_THROW_ON_ERROR);$delivery=(int)($values['delivery_id']??0);
            if($row['action_code']==='pdf.send.prepared')$prepared[$delivery]=$values;
            elseif($row['action_code']==='pdf.send.copy')$copies[$delivery]=[$row,$values];
            else $results[$delivery]=$values;
        }
        $service=new TenantOfferDelivery($this->pdo,'');$canReconcile=$service->allowedToReconcile($actor,$tenant,$offer);
        foreach($service->history($actor,$tenant,$offer,$action)as$row){
            $proof=$prepared[(int)$row['id']]??[];$sender=$proof['message_metadata']??$proof['sender']??[];
            $record=['id'=>$row['id'],'source'=>'tenant_pdf','created_at'=>$row['created_at'],'to_email'=>$row['recipient'],'subject'=>$row['subject'],'status'=>$row['status'],'user_name'=>$row['actor_name'],
                'from_email'=>$sender['from_email']??'','reply_to_email'=>$sender['reply_to']??'','error_message'=>''];
            if($canReconcile&&TenantOfferDelivery::reconcilable($row))$record['reconcile_url']='/system/offers/send-mail?'.http_build_query(['id'=>$offer,'tenant'=>$tenant,'review_delivery'=>(int)$row['id']]);
            $logs[]=$record;
            if(isset($copies[(int)$row['id']])){
                [$audit,$copy]=$copies[(int)$row['id']];
                // Skipped preferences were never messages and must not appear as failed sends.
                if(isset($copy['recipient']))$logs[]=['id'=>$audit['id'],'source'=>'tenant_copy','created_at'=>$audit['created_at'],'to_email'=>$copy['recipient'],'subject'=>$copy['subject'],'status'=>$results[(int)$row['id']]['status']??'uncertain','user_name'=>$audit['user_name'],'from_email'=>$copy['from_email']??'','reply_to_email'=>$copy['reply_to']??'','error_message'=>''];
            }
        }
        if(\App\Core\DatabaseSchema::tableExists($this->pdo,'tenant_offer_sales_notice_batches')){
            $s=$this->pdo->prepare('SELECT b.delivery_id,u.name user_name FROM tenant_offer_sales_notice_batches b JOIN users u ON u.id=b.actor_id WHERE b.tenant_id=? AND b.offer_id=? ORDER BY b.delivery_id');
            $s->execute([$tenant,$offer]);$queue=new TenantOfferSalesNoticeQueue($this->pdo);
            foreach($s->fetchAll(PDO::FETCH_ASSOC)as$batchRow){
                $batch=$queue->load($tenant,$offer,(int)$batchRow['delivery_id']);
                foreach($batch['progress']as$index=>$progress){
                    if(in_array($progress['status'],['pending','skipped'],true))continue;
                    $message=TenantOfferSalesNoticeQueue::message($batch['plan']['messages'][$index]);
                    $logs[]=['id'=>$batch['delivery_id'],'notice_index'=>$index,'source'=>'tenant_sales',
                        'created_at'=>$progress['started_at']??$progress['completed_at']??$batch['created_at'],
                        'to_email'=>$message->to,'subject'=>$message->subject,'status'=>match($progress['status']){'sending'=>'uncertain','blocked'=>'failed',default=>$progress['status']},
                        'user_name'=>$batchRow['user_name'],'from_email'=>$message->fromEmail,'reply_to_email'=>$message->replyTo,
                        'error_message'=>$progress['status']==='blocked'?'Kundenbetreuerinformation vor der Transportübergabe gesperrt.':''];
                }
            }
        }
        usort($logs,static fn(array $a,array $b):int=>strcmp($b['created_at'],$a['created_at'])?:strcmp($b['source'],$a['source'])?:((int)$b['id']<=>(int)$a['id']));
        return $logs;
    }
}
