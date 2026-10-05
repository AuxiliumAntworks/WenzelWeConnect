<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use PDOException;
use DomainException;
use InvalidArgumentException;
use Throwable;
final class TenantOperationSettings
{
    public function __construct(private PDO $pdo){}
    public function authorize(int $actor,int $tenant,string $area,bool $write=false,bool $lock=false):void
    {
        if(!in_array($area,['mail','numbering'],true))throw new InvalidArgumentException('Unbekannter Einstellungsbereich.');
        if((new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor,$lock)) {
            $s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=?'.($lock?' FOR UPDATE':''));$s->execute([$tenant]);
            if($s->fetchColumn()===false)throw new DomainException('Mandant nicht gefunden.');
            return;
        }
        $s=$this->pdo->prepare("SELECT p.can_write FROM tenant_operation_permissions p JOIN users u ON u.id=p.user_id WHERE p.user_id=? AND p.tenant_id=? AND p.area=? AND u.status='active'".($lock?' FOR UPDATE':''));$s->execute([$actor,$tenant,$area]);$v=$s->fetchColumn();
        if($v===false||($write&&!(int)$v))throw new DomainException('Keine Berechtigung für diese Mandanteneinstellungen.');
    }
    public function contexts(int $actor,string $area):array
    {
        if(!in_array($area,['mail','numbering'],true))throw new InvalidArgumentException('Unbekannter Einstellungsbereich.');
        if((new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor)) {
            return $this->pdo->query('SELECT id,name,1 AS can_write FROM app_tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        }
        $s=$this->pdo->prepare("SELECT t.id,t.name,p.can_write FROM tenant_operation_permissions p JOIN users u ON u.id=p.user_id JOIN app_tenants t ON t.id=p.tenant_id WHERE p.user_id=? AND p.area=? AND u.status='active' ORDER BY t.id");$s->execute([$actor,$area]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function load(int $actor,int $tenant,string $area):array
    {
        $this->authorize($actor,$tenant,$area);$contexts=$this->contexts($actor,$area);$target=array_values(array_filter($contexts,static fn($c)=>(int)$c['id']===$tenant))[0];
        $primary=$this->pdo->query('SELECT t.id,t.name FROM tenant_operation_primary p JOIN app_tenants t ON t.id=p.tenant_id WHERE p.id=1')->fetch(PDO::FETCH_ASSOC);
        $canCopy=false;if($primary&&(int)$primary['id']!==$tenant){try{$this->authorize($actor,(int)$primary['id'],$area);$canCopy=(bool)$target['can_write'];}catch(DomainException){}}
        if($area==='mail') {
            $s=$this->pdo->prepare('SELECT values_json,revision,(smtp_password_encrypted IS NOT NULL) has_password FROM tenant_mail_settings WHERE tenant_id=?');$s->execute([$tenant]);$r=$s->fetch(PDO::FETCH_ASSOC);
            if(!$r)throw new DomainException('Mailprofil noch nicht eingerichtet.');
            $values=json_decode($r['values_json'],true,512,JSON_THROW_ON_ERROR);$version=(string)$r['revision'];$hasPassword=(bool)$r['has_password'];$m365=(new TenantM365Connection($this->pdo))->status($tenant);
        } elseif($area==='numbering') {
            $s=$this->pdo->prepare('SELECT kind,prefix,format,next_value,revision FROM tenant_number_ranges WHERE tenant_id=? ORDER BY kind');$s->execute([$tenant]);$values=[];$versions=[];
            foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r){$values[$r['kind']]=['prefix'=>$r['prefix'],'format'=>$r['format'],'next_value'=>(int)$r['next_value']];$versions[$r['kind']]=(int)$r['revision'];}
            if(count($values)!==count(TenantNumberService::KINDS))throw new DomainException('Nummernkreise noch nicht eingerichtet.');
            $version=hash('sha256',json_encode($versions));$hasPassword=false;$m365=[];$canCopy=false;
        }else throw new InvalidArgumentException('Unbekannter Einstellungsbereich.');
        $s=$this->pdo->prepare('SELECT actor_id,before_values,after_values,reason,occurred_at FROM tenant_operation_audit WHERE tenant_id=? AND area=? ORDER BY id DESC LIMIT 20');$s->execute([$tenant,$area]);
        return compact('contexts','target','primary','canCopy','values','version','hasPassword','m365')+['history'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
    public function proposeMail(int $actor,int $tenant,array $values,string $password='',bool $clear=false,string $m365Secret='',bool $clearM365Secret=false):array
    {
        $this->authorize($actor,$tenant,'mail',true);$panel=$this->load($actor,$tenant,'mail');$values=TenantMailCatalog::validate($values);
        if(strlen($password)>4096||str_contains($password,"\0"))throw new InvalidArgumentException('Ungültiges SMTP-Kennwort.');
        if($clear&&$password!=='')throw new InvalidArgumentException('Kennwort entweder ersetzen oder entfernen.');
        if(strlen($m365Secret)>4096||str_contains($m365Secret,"\0"))throw new InvalidArgumentException('Ungültiges Microsoft Client Secret.');
        if($clearM365Secret&&$m365Secret!=='')throw new InvalidArgumentException('Microsoft Client Secret entweder ersetzen oder entfernen.');
        $bindingChanged=false;foreach(['transport','smtp_host','smtp_port','smtp_encryption','smtp_username'] as $key)if($panel['values'][$key]!==$values[$key])$bindingChanged=true;
        $secret=$password!==''?TenantMailSecret::encrypt($tenant,$password):null;
        $oauthBindingChanged=false;foreach(['m365_tenant_id','m365_client_id','from_email'] as $key)if($panel['values'][$key]!==$values[$key])$oauthBindingChanged=true;
        $oauthSecret=$m365Secret!==''?TenantMailOAuthSecret::encrypt($tenant,'client_secret',$m365Secret):null;
        return ['values'=>$values,'secret'=>$secret,'clear_secret'=>$clear||($bindingChanged&&$secret===null),'oauth_secret'=>$oauthSecret,'clear_oauth_secret'=>$clearM365Secret,'clear_oauth_connection'=>$oauthBindingChanged||$clearM365Secret,'source'=>null,'reason'=>'Maileinstellungen bearbeitet'];
    }
    public function proposeCopy(int $actor,int $tenant):array
    {
        $this->authorize($actor,$tenant,'mail',true);$panel=$this->load($actor,$tenant,'mail');
        if(!$panel['canCopy'])throw new DomainException('Übernahme vom primären Mandanten ist nicht freigegeben.');
        $source=(int)$panel['primary']['id'];$from=$this->load($actor,$source,'mail');
        return ['values'=>TenantMailCatalog::validate($from['values']),'secret'=>null,'clear_secret'=>true,'oauth_secret'=>null,'clear_oauth_secret'=>true,'clear_oauth_connection'=>true,'source'=>['tenant'=>$source,'version'=>$from['version']],'reason'=>'Mailkonfiguration vom primären Mandanten übernommen'];
    }
    public function proposeNumbers(int $actor,int $tenant,array $input):array
    {
        $this->authorize($actor,$tenant,'numbering',true);
        if(array_diff(array_keys(TenantNumberService::KINDS),array_keys($input))||array_diff(array_keys($input),array_keys(TenantNumberService::KINDS)))throw new InvalidArgumentException('Alle Nummernkreise sind erforderlich.');
        $values=[];foreach($input as $kind=>$row){
            if(!is_array($row)||array_diff(array_keys($row),['prefix','format'])||!is_string($row['prefix']??null)||!is_string($row['format']??null))throw new InvalidArgumentException('Ungültiger Nummernkreis. Zähler können hier nicht geändert werden.');
            [$prefix,$format]=TenantNumberService::validate($row['prefix'],$row['format']);$values[$kind]=compact('prefix','format');
        }
        return ['values'=>$values,'source'=>null,'reason'=>'Nummernkreis-Präfixe und Formate bearbeitet'];
    }
    public function save(int $actor,int $tenant,string $area,string $version,array $draft):void
    {
        $ownsTransaction=!$this->pdo->inTransaction();
        if($ownsTransaction)$this->pdo->beginTransaction();
        try {
            $ids=array_unique([$tenant,$draft['source']['tenant']??$tenant]);sort($ids);
            foreach($ids as $id){$s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$id]);$s->fetchColumn();}
            $this->authorize($actor,$tenant,$area,true,true);$panel=$this->load($actor,$tenant,$area);
            if(!hash_equals($panel['version'],$version))throw new PermissionConflict('Die Einstellungen wurden inzwischen geändert. Bitte die Vorschau erneut erstellen.');
            if($draft['source']){
                $source=$draft['source'];$this->authorize($actor,$source['tenant'],'mail',false,true);$from=$this->load($actor,$source['tenant'],'mail');
                if($from['version']!==$source['version']||(int)$panel['primary']['id']!==$source['tenant'])throw new PermissionConflict('Einstellungen des primären Mandanten wurden geändert. Bitte erneut übernehmen.');
            }
            $before=$panel['values'];$after=$draft['values'];
            if($area==='mail') {
                $after=TenantMailCatalog::validate($after);
                $secret=$draft['secret'];$clear=$draft['clear_secret'];
                if($secret!==null)TenantMailSecret::decrypt($tenant,$secret); // Cipher bound to target, never copied.
                $oauthSecret=$draft['oauth_secret']??null;$clearOauthSecret=(bool)($draft['clear_oauth_secret']??false);$clearOauthConnection=(bool)($draft['clear_oauth_connection']??false);
                if($oauthSecret!==null)TenantMailOAuthSecret::decrypt($tenant,'client_secret',$oauthSecret);
                $oauthChanged=$oauthSecret!==null||($clearOauthSecret&&$panel['m365']['has_client_secret'])||($clearOauthConnection&&$panel['m365']['connected']);
                if($before===$after&&$secret===null&&!($clear&&$panel['hasPassword'])&&!$oauthChanged){if($ownsTransaction)$this->pdo->commit();return;}
                $s=$this->pdo->prepare('UPDATE tenant_mail_settings SET values_json=?,smtp_password_encrypted=CASE WHEN ?=1 THEN NULL WHEN ? IS NOT NULL THEN ? ELSE smtp_password_encrypted END,revision=revision+1 WHERE tenant_id=?');
                $s->execute([json_encode($after,JSON_THROW_ON_ERROR),$clear?1:0,$secret,$secret,$tenant]);
                $this->pdo->prepare('INSERT IGNORE INTO tenant_mail_m365_connections(tenant_id) VALUES(?)')->execute([$tenant]);
                $s=$this->pdo->prepare('UPDATE tenant_mail_m365_connections SET client_secret_encrypted=CASE WHEN ?=1 THEN NULL WHEN ? IS NOT NULL THEN ? ELSE client_secret_encrypted END,access_token_encrypted=CASE WHEN ?=1 THEN NULL ELSE access_token_encrypted END,refresh_token_encrypted=CASE WHEN ?=1 THEN NULL ELSE refresh_token_encrypted END,token_expires_at=CASE WHEN ?=1 THEN NULL ELSE token_expires_at END,connected_email=CASE WHEN ?=1 THEN NULL ELSE connected_email END,granted_scopes=CASE WHEN ?=1 THEN NULL ELSE granted_scopes END,connected_at=CASE WHEN ?=1 THEN NULL ELSE connected_at END,revision=revision+1,updated_at=NOW(6) WHERE tenant_id=?');
                $s->execute([$clearOauthSecret?1:0,$oauthSecret,$oauthSecret,$clearOauthConnection?1:0,$clearOauthConnection?1:0,$clearOauthConnection?1:0,$clearOauthConnection?1:0,$clearOauthConnection?1:0,$clearOauthConnection?1:0,$tenant]);
                $before['Kennwort hinterlegt']=$panel['hasPassword'];$after['Kennwort hinterlegt']=$clear?false:($secret!==null||$panel['hasPassword']);
                $after['Kennwort ersetzt']=$secret!==null;
                $before['Microsoft Client Secret hinterlegt']=$panel['m365']['has_client_secret'];$before['Microsoft verbunden']=$panel['m365']['connected'];
                $after['Microsoft Client Secret hinterlegt']=$clearOauthSecret?false:($oauthSecret!==null||$panel['m365']['has_client_secret']);$after['Microsoft Client Secret ersetzt']=$oauthSecret!==null;$after['Microsoft verbunden']=$clearOauthConnection?false:$panel['m365']['connected'];
            } else {
                $after=$this->proposeNumbers($actor,$tenant,$after)['values'];
                foreach($before as &$row)unset($row['next_value']);unset($row);
                if($before===$after){if($ownsTransaction)$this->pdo->commit();return;}
                foreach($after as $kind=>$row){$s=$this->pdo->prepare('UPDATE tenant_number_ranges SET prefix=?,format=?,revision=revision+1 WHERE tenant_id=? AND kind=?');$s->execute([$row['prefix'],$row['format'],$tenant,$kind]);}
            }
            $s=$this->pdo->prepare('INSERT INTO tenant_operation_audit(tenant_id,area,actor_id,before_values,after_values,reason) VALUES(?,?,?,?,?,?)');$s->execute([$tenant,$area,$actor,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR),$draft['reason']]);if($ownsTransaction)$this->pdo->commit();
        }catch(Throwable $e){if($ownsTransaction&&$this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof PDOException&&($e->errorInfo[1]??null)===1062)throw new InvalidArgumentException('Dieses Präfix ist für den Nummernkreis bereits bei einem anderen Mandanten vergeben.');throw $e;}
    }
}
