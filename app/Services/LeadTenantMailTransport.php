<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Env;
use App\Tenancy\{LeadRecordAccess,TenantM365SenderAccess,TenantMailCatalog,TenantMailDelivery,TenantMailRelease};
use Closure;
use PDO;
use RuntimeException;

/** Envelope adapter for the existing content/MIME pipeline; never encloses delivery in a DB transaction. */
final class LeadTenantMailTransport implements MailTransport
{
    private ?array $sender;
    private array $initial;

    /** The optional factory lets isolated tests supply a memory-only transport. */
    public function __construct(
        private readonly PDO $pdo,private readonly LeadRecordAccess $access,private readonly int $leadId,
        int $mailbox,private readonly array $user,private readonly bool $archive,
        private readonly ?Closure $transportFactory=null,
    ) {
        if($pdo->inTransaction())throw new \LogicException('Lead-Mailversand darf keine Datenbanktransaktion offen halten.');
        if(!$transportFactory&&Env::get('APP_ENV')==='local')throw new RuntimeException('Externer Mailversand bleibt in der lokalen Testinstallation gesperrt.');
        LeadMailWriteScope::authorize($pdo,$leadId,$access);
        $selected=LeadMailSenderService::forAccess($pdo,$access,$mailbox);
        $this->sender=$selected;
        if($selected)$this->sender['access_token']=M365ConnectionTokenService::pinned($pdo,$access->actor,(int)$selected['connection_id'],
            (string)$selected['microsoft_tenant_id'],(string)$selected['microsoft_user_id']);
        $this->initial=$this->prepare(new MailMessage('','','','','',''));
        if($this->sender)LeadMailSenderService::remember($pdo,$access,(int)$this->sender['id']);
    }

    public function context(): array
    {
        $m=$this->initial['message'];
        return [$m->fromEmail,$m->fromName,$m->replyTo,$this->sender,$this];
    }

    public function send(MailMessage $message): bool
    {
        if($this->pdo->inTransaction())throw new \LogicException('Lead-Mailversand darf keine Datenbanktransaktion offen halten.');
        $prepared=$this->prepare($message);
        $initial=$this->initial['message'];$current=$prepared['message'];
        // Do not silently change the reviewed/logged identity during token or content preparation.
        if([$initial->fromEmail,$initial->fromName,$initial->replyTo]!==[$current->fromEmail,$current->fromName,$current->replyTo])
            throw new RuntimeException('Der Mailabsender wurde inzwischen geändert. Bitte den Entwurf erneut öffnen.');
        $transport=$this->transportFactory ? ($this->transportFactory)($prepared) : TenantMailDelivery::transport($prepared);
        if(!$transport instanceof MailTransport)throw new \LogicException('Ungültiger Mailtransport.');
        LeadMailWriteScope::authorize($this->pdo,$this->leadId,$this->access);
        (new TenantMailRelease($this->pdo))->requireEnabled($this->access->tenant);
        if($this->sender)$this->currentSender();
        return $transport->send($current);
    }

    private function currentSender(): array
    {
        $current=(new TenantM365SenderAccess($this->pdo))->requireSender($this->access->actor,$this->access->tenant,(int)$this->sender['id']);
        if(!hash_equals(TenantM365SenderAccess::identity($this->sender),TenantM365SenderAccess::identity($current)))
            throw new RuntimeException('Das Microsoft-Absenderpostfach wurde inzwischen geändert.');
        $current['access_token']=$this->sender['access_token'];return $current;
    }

    private function prepare(MailMessage $input): array
    {
        $tenant=$this->access->tenant;
        (new TenantMailRelease($this->pdo))->requireEnabled($tenant);
        $s=$this->pdo->prepare('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=?');$s->execute([$tenant]);$raw=$s->fetchColumn();
        if($raw===false)throw new RuntimeException('Mailversand dieses Mandanten ist nicht eingerichtet.');
        $profile=TenantMailCatalog::validate(json_decode($raw,true,512,JSON_THROW_ON_ERROR));
        if($profile['transport']==='disabled')throw new RuntimeException('Mailversand ist für diesen Mandanten deaktiviert.');
        $reply=$this->replyTo($profile);
        $input=new MailMessage($input->to,$input->subject,$input->body,$input->fromEmail,$input->fromName,$reply,$input->cc,$input->bcc,$input->html,$input->attachments,$input->format,$tenant);
        if($this->sender){
            $sender=$this->currentSender();
            $email=(string)$sender['mailbox_address'];$name=MailHeaderSanitizer::sanitize(trim((string)$sender['display_name'])?:$email);
            $reply=MailAddressService::validOrEmpty((string)($sender['reply_to_address']??''))?:$reply;
            $message=new MailMessage($input->to,$input->subject,$input->body,$email,$name,$reply,$input->cc,
                $this->archive?MailAddressService::merge($input->bcc,$profile['archive_bcc']):$input->bcc,
                $input->html,$input->attachments,$input->format,$tenant);
            return ['message'=>$message,'transport'=>'microsoft_graph_system','graph_sender'=>$sender];
        }
        $prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$input,true);
        $m=$prepared['message'];
        $prepared['message']=new MailMessage($m->to,$m->subject,$m->body,$m->fromEmail,$m->fromName,$m->replyTo,$m->cc,
            $this->archive?MailAddressService::merge($input->bcc,$profile['archive_bcc']):$input->bcc,
            $m->html,$m->attachments,$m->format,$tenant);
        return $prepared;
    }

    private function replyTo(array $profile): string
    {
        $tenant=$this->access->tenant;
        if(TenantMailConfiguration::active($this->pdo))$mode=TenantMailConfiguration::read($this->pdo,'offer_mail_reply_to_mode','user',$tenant);
        else {
            // Global policy is valid only for the explicit historic owner during staged rollout.
            $legacy=TenantMailTemplateStore::legacyTenantId($this->pdo)===$tenant;
            $mode=$legacy?SettingsReader::offer($this->pdo,'offer_mail_reply_to_mode','user'):'user';
            if($legacy)$profile['reply_to_email']=SettingsReader::offer($this->pdo,'offer_mail_reply_to_email','');
        }
        if($mode==='empty')return '';
        if($mode==='fixed')return MailAddressService::validOrEmpty($profile['reply_to_email']);
        return MailAddressService::validOrEmpty((string)($this->user['reply_to_email']??''))?:MailAddressService::validOrEmpty((string)($this->user['email']??''));
    }
}
