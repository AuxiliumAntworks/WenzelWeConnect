<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderApproval,TenantTenderApprovalHistory,TenantTenderSubmission,TenantTenderResult,TenantTenderCorrection,TenantTenderArchive,TenantTenderWorkspace,TenantTenderDocuments,PermissionFormContext,PermissionConflict};
final class TenantTenderApprovalController extends AbstractController
{
    public function index(): string
    {
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige Ausschreibung.');
            $pdo=Database::pdo();$root=dirname(__DIR__,3);$service=new TenantTenderApproval($pdo,$root);$submissionService=new TenantTenderSubmission($pdo,$root);$resultService=new TenantTenderResult($pdo,$root);$correctionService=new TenantTenderCorrection($pdo,$root);$archiveService=new TenantTenderArchive($pdo,$root);
            $row=(new TenantTenderDocuments($pdo,$root))->authorize($actor,$tenant,$id);
            $canWrite=false;$canAct=!Auth::isViewAsActive()&&!Auth::isImpersonating();
            if($canAct&&Auth::can('tenders.edit')){try{(new TenantTenderWorkspace($pdo))->requireWrite($actor,$tenant);$canWrite=true;}catch(\DomainException){}}
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                if(!$canAct)throw new \DomainException('In dieser Ansicht ist keine Änderung erlaubt.');
                \csrf_check();
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
                if(($signed['type']??null)!=='tender_approval'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_string($signed['expected']??null)||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                if(($signed['operation']??null)==='request'){
                    if(!$canWrite)throw new \DomainException('Kein Schreibrecht für diese Ausschreibung.');
                    if(!is_string($_POST['approval_mode']??null)||!is_array($_POST['approver_user_ids']??null))throw new \InvalidArgumentException('Freigaberegel und Prüfer auswählen.');
                    $service->request($actor,$tenant,$id,$signed['expected'],$signed['request'],$_POST['approval_mode'],$_POST['approver_user_ids']);
                }elseif(($signed['operation']??null)==='submit'&&is_int($signed['round']??null)){
                    if(!$canWrite||!$submissionService->allowed($actor,$tenant,$id))throw new \DomainException('Kein Recht, die Abgabe zu dokumentieren.');
                    foreach(['channel','destination','external_reference','submission_note','submitted_at'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Abgabeangaben prüfen.');
                    $submissionService->record($actor,$tenant,$id,$signed['round'],$signed['expected'],$signed['request'],$_POST['channel'],$_POST['destination'],$_POST['external_reference'],$_POST['submission_note'],$_POST['submitted_at']);
                }elseif(($signed['operation']??null)==='result'&&is_int($signed['submission']??null)){
                    if(!$canWrite||!$resultService->allowed($actor,$tenant,$id))throw new \DomainException('Kein Recht, das Ausschreibungsergebnis zu dokumentieren.');
                    foreach(['result_outcome','result_reference','result_reason','result_note','decided_at'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ergebnisangaben prüfen.');
                    $resultService->record($actor,$tenant,$id,$signed['submission'],$signed['expected'],$signed['request'],$_POST['result_outcome'],$_POST['result_reference'],$_POST['result_reason'],$_POST['result_note'],$_POST['decided_at']);
                }elseif(($signed['operation']??null)==='withdraw_result'&&is_int($signed['result']??null)){
                    if(!$canWrite||!$correctionService->allowed($actor,$tenant,$id,'result'))throw new \DomainException('Kein Recht, das Ausschreibungsergebnis zurückzunehmen.');
                    if(!is_string($_POST['correction_reason']??null))throw new \InvalidArgumentException('Korrekturbegründung prüfen.');
                    $correctionService->withdrawResult($actor,$tenant,$id,$signed['result'],$signed['expected'],$signed['request'],$_POST['correction_reason']);
                }elseif(($signed['operation']??null)==='withdraw_submission'&&is_int($signed['submission']??null)){
                    if(!$canWrite||!$correctionService->allowed($actor,$tenant,$id,'submission'))throw new \DomainException('Kein Recht, die dokumentierte Abgabe zurückzunehmen.');
                    if(!is_string($_POST['correction_reason']??null))throw new \InvalidArgumentException('Korrekturbegründung prüfen.');
                    $correctionService->withdrawSubmission($actor,$tenant,$id,$signed['submission'],$signed['expected'],$signed['request'],$_POST['correction_reason']);
                }elseif(($signed['operation']??null)==='archive'&&is_int($signed['result']??null)){
                    if(!$canWrite||!$archiveService->allowed($actor,$tenant,$id))throw new \DomainException('Kein Recht, das Abschlussarchiv zu erstellen.');
                    $archiveService->create($actor,$tenant,$id,$signed['result'],$signed['expected'],$signed['request']);
                }elseif(in_array($signed['operation']??null,['approved','rejected'],true)&&is_int($signed['round']??null)){
                    if(!is_string($_POST['note']??''))throw new \InvalidArgumentException('Ungültige Begründung.');
                    $service->decide($actor,$tenant,$id,$signed['round'],$signed['expected'],$signed['request'],$signed['operation'],$_POST['note']??'');
                }else throw new \DomainException('Ungültige Aktion.');
                $this->redirect('/system/tenders/approval-workflow?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),303);
            }
            $round=$service->current($actor,$tenant,$id);$submission=$submissionService->current($actor,$tenant,$id);$resultRecord=$resultService->current($actor,$tenant,$id);$archives=$archiveService->listing($actor,$tenant,$id);$people=[];$forms=[];
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $base=['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'tender_approval','workspace'=>$revision,'expected'=>$service->version($actor,$tenant,$id)];
            $sign=fn($operation)=>PermissionFormContext::sign($base+['operation'=>$operation,'round'=>(int)($round['id']??0),'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            if($canWrite&&(!$round||$round['status']==='rejected')&&!in_array($row['status_code'],['approval','done','submitted'],true)){$people=$service->people($actor,$tenant,$id);$forms['request']=$sign('request');}
            if($canAct&&$round&&$round['status']==='pending'&&$service->decisionAllowed($actor,$tenant,$id))foreach($round['decisions'] as $decision)if((int)$decision['user_id']===$actor&&$decision['status']==='pending'){$forms['approved']=$sign('approved');$forms['rejected']=$sign('rejected');}
            if($canAct&&$canWrite&&!$submission&&$round&&$round['status']==='approved'&&$row['status_code']==='approval'&&$submissionService->allowed($actor,$tenant,$id))$forms['submit']=$sign('submit');
            if($canAct&&$canWrite&&$submission&&!$resultRecord&&$row['status_code']==='submitted'&&$resultService->allowed($actor,$tenant,$id))$forms['result']=PermissionFormContext::sign($base+['operation'=>'result','round'=>(int)($round['id']??0),'submission'=>(int)$submission['id'],'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            if($canAct&&$canWrite&&$resultRecord&&in_array($row['status_code'],['won','lost'],true)&&$correctionService->allowed($actor,$tenant,$id,'result'))$forms['withdraw_result']=PermissionFormContext::sign($base+['operation'=>'withdraw_result','result'=>(int)$resultRecord['id'],'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            if($canAct&&$canWrite&&$submission&&!$resultRecord&&$row['status_code']==='submitted'&&$correctionService->allowed($actor,$tenant,$id,'submission'))$forms['withdraw_submission']=PermissionFormContext::sign($base+['operation'=>'withdraw_submission','submission'=>(int)$submission['id'],'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            $activeArchived=$resultRecord&&array_filter($archives,static fn(array $archive):bool=>(int)$archive['result_id']===(int)$resultRecord['id']);
            if($canAct&&$canWrite&&$resultRecord&&!$activeArchived&&in_array($row['status_code'],['won','lost'],true)&&$archiveService->allowed($actor,$tenant,$id))$forms['archive']=PermissionFormContext::sign($base+['operation'=>'archive','result'=>(int)$resultRecord['id'],'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            $correctionHistory=$correctionService->history($actor,$tenant,$id);
            $historyPage=filter_var($_GET['history_page']??1,FILTER_VALIDATE_INT);if($historyPage===false)throw new \InvalidArgumentException('Ungültige Verlaufsseite.');
            $history=(new TenantTenderApprovalHistory($pdo,$root))->page($actor,$tenant,$id,$historyPage);
            $customer=(new TenantTenderWorkspace($pdo))->customer($actor,$tenant,(int)$row['customer_id']);
            return $this->render('tenancy/tender-approval',compact('customer','tenant','id','row','round','submission','resultRecord','correctionHistory','archives','people','forms','history'));
        }catch(\Throwable $error){$status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());}
    }
}
