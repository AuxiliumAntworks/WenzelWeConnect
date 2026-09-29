<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockEditorRegistry;
use DomainException;
use PDO;

/** Shared country names captured for every supported document block, in its snapshot transaction. */
final class TenantOfferPdfCountries
{
    public function __construct(private readonly PDO $pdo) {}

    public function capture(array $structure,array $content=[]): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Country capture requires snapshot transaction');
        $codes=[];$adapter=new TenantOfferPdfDestinations();$spot=new TenantOfferPdfFreightSpot();$intermodal=new TenantOfferPdfIntermodal();
        foreach($structure['blocks'] as $block){
            $kind=OfferBlockEditorRegistry::kind($block);
            if(!in_array($kind,['destination','service_options','freight_spot','intermodal_route'],true))continue;
            $raw=$block['data_json']??'';
            $data=$raw===''?[]:json_decode($raw,true,64,JSON_THROW_ON_ERROR);
            if(!is_array($data))throw new DomainException('Ungültige Adressdaten.');
            if($kind==='destination'){foreach($adapter->data($block,$data)['destinations'] as $row)$codes[$row['country']]=true;}
            elseif($kind==='service_options')foreach((new TenantOfferPdfServices())->items($block,$data) as $item)foreach($item['countries'] as $code)$codes[$code]=true;
            elseif($kind==='freight_spot')foreach($spot->countryCodes($spot->prepare($block,$data)) as $code)$codes[$code]=true;
            else foreach($intermodal->countryCodes($intermodal->data($block,$data)) as $code)$codes[$code]=true;
        }
        $locations=$content['offer_locations']??[];
        if(!is_array($locations))throw new DomainException('Ungültige Angebotsstandorte.');
        foreach($locations as $location){
            if(!is_array($location))throw new DomainException('Ungültiger Angebotsstandort.');
            $code=strtoupper(trim((string)($location['country_code']??'')));
            if(!preg_match('/^[A-Z]{2}$/D',$code))throw new DomainException('Ungültiges Standortland.');
            $codes[$code]=true;
        }
        if(!$codes)return [];
        $codes=array_keys($codes);sort($codes);
        $query=$this->pdo->prepare('SELECT country_code,name FROM freight_countries WHERE country_code IN ('.implode(',',array_fill(0,count($codes),'?')).')');
        $query->execute($codes);$result=[];
        foreach($query->fetchAll(PDO::FETCH_ASSOC) as $row)$result[$row['country_code']]=$row['name'];
        foreach($codes as $code)if(!isset($result[$code])||trim((string)$result[$code])==='')throw new DomainException('Ländername für PDF-Destination fehlt.');
        ksort($result);return $result;
    }
}
