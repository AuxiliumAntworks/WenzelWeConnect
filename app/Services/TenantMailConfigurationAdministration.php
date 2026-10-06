<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\{TenantOperationSettings,TenantMailCatalog,TenantM365Connection,PermissionConflict};
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class TenantMailConfigurationAdministration
{
    private const TEST_ADDRESSES = ['offer_mail_test_to'=>'Test-Empfänger','offer_mail_test_reply_to'=>'Reply-To für Test'];

    public function __construct(private readonly PDO $pdo) {}
    public function authorize(int $actor,int $tenant,bool $lock=false): void
    {
        (new TenantMailTemplateAdministration($this->pdo))->authorize($actor,$tenant,$lock);
    }
    public function contexts(int $actor): array { return (new TenantMailTemplateAdministration($this->pdo))->contexts($actor); }
    public function load(int $actor,int $tenant): array
    {
        $this->authorize($actor,$tenant);
        $own=TenantMailConfiguration::set($this->pdo,$tenant);$base=TenantMailConfiguration::set($this->pdo,0);$values=[];
        foreach(TenantMailConfiguration::DEFAULTS as $key=>$default)$values[$key]=array_key_exists($key,$own['values'])?($own['values'][$key]??$default):($base['values'][$key]??$default);
        // Test addresses belong only to this context. Missing values retain the
        // existing user/Reply-To defaults; an explicitly saved empty value stays empty.
        foreach(self::TEST_ADDRESSES as $key=>$_label)if(array_key_exists($key,$own['values']))$values[$key]=$own['values'][$key];
        $s=$this->pdo->prepare('SELECT values_json,revision FROM tenant_mail_settings WHERE tenant_id=?');$s->execute([$tenant]);$profile=$s->fetch(PDO::FETCH_ASSOC);
        $profileValues=$profile?json_decode($profile['values_json'],true,512,JSON_THROW_ON_ERROR):TenantMailCatalog::defaults();
        $profileVersion=(string)($profile['revision']??0);
        foreach(TenantMailConfiguration::PROFILE as $key=>$field)$values[$key]=(string)($profileValues[$field]??TenantMailCatalog::defaults()[$field]);
        $ownTemplates=TenantMailTemplateStore::set($this->pdo,$tenant)['values'];$baseTemplates=TenantMailTemplateStore::set($this->pdo,0)['values'];
        foreach(TenantMailTemplateStore::catalog() as $key=>$meta)$values[$key]=array_key_exists($key,$ownTemplates)?($ownTemplates[$key]??(string)$meta['default']):(TenantMailTemplateStore::inheritable($key)?($baseTemplates[$key]??TenantMailTemplateStore::default($key)):'');
        $values['offer_mail_m365_connected_email']=TenantMailConfiguration::read($this->pdo,'offer_mail_m365_connected_email','',$tenant);
        $credentials=false;if($tenant>0){try{(new TenantOperationSettings($this->pdo))->authorize($actor,$tenant,'mail',true);$credentials=true;}catch(DomainException){}}
        return ['values'=>$values,'own'=>$own['values'],'base'=>$base['values'],'revision'=>$own['revision'],'base_revision'=>$base['revision'],'profile_revision'=>$profileVersion,'profile_exists'=>$profile!==false,'credentials'=>$credentials];
    }
    public function save(int $actor,int $tenant,int $expected,int $baseExpected,string $profileExpected,array $input): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->query('SELECT id FROM tenant_mail_configuration_binding WHERE id=1 FOR UPDATE')->fetchColumn();
            if(!TenantMailConfiguration::active($this->pdo)) throw new PermissionConflict('Mandanten-Maileinstellungen sind noch nicht aktiviert.');
            $this->authorize($actor,$tenant,true);
            // Lock the same tenant row as all existing transport-profile writers.
            if($tenant>0){$s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$tenant]);$s->fetchColumn();}
            $panel=$this->load($actor,$tenant);
            if($panel['revision']!==$expected || $panel['base_revision']!==$baseExpected || $panel['profile_revision']!==$profileExpected) throw new PermissionConflict('Die Einstellungen wurden inzwischen geändert. Ihre Eingaben bleiben erhalten; bitte den aktuellen Stand in einem weiteren Tab vergleichen.');
            $values=array_intersect_key($panel['own'],TenantMailConfiguration::PRIVATE_DEFAULTS+self::TEST_ADDRESSES);
            foreach(self::TEST_ADDRESSES as $key=>$label) {
                if(!array_key_exists($key,$input))continue;
                if(!is_string($input[$key]))throw new InvalidArgumentException('Ungültige E-Mail-Adresse: '.$label);
                $address=trim($input[$key]);
                if(strlen($address)>254||($address!==''&&!filter_var($address,FILTER_VALIDATE_EMAIL)))throw new InvalidArgumentException('Ungültige E-Mail-Adresse: '.$label);
                $values[$key]=$address;
            }
            foreach(TenantMailConfiguration::DEFAULTS as $key=>$default) {
                $source=$tenant===0?'own':($input['sources'][$key]??null);
                if(!in_array($source,['own','base'],true)) throw new InvalidArgumentException('Einstellungsquelle fehlt: '.$key);
                if($source==='base') continue;
                $value=$input[$key]??(str_ends_with($key,'_enabled')||$key==='offer_mail_test_mode'?'0':null);
                if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||strlen($value)>1000000) throw new InvalidArgumentException('Ungültiger Wert: '.$key);
                if(str_ends_with($key,'_enabled')||$key==='offer_mail_test_mode') $value=isset($input[$key])?'1':'0';
                if(str_ends_with($key,'_days')) $value=(string)max($key==='tender_final_documents_link_valid_days'?1:0,min($key==='tender_final_documents_link_valid_days'?365:36500,(int)$value));
                if($key==='offer_mail_font_size_pt') $value=number_format(max(8,min(14,(float)str_replace(',','.',$value))),1,'.','');
                if($key==='system_mail_template_logo_height') $value=(string)max(28,min(140,(int)$value));
                if($key==='offer_mail_signature_logo_height') $value=(string)max(20,min(180,(int)$value));
                if($key==='system_mail_template_primary'&&!preg_match('/^#[0-9a-fA-F]{6}$/D',$value)) throw new InvalidArgumentException('Ungültige Akzentfarbe.');
                if($key==='offer_mail_reply_to_mode'&&!in_array($value,['user','fixed','empty'],true)) throw new InvalidArgumentException('Ungültige Reply-To-Vorbelegung.');
                if($key==='system_mail_template_logo_url')$value=(new TenantMailHeaderLogoService($this->pdo))->save($actor,$tenant,trim($value),(string)$panel['values'][$key]);
                $values[$key]=$value;
            }
            if($tenant>0) {
                $profile=[];foreach(TenantMailConfiguration::PROFILE as $key=>$field){
                    $value=$input[$key]??$panel['values'][$key];
                    if(!is_string($value))throw new InvalidArgumentException('Ungültiges Mailprofil.');
                    $profile[$field]=$value;
                }
                $changed=false;$technicalChanged=false;
                foreach(TenantMailConfiguration::PROFILE as $key=>$field)if($profile[$field]!==$panel['values'][$key]){
                    $changed=true;
                    if(!in_array($key,TenantMailConfiguration::GENERAL_PROFILE_FIELDS,true))$technicalChanged=true;
                }
                $smtp=$input['offer_mail_smtp_password']??'';$oauth=$input['offer_mail_m365_client_secret']??'';
                if(!is_string($smtp)||!is_string($oauth))throw new InvalidArgumentException('Ungültige Zugangsdaten.');
                if($changed||$smtp!==''||$oauth!=='') {
                    if(!$panel['profile_exists']) {
                        // The tenant is locked and live rights/revisions were checked above.
                        // Create neutral values in this transaction so either save path can
                        // handle the first edit; validation or permission failures roll it back.
                        $this->pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json,revision) VALUES(?,?,0)')->execute([$tenant,json_encode(TenantMailCatalog::defaults(),JSON_THROW_ON_ERROR)]);
                    }
                    if(!$technicalChanged&&$smtp===''&&$oauth===''){
                        $this->saveGeneralProfile($actor,$tenant,$profileExpected,$panel['values'],$profile);
                    }else{
                    $operations=new TenantOperationSettings($this->pdo);
                    $operations->authorize($actor,$tenant,'mail',true,true);
                    $draft=$operations->proposeMail($actor,$tenant,$profile,$smtp,false,$oauth,false);
                    $operations->save($actor,$tenant,'mail',$profileExpected,$draft);
                    }
                }
            }
            $json=json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            $this->pdo->prepare('INSERT INTO tenant_mail_configuration(tenant_id,values_json,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json),revision=revision+1,updated_by=VALUES(updated_by),updated_at=NOW(6)')->execute([$tenant,$json,$actor]);
            $this->pdo->prepare('INSERT INTO tenant_mail_configuration_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')->execute([$tenant,$actor,json_encode($panel['own'],JSON_THROW_ON_ERROR),$json]);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    /** General field edits keep the historic settings.mail right, scoped by active membership. */
    private function saveGeneralProfile(int $actor,int $tenant,string $expected,array $beforeValues,array $profile): void
    {
        $this->authorize($actor,$tenant,true);
        $profile=TenantMailCatalog::validate($profile);
        $before=[];$after=[];
        foreach(TenantMailConfiguration::GENERAL_PROFILE_FIELDS as $key){
            $field=TenantMailConfiguration::PROFILE[$key];$before[$field]=$beforeValues[$key];$after[$field]=$profile[$field];
        }
        // The technical profile and encrypted secrets cannot be replaced through this path.
        foreach(TenantMailConfiguration::PROFILE as $key=>$field)if(!in_array($key,TenantMailConfiguration::GENERAL_PROFILE_FIELDS,true)&&$profile[$field]!==$beforeValues[$key])throw new DomainException('Technische Mailfelder benötigen die gesonderte Berechtigung.');
        $s=$this->pdo->prepare('UPDATE tenant_mail_settings SET values_json=?,revision=revision+1 WHERE tenant_id=? AND revision=?');
        $s->execute([json_encode($profile,JSON_THROW_ON_ERROR),$tenant,$expected]);
        if($s->rowCount()!==1)throw new PermissionConflict('Mailprofil fehlt oder wurde inzwischen geändert.');
        // Preserve the existing profile binding rule: a changed sender must not reuse another mailbox connection.
        if($before['from_email']!==$after['from_email']){
            $this->pdo->prepare('UPDATE tenant_mail_m365_connections SET access_token_encrypted=NULL,refresh_token_encrypted=NULL,token_expires_at=NULL,connected_email=NULL,granted_scopes=NULL,connected_at=NULL,revision=revision+1,updated_at=NOW(6) WHERE tenant_id=?')->execute([$tenant]);
            $after['Microsoft-Verbindung zurückgesetzt']=true;
        }
        $this->pdo->prepare('INSERT INTO tenant_operation_audit(tenant_id,area,actor_id,before_values,after_values,reason) VALUES(?,"mail",?,?,?,?)')->execute([$tenant,$actor,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR),'Allgemeine Absender- und Antwortfelder bearbeitet']);
    }

}
