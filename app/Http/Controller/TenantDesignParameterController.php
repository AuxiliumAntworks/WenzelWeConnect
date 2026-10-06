<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantDesignParameters,TenantDesignParameterCatalog,TenantDesignParameterContext,TenantDesignParameterAssets,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;

final class TenantDesignParameterController extends AbstractController
{
    public function page(string $page): string
    {
        if(!TenantDesignParameters::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Designverwaltung ist im Ansichtswechsel gesperrt.';}
        Auth::requirePermission(in_array($page,['project-colors','customer-portal'],true)?'offers.templates':'settings.design');
        if(in_array($page,['project-colors','customer-portal'],true))\App\Http\OfferModuleAccess::requireReady();
        $pdo=Database::pdo();$actor=(int)Auth::user()['id'];$service=new TenantDesignParameters($pdo);
        $error='';$posted=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
        try{
            $scope=$service->scope($actor,$_GET['scope']??($posted?($_POST['design_scope']??null):null));
            $_SESSION['design_parameter_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['design_parameter_key'];
            if($posted){
                \csrf_check();
                try{
                    $signed=PermissionFormContext::verify((string)($_POST['design_context']??''),(string)($_POST['design_signature']??''),$secret,$actor);
                    if(($signed['scope']??null)!==$scope||($signed['page']??'')!==$page)throw new DomainException('Das Formular gehört zu einem anderen Designbereich.');
                    $action=(string)($_POST['design_action']??'save');$copy=null;$restore=null;
                    if($action==='copy'){
                        $source=(string)($_POST['design_source']??'');$sourceContext=PermissionFormContext::verify($source,(string)($_POST['design_source_signature']??''),$secret,$actor);
                        if(($sourceContext['target']??null)!==$scope||($sourceContext['page']??'')!==$page)throw new DomainException('Ungültige Kopiervorlage.');
                        $copy=['scope'=>$sourceContext['scope'],'version'=>$sourceContext['version']];
                    }elseif($action==='restore')$restore=(int)($_POST['design_history']??0);
                    elseif($action!=='save')throw new DomainException('Unbekannte Designaktion.');
                    if($action==='save'&&($_POST['_design_controls_ready']??'')!=='1')throw new DomainException('Die Designfelder wurden nicht vollständig geladen. Bitte neu laden.');
                    $globalSave=$page==='design'&&$action==='save'?fn()=>(new DesignSettingsController())->saveGlobalControls($pdo):null;
                    $service->save($actor,$scope,(string)$signed['version'],$page,$_POST,$_FILES,$copy,$restore,$globalSave);
                    $this->redirect('/system/settings/'.$page.'?'.http_build_query(['scope'=>$scope,'saved'=>1]).($page==='design-system'?'#abstaende':''),303);
                }catch(DomainException|InvalidArgumentException|PermissionConflict $e){http_response_code($e instanceof PermissionConflict?409:422);$error=$e->getMessage();}
            }
            $panel=$service->load($actor,$scope);$panel['contexts']=$service->contexts($actor);$panel['page']=$page;$panel['error']=$error;
            $panel['form']=PermissionFormContext::sign(['actor'=>$actor,'scope'=>$scope,'page'=>$page,'version'=>$panel['version']],$secret);
            $panel['sources']=[];
            foreach($panel['contexts'] as $source){$id=(int)$source['scope_id'];if($id===$scope)continue;$from=$service->load($actor,$id);$panel['sources'][]=$source+PermissionFormContext::sign(['actor'=>$actor,'target'=>$scope,'scope'=>$id,'page'=>$page,'version'=>$from['version']],$secret);}
            $panel['submitted']=[];
            if($error!==''&&($_POST['design_action']??'save')==='save')foreach(TenantDesignParameterCatalog::keys($page) as $key){$input=$key==='toast_duration_ms'?'toast_duration_seconds':$key;if(isset($_POST[$input])&&is_scalar($_POST[$input]))$panel['submitted'][$input]=(string)$_POST[$input];}
            if($error!==''&&($_POST['design_action']??'save')==='save')foreach((array)($_POST['present']??[]) as $key){if(!isset($_POST['own'][$key])&&$scope>0)unset($panel['own'][$key]);elseif(isset($panel['effective'][$key]))$panel['own'][$key]=$panel['effective'][$key];}
            $method=$_SERVER['REQUEST_METHOD']??'GET';$_SERVER['REQUEST_METHOD']='GET';
            try{return TenantDesignParameterContext::within($scope,$panel['effective'],fn()=>match($page){
                'design'=>(new DesignSettingsController())->index(),
                'project-colors'=>(new DesignSettingsController())->projectColors(),
                'customer-portal'=>(new CommunicationSettingsController())->customerPortal(),
                'design-system'=>(new DesignSystemController())->show(),
                'design-patterns'=>$this->patterns($panel),
                default=>throw new DomainException('Unbekannte Designseite.'),
            },$panel);}finally{$_SERVER['REQUEST_METHOD']=$method;}
        }catch(DomainException|InvalidArgumentException $e){http_response_code(403);return \e($e->getMessage());}
    }
    private function patterns(array $panel): string
    {
        $mode=(string)($_GET['mode']??'');
        if(!in_array($mode,['pdf','css'],true))return (new DesignPatternController())->preview();
        $values=TenantDesignParameterCatalog::formValues($panel['effective']);
        $effective=\App\Tenancy\TenantDesignCatalog::defaults();
        foreach($effective as $key=>$default)if(($values[$key]??null)!==null)$effective[$key]=$values[$key];
        $effective['logo']=TenantDesignParameterContext::value('asset:main_logo')!==''?TenantDesignParameterContext::assetUrl('main_logo'):'';
        if($mode==='css'){
            header('Content-Type: text/css; charset=utf-8');
            // The immutable profile has already been validated; CSS uses a fixed catalog projection.
            $font=$effective['pdf_font_family'];
            if(!in_array($font,[...\App\Tenancy\TenantDesignCatalog::FONTS,'Times-Roman','Times'],true))$font='Helvetica';
            return '.tenant-design-paper{font-family:'.json_encode($font).',sans-serif;font-size:'.(float)$effective['pdf_font_size_base'].'pt;color:'.$effective['pdf_footer_dark_color'].'}.tenant-design-paper h2{font-size:'.(float)$effective['pdf_font_size_heading'].'pt}.tenant-design-paper header,.tenant-design-paper footer{border-color:'.$effective['pdf_footer_accent_color'].'}.tenant-design-paper footer{font-size:'.(float)$effective['pdf_font_size_footer'].'pt}.tenant-design-paper img{height:'.(int)$effective['header_logo_height'].'px}';
        }
        foreach($panel['contexts'] as $context)if((int)$context['scope_id']===$panel['scope'])$panel['target']=$context;
        return $this->render('tenancy/design-pdf',['panel'=>$panel,'scope'=>$panel['scope'],'effective'=>$effective,'draft'=>null,'draftId'=>'','mode'=>'pdf']);
    }
    public function media(): string
    {
        if(!TenantDesignParameters::enabled()){http_response_code(404);return '';}
        Auth::requireLogin();header('Cache-Control: private, no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return '';}
        try{
            $service=new TenantDesignParameters(Database::pdo());$actor=(int)Auth::user()['id'];$scope=$service->scope($actor,$_GET['scope']??null);
            $key=(string)($_GET['key']??'');if(!in_array($key,array_values(TenantDesignParameterCatalog::FILES),true))throw new DomainException('Unbekanntes Medium.');
            $profile=$service->load($actor,$scope);
            $values=$profile[($_GET['source']??'')==='base'?'base':'effective'];$sha=$values['asset:'.$key]??null;
            if(!$sha&&$key==='main_logo_dark')$sha=$values['asset:main_logo']??null;
            if(!$sha){http_response_code(404);return '';}
            $asset=(new TenantDesignParameterAssets(Database::pdo(),($_GET['source']??'')==='base'?0:$scope))->read($sha);
            header('Content-Type: '.$asset['mime_type']);header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
            return $asset['contents'];
        }catch(DomainException $e){http_response_code(404);return '';}
    }
}
