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
        $tenantMode=\App\Tenancy\OfferReadMode::enabled()||\App\Tenancy\TenantOfferPublicLink::publicRequest($_GET);
        if($tenantMode){\App\Tenancy\TenantPublicOfferAccess::headers();}
        $token=is_string($_GET['token']??null)?$_GET['token']:'';
        // Decision V4: customer link of any tenant via the verified session grant; the token form stays unchanged.
        if($tenantMode&&array_key_exists('link',$_GET)&&!array_key_exists('token',$_GET)){
            $token=\App\Tenancy\TenantOfferLinkGrant::fromSession($_GET['link']);
            if($token===null){http_response_code(404);return;}
        }
        // Token form of the customer link (27.11.2026): the link is resolved from the token hash.
        if($tenantMode&&\App\Tenancy\TenantOfferPublicLink::isToken($token)){
            $token=\App\Tenancy\TenantOfferPublicLink::grantForToken(Database::pdo(),$token);
            if($token===null){http_response_code(404);return;}
        }
        $contactId=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);
        $asset=PublicOfferAssetService::photo(Database::pdo(),$token,$contactId&&$contactId>0?$contactId:0,dirname(__DIR__,3));
        if(!$asset){http_response_code(404);return;}
        header('Content-Type: '.$asset['mime']);
        if(!$tenantMode){header('Cache-Control: public, max-age=86400');}
        readfile($asset['path']);
    }
    public function download(): void
    {
        if(\App\Tenancy\OfferReadMode::enabled()||\App\Tenancy\TenantOfferPublicLink::publicRequest($_GET)){echo (new TenantPublicOfferController())->download();return;}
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
