<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Tenancy\PermissionConflict;
use PDO;
use InvalidArgumentException;
use DomainException;

/** Global catalogue, like tender statuses. Round audits keep the selected wording. */
final class TenderRoundReasonService
{
    public const KEY = 'tender_customer_round_reasons';

    public static function defaults(): array
    {
        return [
            ['code'=>'negotiation','name'=>'Neue Verhandlungsrunde','sort_order'=>10,'is_active'=>1],
            ['code'=>'conditions','name'=>'Nachbessern, da Konditionen nicht gut genug','sort_order'=>20,'is_active'=>1],
        ];
    }

    public static function rows(PDO $pdo, bool $lock = false): array
    {
        $s=$pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=?'.($lock?' FOR UPDATE':''));
        $s->execute([self::KEY]);
        $value=$s->fetchColumn();
        if($value===false)return self::defaults();
        $rows=json_decode((string)$value,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($rows)||!array_is_list($rows))throw new \RuntimeException('Die Anlässe der Kundenrunden sind ungültig gespeichert.');
        return $rows;
    }

    public static function version(array $rows): string
    {
        return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
    }

    public static function options(PDO $pdo): array
    {
        $options=[];
        foreach(self::rows($pdo) as $row)if((int)$row['is_active']===1)$options[$row['code']]=$row['name'];
        return $options;
    }

    public static function label(PDO $pdo, string $code): string
    {
        foreach(self::rows($pdo,true) as $row)if($row['code']===$code&&(int)$row['is_active']===1)return $row['name'];
        throw new InvalidArgumentException('Bitte einen aktiven Anlass für die neue Kundenrunde auswählen.');
    }

    public static function allowed(PDO $pdo, int $actor, bool $write=false): bool
    {
        $lock=$write?' FOR UPDATE':'';
        $s=$pdo->prepare("SELECT status FROM users WHERE id=?".$lock);$s->execute([$actor]);
        if($s->fetchColumn()!=='active')return false;
        if(SysadminAccess::allows($pdo,$actor,$write))return true;
        // Preserve the existing status settings permissions, including Superadmin.
        $s=$pdo->prepare("SELECT r.code,r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?".$lock);$s->execute([$actor]);
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $role)if(strtolower($role['code'])==='superadmin'||strtolower($role['name'])==='superadmin')return true;
        $s=$pdo->prepare('SELECT p.code FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=?'.$lock);$s->execute([$actor]);
        $required=$write?['tenders.view','offers.templates','tenders.edit']:['tenders.view','offers.templates'];
        return !array_diff($required,$s->fetchAll(PDO::FETCH_COLUMN));
    }

    public static function save(PDO $pdo, int $actor, array $input): void
    {
        foreach(['reason_code','reason_name','reason_sort','reason_active'] as $field)if(isset($input[$field])&&!is_array($input[$field]))throw new InvalidArgumentException('Anlässe prüfen.');
        if(!is_string($input['reason_version']??null))throw new InvalidArgumentException('Formularbezug fehlt. Bitte neu laden.');
        $pdo->beginTransaction();
        try{
            if(!self::allowed($pdo,$actor,true))throw new DomainException('Kein Recht, die Anlässe zu verwalten.');
            $old=self::rows($pdo,true);
            if(!hash_equals(self::version($old),$input['reason_version']))throw new PermissionConflict('Die Anlässe wurden inzwischen geändert. Bitte neu laden.');
            $known=array_column($old,null,'code');$rows=[];$names=[];$seen=[];
            foreach($input['reason_name']??[] as $i=>$name){
                $code=$input['reason_code'][$i]??'';$sort=$input['reason_sort'][$i]??'';
                if(!is_string($name)||!is_string($code)||!is_scalar($sort))throw new InvalidArgumentException('Anlässe prüfen.');
                $name=trim($name);
                if($code===''&&$name==='')continue;
                if(($code!==''&&!isset($known[$code]))||isset($seen[$code])&&$code!=='')throw new InvalidArgumentException('Ungültiger oder doppelter Anlass.');
                if($name===''||mb_strlen($name)>160||!mb_check_encoding($name,'UTF-8')||preg_match('/[\x00-\x1f\x7f]/u',$name))throw new InvalidArgumentException('Die Bezeichnung benötigt 1 bis 160 Zeichen ohne Steuerzeichen.');
                $sort=filter_var($sort,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]]);
                if($sort===false)throw new InvalidArgumentException('Sortierung muss zwischen 0 und 10000 liegen.');
                if(isset($names[mb_strtolower($name)]))throw new InvalidArgumentException('Diese Bezeichnung ist bereits vorhanden.');
                if($code==='')$code='reason_'.bin2hex(random_bytes(8));
                $seen[$code]=true;$names[mb_strtolower($name)]=true;
                $rows[]=['code'=>$code,'name'=>$name,'sort_order'=>$sort,'is_active'=>isset($input['reason_active'][$i])?1:0];
            }
            if(array_diff_key($known,$seen))throw new InvalidArgumentException('Bestehende Anlässe dürfen nur deaktiviert werden.');
            if(count($rows)>100)throw new InvalidArgumentException('Maximal 100 Anlässe sind möglich.');
            usort($rows,static fn($a,$b)=>[$a['sort_order'],$a['name'],$a['code']]<=>[$b['sort_order'],$b['name'],$b['code']]);
            $json=json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            if(strlen($json)>60000)throw new InvalidArgumentException('Die Liste der Anlässe ist zu lang.');
            OfferSettingStore::save($pdo,self::KEY,$json,'json','Anlässe neuer Kundenrunden');
            if(self::rows($pdo)!==$rows)throw new \RuntimeException('Die Anlässe konnten nicht vollständig gespeichert werden.');
            $pdo->commit();
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }
}
