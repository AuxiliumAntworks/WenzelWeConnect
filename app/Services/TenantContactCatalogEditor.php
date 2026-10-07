<?php
declare(strict_types=1);
namespace App\Services;
use App\Tenancy\{TenantContactAuthority,TenantContactScope};
use DomainException;
use PDO;
use Throwable;

final class TenantContactCatalogEditor
{
    public static function save(PDO $pdo,int $actor,int $tenant,string $kind,array $post): int
    {
        $table=match($kind){'area'=>'wenzel_contact_areas','role'=>'wenzel_contact_roles',default=>throw new DomainException('Unbekannter Katalog.')};
        $id=(int)($post['id']??0);$name=trim((string)($post['name']??''));
        if($name===''||mb_strlen($name)>150)throw new DomainException('Bitte einen Namen mit höchstens 150 Zeichen eingeben.');
        $values=['name'=>$name,'sort_order'=>max(0,(int)($post['sort_order']??100)),'is_active'=>isset($post['is_active'])?1:0];
        if($kind==='role'){$code=trim((string)($post['code']??''));if($code==='')$code=strtolower(trim((string)preg_replace('/[^a-z0-9]+/i','_',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name)?:$name),'_'));if($code===''||mb_strlen($code)>80||str_contains($code,"\0"))throw new DomainException('Ungültiger Rollencode.');$values['code']=$code;}
        $pdo->beginTransaction();
        try{
            (new TenantContactAuthority($pdo))->require($actor,$tenant,true);
            $before=null;if($id>0){$s=$pdo->prepare('SELECT * FROM '.$table.' WHERE id=? FOR UPDATE');$s->execute([$id]);$before=$s->fetch(PDO::FETCH_ASSOC);if(!$before)throw new DomainException('Katalogeintrag nicht gefunden.');}
            $write=function(PDO $p)use($table,$values,&$id):void{
                if($id>0)$p->prepare('UPDATE '.$table.' SET '.implode(',',array_map(static fn($key)=>$key.'=?',array_keys($values))).',updated_at=NOW() WHERE id=?')->execute([...array_values($values),$id]);
                else{$p->prepare('INSERT INTO '.$table.'('.implode(',',array_keys($values)).',created_at,updated_at) VALUES('.implode(',',array_fill(0,count($values),'?')).',NOW(),NOW())')->execute(array_values($values));$id=(int)$p->lastInsertId();}
            };
            if(method_exists($pdo,'withoutAudit'))$pdo->withoutAudit($write);else $write($pdo);
            TenantContactScope::audit($pdo,$actor,$tenant,'contact.global_'.$kind,$id,$before,$values);
            $pdo->commit();return $id;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
