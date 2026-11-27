<?php
declare(strict_types=1);

namespace App\Http\Controller;
use App\Core\Database;
use App\Services\{OfferPortalTokenService,OfferPublicPortalService,OfferPortalActionService,OfferPortalPresentationService};

final class OfferPortalController extends AbstractController
{
    public function index(): void
    {
        // Customer links (token or earlier link form) need no login and therefore no tenant context (fix 27.11.2026).
        if(\App\Tenancy\OfferReadMode::enabled()||\App\Tenancy\TenantOfferPublicLink::publicRequest($_GET,$_POST)){echo (new TenantPublicOfferController())->index();return;}
        $pdo=Database::pdo();$token=(string)($_GET['token']??$_POST['token']??'');
        $offer=OfferPortalTokenService::find($pdo,$token);
        $portalNoindexNofollow=(bool)($GLOBALS['seoNoindexNofollow']??true);
        if(!$offer){
            echo $this->render('offers/portal-unavailable',['portalStyle'=>OfferPortalPresentationService::style($pdo),'portalFooter'=>OfferPortalPresentationService::footerSettings($pdo),'portalNoindexNofollow'=>$portalNoindexNofollow]);return;
        }
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            $result=OfferPortalActionService::apply($pdo,$token,$_POST,$_SERVER,\current_user_id());
            $this->redirect('/angebot?'.http_build_query(['token'=>$token]+$result));
        }
        echo $this->render('offers/public-portal',OfferPublicPortalService::pageData($pdo,$offer,$_GET)+['token'=>$token,'portalNoindexNofollow'=>$portalNoindexNofollow]);
    }
}
