<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Services\{CustomerDocumentActionText,CustomerDocumentInsertId,CustomerDocumentService,MailAddressService,MailMessage,MailMimeBuilder,MailSenderService,MailTransport,PersonNameQueryService,SettingsReader,TenantMailTemplateStore,TenantSenderPreference,UserPreferenceService};
use App\Core\DatabaseSchema;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/**
 * Nutzerauftrag 26.11.2026: „Dokument intern senden“ wie der Angebotsdialog „Angebot intern senden“.
 * Eine Mail an alle gewählten Empfänger (An/CC/BCC nur aus Mandantenmitgliedern mit Sehen + Download),
 * Absender aus freigegebenem Microsoft-Postfach oder Mandanten-Systemadresse, Reply-To, Archiv-BCC,
 * Dokument als Anhang (Anschreiben als PDF, Upload als Originaldatei) und Button „Dokument im System öffnen“.
 * Ein Versand ist ein Beleg in tenant_document_deliveries; ungeklärte Versuche werden nie automatisch wiederholt.
 */
final class TenantCustomerDocumentInternalMail
{
    public const ACTION='send_internal';
    private const FORM='customer_document_internal_mail';
    /** Microsoft Graph sendMail nimmt Dateianhänge bis 3 MB je Anfrage an. */
    public const GRAPH_ATTACHMENT_LIMIT=3145728;
    public const DEFAULT_MESSAGE='Dokument zur internen Information.';

    public function __construct(private readonly PDO $pdo,private readonly ?MailTransport $transport=null) {}

