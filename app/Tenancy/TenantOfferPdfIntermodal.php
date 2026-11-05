<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\IntermodalFtlService;
use App\Services\IntermodalOfferService;
use App\Services\IntermodalRailGeometry;
use App\Services\IntermodalRenderer;
use DomainException;

/** Pure adapter for saved Intermodal relations, terminals, rail geometry and FTL prices. */
final class TenantOfferPdfIntermodal
{
    private const MAX_JSON_BYTES=4_000_000;
    private const MAX_TEXT_BYTES=200_000;
    private const MAX_RELATIONS=50;
    private const MAX_STOPS=50;
    private const MAX_SEGMENTS=100;
    private const MAX_COORDS_PER_SEGMENT=5000;
    private const MAX_COORDS_TOTAL=50000;

    public function prepare(array $block,array $data,array $stand): array
    {
        $normalized=$this->data($block,$data);
        $this->presentation($stand);
        return $normalized;
    }

    public function data(array $block,array $data): array
    {
        $raw=(string)($block['data_json']??'');
        if(strlen($raw)>self::MAX_JSON_BYTES)throw new DomainException('PDF-Intermodaldaten sind zu groß.');
        $this->assertObject($data,'Ungültige PDF-Intermodaldaten.');
        $current=$this->payload($data);
        $defaults=$this->decode((string)($block['library_default_data_json']??$block['default_data_json']??''),'Ungültige PDF-Intermodal-Vorlage.');
        $defaultPayload=$this->payload($defaults);
        $usingDefaults=!$this->hasBusinessData($current)&&$this->hasBusinessData($defaultPayload);
        if($usingDefaults)$current=$defaultPayload;
        $this->assertData($current);
        $normalized=IntermodalOfferService::effectiveData($current);
        $this->assertData($normalized);
        if(isset($normalized['ftl']))IntermodalFtlService::validate($normalized);
        $metadata=$usingDefaults?$defaults:$data;
        foreach(['text_align','page_break_mode','post_content'] as $key)if(array_key_exists($key,$metadata))$normalized[$key]=$metadata[$key];
        return $normalized;
    }

    public function countryCodes(array $data): array
    {
        $codes=[];
        $station=static function(mixed $row)use(&$codes):void{
            if(!is_array($row))return;
            $code=strtoupper(trim((string)($row['country']??$row['country_code']??'')));
            if($code==='')return;
            if(!preg_match('/^[A-Z]{2}$/D',$code))throw new DomainException('Ungültiges PDF-Intermodal-Länderkürzel.');
            $codes[$code]=true;
        };
        foreach($data['stops']??[] as $row)$station($row);
        foreach($data['additional_stops']??[] as $rows)foreach(is_array($rows)?$rows:[] as $row)$station($row);
        foreach($data['rail_connection']['terminals']??[] as $row)$station($row);
        foreach($data['ftl_relations']??[] as $relation){
            foreach(['sender_stops','recipient_stops'] as $key)foreach($relation[$key]??[] as $row)$station($row);
            foreach(['from_terminal','to_terminal'] as $key)$station($relation[$key]??[]);
        }
        $result=array_keys($codes);sort($result);return $result;
    }

