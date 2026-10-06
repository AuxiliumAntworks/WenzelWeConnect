<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantM365SenderAccess,TenantM365SenderAdministration,TenantOperationSettings,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;

final class TenantM365SenderController extends AbstractController
{
    public function index(): string
    {
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Postfachfreigaben sind im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$pdo=Database::pdo();$error='';
        $authority=new TenantOperationSettings($pdo);$service=new TenantM365SenderAdministration($pdo);
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        try{
            $tenant=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT);
            if($tenant===false||$tenant<0)throw new InvalidArgumentException('Ungültiger Mandantenbezug.');
            if($tenant===0){$contexts=$authority->contexts($actor,'mail');$tenant=(int)($contexts[0]['id']??0);}
            $authority->authorize($actor,$tenant,'mail');
            if(!TenantM365SenderAccess::ready($pdo)){http_response_code(503);return 'Die Postfachverwaltung ist noch nicht eingerichtet.';}
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                foreach(['context','signature','operation'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??null)!=='tenant_m365_sender'||($c['tenant']??null)!==$tenant
                    ||!is_int($c['subject']??null)||!is_int($c['expected']??null)||!is_string($c['identity']??null))throw new DomainException('Falscher Postfach- oder Mandantenbezug.');
                if(!in_array($_POST['operation'],['allow','revoke'],true))throw new InvalidArgumentException('Unbekannte Aktion.');
                try{
                    $service->change($actor,$tenant,$c['subject'],$c['expected'],$c['identity'],$_POST['operation']==='allow');
                    $this->redirect('/system/settings/mail-senders?tenant='.$tenant.'&saved=1',303);
                }catch(PermissionConflict $e){http_response_code(409);$error=$e->getMessage();}
            }
            $panel=$service->load($actor,$tenant);
            foreach($panel['rows'] as &$row)$row['fields']=PermissionFormContext::sign([
                'actor'=>$actor,'tenant'=>$tenant,'subject'=>(int)$row['id'],'type'=>'tenant_m365_sender',
                'expected'=>(int)$row['revision'],'identity'=>$row['identity'],
            ],$secret);
            unset($row);
            return $this->render('settings/mail-senders',compact('tenant','panel','error'));
        }catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
}
