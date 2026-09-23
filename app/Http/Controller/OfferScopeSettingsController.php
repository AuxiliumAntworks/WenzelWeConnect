<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantAdministrationAvailability;
use App\Tenancy\{OfferScopeSettings,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;
final class OfferScopeSettingsController extends AbstractController
{
    public function index(): string
    {
        if(!TenantAdministrationAvailability::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Einstellungen sind im Ansichtswechsel gesperrt.';}
        header('Cache-Control: no-store');$actor=(int)Auth::user()['id'];
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        $tenant=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT)?:0;
        $service=new OfferScopeSettings(Database::pdo());$error='';
        try {
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                foreach(['context','signature','mode'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $context=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($context['type']??'')!=='offer_scope'||($context['scope']??'')!=='offers')throw new DomainException('Falscher Formularbezug.');
                $tenant=$context['tenant'];$service->save($actor,$tenant,$context['expected'],$_POST['mode']);
                $this->redirect('/system/tenant-offer-settings?tenant='.$tenant.'&saved=1',303);
            }
            $panel=$service->load($actor,$tenant);
        }catch(PermissionConflict $e){http_response_code(409);$error=$e->getMessage();$panel=$service->load($actor,$tenant);}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
        $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>'offers','type'=>'offer_scope','subject'=>(int)$panel['role']['id'],'expected'=>(int)$panel['role']['revision']],$secret);
        return $this->render('tenancy/offer-scope-settings',compact('tenant','panel','fields','error'));
    }
}
