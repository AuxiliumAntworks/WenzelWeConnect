<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockEditorRegistry;
use App\Services\SvgSanitizer;
use DomainException;

/** Captures the local, shared Intermodal symbols and tenant colors into the immutable PDF stand. */
final class TenantOfferPdfIntermodalPresentation
{
    public function __construct(private readonly string $projectRoot) {}

    public function capture(int $tenant, array $structure, array $design): ?array
    {
        $needed=false;
        foreach($structure['blocks']??[] as $block)if(OfferBlockEditorRegistry::kind($block)==='intermodal_route'){$needed=true;break;}
        if(!$needed)return null;
        if($tenant<1||(int)($design['tenant_id']??0)!==$tenant)throw new DomainException('Fremdes Intermodal-Design.');
        $values=TenantDesignCatalog::validate($design['values']??[],true);
        $icons=[];
        foreach(['truck','train'] as $mode)$icons[$mode]=$this->icon($mode);
        return [
            'tenant_id'=>$tenant,
            'theme'=>['dark'=>$values['color_background_dark'],'primary'=>$values['color_primary']],
            'width'=>180.0,
            'icons'=>$icons,
        ];
    }

    private function icon(string $mode): array
    {
        $relative='public/assets/pdf/intermodal/'.($mode==='train'?'train':'truck').'.svg';
        $root=realpath($this->projectRoot);$path=$root===false?false:realpath($root.'/'.$relative);
        if($root===false||$path===false||!str_starts_with($path,$root.DIRECTORY_SEPARATOR)||is_link($path)||!is_file($path))throw new DomainException('Intermodal-Standardsymbol fehlt.');
        $raw=file_get_contents($path);
        if(!is_string($raw)||strlen($raw)<5||strlen($raw)>1048576)throw new DomainException('Intermodal-Standardsymbol besitzt eine ungültige Größe.');
        try{$bytes=SvgSanitizer::sanitize($raw);}catch(\RuntimeException $error){throw new DomainException('Intermodal-Standardsymbol ist ungültig.',0,$error);}
        if(preg_match('~(?:href|src)\s*=\s*["\'](?!#)|url\s*\(|@import~i',$bytes))throw new DomainException('Intermodal-Standardsymbol darf keine externen Ressourcen enthalten.');
        $doc=new \DOMDocument();
        if(!@$doc->loadXML($bytes,LIBXML_NONET)||!$doc->documentElement)throw new DomainException('Intermodal-Standardsymbol ist ungültig.');
        $svg=$doc->documentElement;$box=preg_split('/[\s,]+/',trim($svg->getAttribute('viewBox')));
        $width=count($box)===4?(float)$box[2]:(float)$svg->getAttribute('width');
        $height=count($box)===4?(float)$box[3]:(float)$svg->getAttribute('height');
        if($width<=0||$height<=0)throw new DomainException('Intermodal-Standardsymbol besitzt keine gültigen Abmessungen.');
        $scale=7/max($width,$height);
        return ['mime_type'=>'image/svg+xml','size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'content_base64'=>base64_encode($bytes),'width'=>round($width*$scale,3),'height'=>round($height*$scale,3)];
    }
}
