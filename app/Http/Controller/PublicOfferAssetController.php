<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Core\Database;
use App\Services\{PublicOfferAssetService,OfferPortalTokenService,OfferPdfAttachmentService,OfferPublicDownloadService};
use Throwable;
final class PublicOfferAssetController
{
    public function contactPhoto(): void
    {
        if(\App\Tenancy\OfferReadMode::enabled()){\App\Tenancy\TenantPublicOfferAccess::headers();http_response_code(403);return;}
        $asset=PublicOfferAssetService::photo(Database::pdo(),(string)($_GET['token']??''),(int)($_GET['id']??0),dirname(__DIR__,3));
        if(!$asset){http_response_code(404);return;}
        header('Content-Type: '.$asset['mime']);header('Cache-Control: public, max-age=86400');readfile($asset['path']);
    }
    public function download(): void
    {
        if(\App\Tenancy\OfferReadMode::enabled()){\App\Tenancy\TenantPublicOfferAccess::headers();http_response_code(403);return;}
        $pdo=Database::pdo();$offer=OfferPortalTokenService::find($pdo,(string)($_GET['token']??''));
        if(!$offer){http_response_code(404);echo 'Angebot nicht gefunden oder Link nicht mehr aktiv.';return;}
        try {
            [, $filename, $pdf]=OfferPdfAttachmentService::create($pdo,\current_user_id(),(int)$offer['id']);
            try{OfferPublicDownloadService::track($pdo,$offer,$filename,strlen($pdf),$_SERVER);}
            catch(Throwable $error){error_log('Offer public PDF access tracking failed for offer '.(int)$offer['id'].': '.$error->getMessage());}
            header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.str_replace('"','',$filename).'"');header('Content-Length: '.strlen($pdf));echo $pdf;
        }catch(Throwable $error){\App\Core\ServerErrorMonitor::capture($error);http_response_code(500);echo 'PDF konnte nicht erzeugt werden.';}
    }
}
