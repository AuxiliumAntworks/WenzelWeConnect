<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\{Database,Env};
use App\Tenancy\{TenantOperationSettings,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;
final class TenantOperationSettingsController extends AbstractController
{
    public static function enabled():bool{return Env::get('TENANT_OPERATION_UI')==='1';}
    public function index():string
    {
        if((\App\Services\TenantMailConfiguration::active(Database::pdo()))&&($_GET['area']??'mail')==='mail'){
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){http_response_code(409);return 'Bitte die Maileinstellungen neu öffnen; der alte Stand wurde nicht gespeichert.';}
            $this->redirect('/system/settings/mail?tenant='.(int)($_GET['tenant']??0));
        }
        if(!self::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(($_GET['area']??'mail')==='numbering' && \App\Core\DatabaseSchema::tableExists(Database::pdo(),'tenant_offer_numbering_defaults')) {
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){http_response_code(409);return 'Bitte die Nummernkreise neu öffnen.';}
            $target=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT);
            $this->redirect('/system/settings/offer-numbering'.($target>0?'?tenant='.$target:''),303);
        }
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Mandanteneinstellungen sind im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$service=new TenantOperationSettings(Database::pdo());
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        foreach($_SESSION['tenant_operation_drafts']??[] as $key=>$entry)if($entry['expires']<time())unset($_SESSION['tenant_operation_drafts'][$key]);
        $tenant=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT);$area=$_GET['area']??'mail';$draft=null;$draftId='';
        try {
            if($tenant===false||$tenant<0||!in_array($area,['mail','numbering'],true))throw new InvalidArgumentException('Ungültiger Mandantenbezug.');
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();foreach(['context','signature','operation'] as $k)if(!is_string($_POST[$k]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??null)!=='tenant_operation'||!in_array($c['scope']??null,['mail','numbering'],true)||!is_int($c['tenant']??null)||!is_string($c['expected']??null))throw new DomainException('Falscher Formularbezug.');
                if($c['scope']==='numbering' && \App\Core\DatabaseSchema::tableExists(Database::pdo(),'tenant_offer_numbering_defaults'))throw new PermissionConflict('Bitte die Nummernkreise neu öffnen.');
                $tenant=$c['tenant'];$area=$c['scope'];$service->authorize($actor,$tenant,$area,true);$panel=$service->load($actor,$tenant,$area);
                if($panel['version']!==$c['expected'])throw new PermissionConflict('Einstellungen inzwischen geändert. Bitte neu laden.');
                if($_POST['operation']==='save') {
                    $draftId=is_string($_POST['draft']??null)?$_POST['draft']:'';$draft=$this->draft($draftId,$actor,$tenant,$area);
                    $service->save($actor,$tenant,$area,$draft['expected'],$draft['proposal']);unset($_SESSION['tenant_operation_drafts'][$draftId]);
                    $this->redirect('/system/settings/tenant-operations?'.http_build_query(compact('tenant','area')+['saved'=>1]),303);
                }
                if($_POST['operation']==='copy'&&$area==='mail')$proposal=$service->proposeCopy($actor,$tenant);
                elseif($_POST['operation']==='preview') {
                    if(!is_array($_POST['values']??null))throw new InvalidArgumentException('Ungültige Einstellungen.');
                    if($area==='mail') {
                        if(!is_string($_POST['smtp_password']??''))throw new InvalidArgumentException('Ungültiges Kennwort.');
                        foreach(['m365_client_secret'] as $key)if(!is_string($_POST[$key]??''))throw new InvalidArgumentException('Ungültiger Microsoft-Zugang.');
                        $values=\App\Tenancy\TenantMailCatalog::withStoredSmtpValues($_POST['values'],$panel['values']);
                        $proposal=$service->proposeMail($actor,$tenant,$values,$_POST['smtp_password']??'',isset($_POST['clear_password']),$_POST['m365_client_secret']??'',isset($_POST['clear_m365_client_secret']));
                    }else $proposal=$service->proposeNumbers($actor,$tenant,$_POST['values']);
                }else throw new InvalidArgumentException('Unbekannte Aktion.');
                $draftId=bin2hex(random_bytes(16));$_SESSION['tenant_operation_drafts'][$draftId]=['actor'=>$actor,'tenant'=>$tenant,'area'=>$area,'expected'=>$panel['version'],'proposal'=>$proposal,'expires'=>time()+3600];
                while(count($_SESSION['tenant_operation_drafts'])>5)array_shift($_SESSION['tenant_operation_drafts']);
                $this->redirect('/system/settings/tenant-operations?'.http_build_query(compact('tenant','area')+['draft'=>$draftId]),303);
            }
            $contexts=$service->contexts($actor,$area);
            if($tenant===0){if(!$contexts)throw new DomainException('Keine Berechtigung für diesen Einstellungsbereich.');$tenant=(int)$contexts[0]['id'];}
            $panel=$service->load($actor,$tenant,$area);
            if(isset($_GET['draft'])){$draftId=is_string($_GET['draft'])?$_GET['draft']:'';$draft=$this->draft($draftId,$actor,$tenant,$area);$service->authorize($actor,$tenant,$area,true);if($draft['proposal']['source'])$service->authorize($actor,$draft['proposal']['source']['tenant'],'mail');}
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>$area,'type'=>'tenant_operation','subject'=>$tenant,'expected'=>$panel['version']],$secret);
            return $this->render('tenancy/operations',compact('panel','tenant','area','draft','draftId','fields'));
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage()).' <a href="/system/settings/tenant-operations?tenant='.(int)$tenant.'&amp;area='.\e((string)$area).'">Neu laden</a>';}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
    private function draft(string $id,int $actor,int $tenant,string $area):array
    {
        $d=$_SESSION['tenant_operation_drafts'][$id]??null;
        if(!$d||$d['actor']!==$actor||$d['tenant']!==$tenant||$d['area']!==$area||$d['expires']<time())throw new DomainException('Vorschau abgelaufen oder falscher Mandantenbezug.');
        return $d;
    }
}
