<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Services\{MailMessage,MailAddressService,TenantMailConfiguration,GraphMailTransport};
use DomainException;
use PDO;
use Throwable;

/** Explicitly owned presentation identity, signature and transport. No legacy defaults. */
final class TenantNewsletterMail
{
    public function __construct(private readonly NewsletterTenantScope $scope) {}
    private function profile():array
    {
        $s=$this->scope->pdo->prepare('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=?');$s->execute([$this->scope->tenant]);$raw=$s->fetchColumn();
        return $raw?json_decode($raw,true,512,JSON_THROW_ON_ERROR):TenantMailCatalog::defaults();
    }
    public function identity(array $campaign):array
    {
        $this->scope->guard();$profile=$this->profile();
        $snapshot=json_decode((string)($campaign['sender_snapshot_json']??''),true);
        if(is_array($snapshot) && (int)($snapshot['tenant_id']??0)===$this->scope->tenant)return $snapshot;
        $values=TenantMailConfiguration::set($this->scope->pdo,$this->scope->tenant)['values'];
        $email=(string)$profile['from_email'];$name=(string)$profile['from_name'];$mailbox=null;
        $mode=(string)($campaign['sender_mode']??'weconnect');
        if($mode==='contact')throw new DomainException('Absender nicht verfügbar.');
        if($mode==='user'){
            if((int)($campaign['sender_user_id']??$this->scope->actor)!==$this->scope->actor)throw new DomainException('Persönliches Absenderpostfach nicht verfügbar.');
            $mailbox=(new TenantM365SenderAccess($this->scope->pdo))->options($this->scope->actor,$this->scope->tenant)[0]??null;
            if(!$mailbox)throw new DomainException('Kein freigegebenes persönliches Microsoft-Absenderpostfach vorhanden.');
            $email=$mailbox['mailbox_address'];$name=trim((string)$mailbox['display_name'])?:$email;
        }
        $signature=(string)($values['offer_mail_signature_text']??'');
        $variables=['name'=>$name,'email'=>$email,'phone'=>'','mobile'=>'','position'=>'','office'=>'','company'=>$profile['from_name'],'website'=>'','url'=>'','logo_url'=>(string)($values['offer_mail_signature_logo_url']??''),'extra'=>'','photo_url'=>''];
        $replacements=[];foreach($variables as $key=>$value)$replacements['{'.$key.'}']=htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html=strtr($signature,$replacements);$variables['signature_html']=$html;
        return ['tenant_id'=>$this->scope->tenant,'mailbox_id'=>$mailbox?(int)$mailbox['id']:null,'mailbox_identity'=>$mailbox?TenantM365SenderAccess::identity($mailbox):null,'name'=>$name,'email'=>$email,'phone'=>'','signature'=>$signature,'signature_html'=>$html,'signature_values'=>$variables,'mail_from_email'=>$email,'mail_from_name'=>$name,'mail_reply_to'=>$mailbox['reply_to_address']??$profile['reply_to_email']];
    }
    public function options(int $actor):array
    {
        if($actor!==$this->scope->actor)throw new DomainException('Ungültiger Absenderbezug.');
        $system=$this->identity(['sender_mode'=>'weconnect']);
        $user=['id'=>$actor,'name'=>'Angemeldeter Benutzer','email'=>'','phone'=>'','mobile'=>'','signature_text'=>''];
        try{$identity=$this->identity(['sender_mode'=>'user','sender_user_id'=>$actor]);$user=array_merge($user,$identity,['signature_text'=>$identity['signature']]);}catch(DomainException){}
        return ['senderUser'=>$user,'senderContacts'=>[],'weconnectSender'=>$system,'tenantSender'=>true,'personalSenderAvailable'=>$user['email']!==''];
    }
    public function send(array $campaign,MailMessage $message):void
    {
        if(Env::get('APP_ENV')==='local')throw new DomainException('Externer Mailversand bleibt lokal gesperrt.');
        $this->scope->assertCampaign($campaign);
        $identity=$this->identity($campaign);$mailbox=(int)($identity['mailbox_id']??0);$access=new TenantM365SenderAccess($this->scope->pdo);
        // Token refresh must finish before locks. Never substitute another mailbox.
        $token=$mailbox>0?$access->withToken($this->scope->actor,$this->scope->tenant,$mailbox):null;
        $profileQuery=$this->scope->pdo->prepare('SELECT values_json,smtp_password_encrypted FROM tenant_mail_settings WHERE tenant_id=?');$profileQuery->execute([$this->scope->tenant]);$profileBefore=$profileQuery->fetch(PDO::FETCH_ASSOC);
        $prepared=$mailbox>0?null:TenantMailDelivery::prepare($this->scope->pdo,$this->scope->tenant,$message,true);
        $pdo=$this->scope->pdo;$pdo->beginTransaction();
        try{
            $this->scope->guard(true);$this->scope->assertCampaign($campaign);
            (new TenantMailRelease($pdo))->requireEnabled($this->scope->tenant,true);
            $profileQuery=$pdo->prepare('SELECT values_json,smtp_password_encrypted FROM tenant_mail_settings WHERE tenant_id=? FOR UPDATE');$profileQuery->execute([$this->scope->tenant]);
            if($profileQuery->fetch(PDO::FETCH_ASSOC)!==$profileBefore)throw new DomainException('Maileinstellungen wurden inzwischen geändert.');
            if($token){
                $current=$access->requireSender($this->scope->actor,$this->scope->tenant,$mailbox,true);
                if(!hash_equals((string)$identity['mailbox_identity'],TenantM365SenderAccess::identity($current))||!hash_equals(TenantM365SenderAccess::identity($token),TenantM365SenderAccess::identity($current)))throw new DomainException('Persönlicher Absender wurde geändert.');
                $profile=$this->profile();if($profile['transport']==='disabled')throw new DomainException('Mailversand ist deaktiviert.');
                $reply=$message->replyTo?:($current['reply_to_address']?:$profile['reply_to_email']);
                $out=new MailMessage($message->to,$message->subject,$message->body,$current['mailbox_address'],$current['display_name'],$reply,$message->cc,MailAddressService::merge($message->bcc,$profile['archive_bcc']),$message->html,$message->attachments,$message->format,$this->scope->tenant);
                $transport=new GraphMailTransport($token);
            }else{
                $prepared=TenantMailDelivery::prepare($pdo,$this->scope->tenant,$message,true);$out=$prepared['message'];$transport=TenantMailDelivery::transport($prepared);
            }
            if(trim((string)($campaign['sender_name']??''))!=='')$out=new MailMessage($out->to,$out->subject,$out->body,$out->fromEmail,trim($campaign['sender_name']),$out->replyTo,$out->cc,$out->bcc,$out->html,$out->attachments,$out->format,$out->tenantId);
            if(!$transport->send($out))throw new DomainException('Die E-Mail konnte nicht an den Mailserver übergeben werden.');
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public function status(MailMessage $message):bool
    {
        $this->scope->guard();
        return TenantMailDelivery::send($this->scope->pdo,$this->scope->tenant,$message);
    }
    public function url(string $path):string
    {
        $s=$this->scope->pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$s->execute([$this->scope->tenant]);
        return rtrim(TenantDomain::baseUrl((string)$s->fetchColumn(),$this->scope->pdo),'/').'/'.ltrim($path,'/');
    }
}
