<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;
use App\Services\{MailMessage,MailTransport,SmtpMailTransport,PhpMailTransport};
use PDO;
use RuntimeException;
/** Explicit tenant transport; no global settings, OAuth account or template fallback. */
final class TenantMailDelivery
{
    public static function prepare(PDO $pdo,int $tenant,MailMessage $input,bool $preserveReplyTo=false):array
    {
        (new TenantMailRelease($pdo))->requireEnabled($tenant);
        $s=$pdo->prepare('SELECT m.values_json,m.smtp_password_encrypted FROM tenant_mail_settings m WHERE m.tenant_id=?');$s->execute([$tenant]);$r=$s->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new RuntimeException('Mailversand für diesen Mandanten ist nicht eingerichtet oder nicht freigeschaltet.');
        $v=TenantMailCatalog::validate(json_decode($r['values_json'],true,512,JSON_THROW_ON_ERROR));
        if($v['transport']==='disabled')throw new RuntimeException('Mailversand ist für diesen Mandanten deaktiviert.');
        $sender=$v['transport']==='microsoft_graph_system'?(new TenantM365Connection($pdo))->sender($tenant):null;
        $password=$r['smtp_password_encrypted']===null?'':TenantMailSecret::decrypt($tenant,$r['smtp_password_encrypted']);
        if($v['transport']==='smtp'&&$v['smtp_username']!==''&&$password==='')throw new RuntimeException('SMTP-Kennwort des Mandanten fehlt.');
        $settings=['host'=>$v['smtp_host'],'port'=>(int)$v['smtp_port'],'encryption'=>$v['smtp_encryption'],'username'=>$v['smtp_username'],'password'=>$password,'helo'=>$v['smtp_helo'],'timeout'=>(int)$v['smtp_timeout']];
        $bcc=implode(', ',array_filter([$input->bcc,$v['archive_bcc']]));
        $message=new MailMessage($input->to,$input->subject,$input->body,$v['from_email'],$v['from_name'],($preserveReplyTo?$input->replyTo:$v['reply_to_email']),$input->cc,$bcc,$input->html,$input->attachments,$input->format,$tenant);
        return ['message'=>$message,'transport'=>$v['transport'],'smtp'=>$settings,'graph_sender'=>$sender];
    }
    /** Select only the explicitly prepared tenant transport; never fall back to global mail. */
    public static function transport(array $prepared): MailTransport
    {
        return match($prepared['transport']??null) {
            'smtp'=>new SmtpMailTransport(settings:$prepared['smtp']),
            'microsoft_graph_system'=>is_array($prepared['graph_sender']??null)
                ? new \App\Services\GraphMailTransport($prepared['graph_sender'])
                : throw new RuntimeException('Microsoft-Absender des Mandanten fehlt.'),
            'php_mail'=>new PhpMailTransport(),
            default=>throw new RuntimeException('Mailversand dieses Mandanten ist nicht verfügbar.'),
        };
    }
    public static function send(PDO $pdo,int $tenant,MailMessage $input,bool $preserveReplyTo=false):bool
    {
        // Synthetic development must never send messages or open SMTP connections.
        if(Env::get('APP_ENV')==='local')throw new RuntimeException('Externer Mailversand bleibt in der lokalen Testinstallation gesperrt.');
        $prepared=self::prepare($pdo,$tenant,$input,$preserveReplyTo);
        $transport=self::transport($prepared);
        (new TenantMailRelease($pdo))->requireEnabled($tenant);
        return $transport->send($prepared['message']);
    }
}
