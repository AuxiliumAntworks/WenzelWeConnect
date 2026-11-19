<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;
/** First local write slice: preparation only, no approval reset, archive or delivery side effects. */
final class TenantOfferStatus
{
    public const OPTIONS=['draft'=>'Entwurf','prepared'=>'Vorbereitet','created'=>'Angelegt','review'=>'In Prüfung'];
    public function __construct(private PDO $pdo){}
    public static function enabled():bool{return OfferReadMode::enabled()&&TenantWorkspace::enabled()&&Env::get('TENANT_OFFER_STATUS_WRITES')==='1';}
    private function offer(int $actor,int $tenant,int $offer,bool $lock=false):array
    {
        (new TenantAccess($this->pdo))->requireForUser($actor,$tenant);
        $permissions=new OfferObjectPermission($this->pdo);
        foreach(['action.offers.view','action.offers.status.change'] as $action)if(!$permissions->permits($actor,$tenant,$offer,$action))throw new DomainException('Keine Berechtigung zur Statusänderung dieses Angebots.');
        $s=$this->pdo->prepare('SELECT * FROM offers WHERE tenant_id=? AND id=? AND hidden_at IS NULL'.($lock?' FOR UPDATE':''));$s->execute([$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Angebot nicht verfügbar.');
        return $row;
    }
    private static function preparatory(array $row):bool
    {
        if(!isset(self::OPTIONS[$row['status']]))return false;
        foreach(['sent_at','delivered_at','downloaded_at','viewed_at','accepted_at','rejected_at','approval_requested_at','approval_decided_at','sent_edit_unlocked_at'] as $field)if(!empty($row[$field]))return false;
        return empty($row['approval_status'])||$row['approval_status']==='not_requested';
    }
    public function options():array
    {
        // Bezeichnung aus den Statuseinstellungen (gemeinsam mit dem Wenzel-Pfad), Auswahl auf vorbereitende Status begrenzt.
        $out=[];foreach($this->pdo->query("SELECT status_key,label FROM offer_statuses WHERE is_active=1")->fetchAll(PDO::FETCH_ASSOC) as $row){$key=(string)$row['status_key'];if(isset(self::OPTIONS[$key]))$out[$key]=\App\Services\OfferStatusService::label($key,[$key=>trim((string)$row['label'])?:self::OPTIONS[$key]]);}
        return array_intersect_key(self::OPTIONS,$out) ? array_replace(array_intersect_key(self::OPTIONS,$out),$out) : [];
    }
    public static function version(array $offer):string{return hash('sha256',json_encode($offer,JSON_THROW_ON_ERROR));}
    public function context(int $actor,int $tenant,int $offer):?array
    {
        try{$row=$this->offer($actor,$tenant,$offer);}catch(DomainException){return null;}
        if(!self::preparatory($row))return null;
        $options=$this->options();if(!$options)return null;
        return ['expected'=>self::version($row),'status'=>$row['status'],'options'=>$options];
    }
    public function update(int $actor,int $tenant,int $offer,string $expected,string $status):void
    {
        if(!isset(self::OPTIONS[$status]))throw new InvalidArgumentException('Dieser Status benötigt einen noch nicht angeschlossenen Fachablauf.');
        // Serializable reads keep permission/ownership rows stable until the atomic write commits.
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            $row=$this->offer($actor,$tenant,$offer,true);
            if(!isset($this->options()[$status]))throw new InvalidArgumentException('Dieser Angebotsstatus ist deaktiviert.');
            if(!hash_equals(self::version($row),$expected))throw new PermissionConflict('Das Angebot wurde inzwischen geändert. Bitte neu laden.');
            if(!self::preparatory($row))throw new DomainException('Versand- oder Freigabestand erlaubt diesen vorbereitenden Statuswechsel nicht.');
            if($row['status']===$status){$this->pdo->commit();return;}
            $s=$this->pdo->prepare('UPDATE offers SET status=?,updated_by=?,updated_at=NOW(),tenant_status_revision=tenant_status_revision+1 WHERE tenant_id=? AND id=? AND tenant_status_revision=?');$s->execute([$status,$actor,$tenant,$offer,$row['tenant_status_revision']]);
            if($s->rowCount()!==1)throw new PermissionConflict('Das Angebot wurde inzwischen geändert.');
            $s=$this->pdo->prepare('INSERT INTO tenant_offer_status_audit(tenant_id,offer_id,actor_id,old_status,new_status,revision) VALUES(?,?,?,?,?,?)');$s->execute([$tenant,$offer,$actor,$row['status'],$status,(int)$row['tenant_status_revision']+1]);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
