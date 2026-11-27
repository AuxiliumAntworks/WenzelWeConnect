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
        // Decision Z2 (26.11.2026): the working tenant's own sales assignment (previous path: legacy owner).
        $context=\App\Tenancy\TenantCustomerRelation::context($pdo);
        $tenant=$context!==null?(int)$context['tenant']:null;
        $tenantSuffix=$tenant!==null?'&tenant='.$tenant:'';
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            \csrf_check();
            try {$result=SalesAssignmentRequestService::create($pdo,$type,$id,(int)($_POST['contact_id']??0),(string)($_POST['reason']??''),(int)\current_user_id(),null,$tenant);}
            catch(Throwable $e){$error=$e->getMessage();}
        }
        try {$target=SalesAssignmentRequestService::target($pdo,$type,$id);}
        catch(Throwable $e){http_response_code(404);return \e($e->getMessage());}
        $options=SalesAssignmentRequestService::options($pdo,$tenant);
        $current=SalesAssignmentRequestService::current($pdo,$type,$id,$tenant);
        $names=SalesAssignmentRequestService::contactNames($pdo,$current);
        $currentLabel=implode(', ',array_map(static fn($id): string=>$names[$id]??('Kontakt #'.$id),$current)) ?: 'Keine Zuordnung';
        $back='/system/'.($type==='customer'?'customers':'offers').'/show?id='.$id.$tenantSuffix;
        return (new ViewRenderer())->render('sales-assignment/request',compact('type','id','target','options','currentLabel','back','error','result'));
    }
    public function userSettings(): string
    {
        \require_login();
        if(!Auth::isSuperadmin()){http_response_code(403);return 'Zugriff verweigert.';}
        Auth::requirePermission('users.manage');
        \csrf_check();
        $id=(int)($_POST['user_id']??0);
        try {
            \App\Services\SalesAssignmentUserService::save(Database::pdo(),$id,$_POST,(int)\current_user_id(),true,Auth::isSysadmin());
        }catch(Throwable $error){
            $_SESSION['sales_assignment_user_error']=$error->getMessage();
            $this->redirect('/system/users/edit?id='.$id.'#sales-assignment-access');
        }
        $this->redirect('/system/users/edit?id='.$id.'&sales_assignment_saved=1#sales-assignment-access');
    }
    public function settings(): string
    {
        \require_login();
        if(!Auth::isSuperadmin()){http_response_code(403);return 'Zugriff verweigert.';}
        $pdo=Database::pdo();$error='';$saved=false;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            \csrf_check();
            try {
                if(($_POST['action']??'settings')!=='settings')throw new \RuntimeException('Ungültige Aktion.');
                SalesAssignmentSettingsService::save($pdo,(array)($_POST['user_ids']??[]),(int)($_POST['recipient_id']??0),\current_user_id(),true);
                $saved=true;
            }catch(Throwable $e){$error=$e->getMessage();}
        }
        $users=SalesAssignmentSettingsService::users($pdo);
        $config=SalesAssignmentSettingsService::config($pdo);
        return (new ViewRenderer())->render('sales-assignment/settings',compact('users','config','error','saved'));
    }
    public function review(): string
    {
        \require_login();
        $pdo=Database::pdo();$actor=(int)\current_user_id();
        if(!SalesAssignmentSettingsService::allows($pdo,$actor)){http_response_code(403);return 'Zugriff verweigert.';}
        $error='';$saved=false;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            \csrf_check();
            try {
                $action=(string)($_POST['action']??'');
                if(!in_array($action,['approve','reject'],true))throw new \RuntimeException('Ungültige Aktion.');
                SalesAssignmentRequestService::decide($pdo,(int)($_POST['request_id']??0),$action==='approve',(string)($_POST['decision_note']??''),$actor,true);
                $saved=true;
            }catch(Throwable $e){$error=$e->getMessage();}
        }
        $requests=SalesAssignmentRequestService::rows($pdo,$actor);
        return (new ViewRenderer())->render('sales-assignment/review',compact('requests','error','saved'));
    }
}
