<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use App\Services\OfferCloneService;
final class TenantOfferClone
{
    public function __construct(private readonly PDO $pdo){}
    public function create(int $actor,int $tenant,int $source,string $mode,string $expected,string $request): int
    {
        if(!in_array($mode,['duplicate','version'],true)||!preg_match('/^[a-f0-9]{32}$/D',$request))throw new \InvalidArgumentException('Ungültiger Kopierauftrag.');
        if($this->pdo->inTransaction())throw new \LogicException('Clone owns transaction');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $access=new TenantOfferAccess($this->pdo);$action=$mode==='duplicate'?'duplicate':'version.create';
            $access->requireAction($actor,$tenant,'create');
            $offer=$access->offer($actor,$tenant,$source,$action,true);$access->sameTenantSource($actor,$tenant,$source,$action);
            if(!hash_equals((new TenantOfferWriter($this->pdo))->version($tenant,$source),$expected))throw new PermissionConflict('Ursprungsangebot wurde geändert. Bitte neu öffnen.');
            $s=$this->pdo->prepare('SELECT id FROM tenant_offer_workflow_audit WHERE tenant_id=? AND request_key=?');$s->execute([$tenant,$request]);if($s->fetchColumn())throw new PermissionConflict('Kopierauftrag wurde bereits ausgeführt.');
            $resources=new TenantOfferResources($this->pdo);$resources->require($tenant,'company',(int)$offer['offer_company_id']);
            if(!empty($offer['template_id']))$resources->require($tenant,'template',(int)$offer['template_id']);
            $s=$this->pdo->prepare('SELECT COUNT(*) FROM offer_customer_contacts oc LEFT JOIN customer_contacts cc ON cc.id=oc.customer_contact_id AND cc.customer_id=? WHERE oc.offer_id=? AND cc.id IS NULL');$s->execute([(int)$offer['customer_id'],$source]);
            if((int)$s->fetchColumn()>0)throw new \DomainException('Ursprungsangebot enthält fremde Kundenkontakte.');
            if(!empty($offer['customer_contact_id'])){$s=$this->pdo->prepare('SELECT id FROM customer_contacts WHERE id=? AND customer_id=?');$s->execute([(int)$offer['customer_contact_id'],(int)$offer['customer_id']]);if(!$s->fetchColumn())throw new \DomainException('Hauptkontakt gehört nicht zum Kunden.');}
            (new TenantOfferCalculationAccess($this->pdo))->validate($tenant,(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$source));
            $id=OfferCloneService::create($this->pdo,$source,$actor,$mode,$tenant);
            $this->pdo->prepare('INSERT INTO tenant_offer_creators(tenant_id,offer_id,user_id) VALUES(?,?,?)')->execute([$tenant,$id,$actor]);
            $s=$this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,?,?)');
            $s->execute([$tenant,$id,$actor,$action,$request,json_encode(['source'=>$source,'expected'=>$expected],JSON_THROW_ON_ERROR),json_encode(['version'=>(new TenantOfferWriter($this->pdo))->version($tenant,$id)],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return $id;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