    /** Read-only page data in one snapshot; grants nothing and sends nothing. */
    public function page(int $actor,int $tenant,int $document,string $workspace,string $secret,array $input=[]): array
    {
        $explicit=TenantOfferPersonalSender::mailboxId($input);
        if ($this->pdo->inTransaction()) throw new LogicException('Versandseite benötigt eine eigene Lesemomentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$this->pdo->beginTransaction();
        try {
            $row=$this->authorize($actor,$tenant,$document);
            $captured=(new TenantCustomerDocumentState($this->pdo))->capture($tenant,(int)($row['offer_id']??0),$document,false);
            $expected=self::stateHash($captured);
            $data=CustomerDocumentService::document($this->pdo,$document);
            $recipients=$this->recipients($tenant,$document);
            $options=TenantM365SenderAccess::ready($this->pdo)?(new TenantM365SenderAccess($this->pdo))->options($actor,$tenant):[];
            $selected=null;
            if ($options && $explicit!==null) {foreach ($options as $option) if ((int)$option['id']===$explicit) $selected=$option;}
            elseif ($options) {
                $s=$this->pdo->prepare('SELECT last_sender_mailbox_id,default_sender_mailbox_id FROM user_m365_mail_preferences WHERE user_id=?');
                $s->execute([$actor]);$selected=TenantSenderPreference::select($this->pdo,$tenant,$options,$s->fetch(PDO::FETCH_ASSOC)?:[]);
            }
            $s=$this->pdo->prepare('SELECT * FROM users WHERE id=?');$s->execute([$actor]);$user=$s->fetch(PDO::FETCH_ASSOC)?:[];
            $history=$this->history($tenant,$document);
            $this->pdo->commit();
        } catch (Throwable $error) {if ($this->pdo->inTransaction()) $this->pdo->rollBack();throw $error;}
        $settings=TenantMailTemplateStore::within($this->pdo,$tenant,static fn():array=>[
            'replyToDefault'=>MailSenderService::replyTo($user),
            'archiveBcc'=>trim((string)SettingsReader::offer(\App\Core\Database::optionalPdo(),'offer_mail_archive_bcc','')),
            'userCopyEnabled'=>SettingsReader::offer(\App\Core\Database::optionalPdo(),'offer_mail_user_copy_enabled','1')==='1',
            'userCopyPrefix'=>(string)SettingsReader::offer(\App\Core\Database::optionalPdo(),'offer_mail_user_copy_subject_prefix','Kundenmail: '),
        ]);
        $presentation=static fn(array $sender):array=>array_intersect_key($sender,array_flip(['id','connection_id','mailbox_address','display_name','mailbox_type','connection_email','connection_name']));
        return $settings+[
            'document'=>$data,'tenant'=>$tenant,'id'=>$document,'recipients'=>$recipients,
            'senderOptions'=>array_map($presentation,$options),'senderSelected'=>$selected===null?null:$presentation($selected),
            'subjectDefault'=>(string)(($data['subject']??'')?:($data['title']??'')),'bodyDefault'=>self::DEFAULT_MESSAGE,
            'history'=>$history,'externalMailBlocked'=>$this->transport===null&&Env::get('APP_ENV')==='local',
            'mailForm'=>PermissionFormContext::sign(['type'=>self::FORM,'actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace,'document'=>$document,'expected'=>$expected,'request'=>bin2hex(random_bytes(16))],$secret),
        ];
    }

    /** Signed form context; tenant, workspace and document must match the request. */
    public static function verify(int $actor,int $tenant,int $document,string $workspace,string $secret,array $input): array
    {
        if (!is_string($input['context']??null) || !is_string($input['signature']??null) || strlen($secret)<32) throw new DomainException('Ungültiges Versandformular.');
        $f=PermissionFormContext::verify($input['context'],$input['signature'],$secret,$actor);
        if (($f['type']??null)!==self::FORM || ($f['tenant']??null)!==$tenant || ($f['document']??null)!==$document || !is_string($f['workspace']??null) || !hash_equals($f['workspace'],$workspace)
            || !is_string($f['expected']??null) || !preg_match('/^[a-f0-9]{64}$/D',$f['expected']) || !is_string($f['request']??null) || !preg_match('/^[a-f0-9]{32}$/D',$f['request'])) {
            throw new DomainException('Falscher Formularbezug.');
        }
        return $f;
    }

    /** Returns ['status'=>sent|uncertain|failed, 'copy'=>sent|skipped|failed|uncertain|none]. */
    public function send(int $actor,int $tenant,int $document,string $expected,string $request,array $input): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$expected) || !preg_match('/^[a-f0-9]{32}$/D',$request)) throw new InvalidArgumentException('Ungültiger Versandauftrag.');
        $to=self::ids($input['to_user_ids']??[],'An');
        if (!$to) throw new InvalidArgumentException('Bitte mindestens einen Empfänger auswählen.');
        $cc=array_values(array_diff(self::ids($input['cc_user_ids']??[],'CC'),$to));
        $bcc=array_values(array_diff(self::ids($input['bcc_user_ids']??[],'BCC'),$to,$cc));
        foreach (['subject','reply_to_email'] as $key) if (isset($input[$key]) && !is_string($input[$key])) throw new InvalidArgumentException('Ungültige Versanddaten.');
        $subject=trim((string)($input['subject']??''));
        if ($subject==='' || mb_strlen($subject)>255 || !mb_check_encoding($subject,'UTF-8') || preg_match('/[\x00-\x1f\x7f]/',$subject)) throw new InvalidArgumentException('Bitte einen gültigen Betreff eingeben.');
        $replyRaw=trim((string)($input['reply_to_email']??''));$reply=MailAddressService::validOrEmpty($replyRaw);
        if ($replyRaw!=='' && $reply==='') throw new InvalidArgumentException('Die Antwortadresse ist ungültig.');
        $mailbox=TenantOfferPersonalSender::mailboxId($input);
        $data=CustomerDocumentService::document($this->pdo,$document);
        if ((int)($data['tenant_id']??0)!==$tenant) throw new DomainException('Dokument nicht verfügbar.');
        $text=CustomerDocumentActionText::input(['document_text_format'=>$input['document_text_format']??null,'mail_message'=>(string)($input['mail_message']??'')],$data);
        $message=trim((string)($text['mail_message']??''));
        if ($message==='') throw new InvalidArgumentException('Bitte eine Nachricht eingeben.');
        if (mb_strlen($message)>100000 || !mb_check_encoding($message,'UTF-8')) throw new InvalidArgumentException('Die Nachricht ist ungültig.');
        if ($this->transport===null && Env::get('APP_ENV')==='local') throw new DomainException('Externer Versand ist in der lokalen Testinstallation gesperrt.');
        $payload=hash('sha256',json_encode(['v1',$document,$expected,$to,$cc,$bcc,$subject,$message,$reply,$mailbox],JSON_THROW_ON_ERROR));

        // A recorded request never refreshes OAuth or resends.
        $prior=$this->prior($tenant,$actor,$request,$payload,false);
        if ($prior!==null) return ['status'=>$prior,'copy'=>'none'];
        $sender=$mailbox===null?null:(new TenantOfferPersonalSender($this->pdo))->token($actor,$tenant,$mailbox);
        // Same output as the internal download; requires the actor's download right.
        [$filename,$binary,$mime]=(new TenantCustomerDocumentOutput($this->pdo))->internal($actor,$tenant,$document);
        $body=(new TenantCustomerDocumentDelivery($this->pdo))->body($tenant,$document,self::ACTION,$data,$subject,$message);
        [$html,$inline]=MailMimeBuilder::extractInlineImages($body);
        $attachment=['name'=>(string)$filename,'mime'=>(string)($mime?:'application/octet-stream'),'content'=>(string)$binary];

        $this->begin();
        try {
            $this->authorize($actor,$tenant,$document,true);
            $prior=$this->prior($tenant,$actor,$request,$payload,true);
            if ($prior!==null) {$this->pdo->commit();return ['status'=>$prior,'copy'=>'none'];}
            $s=$this->pdo->prepare("SELECT id FROM tenant_document_deliveries WHERE tenant_id=? AND document_id=? AND action_code=? AND status IN ('sending','uncertain') LIMIT 1 FOR UPDATE");
            $s->execute([$tenant,$document,self::ACTION]);
            if ($s->fetchColumn()) throw new PermissionConflict('Für dieses Dokument liegt ein ungeklärter interner Versand vor. Vor einem neuen Versand das Ergebnis klären.');
            $row=(new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document,'view',true);
            $captured=(new TenantCustomerDocumentState($this->pdo))->capture($tenant,(int)($row['offer_id']??0),$document,true);
            if (!hash_equals($expected,self::stateHash($captured))) throw new PermissionConflict('Das Dokument wurde inzwischen geändert. Bitte die Versandseite neu laden.');
            $addresses=[];
            foreach (['to'=>$to,'cc'=>$cc,'bcc'=>$bcc] as $kind=>$ids) $addresses[$kind]=implode(', ',array_map(fn(int $id):string=>$this->recipientEmail($id,$tenant,$document),$ids));
            $mail=new MailMessage($addresses['to'],$subject,$html,'','',$reply,$addresses['cc'],$addresses['bcc'],true,array_merge($inline,[$attachment]),'attachments',$tenant);
            if ($sender!==null) $prepared=(new TenantOfferPersonalSender($this->pdo))->prepare($actor,$tenant,$mail,$sender);
            else {
                try {$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$mail,$reply!=='');}
                catch (\RuntimeException $error) {throw new DomainException('Mailversand dieses Mandanten ist nicht verfügbar. Bitte die Maileinstellungen des Mandanten prüfen.',0,$error);}
                $m=$prepared['message'];
                // Existing document envelope: without reply-to the sender address answers.
                if ($m->replyTo==='') $prepared['message']=new MailMessage($m->to,$m->subject,$m->body,$m->fromEmail,$m->fromName,$m->fromEmail,$m->cc,$m->bcc,true,$m->attachments,$m->format,$tenant);
            }
            $graph=$sender!==null || ($prepared['transport']??'')==='microsoft_graph_system';
            if ($graph && strlen($attachment['content'])>self::GRAPH_ATTACHMENT_LIMIT) {
                throw new InvalidArgumentException('Die Datei „'.$attachment['name'].'“ ist mit '.number_format(strlen($attachment['content'])/1048576,1,',','.').' MB zu groß für den Versand über Microsoft (höchstens 3 MB).');
            }
            $m=$prepared['message'];
            $q=$this->pdo->prepare('INSERT INTO tenant_document_operations(tenant_id,actor_id,request_key,action_code,payload_sha256,document_id,result_json) VALUES(?,?,?,?,?,?,?)');
            $q->execute([$tenant,$actor,$request,self::ACTION,$payload,$document,json_encode(['expected'=>$expected,'mode'=>'internal_mail_v1'],JSON_THROW_ON_ERROR)]);
            $operation=CustomerDocumentInsertId::last($this->pdo,'tenant_document_operations');
            $q=$this->pdo->prepare('INSERT INTO tenant_document_deliveries(tenant_id,document_id,operation_id,actor_id,action_code,recipient_user_id,recipient,cc_recipients,bcc_recipients,reply_to,recipient_user_ids,sender_mailbox_id,from_email,attachment_name,attachment_sha256,subject,body,payload_sha256,document_sha256,status,claimed_by,started_at) VALUES(?,?,?,?,?,NULL,?,?,?,?,?,?,?,?,?,?,?,?,?,"sending",?,NOW(6))');
            $q->execute([$tenant,$document,$operation,$actor,self::ACTION,$m->to,$m->cc,$m->bcc,$m->replyTo,json_encode(['to'=>$to,'cc'=>$cc,'bcc'=>$bcc],JSON_THROW_ON_ERROR),$sender===null?null:(int)$sender['id'],$m->fromEmail,
                $attachment['name'],hash('sha256',$attachment['content']),$m->subject,$m->body,hash('sha256',json_encode([$m->to,$m->cc,$m->bcc,$m->subject,$m->body],JSON_THROW_ON_ERROR)),$expected,$actor]);
            $delivery=CustomerDocumentInsertId::last($this->pdo,'tenant_document_deliveries');
            if ($sender!==null) \App\Services\M365SenderService::saveLast($this->pdo,$actor,(int)$sender['id']);
            $this->audit($actor,$document,['tenant_id'=>$tenant,'operation_id'=>$operation,'delivery_id'=>$delivery,'status'=>'sending','mode'=>'internal_mail_v1','recipients'=>count($to)+count($cc)+count($bcc),'sender'=>$prepared['sender_evidence']??['from_email'=>$m->fromEmail]]);
            $this->pdo->commit();
        } catch (Throwable $error) {$this->rollback();throw $error;}

