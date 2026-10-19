<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;
use App\Tenancy\{TenantM365SenderAccess,TenantMailDelivery,TenantMailRelease};
use PDO;
use DomainException;

/** Reuses the tenant sender grant, preference and existing MIME/transport implementations. */
final class CooperationMailSender
{
    public function __construct(private readonly PDO $pdo) {}
    public function options(array $data): array
    {
        return (new TenantM365SenderAccess($this->pdo))->options($data['actor'],$data['tenant']);
    }
    public function selection(array $data,array $options): ?array
    {
        return TenantSenderPreference::select($this->pdo,$data['tenant'],$options,M365SelectionService::preferences($this->pdo,$data['actor']));
    }
    public function prepare(array $data,MailMessage $message,int $mailbox): array
    {
        if (Env::get('APP_ENV')==='local') throw new DomainException('Externer Versand ist in der lokalen Testinstallation gesperrt.');
        $pdo=$this->pdo; $tenant=$data['tenant']; $actor=$data['actor'];
        return TenantMailTemplateStore::within($pdo,$tenant,function()use($pdo,$tenant,$actor,$data,$message,$mailbox):array {
            $sender=$mailbox>0?(new TenantM365SenderAccess($pdo))->withToken($actor,$tenant,$mailbox):null;
            [$body,$html]=SystemMailTemplateService::prepare($message->subject,$message->body,true);
            $input=new MailMessage($message->to,$message->subject,$body,'','',$message->replyTo,$message->cc,$message->bcc,$html,$message->attachments,'pdf',$tenant);
            $scoped=TenantMailConfiguration::active($pdo) || \App\Tenancy\OfferReadMode::enabled();
            $profileFingerprint=$scoped?$this->profileFingerprint($tenant):null;
            if ($scoped && $sender) {
                (new TenantMailRelease($pdo))->requireEnabled($tenant);
                $q=$pdo->prepare('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=?'); $q->execute([$tenant]);
                $raw=$q->fetchColumn();
                if ($raw===false) throw new DomainException('Mailprofil des Mandanten fehlt.');
                $profile=\App\Tenancy\TenantMailCatalog::validate(json_decode($raw,true,512,JSON_THROW_ON_ERROR));
                if ($profile['transport']==='disabled') throw new DomainException('Mailversand des Mandanten ist deaktiviert.');
                $m=new MailMessage($input->to,$input->subject,$input->body,'','',$input->replyTo,$input->cc,MailAddressService::merge($input->bcc,$profile['archive_bcc']),$input->html,$input->attachments,'pdf',$tenant);
                $prepared=['message'=>$m];
            } elseif ($scoped) {
                $prepared=TenantMailDelivery::prepare($pdo,$tenant,$input,true);
                $m=$prepared['message'];
            } else {
                if ($tenant!==TenantMailTemplateStore::legacyTenantId($pdo)) throw new DomainException('Versandmandant nicht freigegeben.');
                [$email,$name,$reply]=MailSenderService::context($data['user']);
                $m=new MailMessage($input->to,$input->subject,$input->body,$email,$name,$input->replyTo,$input->cc,
                    MailAddressService::merge($input->bcc,SettingsReader::offer($pdo,'offer_mail_archive_bcc','')),$input->html,$input->attachments,'pdf',$tenant);
                $prepared=['message'=>$m];
            }
            if ($sender) {
                $m=new MailMessage($m->to,$m->subject,$m->body,$sender['mailbox_address'],trim($sender['display_name'])?:$sender['mailbox_address'],
                    $m->replyTo,$m->cc,$m->bcc,$m->html,$m->attachments,'pdf',$tenant);
                $transport=new GraphMailTransport($sender);
            } else {
                $transport=$scoped?TenantMailDelivery::transport($prepared):MailTransportFactory::create(SettingsReader::offer($pdo,'offer_mail_transport','php_mail'));
            }
            return ['message'=>$m,'transport'=>$transport,'verify'=>function()use($pdo,$tenant,$actor,$sender,$scoped,$profileFingerprint):void {
                if ($scoped!==(TenantMailConfiguration::active($pdo) || \App\Tenancy\OfferReadMode::enabled())) throw new DomainException('Die Mailkonfiguration wurde inzwischen umgestellt. Bitte neu öffnen.');
                if ($scoped) {
                    (new TenantMailRelease($pdo))->requireEnabled($tenant,$pdo->inTransaction());
                    if (!hash_equals($profileFingerprint,$this->profileFingerprint($tenant,$pdo->inTransaction()))) throw new DomainException('Das Mailprofil wurde inzwischen geändert. Bitte neu öffnen.');
                }
                if ($sender) {
                    $current=(new TenantM365SenderAccess($pdo))->requireSender($actor,$tenant,(int)$sender['id'],$pdo->inTransaction());
                    if (!hash_equals(TenantM365SenderAccess::identity($sender),TenantM365SenderAccess::identity($current))) throw new DomainException('Absender wurde inzwischen geändert.');
                }
            }];
        });
    }
    private function profileFingerprint(int $tenant,bool $lock=false): string
    {
        $s=$this->pdo->prepare('SELECT values_json,smtp_password_encrypted FROM tenant_mail_settings WHERE tenant_id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Mailprofil des Mandanten fehlt.');
        return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
    }

}
