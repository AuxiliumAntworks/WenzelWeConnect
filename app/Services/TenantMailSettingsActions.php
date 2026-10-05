<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use DomainException;
use RuntimeException;
use Throwable;
use App\Tenancy\{TenantMailDelivery,TenantOperationSettings};
final class TenantMailSettingsActions
{
    public function __construct(private readonly PDO $pdo) {}
    /** Shared defaults have no sender or company; use the same mail renderers without owner fallback. */
    public static function basePreview(array $values): array
    {
        $size=max(8,min(14,(float)($values['offer_mail_font_size_pt']??'10.5')));
        $baseStyle='font-family:Montserrat,Arial,sans-serif;font-size:'.$size.'pt;line-height:1.65;color:#111429';
        $footer=(string)($values['system_mail_template_footer']??'');
        $mail=\App\Views\SystemMailRenderer::html('Beispielmail aus WeConnect','<p>So werden allgemeine Systemmails künftig formatiert.</p>',[
            'primary'=>$values['system_mail_template_primary'],'logoUrl'=>$values['system_mail_template_logo_url'],
            'logoHeight'=>$values['system_mail_template_logo_height'],'eyebrow'=>$values['system_mail_template_eyebrow']??'WeConnect',
            'footer'=>$footer,'footerHtml'=>MailEditorService::html($footer),'baseStyle'=>$baseStyle,'brandName'=>'WeConnect','heading'=>null,
        ]);
        $signature=$values['offer_mail_signature_enabled']==='1'?\App\Views\MailSignatureRenderer::html(
            MailEditorService::html($values['offer_mail_signature_text']),$values['offer_mail_signature_logo_url'],(int)$values['offer_mail_signature_logo_height'],
            'margin-top:26px;padding-top:16px;border-top:1px solid #dfe5ec;font-family:Montserrat,Arial,sans-serif;color:#111429;font-size:'.max(8,$size-1).'pt;line-height:1.45;'
        ):'';
        return [$mail,$signature];
    }
    public function recent(int $actor,int $tenant): array
    {
        (new TenantMailConfigurationAdministration($this->pdo))->authorize($actor,$tenant);
        $s=$this->pdo->prepare('SELECT * FROM tenant_mail_test_log WHERE tenant_id=? ORDER BY id DESC LIMIT 10');$s->execute([$tenant]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if($tenant===(int)(TenantMailConfiguration::binding($this->pdo)['legacy_tenant_id']??0))$rows=array_slice(array_merge($rows,MailTestLogService::recent($this->pdo,10)),0,10);
        return $rows;
    }
    public function test(int $actor,int $tenant,array $input,array $user): array
    {
        (new TenantMailConfigurationAdministration($this->pdo))->authorize($actor,$tenant);
        if($tenant<1)throw new DomainException('Mandantenbezug fehlt.');
        $to=trim((string)($input['offer_mail_test_to']??''));$subject=trim((string)($input['offer_mail_test_subject']??''));$reply=trim((string)($input['offer_mail_test_reply_to']??''));$body='';$status='failed';$error='';
        try{
            if(!filter_var($to,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Bitte eine gültige Empfängeradresse für die Testmail angeben.');
            if($reply!==''&&!filter_var($reply,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Ungültiges Reply-To für Test.');
            $body=TenantMailTemplateStore::within($this->pdo,$tenant,function()use($tenant,$input,$user,$subject,&$reply){
                if($reply==='')$reply=MailSenderService::replyTo($user);
                $html=OfferMailTemplateService::html((string)($input['offer_mail_test_body']??''),['tenant_id'=>$tenant],$user);
                return MailEditorService::plainFromHtml($html);
            });
            (new TenantMailConfigurationAdministration($this->pdo))->authorize($actor,$tenant);
            if(!TenantMailDelivery::send($this->pdo,$tenant,new MailMessage($to,$subject,$body,'','',$reply,html:false,tenantId:$tenant),true))throw new RuntimeException('Die Versandfunktion meldete keinen erfolgreichen Versand.');
            $status='sent';
        }catch(Throwable $e){$error=$e->getMessage();}
        $this->pdo->prepare('INSERT INTO tenant_mail_test_log(tenant_id,sent_by,to_email,reply_to_email,subject,body,status,error_message) VALUES(?,?,?,?,?,?,?,?)')->execute([$tenant,$actor,$to,$reply,$subject,$body,$status,$error]);
        return $status==='sent'?['test_sent'=>1]:['test_failed'=>$error];
    }
    public function smtp(int $actor,int $tenant): array
    {
        (new TenantOperationSettings($this->pdo))->authorize($actor,$tenant,'mail',true);
        try {
            if(\App\Core\Env::get('APP_ENV')==='local')throw new RuntimeException('Externe SMTP-Verbindungen sind lokal gesperrt.');
            $prepared=TenantMailDelivery::prepare($this->pdo,$tenant,new MailMessage('','','','','',''));
            if($prepared['transport']!=='smtp')throw new DomainException('SMTP-Verbindungstest benötigt SMTP.');
            $result=SmtpMailTransport::connectionTest(settings:$prepared['smtp']);
            return ['smtp_test_ok'=>1,'smtp_ms'=>(int)$result['duration_ms']];
        } catch(Throwable $e) { return ['smtp_test_failed'=>$e->getMessage()]; }

    }
}
