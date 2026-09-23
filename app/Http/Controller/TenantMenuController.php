<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Admin\NavigationCatalog;
use App\Tenancy\{TenantMenuService,TenantMenuStructure,TenantMenuPresentation,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;

final class TenantMenuController extends AbstractController
{
    public function index(): string
    {
        if(!TenantDesignController::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Menüverwaltung ist im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$service=new TenantMenuService(Database::pdo());
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        try {
            $tenants=$service->tenants($actor);
            $tenant=filter_var($_GET['tenant']??($tenants[0]['id']??0),FILTER_VALIDATE_INT);
            if($tenant===false||$tenant<1)throw new InvalidArgumentException('Ungültiger Mandant.');
            $catalog=NavigationCatalog::groups(Auth::user());$preview=false;
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();
                foreach(['context','signature','operation'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $context=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($context['type']??null)!=='tenant_menu'||!is_int($context['tenant']??null)||!is_int($context['expected']??null))throw new DomainException('Falscher Formularbezug.');
                $tenant=$context['tenant'];$panel=$service->load($actor,$tenant);
                if($panel['revision']!==$context['expected'])throw new PermissionConflict('Die Menüstruktur wurde inzwischen geändert. Bitte neu laden.');
                if($_POST['operation']==='save') {
                    $id=is_string($_POST['draft']??null)?$_POST['draft']:'';$draft=$_SESSION['tenant_menu_drafts'][$id]??null;
                    if(!$draft||$draft['actor']!==$actor||$draft['tenant']!==$tenant||$draft['expires']<time()||$draft['revision']!==$context['expected'])throw new DomainException('Menüvorschau abgelaufen.');
                    $service->save($actor,$tenant,$context['expected'],$draft['values'],$catalog);
                    unset($_SESSION['tenant_menu_drafts'][$id]);
                    $this->redirect('/system/settings/tenant-menu?tenant='.$tenant.'&saved=1',303);
                }
                if(!in_array($_POST['operation'],['preview','reset'],true))throw new InvalidArgumentException('Unbekannte Menüaktion.');
                $values=$_POST['operation']==='reset'?[]:($_POST['items']??null);
                if(!is_array($values))throw new InvalidArgumentException('Ungültige Menüstruktur.');
                $values=TenantMenuStructure::validate($values,$catalog);
                $id=bin2hex(random_bytes(16));
                $_SESSION['tenant_menu_drafts'][$id]=['actor'=>$actor,'tenant'=>$tenant,'revision'=>$panel['revision'],'expires'=>time()+3600,'values'=>$values];
                while(count($_SESSION['tenant_menu_drafts'])>5)array_shift($_SESSION['tenant_menu_drafts']);
                $preview=true;
            }else{$panel=$service->load($actor,$tenant);$values=$panel['values'];$id='';}
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'tenant_menu','expected'=>$panel['revision']],$secret);
            $entries=TenantMenuStructure::entries($catalog);$navigation=TenantMenuStructure::apply($catalog,$values);
            $data=compact('tenants','tenant','panel','entries','values','navigation','fields','preview','id');
            $design=(new \App\Tenancy\TenantDesignService(Database::pdo()))->load($actor,$tenant)['effective'];
            return \App\Admin\Layout::withDesignPreview($design,fn()=>TenantMenuPresentation::withPreview($values,fn()=>$this->render('tenancy/menu',$data)));
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
}
