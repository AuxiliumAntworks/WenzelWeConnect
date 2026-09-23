<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantAdministrationAvailability;
use App\Tenancy\{OfferRoleDraftService,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;
final class OfferRoleDraftController extends AbstractController
{
    public function index(): string
    {
        if(!TenantAdministrationAvailability::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Rollenentwürfe sind im Ansichtswechsel gesperrt.';}
        header('Cache-Control: no-store');$actor=(int)Auth::user()['id'];
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        $service=new OfferRoleDraftService(Database::pdo());$contexts=$service->contexts($actor);
        $tenant=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT)?:0;$roleId=filter_var($_GET['role']??0,FILTER_VALIDATE_INT)?:0;$error='';
        try {
            if(!$contexts)throw new DomainException('Keine delegierte Verwaltung für Angebotsrollen.');
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();
                if(!is_string($_POST['context']??null)||!is_string($_POST['signature']??null)||!is_array($_POST['decisions']??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??'')!=='offer_role_draft'||($c['scope']??'')!=='offers')throw new DomainException('Falscher Formularbezug.');
                $tenant=$c['tenant'];$roleId=$c['subject'];
                $service->save($actor,$tenant,$roleId,$c['expected'],$_POST['decisions']);
                $this->redirect('/system/tenant-role-actions?'.http_build_query(['tenant'=>$tenant,'role'=>$roleId,'saved'=>1]),303);
            }
            $panel=$tenant?$service->load($actor,$tenant,$roleId):null;
        } catch(PermissionConflict $e){http_response_code(409);$error=$e->getMessage();$panel=$service->load($actor,$tenant,$roleId);}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
        $fields=$panel&&$panel['role']?PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>'offers','type'=>'offer_role_draft','subject'=>$roleId,'expected'=>$panel['revision']],$secret):null;
        return $this->render('tenancy/role-actions',compact('contexts','panel','tenant','roleId','fields','error'));
    }
}
