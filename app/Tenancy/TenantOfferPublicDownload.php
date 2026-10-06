<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{OfferPdfAttachmentService,OfferPublicDownloadService};
use PDO;

/** Existing token download: current PDF, no account impersonation, then legacy download effects. */
final class TenantOfferPublicDownload
{
    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?\Closure $render=null) {}

    public function create(string $token,array $server):array
    {
        $host=(string)($server['HTTP_HOST']??'');
        $capture=new TenantOfferPdfPreparation($this->pdo,$this->root);
        $stand=$capture->capturePublic($token,$host);
        if($this->render){$binary=($this->render)($stand);}
        else{
            $temp=$this->root.'/storage/tmp/tenant-pdf';
            if(!is_dir($temp)&&!mkdir($temp,0700,true)&&!is_dir($temp))throw new \RuntimeException('PDF-Arbeitsverzeichnis nicht verfügbar.');
            $binary=(new TenantOfferPdfRenderer($temp))->render($stand);
        }
        if(!is_string($binary)||!str_starts_with($binary,'%PDF-'))throw new \RuntimeException('PDF konnte nicht erzeugt werden.');
        $current=$capture->capturePublic($token,$host);
        if(!hash_equals($stand['sha256'],$current['sha256']))throw new PermissionConflict('Angebot oder PDF-Grundlagen während der Erstellung geändert. Bitte erneut öffnen.');
        $filename=OfferPdfAttachmentService::filename($stand['content']['offer']);
        try{OfferPublicDownloadService::trackPublic($this->pdo,$token,$filename,strlen($binary),$server,$stand['content']);}
        catch(\DomainException|PermissionConflict $error){throw $error;}
        catch(\Throwable $error){
            // Existing download tolerates tracking failure, never an invalidated bearer.
            error_log('Tenant offer public PDF tracking failed: '.get_class($error));
            $offer=TenantPublicOfferAccess::offer($this->pdo,$token,$host);
            if((int)$offer['id']!==(int)$stand['offer_id']||(int)$offer['tenant_id']!==(int)$stand['tenant_id'])throw new PermissionConflict('Kundenlink wurde während des Downloads geändert.');
        }
        return ['binary'=>$binary,'filename'=>$filename];
    }
}
