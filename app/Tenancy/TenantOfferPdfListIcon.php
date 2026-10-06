<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\SvgSanitizer;
use DomainException;
use PDO;

/** Wenzel's existing list symbol, frozen with the document; never a cross-tenant fallback. */
final class TenantOfferPdfListIcon
{
    private const LIMIT=5*1024*1024;

    public static function needed(string $content): bool
    {
        $document=strlen($content)<=2*1024*1024?json_decode($content,true,64):null;
        $blocks=is_array($document)?($document['blocks']??[]):[];
        if(!is_array($blocks))return false;
        foreach($blocks as $block){
            if(!is_array($block)||!is_array($block['data']??null))continue;
            $type=$block['type']??'';$data=$block['data']??[];
            if(($type==='checklist'||($type==='list'&&($data['style']??'unordered')!=='ordered'))&&!empty($data['items']))return true;
        }
        return false;
    }

    public function capture(PDO $pdo,array $stand,string $projectRoot): ?array
    {
        if(!$pdo->inTransaction())throw new \LogicException('List image capture requires snapshot transaction');
        if(TenantOfferPdfSettings::legacyValues($stand)===null)return null;
        $needed=false;
        foreach($stand['structure']['blocks'] as $block){
            $data=$block['data_json']??[];
            if(is_string($data))$data=json_decode($data,true)??[];
            if(\App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block))$data=\App\Services\OfferContactBlockService::pdfData($block)+$data;
            foreach (['content'=>$block['content']??'', 'post'=>$data['post_content']??'', 'intro'=>$data['booking_intro_text']??'', 'footer'=>$data['booking_footer_text']??''] as $text) {
                if(self::needed((string)$text)){$needed=true;break 2;}
            }
        }
        foreach($stand['contact_presentation']['default']['booking']??[] as $row)if(self::needed((string)($row['note']??'')))$needed=true;
        if(!$needed)return null;
        $tenant=(int)$stand['tenant_id'];
        $query=$pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$query->execute([$tenant]);
        if($query->fetchColumn()!=='wenzel')throw new DomainException('Zentrales Listensymbol ist ausschließlich Wenzel zugeordnet.');
        $path=false;
        if(DatabaseSchema::tableExists($pdo,'branding_assets')){
            $query=$pdo->prepare('SELECT file_path FROM branding_assets WHERE asset_key=? AND is_active=1 LIMIT 1');$query->execute(['main_icon']);$path=$query->fetchColumn();
        }
        // The old asset endpoint redirects to the public logo only if no active record exists.
        $source=$path===false?'wenzel_public_logo':'wenzel_main_icon';
        if($path===false)$path='storage/branding/logos/wenzel-logo.svg';
        if(!is_string($path)||!preg_match('~\Astorage/branding/[A-Za-z0-9_./-]+\.(svg|png|jpe?g|webp)\z~D',$path,$match))throw new DomainException('Ungültiger Pfad des Wenzel-Listensymbols.');
        $raw=(new TenantOfferAssetFile($projectRoot))->read($path,self::LIMIT);
        $mime=match($match[1]){'svg'=>'image/svg+xml','png'=>'image/png','webp'=>'image/webp',default=>'image/jpeg'};
        $bytes=$this->validatedBytes($raw,$mime);
        return ['tenant_id'=>$tenant,'source'=>$source,'mime_type'=>$mime,'size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'source_sha256'=>hash('sha256',$raw),'content_base64'=>base64_encode($bytes)];
    }

    public function source(array $stand): string
    {
        $asset=$stand['list_icon']??null;
        if(TenantOfferPdfSettings::legacyValues($stand)===null){
            if($asset!==null)throw new DomainException('Wenzel-Listensymbol in fremdem Mandantenstand.');
            return '';
        }
        if(!is_array($asset)||(int)($asset['tenant_id']??0)!==(int)$stand['tenant_id']||!in_array($asset['source']??'',['wenzel_main_icon','wenzel_public_logo'],true))throw new DomainException('Gesicherter Wenzel-Listensymbolstand fehlt oder ist fremd.');
        $encoded=$asset['content_base64']??null;
        if(!is_string($encoded)||strlen($encoded)>7*1024*1024)throw new DomainException('Ungültiger Listensymbolstand.');
        $bytes=base64_decode($encoded,true);$mime=$asset['mime_type']??'';
        if($bytes===false||strlen($bytes)!==($asset['size']??null)||!is_string($asset['sha256']??null)||!hash_equals($asset['sha256'],hash('sha256',$bytes)))throw new DomainException('Veränderter Listensymbolstand.');
        if($this->validatedBytes($bytes,$mime)!==$bytes)throw new DomainException('Listensymbolstand ist nicht bereinigt.');
        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    private function validatedBytes(string $bytes,string $mime): string
    {
        if(strlen($bytes)<5||strlen($bytes)>self::LIMIT)throw new DomainException('Ungültige Listensymbolgröße.');
        if($mime==='image/svg+xml'){
            try{$bytes=SvgSanitizer::sanitize($bytes);}catch(\RuntimeException $error){throw new DomainException('Ungültiges SVG-Listensymbol.',0,$error);}
            if(preg_match('~(?:href|src)\s*=\s*["\'](?!#)|url\s*\(|@import~i',$bytes))throw new DomainException('Listensymbole dürfen keine externen Inhalte referenzieren.');
        }else{
            $size=@getimagesizefromstring($bytes);
            if(!in_array($mime,['image/png','image/jpeg','image/webp'],true)||!$size||($size['mime']??'')!==$mime||(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!==$mime||$size[0]>4096||$size[1]>4096)throw new DomainException('Ungültiges Listensymbolformat.');
        }
        return $bytes;
    }
}
