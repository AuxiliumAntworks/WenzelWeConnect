<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\SeaFreightOfferService;
use App\Services\SeaFreightRenderer;
use DomainException;

/** Pure adapter for the Seefracht data and catalogs captured in an offer block. */
final class TenantOfferPdfSeaFreight
{
    private const MAX_JSON_BYTES=2_000_000;
    private const MAX_RELATIONS=200;
    private const MAX_CATALOG_ITEMS=250;
    private const MAX_NODES=20_000;
    private const MAX_TEXT_BYTES=200_000;

    public function prepare(array $block,array $data): array
    {
        $instanceRaw=(string)($block['data_json']??'');
        $this->assertJsonSize($instanceRaw);
        if($data===[]&&str_starts_with(ltrim($instanceRaw),'['))throw new DomainException('Ungültige PDF-Seefrachtdaten.');
        $instance=$this->payload($data,'Ungültige PDF-Seefrachtdaten.');
        $defaultRaw=(string)($block['library_default_data_json']??$block['default_data_json']??'');
        $defaults=$this->payload($this->decode($defaultRaw,'Ungültige PDF-Seefracht-Vorlage.'),'Ungültige PDF-Seefracht-Vorlage.');
        foreach(['relations','block_costs','valid_until','validity_basis','extra_definitions','carrier_options','incoterm_definitions','load_equipment_options','show_incoterm_legend_pdf'] as $key){
            $missing=!array_key_exists($key,$instance)||$instance[$key]===null||$instance[$key]===''||(is_array($instance[$key])&&$instance[$key]===[]);
            if($missing&&array_key_exists($key,$defaults))$instance[$key]=$defaults[$key];
        }
        $this->assertSeaData($instance);
        $effective=SeaFreightOfferService::effectiveData($instance);
        if(count($effective['relations'])>self::MAX_RELATIONS)throw new DomainException('Zu viele PDF-Seefracht-Relationen.');
        foreach(['page_break_before','page_break_after','page_break_mode','keep_together','text_align','post_content'] as $key)if(array_key_exists($key,$data))$effective[$key]=$data[$key];
        return $effective;
    }

    public function render(array $stand,array $data): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        $layout=(new TenantOfferPdfLayout())->build($stand);
        return SeaFreightRenderer::pdfHtml($data,(float)$layout['settings']['font_size_base']);
    }

    private function payload(array $data,string $message): array
    {
        if(array_key_exists('sea_freight',$data)){
            if(!is_array($data['sea_freight'])||(array_is_list($data['sea_freight'])&&$data['sea_freight']!==[]))throw new DomainException($message);
            return $data['sea_freight'];
        }
        return $data;
    }

    private function decode(string $raw,string $message): array
    {
        $this->assertJsonSize($raw);
        if($raw==='')return [];
        try{$data=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException($message,0,$error);}
        $trimmed=ltrim($raw);
        if(!is_array($data)||(array_is_list($data)&&$data!==[])||($data===[]&&str_starts_with($trimmed,'[')))throw new DomainException($message);
        return $data;
    }

    private function assertSeaData(array $data): void
    {
        $nodes=0;$this->assertTree($data,0,$nodes);
        $relations=$data['relations']??[];
        if(!is_array($relations)||!array_is_list($relations)||count($relations)>self::MAX_RELATIONS)throw new DomainException('Ungültige PDF-Seefracht-Relationen.');
        foreach($relations as $relation)if(!is_array($relation)||array_is_list($relation))throw new DomainException('Ungültige PDF-Seefracht-Relation.');
        foreach(['carrier_options','extra_definitions','incoterm_definitions','load_equipment_options'] as $key){
            if(isset($data[$key])&&(!is_array($data[$key])||count($data[$key])>self::MAX_CATALOG_ITEMS))throw new DomainException('Ungültiger PDF-Seefracht-Katalog.');
        }
        if(isset($data['block_costs'])&&!is_array($data['block_costs']))throw new DomainException('Ungültige PDF-Seefracht-Kosten.');
        foreach(['valid_until','validity_basis','show_incoterm_legend_pdf'] as $key)if(array_key_exists($key,$data)&&!is_scalar($data[$key])&&$data[$key]!==null)throw new DomainException('Ungültiges PDF-Seefrachtfeld.');
    }

    private function assertTree(mixed $value,int $depth,int &$nodes): void
    {
        if(++$nodes>self::MAX_NODES||$depth>10)throw new DomainException('PDF-Seefrachtdaten sind zu umfangreich.');
        if(is_array($value)){foreach($value as $child)$this->assertTree($child,$depth+1,$nodes);return;}
        if(!is_scalar($value)&&$value!==null)throw new DomainException('Ungültiger Wert in PDF-Seefrachtdaten.');
        if(is_string($value)&&strlen($value)>self::MAX_TEXT_BYTES)throw new DomainException('PDF-Seefrachttext ist zu groß.');
    }

    private function assertJsonSize(string $raw): void
    {
        if(strlen($raw)>self::MAX_JSON_BYTES)throw new DomainException('PDF-Seefrachtdaten sind zu groß.');
    }
}
