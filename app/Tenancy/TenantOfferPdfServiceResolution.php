<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockDataService;
use App\Services\OfferBlockEditorRegistry;
use App\Services\OfferServiceOptionsService;
use DomainException;
use PDO;

/**
 * Paket C-I (user decision C11, 2026-11-04): transit-time blocks and additional services that the existing editor keeps
 * as references to the central service catalog are resolved for the tenant PDF exactly like the existing PDF does
 * (OfferPdfPresentationService → OfferServiceOptionsService::outputItems). Services are a confirmed global resource.
 *
 * The existing catalog code may run schema DDL, which would implicitly end the read-only snapshot transaction, so the
 * resolution runs before it. Inside the transaction apply() binds the result to the captured block state: any block
 * change in between aborts the PDF instead of mixing two states. The resolved values become part of the PDF stand.
 */
final class TenantOfferPdfServiceResolution
{
    private const FINGERPRINT_FIELDS=['id','block_id','block_code','group_code','data_json','is_enabled','sort_order','document_sort_order','structure_parent_id','updated_at'];

    public function __construct(private readonly PDO $pdo) {}

    /** Outside any transaction, after the caller's authorization. @return array{fingerprint:string,blocks:array<int,list<array>>} */
    public function resolve(int $offerId): array
    {
        if($this->pdo->inTransaction())throw new \LogicException('Service resolution runs before the snapshot transaction');
        // 30.11.2026 (PDF-Laufzeit, alle Mandanten): Bausteinkontext des Angebots einmal je Auflösung aufbereiten.
        return \App\Services\OfferLogisticsContextService::withOfferBlocksCached(fn(): array => $this->resolveBlocks($offerId));
    }

    private function resolveBlocks(int $offerId): array
    {
        $query=$this->pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=? ORDER BY id');
        $query->execute([$offerId]);
        $rows=$query->fetchAll(PDO::FETCH_ASSOC);
        $library=$this->pdo->prepare('SELECT name AS library_name,code AS library_code,block_type,config_json,default_data_json AS library_default_data_json,default_content AS library_default_content,group_code AS library_group_code FROM offer_blocks WHERE id=?');
        $blocks=[];
        foreach($rows as $block){
            if((int)($block['is_enabled']??1)!==1)continue;
            if((int)($block['block_id']??0)>0){
                $library->execute([(int)$block['block_id']]);
                $block+=($library->fetch(PDO::FETCH_ASSOC)?:[]);
            }
            if(OfferBlockEditorRegistry::kind($block)!=='service_options')continue;
            $data=OfferBlockDataService::effectiveInstanceData($block);
            if(!self::referencesCatalog($block,$data))continue;
            $blocks[(int)$block['id']]=array_values(OfferServiceOptionsService::outputItems($block,$data));
        }
        return ['fingerprint'=>self::fingerprint($rows),'blocks'=>$blocks];
    }

    /** Same rule as the existing output: transit time always reads the catalog, additional services until adopted. */
    public static function referencesCatalog(array $block,array $data): bool
    {
        if(OfferServiceOptionsService::isTransitTimeBlock($block))return true;
        return OfferServiceOptionsService::isAdditionalServicesBlock($block)&&!OfferServiceOptionsService::additionalServicesUseOfferSnapshot($data);
    }

    /**
     * Inside the snapshot transaction. The captured content itself stays unchanged (its hash binds approvals and
     * deliveries to the offer state); the result is kept separately in the PDF stand under "service_resolution".
     * @return array<int,string> block id => block data JSON with the resolved service rows
     */
    public function bind(int $tenant,array $content,array $resolution): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Service resolution binding requires snapshot transaction');
        $rows=$content['offer_block_instances']??null;
        if(!is_array($rows))throw new DomainException('Erfasste Angebotsbausteine fehlen.');
        if(!hash_equals((string)($resolution['fingerprint']??''),self::fingerprint($rows)))throw new DomainException('Das Angebot wurde während der PDF-Erstellung geändert. Bitte erneut versuchen.');
        $resources=new TenantOfferResources($this->pdo);$bound=[];
        foreach($rows as $row){
            $id=(int)($row['id']??0);
            if(!isset($resolution['blocks'][$id]))continue;
            $items=$resolution['blocks'][$id];
            foreach($items as $item){
                foreach(['id','source_service_id','linked_service_option_id'] as $field){
                    $serviceId=(int)($item[$field]??0);
                    if($serviceId>0)$resources->require($tenant,'service',$serviceId);
                }
            }
            $data=($row['data_json']??'')===''||$row['data_json']===null?[]:json_decode((string)$row['data_json'],true,512,JSON_THROW_ON_ERROR);
            if(!is_array($data))throw new DomainException('Ungültige PDF-Bausteindaten.');
            $data['service_options']=$items;
            $data['service_options_source']='offer_snapshot';
            $data['tenant_pdf_service_source']='catalog';
            $bound[$id]=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        }
        ksort($bound);
        return $bound;
    }

    /** Structure input: block row with the bound service data from the PDF stand, if any. */
    public static function row(array $stand,array $block): array
    {
        $bound=$stand['service_resolution'][(int)($block['id']??0)]??null;
        if($bound===null)return $block;
        if(!is_string($bound))throw new DomainException('Ungültiger Leistungsstand im PDF.');
        $block['data_json']=$bound;
        return $block;
    }

    /** Block state the resolution depends on (all blocks of the offer: the existing output reads sibling context). */
    public static function fingerprint(array $rows): string
    {
        $values=[];
        foreach($rows as $row){
            $entry=[];
            foreach(self::FINGERPRINT_FIELDS as $field)$entry[$field]=isset($row[$field])?(string)$row[$field]:null;
            $values[]=$entry;
        }
        usort($values,static fn(array $a,array $b):int=>(int)$a['id']<=>(int)$b['id']);
        return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR));
    }
}
