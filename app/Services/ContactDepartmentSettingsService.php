<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Tenancy\{TenantContactAuthority,TenantContactScope};
use DomainException;
use PDO;
use Throwable;

/** Shared department catalogue; mailbox assignments are a separate tenant setting. */
final class ContactDepartmentSettingsService
{
    public static function save(PDO $pdo,array $post,string $section='departments',?int $actor=null,?int $tenant=null): int
    {
        $name=trim((string)($post['name']??''));$id=(int)($post['id']??0);
        if($name===''||mb_strlen($name)>150)throw new DomainException('Bitte einen Abteilungsnamen mit höchstens 150 Zeichen eingeben.');
        $pdo->beginTransaction();
        try{
            if($tenant!==null)(new TenantContactAuthority($pdo))->require((int)$actor,$tenant,true);
            $before=null;
            if($id>0){$s=$pdo->prepare('SELECT * FROM wenzel_contact_departments WHERE id=? FOR UPDATE');$s->execute([$id]);$before=$s->fetch(PDO::FETCH_ASSOC);if(!$before)throw new DomainException('Abteilung nicht gefunden.');}
            if($tenant!==null&&$id>0&&(!is_string($post['version']??null)||!hash_equals((new \App\Tenancy\TenantDepartmentContacts($pdo))->version($tenant,$id),(string)$post['version'])))throw new \App\Tenancy\PermissionConflict('Die Abteilung wurde zwischenzeitlich geändert.');
            $data=[$name,max(0,(int)($post['sort_order']??100)),isset($post['is_active'])?1:0];
            if($id>0)$pdo->prepare('UPDATE wenzel_contact_departments SET name=?,sort_order=?,is_active=?,updated_at=NOW() WHERE id=?')->execute([...$data,$id]);
            else{
                $insert=function(PDO $p)use($data,&$id):void{$p->prepare('INSERT INTO wenzel_contact_departments(name,sort_order,is_active,created_at,updated_at) VALUES(?,?,?,NOW(),NOW())')->execute($data);$id=(int)$p->lastInsertId();};
                if(method_exists($pdo,'withoutAudit'))$pdo->withoutAudit($insert);else $insert($pdo);
            }
            if($tenant===null){
                $mail=(int)($post['order_mail_contact_id']??0);
                if($mail>0&&!OfferContactRoleService::isValid($pdo,$mail,'mailbox'))throw new DomainException('Ungültige Auftragsmail.');
                $pdo->prepare('UPDATE wenzel_contact_departments SET order_mail_contact_id=? WHERE id=?')->execute([$mail?:null,$id]);
            }else {
                if(!empty($post['_legacy_mailbox'])){
                    $mail=(int)($post['order_mail_contact_id']??0);
                    if($mail){TenantContactScope::requireContact($pdo,$tenant,$mail,true,true);if(!OfferContactRoleService::isValid($pdo,$mail,'mailbox'))throw new DomainException('Ungültige Auftragsmail.');}
                    $pdo->prepare('INSERT INTO tenant_department_contact_settings(tenant_id,department_id,order_mail_contact_id,revision) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE order_mail_contact_id=VALUES(order_mail_contact_id),revision=revision+1')->execute([$tenant,$id,$mail?:null]);
                }
                TenantContactScope::audit($pdo,(int)$actor,$tenant,'contact.global_department',$id,$before,['id'=>$id,'name'=>$data[0],'sort_order'=>$data[1],'is_active'=>$data[2]]);
            }
            $pdo->commit();return $id;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
