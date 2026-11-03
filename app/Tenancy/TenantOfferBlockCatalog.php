<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockOrderingService;
use App\Services\OfferBlockSectorService;
use App\Services\OfferStructureLayout;
use App\Services\OfferValidationService;
use PDO;

/** Existing library/candidate projections inside the caller's authorized offer snapshot. */
final class TenantOfferBlockCatalog
{
    public function __construct(private readonly PDO $pdo) {}

    public function available(int $actor,int $tenant,int $offer): array
    {
        $this->authorize($actor,$tenant,$offer);
        $pdo=$this->pdo;
        $sectorReady=\App\Core\DatabaseSchema::hasColumn($pdo,'offer_blocks','sector_code')&&\App\Core\DatabaseSchema::tableExists($pdo,'offer_block_sectors');
        $sectorSelect=$sectorReady?',b.sector_code,s.name sector_name':',"general" sector_code,"Allgemein" sector_name';
        $sectorJoin=$sectorReady?' LEFT JOIN offer_block_sectors s ON s.code=b.sector_code':'';
        $sectorOrder=$sectorReady?'COALESCE(s.sort_order,10),':'';
        // Picker-only metadata keeps existing structure authorization and catalog ordering unchanged.
        $rows=$pdo->query('SELECT b.id,b.name,b.code,b.description,b.block_type,b.config_json picker_config_json,b.group_code,b.default_display_number,b.default_title,b.sort_order,c.name category_name,g.name group_name'.$sectorSelect.' FROM offer_blocks b JOIN offer_block_categories c ON c.id=b.category_id LEFT JOIN offer_block_groups g ON g.code=b.group_code'.$sectorJoin.' WHERE b.is_active=1 AND b.code<>"custom.text.kontaktdaten" AND COALESCE(b.group_code,"")<>"corporate_contact" ORDER BY '.$sectorOrder.'b.group_code,b.sort_order,b.name')->fetchAll(PDO::FETCH_ASSOC);
        $resources=new TenantOfferResources($pdo);
        $rows=$resources->filter($tenant,'block',$rows);
        $rows=\App\Services\OfferServiceSections::catalogForOffer($rows,\App\Services\OfferServiceSections::forOffer($pdo,$offer));
        if(!$rows)return [];
        $rules=(new TenantOfferStructureRules($pdo))->capture($tenant);
        $layout=new OfferStructureLayout($rules);
        foreach($rows as $row){$area=$layout->area($row);$parent=$layout->parentAreaForChild($area);if(!isset($rules[$area])||($parent!==''&&!isset($rules[$parent])))throw new \DomainException('Strukturregel für diesen Angebotsbereich ist nicht freigegeben.');}
        // The picker orders raw configured areas, including inactive entries, as in the legacy service.
        $order=$pdo->query("SELECT id,area_key,label,COALESCE(parent_key,'') parent_key,sort_order,numbering_enabled,is_superblock,is_active FROM offer_structure_rules ORDER BY sort_order,id")->fetchAll(PDO::FETCH_ASSOC);
        $order=$resources->filter($tenant,'structure_rule',$order);
        $rows=OfferBlockOrderingService::sortTemplates($rows,$order,$layout);
        $sectors=OfferBlockSectorService::forBlocks($pdo,$rows);
        foreach($rows as &$row)$row['picker_sector_label']=$sectors[(int)$row['id']]['picker_label'];
        unset($row);
        return $rows;
    }

    public function candidates(int $actor,int $tenant,int $offer,string $group): array
    {
        $this->authorize($actor,$tenant,$offer);
        $resources=new TenantOfferResources($this->pdo);
        // Authorization precedes both the 50-result cap and preferred-placeholder fallback.
        return OfferValidationService::groupCandidateBlocks($this->pdo,$group,
            static fn(array $rows):array=>$resources->filter($tenant,'block',$rows));
    }

    private function authorize(int $actor,int $tenant,int $offer): void
    {
        if(!OfferReadMode::enabled())throw new \DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if(!$this->pdo->inTransaction())throw new \LogicException('Offer block catalog requires a snapshot transaction.');
        (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'view');
    }
}
