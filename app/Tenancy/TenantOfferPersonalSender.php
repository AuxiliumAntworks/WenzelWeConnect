<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{MailAddressService,MailMessage,TenantMailConfiguration,SettingsReader};
use DomainException;
use InvalidArgumentException;
use PDO;

/** Personal sender preparation for offer delivery; never borrows a system OAuth account. */
final class TenantOfferPersonalSender
{
    public function __construct(private readonly PDO $pdo) {}

    /** Omission preserves older system-sender requests; an explicit invalid selection never does. */
    public static function mailboxId(array $input): ?int
    {
        if(!array_key_exists('sender_mailbox_id',$input))return null;
        $value=$input['sender_mailbox_id'];
        if((!is_int($value)&&!is_string($value))||!preg_match('/^[1-9][0-9]*$/D',(string)$value))throw new InvalidArgumentException('Ungültiges Microsoft-Absenderpostfach.');
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false)throw new InvalidArgumentException('Ungültiges Microsoft-Absenderpostfach.');
        return $id;
    }

    public static function payload(string $payload,?int $mailbox): string
    {
        return $mailbox===null?$payload:hash('sha256',json_encode(['payload'=>$payload,'sender_mailbox_id'=>$mailbox],JSON_THROW_ON_ERROR));
    }

    /** The token was obtained before this transaction. Recheck the live grant with row locks. */
    public function prepare(int $actor,int $tenant,MailMessage $input,array $tokenSender): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Absenderbindung benötigt die Versandtransaktion.');
        $current=(new TenantM365SenderAccess($this->pdo))->requireSender($actor,$tenant,(int)$tokenSender['id'],true);
        if(!hash_equals(TenantM365SenderAccess::identity($tokenSender),TenantM365SenderAccess::identity($current)))throw new PermissionConflict('Microsoft-Absender wurde inzwischen geändert. Bitte neu auswählen.');
        if(!is_string($tokenSender['access_token']??null)||$tokenSender['access_token']==='')throw new DomainException('Microsoft-Zugriffstoken des ausgewählten Absenders fehlt.');
        $profile=$this->profile($tenant,true);
        $email=(string)$current['mailbox_address'];$name=trim((string)$current['display_name'])?:$email;
        $reply=$input->replyTo;
        if($reply==='')$reply=MailAddressService::validOrEmpty((string)($current['reply_to_address']??''));
        if($reply==='')$reply=$this->replyDefault($actor,$tenant,$profile);
        $message=new MailMessage($input->to,$input->subject,$input->body,$email,$name,$reply,$input->cc,
            MailAddressService::merge($input->bcc,$profile['archive_bcc']),$input->html,$input->attachments,$input->format,$tenant);
        $current['access_token']=$tokenSender['access_token'];
        return ['message'=>$message,'graph_sender'=>$current,'sender_evidence'=>[
            'mailbox_id'=>(int)$current['id'],'connection_id'=>(int)$current['connection_id'],
            'identity_hash'=>TenantM365SenderAccess::identity($current),'from_email'=>$email,'reply_to'=>$reply,
        ]];
    }

    public function token(int $actor,int $tenant,int $mailbox): array
    {
        $this->profile($tenant,false);
        return (new TenantM365SenderAccess($this->pdo))->withToken($actor,$tenant,$mailbox);
    }

    private function profile(int $tenant,bool $lock): array
    {
        (new TenantMailRelease($this->pdo))->requireEnabled($tenant,$lock);
        $s=$this->pdo->prepare('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=?'.($lock?' FOR UPDATE':''));$s->execute([$tenant]);$raw=$s->fetchColumn();
        if($raw===false)throw new DomainException('Mailversand dieses Mandanten ist nicht eingerichtet.');
        $profile=TenantMailCatalog::validate(json_decode($raw,true,512,JSON_THROW_ON_ERROR));
        if($profile['transport']==='disabled')throw new DomainException('Mailversand ist für diesen Mandanten deaktiviert.');
        return $profile;
    }

    private function replyDefault(int $actor,int $tenant,array $profile): string
    {
        // Preserve the existing reply policy, with global legacy values confined to their owner.
        $fixed=$profile['reply_to_email'];
        if(TenantMailConfiguration::active($this->pdo))$mode=TenantMailConfiguration::read($this->pdo,'offer_mail_reply_to_mode','user',$tenant);
        else {
            $s=$this->pdo->prepare("SELECT t.id FROM app_tenants t JOIN tenant_operation_primary p ON p.tenant_id=t.id AND p.id=1 WHERE t.id=? AND t.code='wenzel'");$s->execute([$tenant]);
            $legacy=(bool)$s->fetchColumn();
            $mode=$legacy?SettingsReader::offer($this->pdo,'offer_mail_reply_to_mode','user'):'user';
            if($legacy)$fixed=SettingsReader::offer($this->pdo,'offer_mail_reply_to_email','');
        }
        if($mode==='empty')return '';
        if($mode==='fixed')return MailAddressService::validOrEmpty($fixed);
        $s=$this->pdo->prepare('SELECT email,reply_to_email FROM users WHERE id=?');$s->execute([$actor]);$user=$s->fetch(PDO::FETCH_ASSOC);
        return MailAddressService::validOrEmpty((string)($user['reply_to_email']??''))?:MailAddressService::validOrEmpty((string)($user['email']??''));
    }
}
