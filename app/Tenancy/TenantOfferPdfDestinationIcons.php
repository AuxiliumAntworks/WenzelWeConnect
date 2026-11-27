<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferBlockEditorRegistry;
use App\Services\SvgSanitizer;
use DomainException;
use PDO;

/**
 * 27.11.2026 (Wenzel-Umschaltung, Nutzerentscheidung „alle Mandanten“): Destinations-Symbole Abholung/Lieferung wie im
 * bisherigen Weg aus dem Design (Design-Parameter: eigener Wert des Mandanten vor Grundwert, gleiche Auflösung wie
 * TenantMailLogoService) im PDF-Stand erfassen. Ohne hinterlegtes Symbol bleibt das bisherige Ersatzzeichen.
 */
final class TenantOfferPdfDestinationIcons
{
    private const KEYS=['pickup'=>'pdf_destination_pickup_icon_asset','delivery'=>'pdf_destination_delivery_icon_asset'];
    private const LIMIT=1048576;

    public function capture(PDO $pdo,int $tenant,array $structure): ?array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Destination icon capture requires snapshot transaction');
        $needed=false;
        foreach($structure['blocks']??[] as $block)if(OfferBlockEditorRegistry::kind($block)==='destination'){$needed=true;break;}
        if(!$needed)return null;
        $icons=['pickup'=>null,'delivery'=>null];
        if($tenant>0&&TenantDesignParameters::enabled()&&DatabaseSchema::tableExists($pdo,'tenant_design_parameter_profiles')){
            $s=$pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM app_tenants t JOIN tenant_design_parameter_profiles b ON b.scope_id=0 LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=t.id WHERE t.id=?');
            $s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if($row){
                $own=json_decode((string)($row['own_values']??'{}'),true,512,JSON_THROW_ON_ERROR);
                $values=array_replace((array)json_decode((string)$row['base_values'],true,512,JSON_THROW_ON_ERROR),(array)$own);
                foreach(self::KEYS as $role=>$key){
                    $sha=$values['asset:'.$key]??'';
                    if(!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha))continue;
                    $owner=is_array($own)&&array_key_exists('asset:'.$key,$own)?$tenant:0;
                    $media=(new TenantDesignParameterAssets($pdo,$owner))->read($sha);
                    $icons[$role]=self::validated((string)$media['mime_type'],(string)$media['contents']);
                }
            }
        }
        return ['tenant_id'=>$tenant,'icons'=>$icons];
    }

    /** Data URIs for OfferDestinationRenderer; checks provenance and integrity of the captured stand. */
    public static function sources(array $stand): array
    {
        $captured=$stand['destination_icons']??null;
        if($captured===null)return [];
        if(!is_array($captured)||(int)($captured['tenant_id']??0)!==(int)($stand['tenant_id']??0)||!is_array($captured['icons']??null))throw new DomainException('Fremder Stand der Destinations-Symbole.');
        $sources=[];
        foreach(self::KEYS as $role=>$key){
            $asset=$captured['icons'][$role]??null;
            if($asset===null)continue;
            $bytes=is_array($asset)&&is_string($asset['content_base64']??null)?base64_decode($asset['content_base64'],true):false;
            if($bytes===false||strlen($bytes)!==($asset['size']??null)||!is_string($asset['sha256']??null)||!hash_equals($asset['sha256'],hash('sha256',$bytes)))throw new DomainException('Veränderter Stand der Destinations-Symbole.');
            if(self::validated((string)($asset['mime_type']??''),$bytes)['content_base64']!==$asset['content_base64'])throw new DomainException('Destinations-Symbol ist nicht bereinigt.');
            $sources[$role]='data:'.$asset['mime_type'].';base64,'.$asset['content_base64'];
        }
        return $sources;
    }

    private static function validated(string $mime,string $bytes): array
    {
        if(strlen($bytes)<5||strlen($bytes)>self::LIMIT)throw new DomainException('Destinations-Symbol besitzt eine ungültige Größe.');
        if($mime==='image/svg+xml'){
            try{$bytes=SvgSanitizer::sanitize($bytes);}catch(\RuntimeException $error){throw new DomainException('Destinations-Symbol ist ungültig.',0,$error);}
            if(preg_match('~(?:href|src)\s*=\s*["\'](?!#)|url\s*\((?!\s*["\']?#)|@import~i',$bytes))throw new DomainException('Destinations-Symbol darf keine externen Ressourcen referenzieren.');
        }else{
            $size=@getimagesizefromstring($bytes);
            if(!in_array($mime,['image/png','image/jpeg','image/webp'],true)||!$size||($size['mime']??'')!==$mime||$size[0]>4096||$size[1]>4096)throw new DomainException('Destinations-Symbol besitzt ein ungültiges Format.');
        }
        return ['mime_type'=>$mime,'size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'content_base64'=>base64_encode($bytes)];
    }
}
