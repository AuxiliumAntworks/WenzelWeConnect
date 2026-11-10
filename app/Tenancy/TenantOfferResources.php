<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;

/** Confirmed global catalogs; all other resources require ownership or an explicit grant. */
final class TenantOfferResources
{
    public const TABLES=[
        'service'=>'offer_service_options','company'=>'offer_companies','template'=>'offer_templates','block'=>'offer_blocks',
        'block_template'=>'offer_block_template_sets','text_template'=>'offer_text_templates',
        'structure_rule'=>'offer_structure_rules','tariff'=>'freight_tariff_sets','zone_model'=>'freight_zone_models',
    ];
    // zone_model: user decision C14 (2026-11-04) – zone models apply to all tenants; freight imports create missing ones.
    public const GLOBAL_KINDS=['service','block','block_template','structure_rule','zone_model'];

    public static function isGlobal(string $kind): bool
    {
        return in_array($kind,self::GLOBAL_KINDS,true);
    }

    /**
     * User decision 09.11.2026: catalog tariff sets of the legacy owner (registered to it or unregistered, not imported
     * in an offer: matrix_key "offer_import_…") are readable by every tenant, including future ones. Changing them
     * stays with the owner (LegacyOfferTenantGate::tariff requires ownership for writes). SQL condition for "<alias>.id".
     */
    public static function sharedTariffCondition(PDO $pdo,string $alias): string
    {
        if(preg_match('/^[a-z_]+$/',$alias)!==1)throw new \InvalidArgumentException('Ungültiger Tabellenalias.');
        try{$owner=TenantLegacyOwner::id($pdo);}catch(DomainException|\PDOException){return '1=0';}
        $catalog=\App\Core\DatabaseSchema::hasColumn($pdo,'freight_tariff_sets','matrix_key')
            ? "SUBSTR(COALESCE(".$alias.".matrix_key,''),1,13)<>'offer_import_' AND " : '';
        return '('.$catalog.'NOT EXISTS(SELECT 1 FROM tenant_offer_resources shared_owner WHERE shared_owner.resource_kind=\'tariff\''
            .' AND shared_owner.resource_id='.$alias.'.id AND shared_owner.owner_tenant_id<>'.$owner.'))';
    }

    /** Owned by or granted to the tenant (placeholders: kind, tenant, tenant). */
    private const OWN_OR_GRANTED='EXISTS(SELECT 1 FROM tenant_offer_resources r WHERE r.resource_kind=? AND r.resource_id=item.id AND (r.owner_tenant_id=? OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind=r.resource_kind AND g.resource_id=r.resource_id AND g.tenant_id=?)))';

    public function __construct(private readonly PDO $pdo) {}
    public function permitted(int $tenant,string $kind,int $id): bool
    {
        $table=self::TABLES[$kind]??throw new \InvalidArgumentException('Unbekannte Angebotsressource.');
        if(self::isGlobal($kind)){
            $s=$this->pdo->prepare('SELECT item.id FROM '.$table.' item WHERE item.id=? AND EXISTS(SELECT 1 FROM app_tenants WHERE id=?)');
            $s->execute([$id,$tenant]);return (bool)$s->fetchColumn();
        }
        if($kind==='tariff'){
            $s=$this->pdo->prepare('SELECT item.id FROM '.$table.' item WHERE item.id=? AND ('.self::OWN_OR_GRANTED.$this->sharedTariffBranch($tenant).')');
            $s->execute([$id,$kind,$tenant,$tenant]);return (bool)$s->fetchColumn();
        }
        $s=$this->pdo->prepare('SELECT r.resource_id FROM tenant_offer_resources r JOIN '.$table.' item ON item.id=r.resource_id WHERE r.resource_kind=? AND r.resource_id=? AND (r.owner_tenant_id=? OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind=r.resource_kind AND g.resource_id=r.resource_id AND g.tenant_id=?))');
        $s->execute([$kind,$id,$tenant,$tenant]);return (bool)$s->fetchColumn();
    }
    /** " OR <shared catalog tariff of an existing tenant>" for alias item; empty without a determinable legacy owner. */
    private function sharedTariffBranch(int $tenant): string
    {
        $shared=self::sharedTariffCondition($this->pdo,'item');
        return $shared==='1=0' ? '' : ' OR ('.$shared.' AND EXISTS(SELECT 1 FROM app_tenants WHERE id='.$tenant.'))';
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
            if(self::isGlobal($kind)){
                $s=$this->pdo->prepare('SELECT item.id FROM '.$table.' item WHERE item.id IN ('.implode(',',array_fill(0,count($chunk),'?')).') AND EXISTS(SELECT 1 FROM app_tenants WHERE id=?)');
                $s->execute([...$chunk,$tenant]);
            }elseif($kind==='tariff'){
                $s=$this->pdo->prepare('SELECT item.id FROM '.$table.' item WHERE item.id IN ('.implode(',',array_fill(0,count($chunk),'?')).') AND ('.self::OWN_OR_GRANTED.$this->sharedTariffBranch($tenant).')');
                $s->execute([...$chunk,$kind,$tenant,$tenant]);
            }else{
            $s=$this->pdo->prepare('SELECT r.resource_id FROM tenant_offer_resources r JOIN '.$table.' item ON item.id=r.resource_id WHERE r.resource_kind=? AND r.resource_id IN ('.implode(',',array_fill(0,count($chunk),'?')).') AND (r.owner_tenant_id=? OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind=r.resource_kind AND g.resource_id=r.resource_id AND g.tenant_id=?))');
            $s->execute([$kind,...$chunk,$tenant,$tenant]);
            }
            foreach($s->fetchAll(PDO::FETCH_COLUMN) as $id)$allowed[(int)$id]=true;
        }
        return array_values(array_filter($rows,static fn(array $row): bool => isset($allowed[(int)$row['id']])));
    }
}
