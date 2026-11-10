<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Security\LocalRedirectPath;
use Throwable;

final class BrandAssetService
{
    public function loginLogo(): never
    {
        if (LoginBranding::applies($_SERVER)) LoginBranding::outputMedia('main_logo');
        $file=$this->brandingFile('logos/wenzel-logo.svg');
        $svg=(string)file_get_contents($file);
        $cropped=preg_replace('/<svg\b([^>]*)viewBox="[^"]*"/i','<svg$1viewBox="450 556 300 78"',$svg,1);
        header('Content-Type: image/svg+xml');
        header('Cache-Control: public, max-age=300');
        echo $cropped??$svg;
        exit;
    }

    public function publicLogo(bool $dark=false): never
    {
        $relative=$dark&&is_file($this->brandingRoot().'/logos/wenzel-logo-dark.svg')?'logos/wenzel-logo-dark.svg':'logos/wenzel-logo.svg';
        $this->output($this->brandingFile($relative),'image/svg+xml',3600);
    }

    public function portalLogo(): never
    {
        foreach(['main_logo_dark','main_logo'] as $key){
            $asset=$this->asset($key);
            if($asset!==null){$this->outputAsset($asset,3600);}
        }
        $this->publicLogo(true);
    }

    public function favicon(): never
    {
        if (LoginBranding::applies($_SERVER)) LoginBranding::outputMedia('site_favicon');
        $asset=$this->asset('site_favicon');
        $allowed=['image/x-icon','image/vnd.microsoft.icon','image/png','image/svg+xml'];
        if($asset===null||!in_array((string)($asset['mime_type']??''),$allowed,true)){$this->notFound();}
        $this->outputAsset($asset,3600);
    }

    public static function validateMailLogo(string $file, string $extension): void
    {
        $mime = @getimagesize($file)['mime'] ?? '';
        $expected = match ($extension) { 'png'=>'image/png', 'jpg', 'jpeg'=>'image/jpeg', default=>'' };
        if ($expected === '' || $mime !== $expected) {
            throw new \RuntimeException('Für das Mail-Logo ist eine gültige PNG- oder JPEG-Datei erforderlich.');
        }
    }

    public function mailLogo(mixed $tenant = null, mixed $variant = null): never
    {
        if ($tenant !== null) {
            $id=filter_var($tenant,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($id===false || !is_string($variant ?? '') || !isset(TenantMailLogoService::VARIANTS[$variant ?? ''])) $this->notFound();
            try {$asset=TenantMailLogoService::asset(Database::pdo(),$id,(string)($variant ?? ''));}
            catch (\Throwable) {$asset=null;}
            if (!$asset) $this->notFound();
            header('Content-Type: '.$asset['mime_type']);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: public, max-age=300');
            echo $asset['contents'];exit;
        }
        $asset = $this->asset('main_logo_mail');
        if ($asset !== null && in_array((string)($asset['mime_type'] ?? ''), ['image/png', 'image/jpeg'], true)) {
            $this->outputAsset($asset, 300);
        }
        $this->output($this->projectRoot().'/public/assets/branding/wenzel-logo-mail-v2.png', 'image/png', 300);
    }

    public function loginBackground(): never
    {
        if (LoginBranding::applies($_SERVER)) LoginBranding::outputMedia('login_background_image');
        $asset=$this->asset('login_background_image');
        $allowed=['image/svg+xml','image/png','image/jpeg','image/webp'];
        if($asset===null||!in_array((string)($asset['mime_type']??''),$allowed,true)){$this->notFound();}
        $this->outputAsset($asset,3600);
    }

    public function adminAsset(string $key,string $fallback): never
    {
        $fallback=LocalRedirectPath::allowlisted($fallback,'/asset/public-logo');
        foreach(array_values(array_unique(array_filter([$key,$key==='main_logo_dark'?'main_logo':'']))) as $lookup){
            $asset=$this->asset($lookup);
            if($asset!==null){$this->outputAsset($asset,0);}
        }
        \redirect($fallback);
    }

    private function asset(string $key): ?array
    {
        try{$statement=Database::pdo()->prepare('SELECT * FROM branding_assets WHERE asset_key=:key AND is_active=1 LIMIT 1');$statement->execute([':key'=>$key]);return $statement->fetch()?:null;}
        catch(Throwable){return null;}
    }

    private function outputAsset(array $asset,int $cacheSeconds): never
    {
        $relative=trim((string)($asset['file_path']??''));
        $file=$relative!==''?realpath($this->projectRoot().'/'.$relative):false;
        $root=realpath($this->brandingRoot());
        if(!$file||!$root||!str_starts_with($file,$root.DIRECTORY_SEPARATOR)||!is_file($file)){$this->notFound();}
        $this->output($file,(string)($asset['mime_type']?:'application/octet-stream'),$cacheSeconds);
    }

    private function output(string $file,string $mime,int $cacheSeconds): never
    {
        header('Content-Type: '.$mime);
        if($cacheSeconds>0){header('Cache-Control: public, max-age='.$cacheSeconds);}
        readfile($file);exit;
    }

    private function brandingFile(string $relative): string
    {
        $file=realpath($this->brandingRoot().'/'.$relative);
        if(!$file||!is_file($file)){$this->notFound();}
        return $file;
    }

    private function projectRoot(): string{return dirname(__DIR__,2);}
    private function brandingRoot(): string{return $this->projectRoot().'/storage/branding';}
    private function notFound(): never{http_response_code(404);exit('Not found');}
}
