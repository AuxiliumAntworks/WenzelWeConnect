<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockEditorRegistry;
use DomainException;
use PDO;

/** Capture only the title used by a linked price label, after explicit resource authorization. */
final class TenantOfferPdfServiceReferences
{
    public function __construct(private readonly PDO $pdo) {}

    public function capture(int $tenant,array $structure): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Service references require snapshot transaction');
        $ids=[];
        foreach($structure['blocks'] as $block){
            if(OfferBlockEditorRegistry::kind($block)!=='service_options')continue;
            $raw=$block['data_json']??'';$data=$raw===''?[]:json_decode($raw,true,64,JSON_THROW_ON_ERROR);
            if(!is_array($data))throw new DomainException('Ungültige Leistungsdaten.');
            foreach((new TenantOfferPdfServices())->items($block,$data) as $item)if(!empty($item['linked_service_option_id']))$ids[(int)$item['linked_service_option_id']]=true;
        }
        if(count($ids)>500)throw new DomainException('Zu viele verknüpfte Leistungen.');
        $resources=new TenantOfferResources($this->pdo);$result=[];
        if(!$ids)return ['tenant_id'=>$tenant,'items'=>[]];
        $query=$this->pdo->prepare('SELECT id,title FROM offer_service_options WHERE id=?');
        foreach(array_keys($ids) as $id){
            $resources->require($tenant,'service',$id);$query->execute([$id]);$row=$query->fetch(PDO::FETCH_ASSOC);
            if(!$row||trim((string)$row['title'])==='')throw new DomainException('Verknüpfte Leistungsbezeichnung fehlt.');
            $result[$id]=['id'=>$id,'title'=>(string)$row['title']];
        }
        ksort($result);return ['tenant_id'=>$tenant,'items'=>$result];
    }
}
