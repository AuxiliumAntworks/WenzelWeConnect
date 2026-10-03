<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Admin\Layout;
use App\Core\{Database,Env};
use App\Tenancy\{TenantDesignService,TenantDesignCatalog,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;

final class TenantDesignController extends AbstractController
{
    public static function enabled(): bool {return Env::get('TENANT_PERMISSION_UI')==='1'&&Env::get('TENANT_DESIGN_UI')==='1';}
    public function index(): string
    {
        if(!self::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Designverwaltung ist im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$service=new TenantDesignService(Database::pdo());
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        foreach($_SESSION['tenant_design_drafts']??[] as $key=>$draft)if($draft['expires']<time())unset($_SESSION['tenant_design_drafts'][$key]);
        $scope=0;$mode=$_GET['mode']??'edit';$draft=null;$draftId='';$error='';
        try {
            $scope=$service->patternScope($actor,$_GET['scope']??null);
            if($scope===false||$scope<0||!in_array($mode,['edit','patterns','pdf','css'],true))throw new InvalidArgumentException('Ungültiger Designbezug.');
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();
                foreach(['context','signature','operation'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??null)!=='tenant_design'||($c['scope']??null)!=='design'||!is_int($c['subject']??null)||!is_string($c['expected']??null))throw new DomainException('Falscher Formularbezug.');
                $scope=$c['subject'];$service->authorize($actor,$scope,true);$panel=$service->load($actor,$scope);
                if($panel['version']!==$c['expected'])throw new PermissionConflict('Design oder Grundwert wurde inzwischen geändert. Bitte neu laden.');
                if($_POST['operation']==='save') {
                    $draftId=is_string($_POST['draft']??null)?$_POST['draft']:'';$draft=$this->draft($draftId,$actor,$scope);
                    $service->save($actor,$scope,$draft['expected'],$draft['values'],$draft['reason'],$draft['source']);
                    unset($_SESSION['tenant_design_drafts'][$draftId]);$this->redirect('/system/settings/tenant-design?scope='.$scope.'&saved=1',303);
                }
                $source=null;
                switch($_POST['operation']) {
                    case 'preview':
                        $values=$_POST['values']??[];$own=$_POST['own']??[];
                        if(!is_array($values)||!is_array($own)||array_filter($own,static fn($v)=>!is_string($v)))throw new InvalidArgumentException('Ungültige Designwerte.');
                        $logo=null;$upload=$_FILES['logo']??null;
                        if($upload && $upload['error']!==UPLOAD_ERR_NO_FILE) {
                            if($upload['error']!==UPLOAD_ERR_OK||!is_uploaded_file($upload['tmp_name']))throw new InvalidArgumentException('Logo konnte nicht hochgeladen werden.');
                            $bytes=file_get_contents($upload['tmp_name']);$mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
                            if(str_contains(ltrim($bytes),'<svg'))$mime='image/svg+xml';
                            $logo=TenantDesignCatalog::logo($bytes,$mime);$own[]='logo';
                        }
                        if(isset($_POST['remove_logo'])){$logo='';$own[]='logo';}
                        $values=$service->edit($actor,$scope,$values,$own,$logo);$reason='Designwerte bearbeitet';break;
                    case 'copy':
                        $from=filter_var($_POST['source']??null,FILTER_VALIDATE_INT);$groups=$_POST['groups']??[];
                        if($from===false||!is_array($groups)||array_filter($groups,static fn($v)=>!is_string($v)))throw new InvalidArgumentException('Ungültige Kopierauswahl.');
                        $copy=$service->copy($actor,$scope,$from,$groups);$values=$copy['values'];$source=['source'=>$from,'source_version'=>$copy['source_version']];$reason='Kopie von Designprofil #'.$from;break;
                    case 'restore':
                        $history=filter_var($_POST['history']??null,FILTER_VALIDATE_INT);if($history===false)throw new InvalidArgumentException('Ungültiger Designstand.');
                        $values=$service->restore($actor,$scope,$history);$reason='Wiederhergestellt aus Stand #'.$history;break;
                    default:throw new InvalidArgumentException('Unbekannte Designaktion.');
                }
                $draftId=bin2hex(random_bytes(16));$draft=['actor'=>$actor,'scope'=>$scope,'values'=>$values,'expected'=>$panel['version'],'reason'=>$reason,'source'=>$source,'expires'=>time()+3600];
                $_SESSION['tenant_design_drafts'][$draftId]=$draft;
                while(count($_SESSION['tenant_design_drafts'])>5)array_shift($_SESSION['tenant_design_drafts']);
                $this->redirect('/system/settings/tenant-design?scope='.$scope.'&draft='.$draftId,303);
            }
            $panel=$service->load($actor,$scope);
            if(isset($_GET['draft'])){$draftId=is_string($_GET['draft'])?$_GET['draft']:'';$draft=$this->draft($draftId,$actor,$scope);if($panel['version']!==$draft['expected'])throw new PermissionConflict('Design oder Grundwert wurde inzwischen geändert. Bitte die Vorschau neu erstellen.');$service->authorize($actor,$scope,true);if($draft['source'])$service->authorize($actor,$draft['source']['source']);}
            $effective=$draft?array_replace($panel['base'],$draft['values']):$panel['effective'];
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$scope,'scope'=>'design','type'=>'tenant_design','subject'=>$scope,'expected'=>$panel['version']],$secret);
            $data=compact('panel','scope','fields','draft','draftId','effective','error','mode');
            if($mode==='css') {header('Content-Type: text/css; charset=utf-8');return \App\Tenancy\TenantDesignPresentation::pdfCss($effective);}
            $menu=$scope>0?(new \App\Tenancy\TenantMenuService(Database::pdo()))->read($scope)['values']:[];
            return \App\Tenancy\TenantMenuPresentation::withPreview($menu,fn()=>Layout::withDesignPreview($effective,fn()=>match($mode) {
                'patterns'=>(new DesignPatternController())->preview($data),
                'pdf'=>$this->render('tenancy/design-pdf',$data),
                default=>$this->render('tenancy/design',$data),
            }));
        } catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage()).' <a href="/system/settings/tenant-design?scope='.(int)$scope.'">Design neu laden</a>';}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
    private function draft(string $id,int $actor,int $scope): array
    {
        $draft=$_SESSION['tenant_design_drafts'][$id]??null;
        if(!$draft||$draft['actor']!==$actor||$draft['scope']!==$scope||$draft['expires']<time())throw new DomainException('Vorschau abgelaufen oder für diesen Mandanten nicht verfügbar.');
        return $draft;
    }
}
