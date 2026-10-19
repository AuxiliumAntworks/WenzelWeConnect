<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\{OfferReadMode,TenantOfferCooperationPdf,PermissionConflict};
use Closure;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Explicit send only. Durable attempt before transport; no offer workflow side effects. */
final class CooperationMailService
{
    public function __construct(private readonly PDO $pdo,private readonly ?Closure $pdf=null,private readonly ?Closure $sender=null,private readonly ?Closure $render=null) {}
    public function ready(): bool { return DatabaseSchema::tableExists($this->pdo,'cooperation_mail_deliveries'); }
    public function history(array $data): array
    {
        if (!$this->ready()) return [];
        $s=$this->pdo->prepare('SELECT id,status,to_email,subject,from_email,created_at FROM cooperation_mail_deliveries WHERE tenant_id=? AND agreement_id=? AND offer_id=? ORDER BY id DESC LIMIT 50');
        $s->execute([$data['tenant'],$data['agreement']['id'],$data['offer']['id']]); return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public static function input(array $input): array
    {
        $out=[];
        foreach (['to_email','cc_email','bcc_email','reply_to_email','subject','body'] as $key) {
            if (!is_string($input[$key]??'')) throw new InvalidArgumentException('Ungültige Formulareingabe.');
            $out[$key]=trim($input[$key]??'');
            if (strlen($out[$key])>($key==='body'?1000000:($key==='subject'?998:4000))) throw new InvalidArgumentException('Eingabe zu lang.');
            if ($key!=='body' && preg_match('/[\r\n\x00]/',$out[$key])) throw new InvalidArgumentException('Zeilenumbruch in Mailkopf nicht erlaubt.');
        }
        if (!filter_var($out['to_email'],FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Bitte eine gültige Empfängeradresse angeben.');
        if ($out['reply_to_email']!=='' && !filter_var($out['reply_to_email'],FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Antwortadresse ist ungültig.');
        foreach (['cc_email','bcc_email'] as $key) foreach (preg_split('/[,;]/',$out[$key]) as $email) {
            if (trim($email)!=='' && !filter_var(trim($email),FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('CC- oder BCC-Adresse ist ungültig.');
        }
        if ($out['subject']==='') throw new InvalidArgumentException('Bitte einen Betreff angeben.');
        if (trim(strip_tags(MailEditorService::plain($out['body'])))==='') throw new InvalidArgumentException('Bitte einen Nachrichtentext angeben.');
        $mailbox=filter_var($input['sender_mailbox_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if ($mailbox===false) throw new InvalidArgumentException('Ungültiger Absender.');
        $out['sender_mailbox_id']=$mailbox;
        return $out;
    }
    public function send(int $actor,int $offer,int $agreement,array $binding,array $input): string
    {
        if ($this->pdo->inTransaction()) throw new \LogicException('Dispatch owns its transactions.');
        if (!$this->ready()) throw new \RuntimeException('Die Migration für den Kooperationsversand fehlt.');
        $access=new CooperationMailAccess($this->pdo);
        $data=$access->load($actor,$offer,$agreement);
        $input=self::input($input);
        $key=$binding['request']??'';
        if (!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key)) throw new InvalidArgumentException('Ungültiger Versandbezug.');
        $payload=hash('sha256',json_encode([$actor,$offer,$agreement,$binding,$input],JSON_THROW_ON_ERROR));
        $previous=$this->previous($key,$payload,$data);
        if ($previous!==null) return $previous;
        $this->checkBinding($binding,$data);
        [$filename,$binary]=$this->pdf ? ($this->pdf)($data) : $this->pdf($data);
        if (!str_starts_with($binary,'%PDF-') || strlen($binary)>20*1024*1024) throw new \RuntimeException('Kooperations-PDF ist ungültig oder zu groß.');
        $body=$this->render ? ($this->render)($data,$input['body']) : CooperationMailTemplateService::html($this->pdo,$data,$input['body']);
        $subject=MailEditorService::plainWithMap($input['subject'],CooperationMailTemplateService::values($data));
        if (preg_match('/[\r\n\x00]/',$subject) || strlen($subject)>998) throw new InvalidArgumentException('Ungültiger Betreff nach Variablenauflösung.');
        $message=new MailMessage($input['to_email'],$subject,$body,'','',$input['reply_to_email'],$input['cc_email'],$input['bcc_email'],true,[['name'=>$filename,'mime'=>'application/pdf','content'=>$binary]],'pdf',$data['tenant']);
        $prepared=$this->sender ? ($this->sender)($data,$message,$input['sender_mailbox_id']) : (new CooperationMailSender($this->pdo))->prepare($data,$message,$input['sender_mailbox_id']);
        $message=$prepared['message'];
        $this->pdo->beginTransaction();
        try {
            $current=$access->load($actor,$offer,$agreement,true);
            $this->checkBinding($binding,$current);
            // The offer row serializes concurrent requests, including the same token.
            $previous=$this->previous($key,$payload,$current);
            if ($previous!==null) { $this->pdo->commit(); return $previous; }
            ($prepared['verify'])();
            $this->evidenceWrite('INSERT INTO cooperation_mail_deliveries (tenant_id,offer_id,agreement_id,actor_id,request_key,payload_hash,status,to_email,cc_email,bcc_email,reply_to_email,from_email,subject,body,filename,pdf_sha256,pdf_content,created_at) VALUES (?,?,?,?,?,?,\'sending\',?,?,?,?,?,?,?,?,?,?,NOW())',[$data['tenant'],$offer,$agreement,$actor,$key,$payload,$message->to,$message->cc,$message->bcc,$message->replyTo,$message->fromEmail,$message->subject,$message->body,$filename,hash('sha256',$binary),$binary]);
            $this->audit($data,'prepared',$key);
            $this->pdo->commit();
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
        $started=false;
        try {
            $this->checkBinding($binding,$access->load($actor,$offer,$agreement));
            ($prepared['verify'])();
            $started=true;
            if (!$prepared['transport']->send($message)) throw new \RuntimeException('Transportbestätigung fehlt.');
            // A confirmed transport cannot be rolled back. Keep 'sending' if recording fails.
            $this->complete($data,$key,'sent');
            return 'sent';
        } catch (Throwable $e) {
            error_log('Cooperation mail attempt '.$key.': '.get_class($e));
            $status=$started?'uncertain':'failed';
            try { $this->complete($data,$key,$status); } catch (Throwable) {}
            return $status;
        }
    }
    private function previous(string $key,string $payload,array $data): ?string
    {
        $s=$this->pdo->prepare('SELECT tenant_id,actor_id,agreement_id,payload_hash,status FROM cooperation_mail_deliveries WHERE request_key=?'.($this->pdo->inTransaction()?' FOR UPDATE':'')); $s->execute([$key]); $row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        if ((int)$row['tenant_id']!==$data['tenant']||(int)$row['actor_id']!==$data['actor']||(int)$row['agreement_id']!==(int)$data['agreement']['id']||!hash_equals($payload,$row['payload_hash'])) throw new PermissionConflict('Diese Versandanfrage wurde bereits mit anderem Inhalt verwendet. Bitte neu öffnen.');
        return $row['status'];
    }
    private function checkBinding(array $binding,array $data): void
    {
        if (($binding['tenant']??null)!==$data['tenant']||($binding['workspace']??null)!==$data['workspace']||!hash_equals($data['fingerprint'],(string)($binding['expected']??''))) throw new PermissionConflict('Kooperationsvereinbarung, Angebot oder Arbeitsmandant wurde geändert. Bitte neu öffnen; Ihre Eingaben bleiben erhalten.');
    }
    private function pdf(array $data): array
    {
        if (OfferReadMode::enabled()) {
            $r=(new TenantOfferCooperationPdf($this->pdo,dirname(__DIR__,2)))->create($data['actor'],$data['tenant'],(int)$data['agreement']['id']);
            return [$r['filename'],$r['binary']];
        }
        return CooperationPdfService::create($this->pdo,$data['agreement'],$data['actor']);
    }
    private function audit(array $data,string $event,string $key): void
    {
        $s=$this->pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES (?,?,?,?,?,NOW())');
        $s->execute([$data['actor'],'offer.cooperation.mail.'.$event,'offer',(string)$data['offer']['id'],json_encode(['tenant_id'=>$data['tenant'],'agreement_id'=>$data['agreement']['id'],'request_key'=>$key],JSON_THROW_ON_ERROR)]);
    }
    private function evidenceWrite(string $sql,array $parameters): void
    {
        // The immutable content stays only in this private ledger. The explicit audit
        // below participates in the same transaction and must succeed before dispatch.
        $write=function()use($sql,$parameters):void { $this->pdo->prepare($sql)->execute($parameters); };
        if ($this->pdo instanceof \App\Core\AuditedPDO) $this->pdo->withoutAudit($write);
        else $write();
    }
    private function complete(array $data,string $key,string $status): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->evidenceWrite('UPDATE cooperation_mail_deliveries SET status=?,completed_at=NOW() WHERE request_key=? AND status=\'sending\'',[$status,$key]);
            $this->audit($data,$status,$key); $this->pdo->commit();
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
    }
}
