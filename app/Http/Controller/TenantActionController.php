<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantAdministrationAvailability;
use App\Tenancy\{OfferActionAdministration,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;
final class TenantActionController extends AbstractController
{
    public function index(): string
    {
        if(!TenantAdministrationAvailability::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Rechteverwaltung ist im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        $service=new OfferActionAdministration(Database::pdo());$error='';
        $tenant=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT)?:0;$subject=filter_var($_GET['subject']??0,FILTER_VALIDATE_INT)?:0;$type=is_string($_GET['type']??null)?$_GET['type']:'';
        try {
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();
                if(!is_string($_POST['context']??null)||!is_string($_POST['signature']??null)||!is_array($_POST['decisions']??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(!in_array($c['type']??null,['effective_role','effective_user'],true)||($c['scope']??null)!=='offers')throw new DomainException('Falscher Formularbezug.');
                $tenant=$c['tenant'];$subject=$c['subject'];$type=substr($c['type'],10);
                $service->save($actor,$tenant,$type,$subject,$c['expected'],$_POST['decisions']);
                $this->redirect('/system/tenant-actions?'.http_build_query(compact('tenant','subject','type')+['saved'=>1]),303);
            }
            $panel=$service->load($actor,$tenant,$type,$subject);
        } catch(PermissionConflict $e){http_response_code(409);$error=$e->getMessage();$panel=$service->load($actor,$tenant,$type,$subject);}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
        $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>'offers','type'=>'effective_'.$type,'subject'=>$subject,'expected'=>$panel['version']],$secret);
        return $this->render('tenancy/actions',compact('panel','tenant','subject','type','fields','error'));
    }
}
