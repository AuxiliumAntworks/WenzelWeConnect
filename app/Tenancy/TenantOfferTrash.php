<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Auth\TrashPermission;
use App\Core\Env;
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;
final class TenantOfferTrash
{
    public function __construct(private PDO $pdo){}
    public static function enabled():bool{return OfferReadMode::enabled()&&TenantWorkspace::enabled()&&Env::get('TENANT_OFFER_TRASH')==='1';}
    private function offer(int $actor,int $tenant,int $offer,bool $restore,bool $lock=false):array
    {
        // Nutzerauftrag 09.11.2026: zusätzlich globale Berechtigung „Angebote löschen“ (live, beim Schreiben gesperrt).
        if(!TrashPermission::allows($this->pdo,$actor,TrashPermission::OFFERS,$lock))throw new DomainException('Keine Berechtigung zum Löschen von Angeboten.');
        $p=new OfferObjectPermission($this->pdo);
        $actions=['view',$restore?'trash.restore':'trash.move'];if($restore)$actions[]='trash.view';
        foreach($actions as $action)if(!$p->permits($actor,$tenant,$offer,'action.offers.'.$action))throw new DomainException('Keine Berechtigung für diese Papierkorbaktion.');
        $s=$this->pdo->prepare('SELECT * FROM offers WHERE tenant_id=? AND id=?'.($lock?' FOR UPDATE':''));$s->execute([$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Angebot nicht verfügbar.');
        if((!empty($row['hidden_at']))!==$restore)throw new PermissionConflict('Das Angebot ist nicht mehr im erwarteten Papierkorbzustand. Bitte neu laden.');
        return $row;
    }
    public function context(int $actor,int $tenant,int $offer,bool $restore):?string
    {
        try{return self::version($this->offer($actor,$tenant,$offer,$restore));}catch(DomainException|PermissionConflict){return null;}
    }
    /**
     * Nutzerauftrag 25.11.2026: signierter Formularbezug für „In den Papierkorb“/„Wiederherstellen“ auf der
     * vollständigen Angebotsseite (offers/show). return=show steuert die Weiterleitung wie im Wenzel-Weg.
     * @return array{context?:string,signature?:string} leer, wenn die Aktion nicht zulässig ist
     */
    public function showFormFields(int $actor,int $tenant,int $offer,bool $restore,string $workspace,array &$session):array
    {
        $expected=$this->context($actor,$tenant,$offer,$restore);
        if($expected===null)return [];
        $session['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        return PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>'offers','type'=>$restore?'offer_trash_restore':'offer_trash_hide','subject'=>$offer,'expected'=>$expected,'workspace'=>$workspace,'return'=>'show'],$session['tenant_permission_form_key']);
    }
    public static function version(array $row):string{return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));}
    public function change(int $actor,int $tenant,int $offer,bool $restore,string $expected,string $reason=''):void
    {
        if(!mb_check_encoding($reason,'UTF-8')||preg_match('/[\x00-\x1f\x7f]/u',$reason)||mb_strlen($reason)>250)throw new InvalidArgumentException('Grund: höchstens 250 Zeichen ohne Steuerzeichen.');
        $reason=trim($reason);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            $row=$this->offer($actor,$tenant,$offer,$restore,true);
            if(!hash_equals(self::version($row),$expected))throw new PermissionConflict('Das Angebot wurde inzwischen geändert. Bitte neu laden.');
            $set=$restore?'hidden_at=NULL,hidden_by=NULL,hidden_reason=NULL,restored_at=NOW(),restored_by=:actor':'hidden_at=NOW(),hidden_by=:actor,hidden_reason=:reason';
            $params=[':actor'=>$actor,':tenant'=>$tenant,':offer'=>$offer,':revision'=>$row['tenant_trash_revision']];if(!$restore)$params[':reason']=$reason!==''?$reason:null;
            $s=$this->pdo->prepare('UPDATE offers SET '.$set.',updated_at=NOW(),tenant_trash_revision=tenant_trash_revision+1 WHERE tenant_id=:tenant AND id=:offer AND tenant_trash_revision=:revision');$s->execute($params);
            if($s->rowCount()!==1)throw new PermissionConflict('Angebot wurde inzwischen geändert.');
            $s=$this->pdo->prepare('INSERT INTO tenant_offer_trash_audit(tenant_id,offer_id,actor_id,action,reason,revision) VALUES(?,?,?,?,?,?)');$s->execute([$tenant,$offer,$actor,$restore?'restore':'hide',$restore?'':$reason,(int)$row['tenant_trash_revision']+1]);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function page(int $actor,int $tenant,string $query='',int $after=0):array
    {
        if($after<0||!mb_check_encoding($query,'UTF-8')||mb_strlen($query)>200)throw new InvalidArgumentException('Ungültige Suche.');
        (new TenantAccess($this->pdo))->requireForUser($actor,$tenant);
        if(!TrashPermission::allows($this->pdo,$actor,TrashPermission::OFFERS))throw new DomainException('Kein Leserecht für diesen Papierkorb.');
        $resolver=new OfferActionPermissionResolver($this->pdo);foreach(['view','trash.view'] as $a)if(!$resolver->resolve($actor,$tenant,'action.offers.'.$a)->permissionGranted)throw new DomainException('Kein Leserecht für diesen Papierkorb.');
        $view=OfferReadFilter::forUser($actor,$tenant);$trash=OfferReadFilter::forAction($actor,$tenant,'action.offers.trash.view','trash_');
        $where=implode(' AND ',array_merge($view['where'],$trash['where']));
        $s=$this->pdo->prepare("SELECT o.id,o.offer_number,o.title,o.status,o.hidden_at,o.hidden_by,o.hidden_reason,c.name AS customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE $where AND o.hidden_at IS NOT NULL AND o.id>:after AND CONCAT_WS(' ',o.offer_number,o.title,c.name) LIKE :query ESCAPE '!' ORDER BY o.id LIMIT 51");
        $s->execute($view['params']+$trash['params']+[':after'=>$after,':query'=>'%'.str_replace(['!','%','_'],['!!','!%','!_'],trim($query)).'%']);
        $rows=$s->fetchAll(PDO::FETCH_ASSOC);$more=count($rows)>50;if($more)array_pop($rows);
        return ['rows'=>$rows,'more'=>$more,'next'=>$more?(int)$rows[49]['id']:null];
    }
}
