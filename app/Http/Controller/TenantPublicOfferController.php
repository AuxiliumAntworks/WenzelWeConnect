<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Core\Database;
use App\Tenancy\{TenantOfferPublicLink,TenantPublicOfferAccess};
use App\Services\OfferPortalPresentationService;
final class TenantPublicOfferController extends AbstractController
{
    public function index():string
    {
        TenantPublicOfferAccess::headers();
        if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(403);return 'Kundenrückmeldungen sind im lokalen Mandantenpilot noch nicht freigegeben.';}
        $link=filter_var($_GET['link']??null,FILTER_VALIDATE_INT);
        if($link&&$link>0&&TenantOfferPublicLink::enabled()){
            $pdo=Database::pdo();$portalStyle=OfferPortalPresentationService::style($pdo);$portalFooter=OfferPortalPresentationService::footerSettings($pdo);
            return $this->render('tenancy/public-offer',compact('link','portalStyle','portalFooter'));
        }
        $token=$_GET['token']??'';$pdo=Database::pdo();$offer=is_string($token)?TenantPublicOfferAccess::find($pdo,$token):null;
        if(!$offer){http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';}
        // Only Wenzel is released; global Wenzel presentation is not used for other tenants.
        $portalStyle=OfferPortalPresentationService::style($pdo);$portalFooter=OfferPortalPresentationService::footerSettings($pdo);
        return $this->render('tenancy/public-offer',compact('offer','portalStyle','portalFooter'));
    }

    public function access(): string
    {
        TenantPublicOfferAccess::headers();header('Content-Type: application/json; charset=utf-8');
        $link=filter_var($_POST['link']??null,FILTER_VALIDATE_INT);$token=is_string($_POST['token']??null)?$_POST['token']:'';
        try{
            if(!TenantOfferPublicLink::enabled()||!$link||$link<1)throw new \DomainException('Kundenlink nicht verfügbar.');
            $offer=(new TenantOfferPublicLink(Database::pdo(),dirname(__DIR__,3)))->publicAccess($link,$token,'page',(string)($_SERVER['HTTP_HOST']??''),(string)($_SERVER['REMOTE_ADDR']??''),(string)($_SERVER['HTTP_USER_AGENT']??''));
            $_SESSION['tenant_offer_public_grants'][(string)$link]=['token_hash'=>hash('sha256',$token),'until'=>time()+1800];
            return (string)json_encode(['ok'=>true,'offer_number'=>$offer['offer_number'],'title'=>$offer['title'],'tenant_name'=>$offer['tenant_name'],'expires_label'=>(new \DateTimeImmutable($offer['expires_at'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Vienna'))->format('d.m.Y H:i'),'document_sha256'=>$offer['document_sha256'],'download_url'=>'/angebot/download?'.http_build_query(['link'=>$link])],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }catch(\Throwable){if($link&&$link>0)unset($_SESSION['tenant_offer_public_grants'][(string)$link]);http_response_code(404);return (string)json_encode(['ok'=>false,'message'=>'Der Kundenlink ist ungültig, abgelaufen oder wurde widerrufen.'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
    }

    public function download(): string
    {
        TenantPublicOfferAccess::headers();
        try{
            $link=filter_var($_GET['link']??null,FILTER_VALIDATE_INT);$grant=$link?($_SESSION['tenant_offer_public_grants'][(string)$link]??null):null;
            if(!TenantOfferPublicLink::enabled()||!$link||$link<1||!is_array($grant)||!is_string($grant['token_hash']??null)||!is_int($grant['until']??null)||$grant['until']<time())throw new \DomainException('Kundenlink-Freigabe nicht verfügbar.');
            $offer=(new TenantOfferPublicLink(Database::pdo(),dirname(__DIR__,3)))->publicGrantAccess($link,$grant['token_hash'],(string)($_SERVER['HTTP_HOST']??''),(string)($_SERVER['REMOTE_ADDR']??''),(string)($_SERVER['HTTP_USER_AGENT']??''));
            header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($offer['bytes']));header('Content-Disposition: attachment; filename="'.rawurlencode($offer['file_name']).'"; filename*=UTF-8\'\''.rawurlencode($offer['file_name']));return $offer['bytes'];
        }catch(\Throwable){http_response_code(404);return 'Angebots-PDF nicht gefunden, widerrufen oder abgelaufen.';}
    }
}
