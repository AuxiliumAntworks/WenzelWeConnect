<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;

/** Ownership or an explicit grant; absence never means shared. */
final class TenantOfferResources
{
    public const TABLES=[
        'service'=>'offer_service_options','company'=>'offer_companies','template'=>'offer_templates','block'=>'offer_blocks',
        'block_template'=>'offer_block_template_sets','text_template'=>'offer_text_templates',
        'structure_rule'=>'offer_structure_rules','tariff'=>'freight_tariff_sets','zone_model'=>'freight_zone_models',
    ];
    public function __construct(private readonly PDO $pdo) {}
    public function permitted(int $tenant,string $kind,int $id): bool
    {
        $table=self::TABLES[$kind]??throw new \InvalidArgumentException('Unbekannte Angebotsressource.');
        $s=$this->pdo->prepare('SELECT r.resource_id FROM tenant_offer_resources r JOIN '.$table.' item ON item.id=r.resource_id WHERE r.resource_kind=? AND r.resource_id=? AND (r.owner_tenant_id=? OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind=r.resource_kind AND g.resource_id=r.resource_id AND g.tenant_id=?))');
        $s->execute([$kind,$id,$tenant,$tenant]);return (bool)$s->fetchColumn();
    }
    public function require(int $tenant,string $kind,int $id): void
    {
        if(!$this->permitted($tenant,$kind,$id))throw new DomainException('Kalkulationsgrundlage oder Vorlage ist für diesen Mandanten nicht freigegeben.');
    }
    public function filter(int $tenant,string $kind,array $rows): array
    {
        $table=self::TABLES[$kind]??throw new \InvalidArgumentException('Unbekannte Angebotsressource.');
        $ids=array_values(array_unique(array_map(static fn(array $row): int => (int)$row['id'],$rows)));
        $allowed=[];
        foreach(array_chunk($ids,500) as $chunk) {
            $s=$this->pdo->prepare('SELECT r.resource_id FROM tenant_offer_resources r JOIN '.$table.' item ON item.id=r.resource_id WHERE r.resource_kind=? AND r.resource_id IN ('.implode(',',array_fill(0,count($chunk),'?')).') AND (r.owner_tenant_id=? OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind=r.resource_kind AND g.resource_id=r.resource_id AND g.tenant_id=?))');
            $s->execute([$kind,...$chunk,$tenant,$tenant]);
            foreach($s->fetchAll(PDO::FETCH_COLUMN) as $id)$allowed[(int)$id]=true;
        }
        return array_values(array_filter($rows,static fn(array $row): bool => isset($allowed[(int)$row['id']])));
    }
}
