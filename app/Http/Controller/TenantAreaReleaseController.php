<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantAdministrationAvailability,TenantAreaReleases,TenantBaseSetup,TenantStartValues,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;

final class TenantAreaReleaseController extends AbstractController
{
    public function index(): string
    {
        if(!TenantAdministrationAvailability::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Mandantenfreigaben sind im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$service=new TenantAreaReleases(Database::pdo());
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        $tenant=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT);$error='';$reasonError='';$confirm=null;$reason='';
        try {
            if($tenant===false||$tenant<0)throw new InvalidArgumentException('Ungültiger Mandantenbezug.');
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();
                foreach(['context','signature','reason'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                if(array_diff(array_keys($_POST),['_csrf','context','signature','reason']))throw new InvalidArgumentException('Nicht unterstützte Formularfelder.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??null)!=='tenant_area_release'||!is_int($c['tenant']??null)||!is_string($c['target']??null)||!is_bool($c['release']??null)||!is_string($c['expected']??null))throw new DomainException('Falscher Formularbezug.');
                $tenant=$c['tenant'];$reason=$_POST['reason'];
                try {
                    if($c['target']==='setup')(new TenantBaseSetup(Database::pdo()))->apply($actor,$tenant,$reason,$c['expected']);
                    elseif($c['target']==='adopt')$service->adopt($actor,$tenant,$reason,$c['expected']);
                    elseif($c['target']==='startvalues')(new TenantStartValues(Database::pdo()))->apply($actor,$tenant,$reason,$c['expected']);
                    else $service->change($actor,$tenant,$c['target'],$c['release'],$reason,$c['expected']);
                    $this->redirect('/system/settings/tenant-releases?'.http_build_query(['tenant'=>$tenant,'saved'=>1]),303);
                } catch(InvalidArgumentException $e){http_response_code(422);$reasonError=$e->getMessage();$confirm=['target'=>$c['target'],'release'=>$c['release']];}
                catch(PermissionConflict $e){http_response_code(409);$error=$e->getMessage();}
                catch(DomainException $e){http_response_code(409);$error=$e->getMessage();}
            }
            $panel=$service->load($actor,$tenant);$tenant=$panel['tenant'];
            if($confirm===null && isset($_GET['confirm'],$_GET['action']) && in_array($_GET['action'],['release','block'],true)) {
                $target=(string)$_GET['confirm'];
                if($target==='workspace'||isset(TenantAreaReleases::AREAS[$target]))$confirm=['target'=>$target,'release'=>$_GET['action']==='release'];
            } elseif($confirm===null && ($_GET['confirm']??null)==='setup' && ($_GET['action']??null)==='apply' && !$panel['setup']['complete']) {
                $confirm=['target'=>'setup','release'=>true];
            } elseif($confirm===null && ($_GET['confirm']??null)==='startvalues' && ($_GET['action']??null)==='apply' && $panel['start']['available'] && !$panel['start']['complete']) {
                $confirm=['target'=>'startvalues','release'=>true];
            } elseif($confirm===null && ($_GET['confirm']??null)==='adopt' && ($_GET['action']??null)==='apply' && $panel['state']['workspace']['legacy_owner'] && $panel['state']['adoption']['possible'] && $panel['state']['adoption']['pending']>0) {
                $confirm=['target'=>'adopt','release'=>true];
            }
        } catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
        $fields=null;
        if($confirm!==null)$fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'tenant_area_release','target'=>$confirm['target'],'release'=>$confirm['release'],'expected'=>$confirm['target']==='setup'?$panel['setup']['version']:($confirm['target']==='startvalues'?$panel['start']['version']:$panel['state']['version'])],$secret);
        return $this->render('tenancy/area-releases',compact('panel','tenant','confirm','fields','error','reasonError','reason'));
    }
}
