<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantWorkspace,PermissionFormContext,PermissionConflict,OfferActionPermissionResolver,OfferReadMode};
use DomainException;
use InvalidArgumentException;
final class TenantWorkspaceController extends AbstractController
{
    public function index():string
    {
        if(!TenantWorkspace::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Mandantenwechsel ist im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$service=new TenantWorkspace(Database::pdo());
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        try {
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Wechselformular.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??null)!=='workspace_switch'||($c['scope']??null)!=='workspace'||!is_int($c['tenant']??null)||!is_string($c['expected']??null))throw new DomainException('Falscher Formularbezug.');
                $service->select($actor,$c['tenant'],$c['expected'],$_SESSION);
                // Never accept caller-provided redirects, filters or business object IDs.
                $this->redirect($c['tenant']===\App\Tenancy\TenantBaseContext::SESSION_TENANT?\App\Tenancy\TenantBaseContext::START:'/system/tenant-home',303);
            }
            $state=$service->state($actor,$_SESSION);$canReadOffers=false;
            // Grundmandant-Kontext „Verwaltung“ (ZM-2a): its start page is the settings overview.
            if(!empty($state['base']))$this->redirect(\App\Tenancy\TenantBaseContext::START,303);
            if($state['current']&&OfferReadMode::enabled())$canReadOffers=(new OfferActionPermissionResolver(Database::pdo()))->resolve($actor,(int)$state['current']['id'],'action.offers.view')->permissionGranted;
            // Nutzerauftrag 25.11.2026: System-News auf der Mandanten-Startseite aller Mandanten (globale + eigene Mandanten-News).
            $newsData=$state['current']?\App\Services\NewsContextService::dashboard(Database::pdo(),$actor,(int)$state['current']['id']):null;
            return $this->render('tenancy/workspace-home',compact('state','canReadOffers','newsData'));
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage()).' <a href="/system/tenant-home">Startseite neu laden</a>';}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
}
