<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\SpecialTransportOfferService;
use App\Views\SpecialTransportPdfRenderer;
use DomainException;

/** Pure adapter for the „Projekt- u. Sondertransporte“ data captured in an offer block (same layout as Wenzel). */
final class TenantOfferPdfSpecialTransport
{
    private const MAX_JSON_BYTES=2_000_000;
    private const MAX_NODES=20_000;
    private const MAX_TEXT_BYTES=200_000;

    public function prepare(array $block,array $data): array
    {
        $this->assertJsonSize((string)($block['data_json']??''));
        $instance=$this->payload($data,'Ungültige PDF-Sondertransportdaten.');
        $this->assertTree($instance);
        if(array_key_exists('catalog',$instance)){
            if(!is_array($instance['catalog']))throw new DomainException('Ungültiger PDF-Sondertransportkatalog.');
            $catalog=SpecialTransportOfferService::catalog($instance['catalog']);
        }else{
            $defaults=$this->decode((string)($block['library_default_data_json']??$block['default_data_json']??''));
            $section=$this->payload($defaults,'Ungültige PDF-Sondertransportvorlage.');
            $this->assertTree($section);
            if(array_key_exists('catalog',$section)&&!is_array($section['catalog']))throw new DomainException('Ungültiger PDF-Sondertransportkatalog.');
            $catalog=SpecialTransportOfferService::catalog($section['catalog']??null);
        }
        foreach(['transports','included','excluded'] as $key){
            if(array_key_exists($key,$instance)&&(!is_array($instance[$key])||($instance[$key]!==[]&&!array_is_list($instance[$key]))))throw new DomainException('Ungültige PDF-Sondertransportdaten.');
        }
        if(count((array)($instance['transports']??[]))>SpecialTransportOfferService::MAX_TRANSPORTS)throw new DomainException('Zu viele PDF-Sondertransporte.');
        $effective=SpecialTransportOfferService::effectiveData($instance,$catalog);
        foreach(['page_break_before','page_break_after','page_break_mode','keep_together','text_align','post_content'] as $key)if(array_key_exists($key,$data))$effective[$key]=$data[$key];
        return $effective;
    }

    public function render(array $stand,array $data): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        $layout=(new TenantOfferPdfLayout())->build($stand);
        // Schriftgrößen wie die Zusatzleistungen im Mandantenweg (TenantOfferPdfSettings::typography).
        $typography=TenantOfferPdfSettings::typography($stand);
        return SpecialTransportPdfRenderer::html($data,static fn(string $text): string=>(new TenantOfferPdfText())->render($text,$stand),(float)$layout['settings']['font_size_base'],(float)$typography['description']);
    }

    private function payload(array $data,string $message): array
    {
        if(!array_key_exists(SpecialTransportOfferService::KEY,$data))return [];
        $section=$data[SpecialTransportOfferService::KEY];
        if(!is_array($section)||(array_is_list($section)&&$section!==[]))throw new DomainException($message);
        return $section;
    }

    private function decode(string $raw): array
    {
        $this->assertJsonSize($raw);
        if($raw==='')return [];
        try{$data=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültige PDF-Sondertransportvorlage.',0,$error);}
        if(!is_array($data)||(array_is_list($data)&&$data!==[]))throw new DomainException('Ungültige PDF-Sondertransportvorlage.');
        return $data;
    }

    private function assertTree(mixed $value,int $depth=0,int &$nodes=0): void
    {
        if(++$nodes>self::MAX_NODES||$depth>10)throw new DomainException('PDF-Sondertransportdaten sind zu umfangreich.');
        if(is_array($value)){foreach($value as $child)$this->assertTree($child,$depth+1,$nodes);return;}
        if(!is_scalar($value)&&$value!==null)throw new DomainException('Ungültiger Wert in PDF-Sondertransportdaten.');
        if(is_string($value)&&strlen($value)>self::MAX_TEXT_BYTES)throw new DomainException('PDF-Sondertransporttext ist zu groß.');
    }

    private function assertJsonSize(string $raw): void
    {
        if(strlen($raw)>self::MAX_JSON_BYTES)throw new DomainException('PDF-Sondertransportdaten sind zu groß.');
    }
}
