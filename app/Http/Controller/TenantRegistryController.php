<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantAdministrationAvailability;
use App\Tenancy\{TenantRegistry,TenantSetupTemplates,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;

final class TenantRegistryController extends AbstractController
{
    public function index(): string
    {
        if(!TenantAdministrationAvailability::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Mandantenpflege ist im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$service=new TenantRegistry(Database::pdo());
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        $id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT);$error='';$submitted=null;
        try {
            $service->authorize($actor);
            if($id===false || $id<0)throw new InvalidArgumentException('Ungültiger Mandantenbezug.');
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();
                foreach(['context','signature','code','name','entry_domain'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??null)!=='tenant_master'||($c['scope']??null)!=='registry'||!is_int($c['subject']??null)||!is_int($c['expected']??null))throw new DomainException('Falscher Formularbezug.');
                $id=$c['subject'];
                // Reject privilege and identity changes, even if injected into the form.
                if(array_diff(array_keys($_POST),['_csrf','context','signature','code','name','entry_domain','template']))throw new InvalidArgumentException('Nicht unterstützte Formularfelder.');
                $template=filter_var($_POST['template']??'0',FILTER_VALIDATE_INT);
                if($template===false || $template<0)throw new InvalidArgumentException('Ungültige Einrichtungsvorlage.');
                $templateHash=$c['templates'][$template]??'';
                if($template>0 && !is_string($c['templates'][$template]??null))throw new DomainException('Die Vorlage gehört nicht zu diesem Formular.');
                try {
                    $id=$service->save($actor,$id,$c['expected'],$_POST['code'],$_POST['name'],$_POST['entry_domain'],$template,$templateHash);
                    $this->redirect('/system/settings/tenants?id='.$id.'&saved=1',303);
                } catch(InvalidArgumentException $e){http_response_code(422);$error=$e->getMessage();$submitted=['code'=>$_POST['code'],'name'=>$_POST['name'],'entry_domain'=>$_POST['entry_domain'],'template'=>$template];}
                catch(PermissionConflict $e){http_response_code(409);$error=$e->getMessage();}
            }
            $panel=$service->load($actor,$id);
            $templates=$id?[]:(new TenantSetupTemplates(Database::pdo()))->available($actor);
            $templateHashes=[];
            foreach($templates as $templateRow)$templateHashes[(int)$templateRow['id']]=$templateRow['hash'];
        } catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
        $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$id,'scope'=>'registry','type'=>'tenant_master','subject'=>$id,'expected'=>(int)$panel['target']['revision'],'templates'=>$templateHashes],$secret);
        return $this->render('tenancy/registry',compact('panel','id','fields','error','submitted','templates'));
    }
}
