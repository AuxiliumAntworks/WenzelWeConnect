<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderWorkspace,TenantTenderStatus,TenantTenderParticipation,PermissionFormContext,PermissionConflict};

final class TenantTenderStatusController extends AbstractController
{
    public function form(int $actor,int $tenant,string $revision,array $row,bool $embedded,bool $overview = false): string
    {
        $service=new TenantTenderWorkspace(Database::pdo());$service->requireWrite($actor,$tenant);
        $id=(int)$row['id'];$statuses=(new TenantTenderStatus(Database::pdo()))->options($row);
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision,'type'=>'tender_status','manual'=>!TenantTenderWorkspace::workflowLocked((string)$row['status_code']),'return'=>$overview?'overview':'capture','subject'=>$id,'status'=>$row['status_code'],'expected'=>(new TenantTenderParticipation(Database::pdo()))->version($actor,$tenant,$id),'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
        return $this->render('tenancy/tender-status',compact('tenant','id','row','statuses','fields','embedded','overview'));
    }
    public function change(): string
    {
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.edit');
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('In dieser Ansicht ist keine Änderung erlaubt.');
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new \DomainException('Ungültiger Aufruf.');
            \csrf_check();
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige Ausschreibung.');
            foreach(['context','signature','status_code','reason'] as $field)if(!is_string($_POST[$field]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
            $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
            if(($signed['type']??null)!=='tender_status'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_string($signed['expected']??null)||!is_string($signed['request']??null)||!is_string($signed['status']??null))throw new \DomainException('Falscher Formularbezug.');
            if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
            $statusService=new TenantTenderStatus(Database::pdo());
            if(($signed['manual']??false)===true)$statusService->changeManual($actor,$tenant,$id,$_POST['status_code'],$signed['expected'],$signed['request'],$_POST['reason']);
            else $statusService->change($actor,$tenant,$id,$_POST['status_code'],$signed['expected'],$signed['request'],$_POST['reason']);
            $return=['tenant'=>$tenant,'id'=>$id,'step'=>1,'saved'=>1];
            if(($signed['return']??null)==='overview')$return+=['tab'=>'overview','section'=>'status'];
            $this->redirect('/system/tenders/show?'.http_build_query($return),303);
            return '';
        }catch(\Throwable $error){$status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());}
    }
}
