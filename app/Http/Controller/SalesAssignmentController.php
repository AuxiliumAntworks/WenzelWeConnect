<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Services\{SalesAssignmentRequestService,SalesAssignmentSettingsService,OfferContactRoleService};
use App\Views\ViewRenderer;
use Throwable;

final class SalesAssignmentController extends AbstractController
{
    public function request(): string
    {
        \require_login();
        $type=(string)($_POST['entity_type']??$_GET['entity_type']??'');
        if(!in_array($type,['customer','offer'],true)){http_response_code(400);return 'Ungültiger Bezug.';}
        Auth::requirePermission($type==='customer'?'customers.edit':'offers.edit');
        $id=(int)($_POST['entity_id']??$_GET['entity_id']??0);$pdo=Database::pdo();$error='';$result=null;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            \csrf_check();
            try {$result=SalesAssignmentRequestService::create($pdo,$type,$id,(int)($_POST['contact_id']??0),(string)($_POST['reason']??''),(int)\current_user_id());}
            catch(Throwable $e){$error=$e->getMessage();}
        }
        try {$target=SalesAssignmentRequestService::target($pdo,$type,$id);}
        catch(Throwable $e){http_response_code(404);return \e($e->getMessage());}
        $options=OfferContactRoleService::options($pdo,'sales');
        $current=SalesAssignmentRequestService::current($pdo,$type,$id);
        $names=SalesAssignmentRequestService::contactNames($pdo,$current);
        $currentLabel=implode(', ',array_map(static fn($id): string=>$names[$id]??('Kontakt #'.$id),$current)) ?: 'Keine Zuordnung';
        $back='/admin/'.($type==='customer'?'customers':'offers').'/show?id='.$id;
        return (new ViewRenderer())->render('sales-assignment/request',compact('type','id','target','options','currentLabel','back','error','result'));
    }
    public function settings(): string
    {
        \require_login();
        if(!Auth::isSuperadmin()){http_response_code(403);return 'Zugriff verweigert.';}
        $pdo=Database::pdo();$error='';$saved=false;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            \csrf_check();
            try {
                if(($_POST['action']??'settings')==='settings')SalesAssignmentSettingsService::save($pdo,(int)($_POST['superadmin_id']??0),\current_user_id(),true);
                else {
                    $action=(string)$_POST['action'];if(!in_array($action,['approve','reject'],true))throw new \RuntimeException('Ungültige Aktion.');
                    SalesAssignmentRequestService::decide($pdo,(int)($_POST['request_id']??0),$action==='approve',(string)($_POST['decision_note']??''),(int)\current_user_id(),true);
                }
                $saved=true;
            }catch(Throwable $e){$error=$e->getMessage();}
        }
        $superadmins=SalesAssignmentSettingsService::superadmins($pdo);
        $selected=(int)\App\Services\OfferSettingStore::get($pdo,SalesAssignmentSettingsService::RECIPIENT_KEY,'0');
        $requests=SalesAssignmentRequestService::rows($pdo);
        return (new ViewRenderer())->render('sales-assignment/settings',compact('superadmins','selected','requests','error','saved'));
    }
}
