<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\{DatabaseSchema,Env};
use App\Services\{MailMessage,MailTransport,OfferSettingStore,TenantMailConfiguration,UserPreferenceService};
use DomainException;
use PDO;

/** One optional copy of a confirmed customer delivery; never retries an external attempt. */
final class TenantOfferUserCopy
{
    public function __construct(private readonly PDO $pdo) {}

    /** $prepared is the original, tenant-bound envelope and transport preparation. */
    public function send(int $actor,int $tenant,int $offer,int $delivery,array $prepared,?MailTransport $transport=null): string
    {
        $original=$prepared['message']??null;
        if(!$original instanceof MailMessage || $original->tenantId!==$tenant)throw new DomainException('Benutzerkopie gehört nicht zum Versandmandanten.');
        if($this->pdo->inTransaction())throw new \LogicException('User copy owns transaction.');
        $key=substr(hash('sha256','pdf.send.copy:'.$delivery),0,32);
        $resultKey=substr(hash('sha256','pdf.send.copy.result:'.$delivery),0,32);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $s=$this->pdo->prepare("SELECT d.*,p.sha256 FROM tenant_offer_deliveries d JOIN offer_documents p ON p.id=d.document_id AND p.offer_id=d.offer_id JOIN offers o ON o.id=d.offer_id AND o.tenant_id=d.tenant_id WHERE d.id=? AND d.tenant_id=? AND d.offer_id=? AND d.actor_id=? AND d.status='sent' FOR UPDATE");
            $s->execute([$delivery,$tenant,$offer,$actor]);$row=$s->fetch(PDO::FETCH_ASSOC);
            $mode=($prepared['mail_mode']??'pdf')==='link'?'link':'pdf';
            // Link mail: no attachment; the bound document stays behind the customer link.
            $attachmentMatches=$mode==='link'
                ? $original->format==='text' && $original->attachments===[]
                : $original->format==='pdf' && count($original->attachments)===1
                    && hash_equals((string)($row['sha256']??''),hash('sha256',(string)($original->attachments[0]['content']??'')));
            if(!$row || $row['recipient']!==$original->to || $row['subject']!==$original->subject || !$attachmentMatches) {
                throw new DomainException('Bestätigter Kundenversand und Benutzerkopie stimmen nicht überein.');
            }
            $s=$this->pdo->prepare('SELECT request_key,after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND request_key IN (?,?)');
            $s->execute([$tenant,$offer,$key,$resultKey]);$previous=$s->fetchAll(PDO::FETCH_KEY_PAIR);
            if($previous){
                $status=isset($previous[$resultKey])?(json_decode($previous[$resultKey],true,512,JSON_THROW_ON_ERROR)['status']??'uncertain'):'uncertain';
                $this->pdo->commit();return $status;
            }
            $reason='';$copy=null;
            try {
                (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,TenantOfferMailMode::action($mode),true);
                $s=$this->pdo->prepare('SELECT email FROM users WHERE id=? FOR UPDATE');$s->execute([$actor]);$email=(string)$s->fetchColumn();
                if(!filter_var($email,FILTER_VALIDATE_EMAIL))$reason='invalid_user_email';
                elseif(!$this->wantsCopy($actor))$reason='user_preference';
                else {
                    $settings=$this->settings($tenant);
                    if($settings['enabled']!=='1')$reason='tenant_setting';
                    else {
                        $subject=$settings['prefix'].$original->subject;
                        if(!mb_check_encoding($subject,'UTF-8') || preg_match('/[\x00-\x1f\x7f]/',$subject))throw new DomainException('Ungültiger Betreff der Benutzerkopie.');
                        (new TenantMailRelease($this->pdo))->requireEnabled($tenant,true);
                        $s=$this->pdo->prepare('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=? FOR UPDATE');$s->execute([$tenant]);$raw=$s->fetchColumn();
                        if($raw===false)throw new DomainException('Mailkonfiguration fehlt.');
                        $profile=TenantMailCatalog::validate(json_decode($raw,true,512,JSON_THROW_ON_ERROR));
                        if($profile['transport']==='disabled')throw new DomainException('Mailversand ist deaktiviert.');
                        if(isset($prepared['sender_evidence'])){
                            $current=(new TenantM365SenderAccess($this->pdo))->requireSender($actor,$tenant,(int)$prepared['sender_evidence']['mailbox_id'],true);
                            if(!hash_equals($prepared['sender_evidence']['identity_hash'],TenantM365SenderAccess::identity($current)))throw new DomainException('Absender wurde geändert.');
                        } elseif(($prepared['transport']??'')!==$profile['transport'] || $original->fromEmail!==$profile['from_email']) {
                            throw new DomainException('Systemabsender wurde geändert.');
                        }
                        if(!$transport && Env::get('APP_ENV')==='local')throw new DomainException('Externer Versand ist lokal gesperrt.');
                        // A copy never inherits customer CC/BCC or the tenant archive BCC.
                        $copy=new MailMessage($email,$subject,$original->body,$original->fromEmail,$original->fromName,$original->replyTo,'','',$original->html,$original->attachments,$original->format,$tenant);
                    }
                }
            } catch(DomainException $error) {$reason='access_or_configuration_changed';}
            $proof=['delivery_id'=>$delivery,'status'=>$copy?'sending':'skipped','reason'=>$reason];
            if($copy)$proof+=['recipient'=>$copy->to,'subject'=>$copy->subject,'from_email'=>$copy->fromEmail,'reply_to'=>$copy->replyTo,'body_sha256'=>hash('sha256',$copy->body),'pdf_sha256'=>$row['sha256'],'mailbox_id'=>$prepared['sender_evidence']['mailbox_id']??null];
            $this->audit($actor,$tenant,$offer,'pdf.send.copy',$key,$proof);
            if(!$copy)$this->audit($actor,$tenant,$offer,'pdf.send.copy.result',$resultKey,$proof);
            $this->pdo->commit();
            if(!$copy)return 'skipped';
        } catch(\Throwable $error) {
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            throw $error;
        }
        // The durable reservation survives transport or result-recording failures.
        $status='uncertain';
        try {
            $transport??=isset($prepared['sender_evidence'])
                ?new \App\Services\GraphMailTransport($prepared['graph_sender'])
                :TenantMailDelivery::transport($prepared);
            if($transport->send($copy))$status='sent';
        } catch(\Throwable $error) {error_log('Tenant offer user copy transport: '.$tenant.'/'.$offer.' '.get_class($error));}
        try {$this->audit($actor,$tenant,$offer,'pdf.send.copy.result',$resultKey,['delivery_id'=>$delivery,'status'=>$status]);}
        catch(\Throwable $error) {
            error_log('Tenant offer user copy result needs review: '.$tenant.'/'.$offer.' '.get_class($error));
            return 'uncertain';
        }
        return $status;
    }

    private function wantsCopy(int $actor): bool
    {
        if(!DatabaseSchema::tableExists($this->pdo,'user_preferences'))return true;
        $s=$this->pdo->prepare("SELECT preference_value FROM user_preferences WHERE user_id=? AND preference_key='notifications.offer_mail_copy' FOR UPDATE");$s->execute([$actor]);$value=$s->fetchColumn();
        return UserPreferenceService::booleanValue($value===false?[]:['notifications.offer_mail_copy'=>$value],'notifications.offer_mail_copy');
    }

    private function settings(int $tenant): array
    {
        if(TenantMailConfiguration::active($this->pdo)) {
            $own=TenantMailConfiguration::set($this->pdo,$tenant,true)['values'];
            $base=TenantMailConfiguration::set($this->pdo,0,true)['values'];
            $read=static fn(string $key,string $fallback):string=>array_key_exists($key,$own)?(string)($own[$key]??$fallback):(string)($base[$key]??TenantMailConfiguration::DEFAULTS[$key]??$fallback);
        } else {
            $primary=false;
            if(DatabaseSchema::tableExists($this->pdo,'tenant_operation_primary')) {
                $s=$this->pdo->prepare("SELECT t.id FROM app_tenants t JOIN tenant_operation_primary p ON p.tenant_id=t.id AND p.id=1 WHERE t.id=? AND t.code='wenzel'");$s->execute([$tenant]);$primary=(bool)$s->fetchColumn();
            }
            $read=fn(string $key,string $fallback):string=>$primary?OfferSettingStore::get($this->pdo,$key,$fallback):$fallback;
        }
        return ['enabled'=>$read('offer_mail_user_copy_enabled','1'),'prefix'=>$read('offer_mail_user_copy_subject_prefix','Kundenmail: ')];
    }

    private function audit(int $actor,int $tenant,int $offer,string $action,string $key,array $values): void
    {
        $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')
            ->execute([$tenant,$offer,$actor,$action,$key,json_encode($values,JSON_THROW_ON_ERROR)]);
    }
}
