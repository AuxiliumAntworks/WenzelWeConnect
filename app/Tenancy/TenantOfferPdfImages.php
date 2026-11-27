<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;
use App\Services\SvgSanitizer;

/** Resolves images through the offer's customer and explicit internal contact assignments. */
final class TenantOfferPdfImages
{
    public function __construct(private readonly PDO $pdo,private readonly string $projectRoot) {}

    public function capture(int $tenant,array $snapshot): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Image capture requires snapshot transaction');
        $offer=$snapshot['offer'];
        if((int)$offer['tenant_id']!==$tenant)throw new DomainException('Fremder Bildbezug.');
        $query=$this->pdo->prepare('SELECT c.customer_logo_path FROM customers c WHERE c.id=?');
        $query->execute([$offer['customer_id']]);$path=$query->fetchColumn();
        if($path===false)throw new DomainException('Kunde für Logo fehlt.');
        $result=['customer_logo'=>$path?$this->image((string)$path,'customer-logo'):null,'contacts'=>[]];
        $ids=[];
        foreach($snapshot['offer_contact_assignments'] as $assignment)$ids[]=(int)$assignment['contact_id'];
        foreach(['wenzel_processor_contact_id','wenzel_sales_contact_id'] as $field)if(!empty($offer[$field]))$ids[]=(int)$offer[$field];
        $ids=array_unique($ids);sort($ids);
        foreach($ids as $id){
            (new TenantOfferAccess($this->pdo))->contact($tenant,$id);
            $query=$this->pdo->prepare('SELECT photo_path,signature_svg_path FROM wenzel_contacts WHERE id=?');$query->execute([$id]);$row=$query->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new DomainException('Zugeordneter Bildkontakt fehlt.');
            $result['contacts'][$id]=[
                'photo'=>!empty($row['photo_path'])?$this->image((string)$row['photo_path'],'photo'):null,
                'signature'=>!empty($row['signature_svg_path'])?$this->image((string)$row['signature_svg_path'],'signature'):null,
            ];
        }
        return $result;
    }

    private function image(string $path,string $kind): array
    {
        $directory=$kind==='customer-logo'?'storage/customers/logos':'storage/contacts/'.$kind;
        $extensions=$kind==='signature'?'svg':'png|jpe?g|webp|svg';
        // 27.11.2026 (Wenzel-Umschaltung): Bestandsdateien bis Mitte 2026 tragen 10 statt 32 Hex-Zeichen (random_bytes(5));
        // Verzeichnis, Präfix, Zeitstempel und Endung bleiben fest vorgegeben.
        if(!preg_match('~\A'.$directory.'/'.$kind.'-[0-9]{14}-(?:[a-f0-9]{32}|[a-f0-9]{10})\.('.$extensions.')\z~D',$path,$match))throw new DomainException('Bildpfad entspricht keiner zulässigen gespeicherten Bilddatei.');
        $raw=(new TenantOfferAssetFile($this->projectRoot))->read($path,5*1024*1024);
        $extension=$match[1];$bytes=$raw;
        if($extension==='svg'){
            try{$bytes=SvgSanitizer::sanitize($raw);}catch(\RuntimeException $error){throw new DomainException('SVG-Bild ist ungültig.',0,$error);}
            // Interne Fragmentverweise wie clip-path="url(#id)" laden nichts nach und bleiben zulässig.
            if(preg_match('~(?:href|src)\s*=\s*["\'](?!#)|url\s*\((?!\s*["\']?#)|@import~i',$bytes))throw new DomainException('PDF-Bilder dürfen keine externen Ressourcen referenzieren.');
            $mime='image/svg+xml';
        }else{
            $mime=match($extension){'png'=>'image/png','webp'=>'image/webp',default=>'image/jpeg'};
            $size=@getimagesizefromstring($raw);
            if(!$size||($size['mime']??'')!==$mime||(new \finfo(FILEINFO_MIME_TYPE))->buffer($raw)!==$mime||$size[0]>4096||$size[1]>4096)throw new DomainException('Bildformat oder Bildabmessungen sind ungültig.');
        }
        return ['mime_type'=>$mime,'size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'source_sha256'=>hash('sha256',$raw),'content_base64'=>base64_encode($bytes)];
    }
}
