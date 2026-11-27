<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Core\Database;
use App\Tenancy\{TenantOfferPublicLink,TenantPublicOfferAccess};
use App\Services\OfferPortalPresentationService;
final class TenantPublicOfferController extends AbstractController
{
    public function __construct(?\App\Views\ViewRenderer $views=null,private readonly ?\App\Tenancy\TenantOfferCustomerResponse $responses=null)
    {
        parent::__construct($views);
    }

    public function index():string
    {
        TenantPublicOfferAccess::headers();
        $method=$_SERVER['REQUEST_METHOD']??'GET';
        if(!in_array($method,['GET','POST'],true)){http_response_code(403);return 'Anfrage nicht verfügbar.';}
        if($method==='POST'&&!\App\Security\Csrf::valid($_SESSION??[],$_POST,$_SERVER)){
            http_response_code(419);return 'Die Formularsitzung ist nicht mehr gültig. Bitte die Seite neu laden und erneut speichern.';
        }
        $link=filter_var($_GET['link']??null,FILTER_VALIDATE_INT);
        if(array_key_exists('link',$_GET)){
            if(array_key_exists('token',$_GET)||!$link||$link<=0||!TenantOfferPublicLink::publicEnabled()){
                http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';
            }
            return $this->linkPortal($method,$link);
        }
        $token=$_GET['token']??$_POST['token']??'';
        if(!is_string($token)||(isset($_GET['token'],$_POST['token'])&&$_GET['token']!==$_POST['token'])){
            http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';
        }
        if(TenantOfferPublicLink::isToken($token))return $this->tokenPortal($method,$token);
        $pdo=Database::pdo();
        if(!TenantPublicOfferAccess::find($pdo,$token)){http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';}
        if($method==='POST'){
            $responses=$this->responses??new \App\Tenancy\TenantOfferCustomerResponse($pdo,dirname(__DIR__,3));
            $result=$responses->apply($token,$_POST,$_SERVER);
            $this->redirect('/angebot?'.http_build_query(['token'=>$token]+$result));
        }
        try{
            $data=(new \App\Tenancy\TenantOfferPublicPortal($pdo))->page($token,$_GET,(string)($_SERVER['HTTP_HOST']??''));
            return $this->render('offers/public-portal',$data);
        }catch(\DomainException){http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';}
    }

    /**
     * Decision V4 (05.11.2026): customer link of any tenant. Without a verified session grant the page exchanges the
     * URL fragment token (/angebot/access); with it the existing customer portal is shown and answered, re-checking
     * the link on every request. Presentation from the link tenant's design (decision V2).
     */
    private function linkPortal(string $method,int $link):string
    {
        $pdo=Database::pdo();$host=(string)($_SERVER['HTTP_HOST']??'');$design=new \App\Tenancy\TenantOfferPortalDesign($pdo);
        $grant=\App\Tenancy\TenantOfferLinkGrant::fromSession($link);
        $offer=$grant?TenantPublicOfferAccess::find($pdo,$grant,$host):null;
        if($method==='POST'){
            if(!$grant||!$offer||(string)($_POST['link']??'')!==(string)$link){http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';}
            $responses=$this->responses??new \App\Tenancy\TenantOfferCustomerResponse($pdo,dirname(__DIR__,3));
            $result=$responses->apply($grant,$_POST,$_SERVER);
            $this->redirect('/angebot?'.http_build_query(['link'=>$link]+$result));
        }
        if($grant&&$offer){
            try{
                return (string)$design->render((int)$offer['tenant_id'],function(?string $logo)use($pdo,$grant,$host,$link):string{
                    $data=(new \App\Tenancy\TenantOfferPublicPortal($pdo))->page($grant,$_GET,$host);
                    $data+=['portalLink'=>$link,'portalCompany'=>$data['portalFooter']['label']];
                    if($logo!==null)$data['portalLogoUrl']=$logo;
                    return $this->render('offers/public-portal',$data);
                });
            }catch(\DomainException){http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';}
        }
        if($grant)\App\Tenancy\TenantOfferLinkGrant::forget($link);
        return (string)$design->renderForHost($host,function(?string $logo)use($pdo,$link):string{
            $portalStyle=OfferPortalPresentationService::style($pdo);$portalFooter=OfferPortalPresentationService::footerSettings($pdo);
            return $this->render('tenancy/public-offer',compact('link','portalStyle','portalFooter'));
        });
    }

    /**
     * Nutzerentscheidung 27.11.2026: customer link with only the token in the URL. The link is resolved from the token
     * hash and checked on every request exactly like the link form; the existing customer portal is shown and answered.
     */
    private function tokenPortal(string $method,string $token):string
    {
        $pdo=Database::pdo();$host=(string)($_SERVER['HTTP_HOST']??'');$design=new \App\Tenancy\TenantOfferPortalDesign($pdo);
        $grant=TenantOfferPublicLink::publicEnabled()?TenantOfferPublicLink::grantForToken($pdo,$token):null;
        $offer=$grant?TenantPublicOfferAccess::find($pdo,$grant,$host):null;
        if(!$grant||!$offer){
            http_response_code(404);
            return (string)$design->renderForHost($host,function(?string $logo)use($pdo):string{
                return $this->render('offers/portal-unavailable',['portalStyle'=>OfferPortalPresentationService::style($pdo),'portalFooter'=>OfferPortalPresentationService::footerSettings($pdo),'portalNoindexNofollow'=>true]);
            });
        }
        if($method==='POST'){
            $responses=$this->responses??new \App\Tenancy\TenantOfferCustomerResponse($pdo,dirname(__DIR__,3));
            $result=$responses->apply($grant,$_POST,$_SERVER);
            $this->redirect('/angebot?'.http_build_query(['token'=>$token]+$result));
        }
        try{
            // Page view logged like the earlier link exchange (/angebot/access).
            (new TenantOfferPublicLink($pdo,dirname(__DIR__,3)))->publicAccess($grant->link,$token,'page',$host,(string)($_SERVER['REMOTE_ADDR']??''),(string)($_SERVER['HTTP_USER_AGENT']??''));
            return (string)$design->render((int)$offer['tenant_id'],function(?string $logo)use($pdo,$grant,$host,$token):string{
                $data=(new \App\Tenancy\TenantOfferPublicPortal($pdo))->page($grant,$_GET,$host);
                $data['token']=$token;$data['portalCompany']=$data['portalFooter']['label'];
                if($logo!==null)$data['portalLogoUrl']=$logo;
                return $this->render('offers/public-portal',$data);
            });
        }catch(\DomainException|\App\Tenancy\PermissionConflict){http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';}
    }

    public function access(): string
    {
        TenantPublicOfferAccess::headers();header('Content-Type: application/json; charset=utf-8');
        $link=filter_var($_POST['link']??null,FILTER_VALIDATE_INT);$token=is_string($_POST['token']??null)?$_POST['token']:'';
        try{
            if(!TenantOfferPublicLink::publicEnabled()||!$link||$link<1)throw new \DomainException('Kundenlink nicht verfügbar.');
            $offer=(new TenantOfferPublicLink(Database::pdo(),dirname(__DIR__,3)))->publicAccess($link,$token,'page',(string)($_SERVER['HTTP_HOST']??''),(string)($_SERVER['REMOTE_ADDR']??''),(string)($_SERVER['HTTP_USER_AGENT']??''));
            \App\Tenancy\TenantOfferLinkGrant::remember($link,$token);
            return (string)json_encode(['ok'=>true,'portal'=>true,'offer_number'=>$offer['offer_number'],'title'=>$offer['title'],'tenant_name'=>$offer['tenant_name'],'expires_label'=>(new \DateTimeImmutable($offer['expires_at'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Vienna'))->format('d.m.Y H:i'),'document_sha256'=>$offer['document_sha256'],'download_url'=>'/angebot/download?'.http_build_query(['link'=>$link])],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }catch(\Throwable){if($link&&$link>0)\App\Tenancy\TenantOfferLinkGrant::forget($link);http_response_code(404);return (string)json_encode(['ok'=>false,'message'=>'Der Kundenlink ist ungültig, abgelaufen oder wurde widerrufen.'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
    }

    public function download(): string
    {
        TenantPublicOfferAccess::headers();
        if(array_key_exists('token',$_GET)){
            $token=is_string($_GET['token'])?$_GET['token']:'';
            if(TenantOfferPublicLink::isToken($token)&&!array_key_exists('link',$_GET)){
                try{
                    $pdo=Database::pdo();$grant=TenantOfferPublicLink::publicEnabled()?TenantOfferPublicLink::grantForToken($pdo,$token):null;
                    if(!$grant)throw new \DomainException('Kundenlink nicht verfügbar.');
                    $offer=(new TenantOfferPublicLink($pdo,dirname(__DIR__,3)))->publicGrantAccess($grant->link,$grant->tokenHash,(string)($_SERVER['HTTP_HOST']??''),(string)($_SERVER['REMOTE_ADDR']??''),(string)($_SERVER['HTTP_USER_AGENT']??''));
                    header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($offer['bytes']));header('Content-Disposition: attachment; filename="'.rawurlencode($offer['file_name']).'"; filename*=UTF-8\'\''.rawurlencode($offer['file_name']));return $offer['bytes'];
                }catch(\Throwable){http_response_code(404);return 'Angebots-PDF nicht gefunden, widerrufen oder abgelaufen.';}
            }
            if(array_key_exists('link',$_GET)||!TenantPublicOfferAccess::find(Database::pdo(),$token)){http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';}
            try{
                $pdf=(new \App\Tenancy\TenantOfferPublicDownload(Database::pdo(),dirname(__DIR__,3)))->create($token,$_SERVER);
                header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.str_replace('"','',$pdf['filename']).'"');header('Content-Length: '.strlen($pdf['binary']));
                return $pdf['binary'];
            }catch(\App\Tenancy\PermissionConflict){http_response_code(409);return 'Angebot wurde während der Erstellung geändert. Bitte erneut öffnen.';}
            catch(\DomainException){http_response_code(404);return 'Angebot nicht gefunden oder Link nicht mehr aktiv.';}
            catch(\Throwable $error){error_log('Tenant public offer PDF failed: '.get_class($error));http_response_code(500);return 'PDF konnte nicht erzeugt werden.';}
        }
        try{
            $link=filter_var($_GET['link']??null,FILTER_VALIDATE_INT);$grant=$link?($_SESSION['tenant_offer_public_grants'][(string)$link]??null):null;
            if(!TenantOfferPublicLink::publicEnabled()||!$link||$link<1||!is_array($grant)||!is_string($grant['token_hash']??null)||!is_int($grant['until']??null)||$grant['until']<time())throw new \DomainException('Kundenlink-Freigabe nicht verfügbar.');
            $offer=(new TenantOfferPublicLink(Database::pdo(),dirname(__DIR__,3)))->publicGrantAccess($link,$grant['token_hash'],(string)($_SERVER['HTTP_HOST']??''),(string)($_SERVER['REMOTE_ADDR']??''),(string)($_SERVER['HTTP_USER_AGENT']??''));
            header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($offer['bytes']));header('Content-Disposition: attachment; filename="'.rawurlencode($offer['file_name']).'"; filename*=UTF-8\'\''.rawurlencode($offer['file_name']));return $offer['bytes'];
        }catch(\Throwable){http_response_code(404);return 'Angebots-PDF nicht gefunden, widerrufen oder abgelaufen.';}
    }
}
