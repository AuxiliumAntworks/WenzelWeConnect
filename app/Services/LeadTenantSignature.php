<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\TenantDomain;
use App\Views\UserSignatureRenderer;
use DomainException;
use PDO;

/** Existing personal signature layout with explicitly owned company fields. */
final class LeadTenantSignature
{
    public function __construct(private readonly PDO $pdo,private readonly int $tenant) {}

    public function user(int $id): array
    {
        $q=$this->pdo->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);
        $user=$q->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Benutzer nicht verfügbar.');
        $contact=[];
        if((int)($user['wenzel_contact_id']??0)>0)$contact=$this->contact((int)$user['wenzel_contact_id'],false);
        $values=['name'=>trim((string)($user['m365_display_name']??''))?:($user['name']??''),'email'=>$user['email']??'',
            'position'=>$contact['role_title']??'','phone'=>$contact['phone']??'','mobile'=>$contact['mobile']??'',
            'office'=>'','extra'=>'','photo_url'=>''];
        if(DatabaseSchema::cachedTableExists($this->pdo,'user_signature_values')){
            $q=$this->pdo->prepare('SELECT field_key,value_text FROM user_signature_values WHERE user_id=?');$q->execute([$id]);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)if(array_key_exists($row['field_key'],$values) && $row['value_text']!=='')$values[$row['field_key']]=$row['value_text'];
        }
        return $this->company($values);
    }

    public function contact(int $id,bool $required=true): array
    {
        $q=$this->pdo->prepare('SELECT * FROM wenzel_contacts wc WHERE id=? AND is_active=1'.\App\Tenancy\TenantContactScope::optionPredicate($this->pdo,$this->tenant));$q->execute([$id]);
        $contact=$q->fetch(PDO::FETCH_ASSOC)?:[];
        if(!$contact && $required)throw new DomainException('Ansprechpartner nicht verfügbar.');
        return $contact;
    }

    public function contactValues(array $contact): array
    {
        if ((int)($contact['id']??0)>0 && !\App\Tenancy\TenantContactScope::enabled($this->pdo)) {
            $q=$this->pdo->prepare("SELECT id FROM users WHERE wenzel_contact_id=? ORDER BY FIELD(status,'active','invited','locked','disabled'),id LIMIT 1");
            $q->execute([(int)$contact['id']]);
            if($id=$q->fetchColumn())return $this->user((int)$id);
        }
        return $this->company(['name'=>$contact['name']??'','email'=>$contact['email']??'',
            'position'=>$contact['role_title']??'','phone'=>$contact['phone']??'','mobile'=>$contact['mobile']??'',
            'office'=>'','extra'=>'','photo_url'=>'']);
    }

    public function company(array $personal): array
    {
        $q=$this->pdo->prepare('SELECT name,code FROM app_tenants WHERE id=?');$q->execute([$this->tenant]);
        $tenant=$q->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Mandant nicht verfügbar.');
        $central=[];
        if(DatabaseSchema::cachedTableExists($this->pdo,'tenant_company_contacts')){
            $q=$this->pdo->prepare('SELECT central_json FROM tenant_company_contacts WHERE tenant_id=?');$q->execute([$this->tenant]);$raw=$q->fetchColumn();
            if($raw)$central=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        }
        $settings=[];
        if(DatabaseSchema::cachedTableExists($this->pdo,'tenant_mail_configuration'))$settings=TenantMailConfiguration::set($this->pdo,$this->tenant)['values'];
        $website=trim((string)($central['website']??''));
        if($website!=='' && !preg_match('~^https?://~i',$website))$website='https://'.$website;
        if($website!=='' && !filter_var($website,FILTER_VALIDATE_URL))throw new DomainException('Website des Mandanten ist ungültig.');
        $logo=TenantMailLogoService::url($this->pdo,$this->tenant)
            ?:trim((string)($settings['offer_mail_signature_logo_url']??''));
        return array_replace($personal,['company'=>trim((string)($central['company_name']??''))?:$tenant['name'],
            'url'=>$website,'website'=>preg_replace('~^https?://(?:www\.)?~i','',$website),'logo_url'=>$logo===''?'':$this->absoluteUrl($logo)]);
    }

    public function absoluteUrl(string $url): string
    {
        if(!str_starts_with($url,'/'))return $url;
        if(str_starts_with($url,'//'))throw new DomainException('Ungültige Signaturadresse.');
        $q=$this->pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$q->execute([$this->tenant]);
        return rtrim(TenantDomain::baseUrl((string)$q->fetchColumn(),$this->pdo),'/').$url;
    }

    /** Preserve the standard dark text on light mail colors; keep dark tenant buttons legible. */
    private static function buttonForeground(string $background): string
    {
        if(!preg_match('/^#[0-9a-fA-F]{6}$/D',$background))return '#111429';
        $luminance=static function(string $hex):float {
            $channels=[];
            foreach([1,3,5] as $offset){
                $channel=hexdec(substr($hex,$offset,2))/255;
                $channels[]=$channel<=0.04045?$channel/12.92:(($channel+0.055)/1.055)**2.4;
            }
            return 0.2126*$channels[0]+0.7152*$channels[1]+0.0722*$channels[2];
        };
        $backgroundLuminance=$luminance($background);$dark=$luminance('#111429');
        $darkContrast=(max($backgroundLuminance,$dark)+0.05)/(min($backgroundLuminance,$dark)+0.05);
        return $darkContrast>=4.5?'#111429':'#ffffff';
    }

    public function html(array $values): string
    {
        $template=SignatureTemplateService::templateHtml($this->pdo);
        // The standard template's alt text is company content, not a layout change.
        $template=str_replace('alt="Wenzel Logistics"','alt="{company}"',$template);
        $html=UserSignatureRenderer::html($values,$template);
        $html=preg_replace_callback('/\b(src|href)=("|\')(.*?)\2/isu',function(array $m):string{
            $url=html_entity_decode($m[3],ENT_QUOTES|ENT_HTML5,'UTF-8');
            return $m[1].'='.$m[2].htmlspecialchars($this->absoluteUrl($url),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').$m[2];
        },$html)??$html;
        // The existing system-mail formatter keeps mailto links and labels all web links as buttons.
        if(preg_match('/\bhref=("|\')(https?:\/\/.*?)\1/isu',$html,$link)){
            $settings=TenantMailConfiguration::set($this->pdo,$this->tenant)['values'];
            $url=html_entity_decode($link[2],ENT_QUOTES|ENT_HTML5,'UTF-8');
            $primary=(string)($settings['system_mail_template_primary']??'#82BC21');
            $html=\App\Views\SystemMailRenderer::withLinkButton($html,$url,'Website öffnen',$primary,self::buttonForeground($primary));
        }
        return $html;
    }
}
