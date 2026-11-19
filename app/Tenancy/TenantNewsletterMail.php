<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Services\{MailMessage,MailAddressService,TenantMailConfiguration,GraphMailTransport,LeadTenantSignature,M365ConnectionTokenService,MailTransport};
use DomainException;
use PDO;
use Throwable;

/** Explicitly owned presentation identity, signature and transport. No legacy defaults. */
final class TenantNewsletterMail
{
    public function __construct(private readonly NewsletterTenantScope $scope,private readonly ?\Closure $transportFactory=null) {}
    private function profile():array
    {
        $s=$this->scope->pdo->prepare('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=?');$s->execute([$this->scope->tenant]);$raw=$s->fetchColumn();
        return $raw?json_decode($raw,true,512,JSON_THROW_ON_ERROR):TenantMailCatalog::defaults();
    }
    public function identity(array $campaign):array
    {
        $this->scope->guard();$profile=$this->profile();
        $mode=(string)($campaign['sender_mode']??'weconnect');
        $snapshot=json_decode((string)($campaign['sender_snapshot_json']??''),true);
        if(is_array($snapshot) && (int)($snapshot['tenant_id']??0)===$this->scope->tenant){
            if($mode==='contact' && !empty($snapshot['mailbox_id']))throw new DomainException('Eine Ansprechpartner-Signatur darf kein persönliches Microsoft-Postfach verwenden.');
            return $snapshot;
        }
        $signature=new LeadTenantSignature($this->scope->pdo,$this->scope->tenant);
        $email=(string)$profile['from_email'];$fromName=(string)$profile['from_name'];$reply=(string)$profile['reply_to_email'];$mailbox=null;
        if($mode==='user'){
            if((int)($campaign['sender_user_id']??$this->scope->actor)!==$this->scope->actor)throw new DomainException('Persönliches Absenderpostfach nicht verfügbar.');
            // Nutzerauftrag 18.11.2026: an explicitly chosen mailbox must stay available; otherwise the first allowed one.
            $chosen=(int)($campaign['sender_mailbox_id']??0);
            $access=new TenantM365SenderAccess($this->scope->pdo);
            $mailbox=$chosen>0?$access->requireSender($this->scope->actor,$this->scope->tenant,$chosen):($access->options($this->scope->actor,$this->scope->tenant)[0]??null);
            if(!$mailbox)throw new DomainException('Kein freigegebenes persönliches Microsoft-Absenderpostfach vorhanden.');
            $email=$mailbox['mailbox_address'];$fromName=trim((string)$mailbox['display_name'])?:$email;
            $variables=$signature->user($this->scope->actor);
            $reply=MailAddressService::validOrEmpty((string)($mailbox['reply_to_address']??''))?:MailAddressService::validOrEmpty((string)$variables['email']);
        }elseif($mode==='contact'){
            $contact=$signature->contact((int)($campaign['sender_contact_id']??0));
            $variables=$signature->contactValues($contact);
            $reply=MailAddressService::validOrEmpty((string)$contact['email']);
            if($reply==='')throw new DomainException('Der Ansprechpartner hat keine gültige Antwortadresse.');
        }elseif($mode==='weconnect'){
            $variables=$signature->company(['name'=>$fromName,'email'=>$email,'phone'=>'','mobile'=>'','position'=>'','office'=>'','extra'=>'','photo_url'=>'']);
        }else throw new DomainException('Absender nicht verfügbar.');
        if($mode==='weconnect'){
            $template=(string)(TenantMailConfiguration::set($this->scope->pdo,$this->scope->tenant)['values']['offer_mail_signature_text']??'');
            $replace=[];foreach($variables as $key=>$value)$replace['{'.$key.'}']=htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            $html=strtr($template,$replace);
        }else $html=$signature->html($variables);
        $variables['signature_html']=$html;
        $plain=\App\Views\UserSignatureRenderer::plain($variables);
        return ['tenant_id'=>$this->scope->tenant,'sender_mode'=>$mode,'mailbox_id'=>$mailbox?(int)$mailbox['id']:null,
            'mailbox_identity'=>$mailbox?TenantM365SenderAccess::identity($mailbox):null,
            'name'=>$variables['name'],'email'=>$variables['email'],'phone'=>$variables['mobile']?:$variables['phone'],
            'signature'=>$plain,'signature_html'=>$html,'signature_values'=>$variables,
            'mail_from_email'=>$email,'mail_from_name'=>$fromName,'mail_reply_to'=>$reply];
    }
    public function options(int $actor):array
    {
        if($actor!==$this->scope->actor)throw new DomainException('Ungültiger Absenderbezug.');
        $system=$this->identity(['sender_mode'=>'weconnect']);
        $user=['id'=>$actor,'name'=>'Angemeldeter Benutzer','email'=>'','phone'=>'','mobile'=>'','signature_text'=>''];
        try{$identity=$this->identity(['sender_mode'=>'user','sender_user_id'=>$actor]);$user=array_merge($user,$identity,['signature_text'=>$identity['signature']]);}catch(DomainException){}
        $signature=new LeadTenantSignature($this->scope->pdo,$this->scope->tenant);
        $contacts=\App\Core\DatabaseSchema::cachedTableExists($this->scope->pdo,'wenzel_contacts')?$this->scope->pdo->query('SELECT id,name,role_title,email,phone,mobile,signature_text FROM wenzel_contacts wc WHERE is_active=1'.TenantContactScope::optionPredicate($this->scope->pdo,$this->scope->tenant).' ORDER BY sort_order,name,id')->fetchAll(PDO::FETCH_ASSOC):[];
        foreach($contacts as &$contact){$contact['signature_values']=$signature->contactValues($contact);$contact['signature_html']=$signature->html($contact['signature_values']);$contact['signature_values']['signature_html']=$contact['signature_html'];}unset($contact);
        try{$mailboxes=$this->mailboxes($actor);}catch(DomainException){$mailboxes=[];}
        $choices=array_map(static fn(array $m):array=>['id'=>(int)$m['id'],'address'=>(string)$m['mailbox_address'],'name'=>trim((string)($m['display_name']??''))?:(string)$m['mailbox_address'],'shared'=>(string)($m['mailbox_type']??'personal')==='shared'],$mailboxes);
        return ['senderUser'=>$user,'senderContacts'=>$contacts,'weconnectSender'=>$system,'tenantSender'=>true,'personalSenderAvailable'=>$user['email']!=='',
            'senderMailboxes'=>$choices,'senderMailboxAuto'=>(int)($mailboxes[0]['id']??0)];
    }
    /** Send-capable own mailboxes of the actor that the tenant has released (TenantM365SenderAccess). */
    public function mailboxes(int $actor):array
    {
        if($actor!==$this->scope->actor)throw new DomainException('Ungültiger Absenderbezug.');
        return (new TenantM365SenderAccess($this->scope->pdo))->options($actor,$this->scope->tenant);
    }
    private function authorizeDelivery(array $campaign): void
    {
        $this->scope->guard();$this->scope->assertCampaign($campaign);
        if(!LeadTenantMode::enabled())return;
        $policy=new \App\Services\LeadNewsletterContext($this->scope->pdo);
        $access=$policy->authorize($campaign,$this->scope->actor);
        if(!$access)return;
        if($access->tenant!==$this->scope->tenant || !$access->allowed(true))throw new DomainException('Leadversand nicht verfügbar.');
        if((int)($campaign['system_lead_id']??0)>0)\App\Services\LeadMailWriteScope::authorize($this->scope->pdo,(int)$campaign['system_lead_id'],$access);
    }

