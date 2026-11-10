<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use App\Services\SvgSanitizer;

/** Immutable content; access is authorized through the selected profile, never through a guessed hash. */
final class TenantDesignParameterAssets
{
    public function __construct(private readonly PDO $pdo,private readonly int $scope=0){if($scope<0)throw new DomainException('Ungültiger Medienmandant.');}
    public function store(string $key,string $bytes,string $filename): string
    {
        if(!in_array($key,array_values(TenantDesignParameterCatalog::FILES),true))throw new DomainException('Unbekanntes Markenmedium.');
        $pdf=str_contains($key,'letterhead');
        $limit=$pdf?(str_starts_with($key,'customer_document_')?10:20)*1024*1024:(str_contains($key,'icon_asset')?1024*1024:5*1024*1024);
        if($bytes===''||strlen($bytes)>$limit)throw new DomainException('Markenmedium ist leer oder zu groß.');
        $ext=strtolower(pathinfo($filename,PATHINFO_EXTENSION));
        if($pdf){
            if($ext!=='pdf'||!str_starts_with($bytes,'%PDF-'))throw new DomainException('Briefpapier muss eine PDF-Datei sein.');
            $mime='application/pdf';
        }elseif($ext==='svg'){
            try {$bytes=\App\Services\SvgSelfContained::fromUpload($bytes);}
            catch (\RuntimeException $e) {throw new DomainException($e->getMessage(),0,$e);}
            if(preg_match('~(?:href|src)\s*=\s*["\'](?!#)|url\s*\(|@import~i',$bytes))throw new DomainException('SVG darf keine externen Verweise enthalten.');
            $mime='image/svg+xml';
        }else{
            $size=@getimagesizefromstring($bytes);
            $mime=$size['mime']??'';
            $allowed=['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp'];
            if(!isset($allowed[$ext])||$mime!==$allowed[$ext]||$size[0]>12000||$size[1]>12000)throw new DomainException('Ungültiges Bildformat.');
        }
        if(in_array($key,['main_logo_mail','main_logo_mail_dark'],true)&&!in_array($mime,['image/png','image/jpeg'],true))throw new DomainException('Das Mail-Logo muss PNG oder JPEG sein.');
        if($key==='site_favicon'&&$mime!=='image/svg+xml')throw new DomainException('Das Favicon muss eine SVG-Datei sein.');
        if(strlen($bytes)+4096>(int)$this->pdo->query('SELECT @@max_allowed_packet')->fetchColumn())throw new DomainException('Die Datenbank-Paketgröße reicht für dieses Medium nicht aus. Für Briefpapier bis 20 MB ist max_allowed_packet=64M vorzusehen.');
        $sha=hash('sha256',$bytes);
        if($this->separated()) {
            $s=$this->pdo->prepare('INSERT IGNORE INTO tenant_brand_media(scope_id,sha256,mime_type,file_name,contents) VALUES(?,?,?,?,?)');
            $s->execute([$this->scope,$sha,$mime,mb_substr(basename($filename),0,190),$bytes]);
        } else {
            $s=$this->pdo->prepare('INSERT IGNORE INTO tenant_design_parameter_assets(sha256,mime_type,file_name,contents) VALUES(?,?,?,?)');
            $s->execute([$sha,$mime,mb_substr(basename($filename),0,190),$bytes]);
        }
        return $sha;
    }
    public function upload(string $key,array $file): string
    {
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file((string)($file['tmp_name']??'')))throw new DomainException('Upload fehlgeschlagen.');
        return $this->store($key,(string)file_get_contents($file['tmp_name']),(string)$file['name']);
    }
    public function available(): bool
    {
        return \App\Core\DatabaseSchema::tableExists($this->pdo,'tenant_brand_media');
    }
    public function separated(): bool
    {
        return $this->available()
            && \App\Core\DatabaseSchema::tableExists($this->pdo,'tenant_brand_media_legacy_assignment')
            && (bool)$this->pdo->query('SELECT id FROM tenant_brand_media_legacy_assignment WHERE id=1')->fetchColumn();
    }
    public function read(string $sha): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$sha))throw new DomainException('Ungültiger Medienbezug.');
        $r=false;
        if($this->available()) {
            $s=$this->pdo->prepare('SELECT sha256,mime_type,file_name,contents FROM tenant_brand_media WHERE scope_id=? AND sha256=?');
            $s->execute([$this->scope,$sha]);$r=$s->fetch(PDO::FETCH_ASSOC);
            if(!$r && $this->scope>0 && $this->referenced(0,$sha,false)) {
                $s->execute([0,$sha]);$r=$s->fetch(PDO::FETCH_ASSOC);
            }
            // Compatibility with existing references; never search another tenant's storage.
            if(!$r && $this->separated() && !$this->referenced($this->scope,$sha,true) && !($this->scope>0 && $this->referenced(0,$sha,false)))throw new DomainException('Fremder Medienbezug.');
        }
        if(!$r){
            $s=$this->pdo->prepare('SELECT sha256,mime_type,file_name,contents FROM tenant_design_parameter_assets WHERE sha256=?');$s->execute([$sha]);$r=$s->fetch(PDO::FETCH_ASSOC);
        }
        if(!$r||!hash_equals($sha,hash('sha256',$r['contents'])))throw new DomainException('Markenmedium fehlt oder wurde verändert.');
        return $r;
    }
    private function referenced(int $scope,string $sha,bool $history): bool
    {
        $s=$this->pdo->prepare('SELECT values_json FROM tenant_design_parameter_profiles WHERE scope_id=?');$s->execute([$scope]);
        if($this->contains((string)$s->fetchColumn(),$sha))return true;
        if($history){
            $s=$this->pdo->prepare('SELECT before_values,after_values FROM tenant_design_parameter_history WHERE scope_id=?');$s->execute([$scope]);
            while($row=$s->fetch(PDO::FETCH_ASSOC))if($this->contains($row['before_values'],$sha)||$this->contains($row['after_values'],$sha))return true;
        }
        return false;
    }
    private function contains(string $json,string $sha): bool
    {
        foreach(json_decode($json?:'{}',true,512,JSON_THROW_ON_ERROR) as $key=>$value)if(str_starts_with($key,'asset:') && $value===$sha)return true;
        return false;
    }
    /** Caller already authorized the source profile and target within the transaction. */
    public function copyFrom(self $source,string $sha): void
    {
        if(!$this->available())return;
        $asset=$source->read($sha);
        $s=$this->pdo->prepare('INSERT IGNORE INTO tenant_brand_media(scope_id,sha256,mime_type,file_name,contents) VALUES(?,?,?,?,?)');
        $s->execute([$this->scope,$sha,$asset['mime_type'],$asset['file_name'],$asset['contents']]);
    }
}
