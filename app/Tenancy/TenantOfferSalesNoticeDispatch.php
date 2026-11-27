<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Services\{GraphMailTransport,MailMessage,MailTransport,UserNotificationPreferenceService};
use PDO;

/** Confirmed-parent gate, live contact/sender checks and no retry after an external attempt. */
final class TenantOfferSalesNoticeDispatch
{
    public function __construct(private readonly PDO $pdo,private readonly ?MailTransport $transport=null) {}

    public function dispatchDelivery(int $tenant,int $offer,int $delivery,?array $prepared=null): string
    {
        if($this->pdo->inTransaction())throw new \LogicException('Notice dispatch owns its transactions.');
        $queue=new TenantOfferSalesNoticeQueue($this->pdo);$batch=$queue->load($tenant,$offer,$delivery);
        if(!$batch)return 'missing';
        if($batch['customer_status']!=='sent')return 'waiting';
        if($prepared!==null&&(!($prepared['message']??null) instanceof MailMessage
            ||!hash_equals($batch['parent_message_sha256'],TenantOfferDispatchGuard::messageHash($prepared['message'])))){
            throw new PermissionConflict('Benachrichtigung und ursprünglicher Kundenversand stimmen nicht überein.');
        }
        foreach(array_keys($batch['plan']['messages'])as$index){
            $this->dispatch($tenant,$offer,$delivery,$index,$prepared);
        }
        return $queue->result($tenant,$offer,$delivery)['status'];
    }

    /** For an existing worker/operator; never refresh or replan historical recipient lists. */
    public function dispatchPending(int $limit=100): int
    {
        if($this->pdo->inTransaction())throw new \LogicException('Notice worker owns transactions.');
        $limit=max(1,min(500,$limit));
        $rows=$this->pdo->query("SELECT b.tenant_id,b.offer_id,b.delivery_id FROM tenant_offer_sales_notice_batches b
            JOIN tenant_offer_deliveries d ON d.id=b.delivery_id AND d.tenant_id=b.tenant_id AND d.offer_id=b.offer_id AND d.actor_id=b.actor_id
            WHERE b.status='pending' AND d.status='sent' ORDER BY b.delivery_id LIMIT ".$limit)->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as$row){try{$this->dispatchDelivery((int)$row['tenant_id'],(int)$row['offer_id'],(int)$row['delivery_id']);}
            catch(\Throwable $error){error_log('Offer sales notice batch requires review: '.$row['delivery_id'].' '.get_class($error));}}
        return count($rows);
    }

    private function dispatch(int $tenant,int $offer,int $delivery,int $index,?array $prepared): void
    {
        $queue=new TenantOfferSalesNoticeQueue($this->pdo);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $batch=$queue->load($tenant,$offer,$delivery,true);
            if(!$batch||$batch['customer_status']!=='sent'||($batch['progress'][$index]['status']??'')!=='pending'){$this->pdo->commit();return;}
            $item=$batch['plan']['messages'][$index];$message=TenantOfferSalesNoticeQueue::message($item);
            $mode=TenantOfferMailMode::forDelivery($this->pdo,$tenant,$offer,$delivery);
            $reason=$this->guard($batch,$item,$message,true,$mode);
            $queue->progress($batch,$index,$reason===''?'sending':'skipped',$reason);
            $this->pdo->commit();
            if($reason!=='')return;
        }catch(\DomainException|PermissionConflict $error){
            // A known pre-transport failure is terminal for this frozen notification, not for the customer mail.
            if(isset($batch)&&$batch&&($batch['progress'][$index]['status']??'')==='pending'){
                $queue->progress($batch,$index,'blocked','access_or_configuration_changed');$this->pdo->commit();return;
            }
            if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
        $started=false;$status='blocked';$reason='pre_transport_failed';
        try{
            if(!$this->transport&&Env::get('APP_ENV')==='local')throw new \DomainException('Externer Versand ist lokal gesperrt.');
            $transport=$this->transport??$this->transport($batch,$message,$prepared);
            TenantOfferMailReadSnapshot::run($this->pdo,(int)$batch['actor_id'],$tenant,$offer,TenantOfferMailMode::action($mode),function()use($queue,$tenant,$offer,$delivery,$index,$item,$message,$mode):void{
                $fresh=$queue->load($tenant,$offer,$delivery);
                if(!$fresh||$fresh['customer_status']!=='sent'||$fresh['progress'][$index]['status']!=='sending')throw new PermissionConflict('Benachrichtigungsversuch wurde geändert.');
                if($this->guard($fresh,$item,$message,false,$mode)!=='')throw new PermissionConflict('Benachrichtigung ist nicht mehr freigegeben.');
                TenantOfferMailLinks::assertInSnapshot($this->pdo,(int)$fresh['actor_id'],$tenant,$offer,$mode,$message->subject,$message->body);
            });
            $started=true;$status=$transport->send($message)?'sent':'uncertain';$reason=$status==='sent'?'':'transport_unconfirmed';
        }catch(\Throwable $error){$status=$started?'uncertain':'blocked';$reason=$started?'transport_unconfirmed':'access_or_configuration_changed';error_log('Offer sales notice transport: '.$delivery.'/'.$index.' '.get_class($error));}
        try{
            $this->pdo->beginTransaction();$fresh=$queue->load($tenant,$offer,$delivery,true);
            $queue->progress($fresh,$index,$status,$reason);$this->pdo->commit();
        }catch(\Throwable $error){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            // Durable sending remains visible as uncertain; never repeat that attempt.
            error_log('Offer sales notice result requires review: '.$delivery.'/'.$index.' '.get_class($error));
        }
    }