    public function send(array $campaign,MailMessage $message,bool $archive=true):void
    {
        $pdo=$this->scope->pdo;
        if($pdo->inTransaction())throw new \LogicException('Newsletter-Versand darf keine Datenbanktransaktion offen halten.');
        if(!$this->transportFactory && Env::get('APP_ENV')==='local')throw new DomainException('Externer Mailversand bleibt lokal gesperrt.');
        $this->authorizeDelivery($campaign);
        [$body,$html]=\App\Services\TenantMailTemplateStore::within($pdo,$this->scope->tenant,
            fn()=>\App\Services\SystemMailTemplateService::prepare($message->subject,$message->body,$message->html));
        $attachments=$message->attachments;
        if($html && $message->format==='attachments'){
            [$body,$inline]=\App\Services\MailMimeBuilder::extractInlineImages($body);
            $attachments=array_merge($attachments,$inline);
        }
        $message=new MailMessage($message->to,$message->subject,$body,$message->fromEmail,$message->fromName,$message->replyTo,$message->cc,$message->bcc,$html,$attachments,$message->format,$this->scope->tenant);
        $identity=$this->identity($campaign);$mailbox=(int)($identity['mailbox_id']??0);$access=new TenantM365SenderAccess($pdo);
        $profileQuery=$pdo->prepare('SELECT values_json,smtp_password_encrypted FROM tenant_mail_settings WHERE tenant_id=?');$profileQuery->execute([$this->scope->tenant]);$profileBefore=$profileQuery->fetch(PDO::FETCH_ASSOC);
        $sender=null;
        if($mailbox>0){
            $sender=$access->requireSender($this->scope->actor,$this->scope->tenant,$mailbox);
            if(!hash_equals((string)$identity['mailbox_identity'],TenantM365SenderAccess::identity($sender)))throw new DomainException('Persönlicher Absender wurde geändert.');
            $sender['access_token']=M365ConnectionTokenService::pinned($pdo,$this->scope->actor,(int)$sender['connection_id'],(string)$sender['microsoft_tenant_id'],(string)$sender['microsoft_user_id']);
        }
        $profile=$this->profile();
        if($profile['transport']==='disabled')throw new DomainException('Mailversand ist deaktiviert.');
        $reply=$message->replyTo?:$identity['mail_reply_to'];
        $input=new MailMessage($message->to,$message->subject,$message->body,'','',$reply,$message->cc,$message->bcc,$message->html,$message->attachments,$message->format,$this->scope->tenant);
        if($sender){
            $out=new MailMessage($input->to,$input->subject,$input->body,$sender['mailbox_address'],$sender['display_name'],$reply,$input->cc,$archive?MailAddressService::merge($input->bcc,$profile['archive_bcc']):$input->bcc,$input->html,$input->attachments,$input->format,$this->scope->tenant);
            $prepared=['message'=>$out,'transport'=>'microsoft_graph_system','graph_sender'=>$sender];
        }else $prepared=TenantMailDelivery::prepare($pdo,$this->scope->tenant,$input,true);
        $out=$prepared['message'];
        if(!$archive)$out=new MailMessage($out->to,$out->subject,$out->body,$out->fromEmail,$out->fromName,$out->replyTo,$out->cc,$input->bcc,$out->html,$out->attachments,$out->format,$out->tenantId);
        if(trim((string)($campaign['sender_name']??''))!=='')$out=new MailMessage($out->to,$out->subject,$out->body,$out->fromEmail,trim($campaign['sender_name']),$out->replyTo,$out->cc,$out->bcc,$out->html,$out->attachments,$out->format,$out->tenantId);
        $transport=$this->transportFactory?($this->transportFactory)($prepared):TenantMailDelivery::transport($prepared);
        if(!$transport instanceof MailTransport)throw new \LogicException('Ungültiger Mailtransport.');
        // Token/transport preparation is over. Recheck live access without holding locks across delivery.
        $this->authorizeDelivery($campaign);
        (new TenantMailRelease($pdo))->requireEnabled($this->scope->tenant);
        $profileQuery->execute([$this->scope->tenant]);
        if($profileQuery->fetch(PDO::FETCH_ASSOC)!==$profileBefore)throw new DomainException('Maileinstellungen wurden inzwischen geändert.');
        if($sender){
            $current=$access->requireSender($this->scope->actor,$this->scope->tenant,$mailbox);
            if(!hash_equals(TenantM365SenderAccess::identity($sender),TenantM365SenderAccess::identity($current)))throw new DomainException('Persönlicher Absender wurde geändert.');
        }
        if(($campaign['sender_mode']??'')==='contact')(new LeadTenantSignature($pdo,$this->scope->tenant))->contact((int)($campaign['sender_contact_id']??0));
        if(!$transport->send($out))throw new DomainException('Die E-Mail konnte nicht an den Mailserver übergeben werden.');
    }
    public function status(MailMessage $message,array $campaign):bool
    {
        // Completion belongs to the same campaign, but always uses its tenant's system sender.
        $campaign['sender_mode']='weconnect';
        $campaign['sender_snapshot_json']=null;
        $campaign['sender_name']='';
        $this->send($campaign,$message);
        return true;
    }
    public function url(string $path):string
    {
        $s=$this->scope->pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$s->execute([$this->scope->tenant]);
        return rtrim(TenantDomain::baseUrl((string)$s->fetchColumn(),$this->scope->pdo),'/').'/'.ltrim($path,'/');
    }
}