        try {$sent=($this->transport??($sender!==null?new \App\Services\GraphMailTransport($prepared['graph_sender']):TenantMailDelivery::transport($prepared)))->send($prepared['message']);}
        catch (Throwable $error) {$sent=false;error_log('Customer document internal mail transport: '.$tenant.'/'.$document.' '.get_class($error));}
        try {
            $this->begin();
            $q=$this->pdo->prepare('SELECT status FROM tenant_document_deliveries WHERE id=? FOR UPDATE');$q->execute([$delivery]);
            if ($q->fetchColumn()!=='sending') throw new LogicException('Versandbeleg wurde inzwischen geklärt.');
            $status=$sent?'sent':'uncertain';
            $this->pdo->prepare('UPDATE tenant_document_deliveries SET status=?,reason=?,completed_at=NOW(6) WHERE id=?')->execute([$status,$sent?null:'transport_unconfirmed',$delivery]);
            if ($sent) $this->pdo->prepare('INSERT INTO customer_document_events(document_id,event_type,user_id,metadata_json,created_at) VALUES(?,"sent_internal",?,?,NOW())')
                ->execute([$document,$actor,json_encode(['user_ids'=>array_merge($to,$cc,$bcc),'to'=>$to,'cc'=>$cc,'bcc'=>$bcc,'tenant_id'=>$tenant,'operation_id'=>$operation,'delivery_id'=>$delivery],JSON_THROW_ON_ERROR)]);
            $this->audit($actor,$document,['tenant_id'=>$tenant,'operation_id'=>$operation,'delivery_id'=>$delivery,'status'=>$status]);
            $this->pdo->commit();
        } catch (Throwable $error) {$this->rollback();error_log('Customer document internal mail receipt uncertain: '.$delivery);return ['status'=>'uncertain','copy'=>'none'];}
        if (!$sent) return ['status'=>'uncertain','copy'=>'none'];
        try {$copy=$this->copy($actor,$tenant,$document,$delivery,$prepared,$sender!==null);}
        catch (Throwable $error) {$copy='failed';error_log('Customer document internal mail copy: '.$tenant.'/'.$document.' '.get_class($error));}
        return ['status'=>'sent','copy'=>$copy];
    }

    public static function stateHash(array $captured): string {unset($captured['last_event']);return TenantCustomerDocumentState::version($captured);}

    /** Actor needs the internal-send and the download right (decision 26.11.2026). */
    private function authorize(int $actor,int $tenant,int $document,bool $lock=false): array
    {
        $access=new TenantCustomerDocumentAccess($this->pdo);
        $row=$access->document($actor,$tenant,$document,'documents.send.internal',$lock);
        $access->document($actor,$tenant,$document,'documents.download');
        return $row;
    }

    /** Active tenant members who may view and download this document (decision 26.11.2026). */
    private function recipients(int $tenant,int $document): array
    {
        $access=new TenantCustomerDocumentAccess($this->pdo);$result=[];
        $statement=$this->pdo->query('SELECT id,name,email,'.PersonNameQueryService::columns($this->pdo,'users').' FROM users WHERE status="active" ORDER BY name');
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $user) {
            if (!filter_var(trim((string)$user['email']),FILTER_VALIDATE_EMAIL)) continue;
            try {$access->document((int)$user['id'],$tenant,$document,'documents.download');} catch (DomainException) {continue;}
            $result[]=$user;
        }
        return $result;
    }

    private function recipientEmail(int $user,int $tenant,int $document): string
    {
        try {(new TenantCustomerDocumentAccess($this->pdo))->document($user,$tenant,$document,'documents.download');}
        catch (DomainException) {throw new DomainException('Ein ausgewählter Empfänger darf dieses Dokument nicht (mehr) sehen und herunterladen. Bitte die Auswahl prüfen.');}
        $q=$this->pdo->prepare('SELECT email FROM users WHERE id=? AND status="active" FOR UPDATE');$q->execute([$user]);$email=trim((string)$q->fetchColumn());
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new DomainException('Ein ausgewählter Empfänger hat keine gültige E-Mail-Adresse.');
        return $email;
    }

    private function history(int $tenant,int $document): array
    {
        $q=$this->pdo->prepare('SELECT d.id,d.recipient,d.cc_recipients,d.bcc_recipients,d.reply_to,d.from_email,d.attachment_name,d.subject,d.status,d.reason,d.created_at,d.completed_at,u.name actor_name
            FROM tenant_document_deliveries d LEFT JOIN users u ON u.id=d.actor_id WHERE d.tenant_id=? AND d.document_id=? AND d.action_code=? ORDER BY d.id DESC LIMIT 50');
        $q->execute([$tenant,$document,self::ACTION]);return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private function prior(int $tenant,int $actor,string $request,string $payload,bool $lock): ?string
    {
        $q=$this->pdo->prepare('SELECT o.id,o.payload_sha256,o.action_code,(SELECT d.status FROM tenant_document_deliveries d WHERE d.operation_id=o.id ORDER BY d.id DESC LIMIT 1) status FROM tenant_document_operations o WHERE o.tenant_id=? AND o.actor_id=? AND o.request_key=?'.($lock?' FOR UPDATE':''));
        $q->execute([$tenant,$actor,$request]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        if ($row['action_code']!==self::ACTION || !hash_equals($row['payload_sha256'],$payload)) throw new PermissionConflict('Versandauftrag wurde mit anderen Daten verwendet. Bitte die Versandseite neu laden.');
        return (string)($row['status']??'uncertain');
    }

    /** Optional copy to the sender (tenant offer settings „User-Kopie“, personal preference); never carries CC/BCC. */
    private function copy(int $actor,int $tenant,int $document,int $delivery,array $prepared,bool $personal): string
    {
        $settings=TenantMailTemplateStore::within($this->pdo,$tenant,static fn():array=>[
            'enabled'=>SettingsReader::offer(\App\Core\Database::optionalPdo(),'offer_mail_user_copy_enabled','1')==='1',
            'prefix'=>(string)SettingsReader::offer(\App\Core\Database::optionalPdo(),'offer_mail_user_copy_subject_prefix','Kundenmail: '),
        ]);
        $s=$this->pdo->prepare('SELECT email FROM users WHERE id=? AND status="active"');$s->execute([$actor]);$email=trim((string)$s->fetchColumn());
        $reason=null;
        if (!$settings['enabled']) $reason='tenant_setting';
        elseif (!filter_var($email,FILTER_VALIDATE_EMAIL)) $reason='invalid_user_email';
        elseif (!$this->wantsCopy($actor)) $reason='user_preference';
        if ($reason!==null) {$this->auditSafe($actor,$document,['tenant_id'=>$tenant,'delivery_id'=>$delivery,'copy'=>'skipped','reason'=>$reason]);return 'skipped';}
        $original=$prepared['message'];
        $subject=$settings['prefix'].$original->subject;
        if (preg_match('/[\x00-\x1f\x7f]/',$subject)) return 'failed';
        $copy=new MailMessage($email,$subject,$original->body,$original->fromEmail,$original->fromName,$original->replyTo,'','',$original->html,$original->attachments,$original->format,$tenant);
        $status='uncertain';
        try {if (($this->transport??($personal?new \App\Services\GraphMailTransport($prepared['graph_sender']):TenantMailDelivery::transport($prepared)))->send($copy)) $status='sent';}
        catch (Throwable $error) {error_log('Customer document internal mail copy transport: '.$delivery.' '.get_class($error));}
        $this->auditSafe($actor,$document,['tenant_id'=>$tenant,'delivery_id'=>$delivery,'copy'=>$status,'recipient'=>$email]);
        return $status;
    }

    private function wantsCopy(int $actor): bool
    {
        if (!DatabaseSchema::cachedTableExists($this->pdo,'user_preferences')) return true;
        $s=$this->pdo->prepare("SELECT preference_value FROM user_preferences WHERE user_id=? AND preference_key='notifications.offer_mail_copy'");$s->execute([$actor]);$value=$s->fetchColumn();
        return UserPreferenceService::booleanValue($value===false?[]:['notifications.offer_mail_copy'=>$value],'notifications.offer_mail_copy');
    }

    private static function ids(mixed $values,string $label): array
    {
        if ($values==='' || $values===null) return [];
        if (!is_array($values)) throw new InvalidArgumentException('Ungültige Empfängerauswahl ('.$label.').');
        $ids=[];
        foreach ($values as $value) {
            if ($value==='' || $value===null) continue;
            if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D',(string)$value) || filter_var($value,FILTER_VALIDATE_INT)===false) throw new InvalidArgumentException('Ungültige Empfängerauswahl ('.$label.').');
            $ids[(int)$value]=(int)$value;
        }
        if (count($ids)>100) throw new InvalidArgumentException('Zu viele Empfänger ('.$label.').');
        return array_values($ids);
    }

    private function audit(int $actor,int $document,array $data): void
    {
        $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,"customer_document.internal_mail","customer_document",?,?,NOW())')->execute([$actor,(string)$document,json_encode($data,JSON_THROW_ON_ERROR)]);
    }
    private function auditSafe(int $actor,int $document,array $data): void
    {
        try {$this->audit($actor,$document,$data);} catch (Throwable $error) {error_log('Customer document internal mail copy audit: '.$document.' '.get_class($error));}
    }
    private function begin(): void
    {
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled()) throw new DomainException('Mandantenversand nicht freigegeben.');
        if ($this->pdo->inTransaction()) throw new LogicException('Versand benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
    }
    private function rollback(): void {if ($this->pdo->inTransaction()) $this->pdo->rollBack();}
}