    /** Empty permits delivery; preference/contact removal is recorded without redirecting to another recipient. */
    private function guard(array $batch,array $item,MailMessage $message,bool $lock,string $mode='pdf'): string
    {
        $actor=(int)$batch['actor_id'];$tenant=(int)$batch['tenant_id'];$offer=(int)$batch['offer_id'];
        if($message->tenantId!==$tenant)throw new PermissionConflict('Mandantenbezug der Nachricht stimmt nicht.');
        $access=new TenantOfferAccess($this->pdo);$record=$access->offer($actor,$tenant,$offer,TenantOfferMailMode::action($mode),$lock);
        $access->customer($tenant,(int)$record['customer_id']);
        $source=$batch['plan']['source'];$sender=$source['sender'];
        if(!hash_equals($source['profile_hash'],TenantOfferDispatchGuard::profileFingerprint($this->pdo,$tenant,$sender!==null)))throw new PermissionConflict('Mailkonfiguration wurde geändert.');
        if($sender!==null){
            $current=(new TenantM365SenderAccess($this->pdo))->requireSender($actor,$tenant,(int)$sender['mailbox_id'],$lock);
            if(!hash_equals($sender['identity_hash'],TenantM365SenderAccess::identity($current))||$current['mailbox_address']!==$message->fromEmail)throw new PermissionConflict('Persönlicher Absender wurde geändert.');
        }
        $s=$this->pdo->prepare('SELECT c.email FROM offer_contact_assignments a JOIN wenzel_contacts c ON c.id=a.contact_id AND c.is_active=1
            JOIN tenant_internal_contacts tc ON tc.contact_id=c.id AND tc.tenant_id=?
            WHERE a.offer_id=? AND a.contact_id=? AND a.assignment_role="sales"'.($lock?' FOR UPDATE':''));
        $s->execute([$tenant,$offer,(int)$item['contact_id']]);$email=$s->fetchColumn();
        if($email===false||strtolower(trim((string)$email))!==strtolower($message->to))return 'contact_changed';
        if(!UserNotificationPreferenceService::allowsEmail($this->pdo,$message->to,'offer_sent',(int)$item['contact_id']))return 'preference';
        return '';
    }

    private function transport(array $batch,MailMessage $message,?array $prepared): MailTransport
    {
        $actor=(int)$batch['actor_id'];$tenant=(int)$batch['tenant_id'];$sender=$batch['plan']['source']['sender'];
        if($sender===null)return TenantMailDelivery::transport(TenantMailDelivery::prepare($this->pdo,$tenant,$message,true));
        $tokenSender=$prepared['graph_sender']??null;
        if($tokenSender===null)$tokenSender=(new TenantOfferPersonalSender($this->pdo))->token($actor,$tenant,(int)$sender['mailbox_id']);
        if(!hash_equals($sender['identity_hash'],TenantM365SenderAccess::identity($tokenSender)))throw new PermissionConflict('Transport und ursprünglicher Absender stimmen nicht überein.');
        return new GraphMailTransport($tokenSender);
    }
}
