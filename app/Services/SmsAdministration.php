<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use InvalidArgumentException;
use DomainException;
use App\Tenancy\PermissionConflict;

final class SmsAdministration
{
    public const DEFAULTS=['enabled'=>0,'test_mode'=>1,'endpoint'=>'https://api.linkmobility.eu','sender'=>'','sender_type'=>'alphanumeric','max_segments'=>3,'revision'=>0];
    public function __construct(private readonly PDO $pdo) {}
    public function settings(int $tenant,bool $lock=false):array
    {
        $s=$this->pdo->prepare('SELECT * FROM tenant_sms_settings WHERE tenant_id=?'.($lock?' FOR UPDATE':''));$s->execute([$tenant]);
        return ($s->fetch(PDO::FETCH_ASSOC)?:[])+self::DEFAULTS;
    }
    public function publicSettings(int $actor,int $tenant):array
    {
        (new SmsAccess($this->pdo))->requireAdmin($actor,$tenant,'settings.manage');
        $r=$this->settings($tenant);$r['has_token']=!empty($r['token_cipher']);unset($r['token_cipher']);return $r;
    }
    public function saveSettings(int $actor,int $tenant,int $revision,array $input):void
    {
        $values=[];
        foreach(['enabled','test_mode'] as $key){if(!in_array($input[$key]??null,['0','1'],true))throw new InvalidArgumentException('Ungültiger Betriebsmodus.');$values[$key]=(int)$input[$key];}
        $values['endpoint']=$input['endpoint']??'';
        if(!in_array($values['endpoint'],LinkMobilitySmsClient::ENDPOINTS,true))throw new InvalidArgumentException('Ungültiger SMS-Endpunkt.');
        $values['sender']=trim($input['sender']??'');$values['sender_type']=$input['sender_type']??'';
        if($values['sender_type']==='alphanumeric'){$valid=$values['sender']===''||preg_match('/\A[A-Za-z0-9 ]{1,11}\z/D',$values['sender']);}
        elseif($values['sender_type']==='international'){$valid=preg_match('/\A\+?[1-9][0-9]{6,14}\z/D',$values['sender']);}
        else $valid=false;
        if(!$valid)throw new InvalidArgumentException('Absender: leer für dynamische Vergabe, sonst 1–11 Buchstaben/Ziffern oder internationale Rufnummer.');
        $values['max_segments']=filter_var($input['max_segments']??null,FILTER_VALIDATE_INT);
        if($values['max_segments']<1||$values['max_segments']>10)throw new InvalidArgumentException('Maximal 1 bis 10 SMS-Segmente wählen.');
        $token=trim($input['token']??'');
        if(strlen($token)>2000||preg_match('/[\x00-\x20\x7f]/',$token))throw new InvalidArgumentException('Ungültiger API-Zugang.');
        $this->pdo->beginTransaction();
        try{
            (new SmsAccess($this->pdo))->requireAdmin($actor,$tenant,'settings.manage',true);
            // Serialize creation as well as changes.
            $this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE')->execute([$tenant]);
            $old=$this->settings($tenant,true);
            if((int)$old['revision']!==$revision)throw new PermissionConflict('SMS-Einstellungen wurden inzwischen geändert. Bitte neu laden.');
            $cipher=$token!==''?SmsSecret::encrypt($tenant,$token):($old['token_cipher']??null);
            if(($input['clear_token']??'')==='1')$cipher=null;
            if($values['enabled']&&!$cipher)throw new InvalidArgumentException('Für den Versand einen API-Zugang hinterlegen.');
            $this->pdo->prepare('INSERT INTO tenant_sms_settings(tenant_id,enabled,test_mode,endpoint,sender,sender_type,max_segments,token_cipher,revision,updated_by)
                VALUES(?,?,?,?,?,?,?,?,1,?) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),test_mode=VALUES(test_mode),endpoint=VALUES(endpoint),sender=VALUES(sender),sender_type=VALUES(sender_type),max_segments=VALUES(max_segments),token_cipher=VALUES(token_cipher),revision=revision+1,updated_by=VALUES(updated_by),updated_at=NOW()')
                ->execute([$tenant,...array_values($values),$cipher,$actor]);
            $this->audit($actor,$tenant,'settings',$tenant,$values+['token_changed'=>$token!==''||($input['clear_token']??'')==='1']);
            $this->pdo->commit();
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function userRows(int $actor,int $user):array
    {
        $rows=[];$access=new SmsAccess($this->pdo);
        foreach($access->adminTenants($actor,'users.manage') as $t){
            $s=$this->pdo->prepare('SELECT p.can_send,p.view_others,p.revision,m.status membership FROM users u
                LEFT JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=?
                LEFT JOIN tenant_sms_permissions p ON p.user_id=u.id AND p.tenant_id=? WHERE u.id=?');
            $s->execute([$t['id'],$t['id'],$user]);$r=$s->fetch(PDO::FETCH_ASSOC);
            if($r&&($r['membership']!==null||$r['revision']!==null))$rows[]=$t+$r;
        }
        return $rows;
    }
    public function saveUser(int $actor,int $tenant,int $user,int $revision,bool $send,bool $others):void
    {
        $this->pdo->beginTransaction();
        try{
            (new SmsAccess($this->pdo))->requireAdmin($actor,$tenant,'users.manage',true);
            $s=$this->pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$s->execute([$user]);
            if(!$s->fetchColumn())throw new DomainException('Benutzer nicht gefunden.');
            $s=$this->pdo->prepare("SELECT status FROM user_tenant_memberships WHERE user_id=? AND tenant_id=? FOR UPDATE");$s->execute([$user,$tenant]);
            if(($send||$others)&&$s->fetchColumn()!=='active')throw new DomainException('Der Benutzer benötigt eine aktive Mandantenzuordnung.');
            $s=$this->pdo->prepare('SELECT revision FROM tenant_sms_permissions WHERE tenant_id=? AND user_id=? FOR UPDATE');$s->execute([$tenant,$user]);
            if((int)$s->fetchColumn()!==$revision)throw new PermissionConflict('SMS-Rechte wurden inzwischen geändert. Bitte neu laden.');
            $this->pdo->prepare('INSERT INTO tenant_sms_permissions(tenant_id,user_id,can_send,view_others,revision,updated_by) VALUES(?,?,?,?,1,?)
                ON DUPLICATE KEY UPDATE can_send=VALUES(can_send),view_others=VALUES(view_others),revision=revision+1,updated_by=VALUES(updated_by),updated_at=NOW()')
                ->execute([$tenant,$user,(int)$send,(int)$others,$actor]);
            $this->audit($actor,$tenant,'permissions',$user,['can_send'=>$send,'view_others'=>$others]);$this->pdo->commit();
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function audit(int $actor,int $tenant,string $action,int $subject,array $details):void
    {
        $this->pdo->prepare('INSERT INTO tenant_sms_audit(tenant_id,actor_id,action,subject_id,details) VALUES(?,?,?,?,?)')
            ->execute([$tenant,$actor,$action,$subject,json_encode($details,JSON_THROW_ON_ERROR)]);
    }
}
