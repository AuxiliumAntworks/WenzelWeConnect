<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;
/** Local append-only comments, isolated from global lead/calendar/notification side effects. */
final class TenantOfferComment
{
    public function __construct(private PDO $pdo){}
    public static function enabled():bool{return OfferReadMode::enabled()&&TenantWorkspace::enabled()&&Env::get('TENANT_OFFER_COMMENTS')==='1';}
    public function allowed(int $actor,int $tenant,int $offer):bool
    {
        $permission=new OfferObjectPermission($this->pdo);
        foreach(['action.offers.view','action.offers.comment.create'] as $action)if(!$permission->permits($actor,$tenant,$offer,$action))return false;
        $s=$this->pdo->prepare('SELECT id FROM offers WHERE tenant_id=? AND id=? AND hidden_at IS NULL');$s->execute([$tenant,$offer]);return (bool)$s->fetchColumn();
    }
    public function create(int $actor,int $tenant,int $offer,string $requestKey,string $body):int
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$requestKey))throw new InvalidArgumentException('Ungültiger Formularbezug.');
        if(!mb_check_encoding($body,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$body))throw new InvalidArgumentException('Ungültiger Kommentartext.');
        $body=trim(str_replace(["\r\n","\r"],"\n",$body));
        if($body===''||mb_strlen($body)>10000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$body))throw new InvalidArgumentException('Bitte 1 bis 10.000 Zeichen ohne Steuerzeichen eingeben.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            if(!$this->allowed($actor,$tenant,$offer))throw new DomainException('Keine Berechtigung zum Kommentieren dieses Angebots.');
            $s=$this->pdo->prepare('SELECT id FROM offers WHERE tenant_id=? AND id=? AND hidden_at IS NULL FOR UPDATE');$s->execute([$tenant,$offer]);if(!$s->fetchColumn())throw new DomainException('Angebot nicht verfügbar.');
            $s=$this->pdo->prepare('SELECT id,offer_id,body FROM tenant_offer_comments WHERE tenant_id=? AND created_by=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$requestKey]);$existing=$s->fetch(PDO::FETCH_ASSOC);
            if($existing){
                if((int)$existing['offer_id']!==$offer||$existing['body']!==$body)throw new PermissionConflict('Dieses Formular wurde bereits für einen anderen Kommentar verwendet. Bitte neu laden.');
                $this->pdo->commit();return (int)$existing['id'];
            }
            $s=$this->pdo->prepare('INSERT INTO tenant_offer_comments(tenant_id,offer_id,created_by,body,request_key) VALUES(?,?,?,?,?)');$s->execute([$tenant,$offer,$actor,$body,$requestKey]);
            // AuditedPDO may insert its own audit row; resolve the ID by our unique request identity.
            $s=$this->pdo->prepare('SELECT id FROM tenant_offer_comments WHERE tenant_id=? AND created_by=? AND request_key=? AND offer_id=?');$s->execute([$tenant,$actor,$requestKey,$offer]);$id=(int)$s->fetchColumn();
            if($id<1)throw new \RuntimeException('Kommentar konnte nicht verifiziert werden.');
            $s=$this->pdo->prepare('INSERT INTO tenant_offer_comment_audit(tenant_id,comment_id,actor_id) VALUES(?,?,?)');$s->execute([$tenant,$id,$actor]);
            $this->pdo->commit();return $id;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
