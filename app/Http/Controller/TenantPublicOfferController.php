<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Core\Database;
use App\Tenancy\TenantPublicOfferAccess;
use App\Services\OfferPortalPresentationService;
final class TenantPublicOfferController extends AbstractController
{
    public function index():string
    {
        TenantPublicOfferAccess::headers();
        if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(403);return 'Kundenrückmeldungen sind im lokalen Mandantenpilot noch nicht freigegeben.';}
        $token=$_GET['token']??'';$pdo=Database::pdo();$offer=is_string($token)?TenantPublicOfferAccess::find($pdo,$token):null;
        if(!$offer){http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';}
        // Only Wenzel is released; global Wenzel presentation is not used for other tenants.
        $portalStyle=OfferPortalPresentationService::style($pdo);$portalFooter=OfferPortalPresentationService::footerSettings($pdo);
        return $this->render('tenancy/public-offer',compact('offer','portalStyle','portalFooter'));
    }
}
