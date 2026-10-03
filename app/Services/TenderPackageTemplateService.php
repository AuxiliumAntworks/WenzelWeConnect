<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/** Public copy is resolved only from an already authorized package's tenant. */
final class TenderPackageTemplateService
{
    public function __construct(private readonly PDO $pdo) {}

    public static function settingsGroup(): array
    {
        return ['title'=>'Ausschreibungen · Downloadseite', 'id'=>'tender-package-template', 'fields'=>[
            'tender_package_heading'=>['label'=>'Überschrift','kind'=>'text','type'=>'text','default'=>"Ausschreibungs\u{00ad}unterlagen"],
            'tender_package_button'=>['label'=>'Download-Button','kind'=>'text','type'=>'text','default'=>'ZIP-Paket herunterladen'],
            'tender_package_body'=>['label'=>'Begleittext','kind'=>'textarea','type'=>'text','default'=>'Dieses Paket enthält den unveränderlichen, intern freigegebenen Dokumentstand.'],
            'tender_package_notice'=>['label'=>'Hinweistext','kind'=>'textarea','type'=>'text','default'=>'Seitenaufrufe und Downloads werden aus Sicherheits- und Nachweisgründen protokolliert.'],
        ]];
    }

    public function forPackage(array $package): array
    {
        $tenant=(int)($package['tenant_id']??0);
        if($tenant<=0)throw new \DomainException('Mandantenbezug der Downloadseite fehlt.');
        $values=[];
        foreach(self::settingsGroup()['fields'] as $key=>$meta) {
            $values[$key]=TenantMailTemplateStore::read($this->pdo,$key,$meta['default'],$tenant);
        }
        return self::render($values,$package,MailCompanyVariableService::values($this->pdo,$package));
    }

    public static function render(array $values,array $package,array $companyValues=[]): array
    {
        $map=OfferTextVariableService::withBraceAliases($companyValues + [
            '{tender.title}'=>(string)$package['title'],
            '{company.name}'=>(string)$package['tenant_name'],
            '{download.expires_at}'=>(new \DateTimeImmutable($package['expires_at'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Vienna'))->format('d.m.Y H:i'),
        ]);
        $result=[];
        foreach(self::settingsGroup()['fields'] as $key=>$meta) {
            $value=(string)($values[$key]??$meta['default']);
            $name=substr($key,strlen('tender_package_'));
            if($meta['kind']==='textarea') {
                $rich=\editorjs_is_json($value);
                $value=MailEditorService::applyMap($value,$map);
                // Never pass legacy HTML through: both editor markup and variable values are sanitized.
                $result[$name.'_html']=$rich?\editorjs_html($value,['unordered_list_icon_src'=>'']):($value===''?'':'<p>'.nl2br(\e($value)).'</p>');
            } else {
                // Keep the primary heading and download action named even with empty settings.
                $result[$name]=trim($value)===''?$meta['default']:$value;
            }
        }
        return $result;
    }

    public static function authorizeLegacyWrite(PDO $pdo,?int $actor): void
    {
        if(\App\Auth\SysadminAccess::allows($pdo,(int)$actor,true))return;
        $s=$pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id
            LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id
            WHERE u.id=? AND u.status='active' AND (p.code='settings.mail' OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin') FOR UPDATE");
        $s->execute([$actor]);
        if(!$s->fetchColumn())throw new \InvalidArgumentException('Keine aktuelle Berechtigung für die Vorlagen.');
    }
}
