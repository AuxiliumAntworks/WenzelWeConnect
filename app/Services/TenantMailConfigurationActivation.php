<?php
declare(strict_types=1);
namespace App\Services;
use App\Auth\SysadminAccess;
use App\Tenancy\TenantMailCatalog;
use PDO;
use DomainException;
use Throwable;
/** Imports current values once; existing transport credentials are never overwritten. */
final class TenantMailConfigurationActivation
{
    public function __construct(private readonly PDO $pdo) {}
    public function inspect(): array
    {
        $tenant=TenantMailTemplateStore::legacyTenantId($this->pdo);
        if($tenant<1)throw new DomainException('Primärer Wenzel-Mandant fehlt.');
        $source=[];foreach($this->pdo->query('SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1')->fetchAll(PDO::FETCH_ASSOC) as $r)$source[$r['setting_key']]=$r['setting_value'];
        $s=$this->pdo->prepare('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=?');$s->execute([$tenant]);$raw=$s->fetchColumn();
        $profile=$raw?json_decode($raw,true,512,JSON_THROW_ON_ERROR):[];$differences=[];
        foreach(TenantMailConfiguration::PROFILE as $key=>$field){
            if(str_starts_with($field,'smtp_')&&($source['offer_mail_transport']??'')!=='smtp')continue;
            $fallback=TenantMailCatalog::defaults()[$field];
            if((string)($profile[$field]??'')!==(string)($source[$key]??$fallback))$differences[]=$key;
        }
        if(($profile['transport']??'')==='microsoft_graph_system'){
            $s=$this->pdo->prepare('SELECT client_secret_encrypted,access_token_encrypted,refresh_token_encrypted,connected_email FROM tenant_mail_m365_connections WHERE tenant_id=?');$s->execute([$tenant]);$connection=$s->fetch(PDO::FETCH_ASSOC)?:[];
            if(strcasecmp((string)($connection['connected_email']??''),(string)($source['offer_mail_m365_connected_email']??''))!==0)$differences[]='Microsoft-Konto';
            try{
                $secret=empty($source['offer_mail_m365_client_secret_encrypted'])?(string)($source['offer_mail_m365_client_secret']??''):M365TokenCipher::decrypt($this->pdo,$source['offer_mail_m365_client_secret_encrypted']);
                $target=empty($connection['client_secret_encrypted'])?'':\App\Tenancy\TenantMailOAuthSecret::decrypt($tenant,'client_secret',$connection['client_secret_encrypted']);
                if($secret===''||!hash_equals($secret,$target)||empty($connection['access_token_encrypted'])||empty($connection['refresh_token_encrypted']))$differences[]='Microsoft-Zugang';
                foreach(['access_token','refresh_token'] as $kind)if(!empty($connection[$kind.'_encrypted']))\App\Tenancy\TenantMailOAuthSecret::decrypt($tenant,$kind,$connection[$kind.'_encrypted']);
            }catch(Throwable){$differences[]='Microsoft-Verschlüsselung';}
        }
        if(($profile['transport']??'')==='smtp'){
            $s=$this->pdo->prepare('SELECT smtp_password_encrypted FROM tenant_mail_settings WHERE tenant_id=?');$s->execute([$tenant]);$cipher=$s->fetchColumn();
            try{$secret=$cipher?\App\Tenancy\TenantMailSecret::decrypt($tenant,$cipher):'';if(!hash_equals((string)($source['offer_mail_smtp_password']??''),$secret))$differences[]='SMTP-Zugang';}catch(Throwable){$differences[]='SMTP-Verschlüsselung';}
        }
        $active=TenantMailConfiguration::active($this->pdo);
        return ['tenant'=>$tenant,'active'=>$active,'templates_active'=>TenantMailTemplateStore::active($this->pdo),'profile_differences'=>$differences,'can_activate'=>$active||(!$differences&&TenantMailTemplateStore::active($this->pdo))];
    }
    public function activate(int $actor): array
    {
        $this->pdo->beginTransaction();try{
            if(!SysadminAccess::allows($this->pdo,$actor,true))throw new DomainException('Aktiver globaler Sysadmin erforderlich.');
            $this->pdo->query('SELECT id FROM tenant_operation_primary WHERE id=1 FOR UPDATE')->fetchColumn();
            $report=$this->inspect();$tenant=$report['tenant'];
            $this->pdo->prepare('INSERT IGNORE INTO tenant_mail_configuration_binding(id,legacy_tenant_id) VALUES(1,?)')->execute([$tenant]);
            $this->pdo->query('SELECT id FROM tenant_mail_configuration_binding WHERE id=1 FOR UPDATE')->fetchColumn();
            if(TenantMailConfiguration::active($this->pdo)){$this->pdo->commit();return $report+['changed'=>false];}
            $this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE')->execute([$tenant]);
            $this->pdo->prepare('SELECT tenant_id FROM tenant_mail_settings WHERE tenant_id=? FOR UPDATE')->execute([$tenant]);
            $source=[];foreach($this->pdo->query('SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1 FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC) as $r)$source[$r['setting_key']]=$r['setting_value'];
            $report=$this->inspect();if(!$report['can_activate'])throw new DomainException('Aktivierung benötigt aktive Mandantenvorlagen und ein abgeglichenes Wenzel-Mailprofil. Abweichende Felder: '.implode(', ',$report['profile_differences']));
            foreach([0,$tenant] as $id)if(TenantMailConfiguration::set($this->pdo,$id)['revision']!==0)throw new DomainException('Vorhandene Konfiguration wird nicht überschrieben.');
            $own=[];foreach(TenantMailConfiguration::DEFAULTS+TenantMailConfiguration::PRIVATE_DEFAULTS as $key=>$default)$own[$key]=isset($source[$key])&&$source[$key]!==''?$source[$key]:null;
            foreach([0=>TenantMailConfiguration::DEFAULTS,$tenant=>$own] as $id=>$values){
                $json=json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                $this->pdo->prepare('INSERT INTO tenant_mail_configuration(tenant_id,values_json,updated_by) VALUES(?,?,?)')->execute([$id,$json,$actor]);
                $this->pdo->prepare("INSERT INTO tenant_mail_configuration_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,'{}',?)")->execute([$id,$actor,$json]);
            }
            $this->pdo->exec('UPDATE tenant_mail_configuration_binding SET is_active=1,imported_at=NOW(6) WHERE id=1');
            $this->pdo->commit();return $report+['changed'=>true];
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