    public function render(array $stand,array $data): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        $countries=$stand['destination_countries']??null;
        if(!is_array($countries))throw new DomainException('Erfasste PDF-Ländernamen fehlen.');
        foreach($this->countryCodes($data) as $code)if(!isset($countries[$code])||!is_string($countries[$code])||trim($countries[$code])==='')throw new DomainException('Erfasster Ländername für Intermodal fehlt.');
        $presentation=$this->presentation($stand);$presentation['countries']=$countries;
        return IntermodalRenderer::capturedPdfHtml($data,$countries,$presentation,static fn(string $text): string=>(new TenantOfferPdfText())->render($text,$stand));
    }

    private function presentation(array $stand): array
    {
        $presentation=$stand['intermodal_presentation']??null;
        if(!is_array($presentation)||(int)($presentation['tenant_id']??0)!==(int)($stand['tenant_id']??0))throw new DomainException('Erfasste Intermodal-Darstellung fehlt.');
        $theme=$presentation['theme']??null;
        if(!is_array($theme)||!preg_match('/^#[0-9A-F]{6}$/i',(string)($theme['dark']??''))||!preg_match('/^#[0-9A-F]{6}$/i',(string)($theme['primary']??'')))throw new DomainException('Ungültige erfasste Intermodal-Farben.');
        $width=(float)($presentation['width']??0);
        if($width<50||$width>210)throw new DomainException('Ungültige erfasste Intermodal-Breite.');
        $icons=[];
        foreach(['truck','train'] as $mode){
            $asset=$presentation['icons'][$mode]??null;
            if(!is_array($asset)||($asset['mime_type']??'')!=='image/svg+xml')throw new DomainException('Erfasstes Intermodal-Symbol fehlt.');
            $bytes=base64_decode((string)($asset['content_base64']??''),true);
            if($bytes===false||strlen($bytes)!==(int)($asset['size']??0)||strlen($bytes)>1048576||!hash_equals((string)($asset['sha256']??''),hash('sha256',$bytes)))throw new DomainException('Erfasstes Intermodal-Symbol ist ungültig.');
            if(!is_numeric($asset['width']??null)||!is_numeric($asset['height']??null)||(float)$asset['width']<=0||(float)$asset['height']<=0||(float)$asset['width']>7||(float)$asset['height']>7)throw new DomainException('Erfasstes Intermodal-Symbol besitzt ungültige Maße.');
            $icons[$mode]=['path'=>'data:image/svg+xml;base64,'.base64_encode($bytes),'width'=>(float)$asset['width'],'height'=>(float)$asset['height']];
        }
        return ['icons'=>$icons,'theme'=>['dark'=>(string)$theme['dark'],'primary'=>(string)$theme['primary']],'width'=>$width];
    }

    private function decode(string $raw,string $message): array
    {
        if(strlen($raw)>self::MAX_JSON_BYTES)throw new DomainException('PDF-Intermodaldaten sind zu groß.');
        if(trim($raw)==='')return [];
        try{$data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException($message,0,$error);}
        $this->assertObject($data,$message);return $data;
    }

    private function payload(array $data): array
    {
        if(array_key_exists('intermodal',$data)){
            $this->assertObject($data['intermodal'],'Ungültige PDF-Intermodaldaten.');
            return $data['intermodal'];
        }
        return $data;
    }

    private function hasBusinessData(array $data): bool
    {
        foreach(array_keys($data) as $key)if(!in_array($key,['editor','text_align','page_break_mode','post_content'],true))return true;
        return false;
    }

    private function assertData(array $data): void
    {
        $nodes=0;$this->assertTree($data,0,$nodes);
        $mode=(string)($data['entry_mode']??'');
        if(!in_array($mode,['','ftl_terminals'],true))throw new DomainException('Ungültiger PDF-Intermodal-Erfassungsmodus.');
        if(isset($data['stops'])){
            $this->assertObject($data['stops'],'Ungültige PDF-Intermodal-Stopps.');
            foreach(['pickup','road_to_rail','rail_to_road','delivery'] as $key)if(isset($data['stops'][$key]))$this->assertStation($data['stops'][$key]);
        }
        if(isset($data['additional_stops']))$this->assertObject($data['additional_stops'],'Ungültige zusätzliche PDF-Intermodal-Stopps.');
        foreach(['pickup','delivery'] as $side)if(isset($data['additional_stops'][$side]))$this->assertStations($data['additional_stops'][$side],20);
        if(isset($data['ftl']))$this->assertObject($data['ftl'],'Ungültige PDF-Intermodal-Komplettladung-Daten.');
        if(isset($data['ftl_relations'])){
            if(!is_array($data['ftl_relations'])||!array_is_list($data['ftl_relations'])||count($data['ftl_relations'])>self::MAX_RELATIONS)throw new DomainException('Ungültige PDF-Intermodal-Relationen.');
            foreach($data['ftl_relations'] as $relation){
                $this->assertObject($relation,'Ungültige PDF-Intermodal-Relation.');
                foreach(['sender_stops','recipient_stops'] as $key)$this->assertStations($relation[$key]??[],self::MAX_STOPS);
                foreach(['from_terminal','to_terminal'] as $key)if(isset($relation[$key]))$this->assertStation($relation[$key]);
                if($mode==='ftl_terminals'){
                    $from=(int)($relation['from_terminal_id']??0);$to=(int)($relation['to_terminal_id']??0);
                    if($from<1||$to<1||$from===$to||(int)($relation['from_terminal']['terminal_id']??0)!==$from||(int)($relation['to_terminal']['terminal_id']??0)!==$to)throw new DomainException('Unvollständige PDF-Intermodal-Terminalrelation.');
                }
            }
        }
        if($mode==='ftl_terminals'&&empty($data['ftl_relations']))throw new DomainException('PDF-Intermodal-Terminalrelation fehlt.');
        $connection=$data['rail_connection']??[];
        if($connection!==[]){
            $this->assertObject($connection,'Ungültige PDF-Intermodal-Bahnverbindung.');
            $terminals=$connection['terminals']??[];$segments=$connection['segments']??[];
            if(!is_array($terminals)||!array_is_list($terminals)||count($terminals)>self::MAX_SEGMENTS+1||!is_array($segments)||!array_is_list($segments)||count($segments)>self::MAX_SEGMENTS)throw new DomainException('Ungültige PDF-Intermodal-Bahnverbindung.');
            foreach($terminals as $terminal)$this->assertStation($terminal);
            if($segments!==[]&&count($terminals)!==count($segments)+1)throw new DomainException('Unvollständige PDF-Intermodal-Bahnverbindung.');
            $total=0;
            foreach($segments as $segment){
                $this->assertObject($segment,'Ungültiger PDF-Intermodal-Bahnabschnitt.');
                $coords=$segment['coords']??null;
                if(!is_array($coords)||!array_is_list($coords)||count($coords)<2||count($coords)>self::MAX_COORDS_PER_SEGMENT)throw new DomainException('Ungültiger PDF-Intermodal-Gleisverlauf.');
                $total+=count($coords);
                foreach($coords as $point)if(!is_array($point)||count($point)!==2||!is_numeric($point[0]??null)||!is_numeric($point[1]??null)||(float)$point[0]<-90||(float)$point[0]>90||(float)$point[1]<-180||(float)$point[1]>180)throw new DomainException('Ungültiger PDF-Intermodal-Gleispunkt.');
                if(!IntermodalRailGeometry::complete($coords))throw new DomainException('Unvollständiger PDF-Intermodal-Gleisverlauf.');
            }
            if($total>self::MAX_COORDS_TOTAL)throw new DomainException('Zu viele PDF-Intermodal-Gleispunkte.');
        }
    }

    private function assertStation(mixed $station): void
    {
        $this->assertObject($station,'Ungültige PDF-Intermodal-Station.');
        foreach($station as $value)if(!is_scalar($value)&&$value!==null)throw new DomainException('Ungültiges PDF-Intermodal-Stationsfeld.');
    }

    private function assertStations(mixed $stations,int $limit): void
    {
        if(!is_array($stations)||!array_is_list($stations)||count($stations)>$limit)throw new DomainException('Ungültige PDF-Intermodal-Stoppliste.');
        foreach($stations as $station)$this->assertStation($station);
    }

    private function assertObject(mixed $value,string $message): void
    {
        if(!is_array($value)||(array_is_list($value)&&$value!==[]))throw new DomainException($message);
    }

    private function assertTree(mixed $value,int $depth,int &$nodes): void
    {
        if($depth>12||++$nodes>100000)throw new DomainException('PDF-Intermodaldaten sind zu komplex.');
        if(is_string($value)&&strlen($value)>self::MAX_TEXT_BYTES)throw new DomainException('PDF-Intermodaltext ist zu lang.');
        if(!is_array($value)){
            if(!is_scalar($value)&&$value!==null)throw new DomainException('Ungültiger PDF-Intermodalwert.');
            return;
        }
        foreach($value as $child)$this->assertTree($child,$depth+1,$nodes);
    }
}
