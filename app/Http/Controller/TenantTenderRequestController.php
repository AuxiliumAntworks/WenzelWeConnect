<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderRequests,TenantTenderWorkspace,TenantTenderDocuments,PermissionFormContext,PermissionConflict};
final class TenantTenderRequestController extends AbstractController
{
    public function index(bool $embedded = false): string {return $this->handle(false, $embedded);}
    public function people(): string {return $this->handle(true);}
    private function handle(bool $json, bool $embedded = false): string
    {
        if($embedded&&($_SERVER['REQUEST_METHOD']??'GET')!=='GET')throw new \LogicException('Workflow fragments are read-only.');
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');if($json)header('Content-Type: application/json; charset=utf-8');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ausschreibungs-ID fehlt.');
            $service=new TenantTenderRequests(Database::pdo());$row=$service->context($actor,$tenant,$id);$canWrite=false;
            if(Auth::can('tenders.edit')&&!Auth::isViewAsActive()&&!Auth::isImpersonating()){try{$service->context($actor,$tenant,$id,true);$canWrite=true;}catch(\DomainException){}}
            if($json){if(!$canWrite)throw new \DomainException('Kein Schreibrecht.');$q=$_GET['q']??'';if(!is_string($q))throw new \InvalidArgumentException('Ungültige Suche.');return json_encode(['items'=>$service->people($actor,$tenant,$id,$q)],JSON_THROW_ON_ERROR);}
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                if(!$canWrite)throw new \DomainException('Kein Schreibrecht.');
                if(!$_POST&&str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE']??'')),'multipart/form-data'))throw new \InvalidArgumentException('Dateiübertragung überschreitet möglicherweise die Servergrenze. Bitte kleinere Dateien wählen.');
                \csrf_check();
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
                if(($signed['type']??null)!=='tender_request_draft'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_string($signed['expected']??null)||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                if(!in_array($signed['operation']??'save',['cancel','withdraw'],true))$service->requireOriginalDocuments($actor,$tenant,$id);
                $draftId=$signed['draft_id']??0;if(!is_int($draftId)||$draftId<0)throw new \DomainException('Ungültiger Entwurfsbezug.');
                if(($signed['operation']??'save')==='withdraw'){
                    if(!is_string($_POST['reason']??null))throw new \InvalidArgumentException('Begründung fehlt.');
                    $service->withdraw($actor,$tenant,$id,$draftId,$signed['expected'],$signed['request'],$_POST['reason']);
                    $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/requests?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'conversation'=>$draftId,'withdrawn'=>1]),$_GET),303);
                }
                if(($signed['operation']??'save')==='accept_result'){
                    $messageId=$signed['message_id']??null;if(!is_int($messageId))throw new \DomainException('Ungültiger Antwortbezug.');
                    $service->acceptResult($actor,$tenant,$id,$draftId,$messageId,$signed['expected'],$signed['request']);
                    $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/requests?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'conversation'=>$draftId,'accepted'=>1]),$_GET),303);
                }
                if(($signed['operation']??'save')==='activate'){
                    $service->activate($actor,$tenant,$id,$draftId,$signed['expected'],$signed['request']);
                    $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/requests?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'conversation'=>$draftId,'activated'=>1]),$_GET),303);
                }
                if(($signed['operation']??'save')==='reply'){
                    if(!is_string($_POST['message']??null))throw new \InvalidArgumentException('Ungültige Antwort.');
                    $attachments=$_POST['attachments']??[];if(!is_array($attachments))throw new \InvalidArgumentException('Ungültige Anhänge.');
                    $service->reply($actor,$tenant,$id,$draftId,$signed['expected'],$signed['request'],$_POST['message'],$attachments,\App\Http\TenderReplyUploads::read($_FILES['reply_files']??null));
                    $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/requests?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'conversation'=>$draftId,'replied'=>1]),$_GET),303);
                }
                if(($signed['operation']??'save')==='cancel'){
                    $service->cancel($actor,$tenant,$id,$draftId,$signed['expected'],$signed['request']);
                    $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/requests?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'cancelled'=>1]),$_GET),303);
                }
                foreach(['title','description','due'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $recipient=filter_var($_POST['recipient']??null,FILTER_VALIDATE_INT);$selected=$_POST['documents']??[];
                if(!$recipient||!is_array($selected))throw new \InvalidArgumentException('Empfänger und Dokumentauswahl prüfen.');
                $service->create($actor,$tenant,$id,$signed['expected'],$signed['request'],$recipient,$_POST['title'],$_POST['description'],$_POST['due'],$selected,$draftId);
                $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/requests?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'saved'=>1]),$_GET),303);
            }
            $requests=$service->listing($actor,$tenant,$id);$documents=[];$canUpload=false;
            if($canWrite){try{(new TenantTenderDocuments(Database::pdo(),dirname(__DIR__,3)))->authorize($actor,$tenant,$id,true);$canUpload=true;}catch(\DomainException){}}
            $hasOriginals=false;
            try{$documents=(new TenantTenderDocuments(Database::pdo(),dirname(__DIR__,3)))->listing($actor,$tenant,$id);$hasOriginals=$service->originalsAvailable($actor,$documents);}catch(\DomainException){}
            $canCreate=$canWrite&&$hasOriginals;
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $editing=null;$initialRecipient=null;$draftId=0;$expected=TenantTenderWorkspace::version($row);
            if(isset($_GET['edit'])){
                $draftId=filter_var($_GET['edit'],FILTER_VALIDATE_INT);if(!$draftId||$draftId<1)throw new \InvalidArgumentException('Ungültiger Entwurf.');
                if(!$canWrite)throw new \DomainException('Kein Schreibrecht.');
                if(!$canCreate)throw new \DomainException(TenantTenderRequests::ORIGINALS_REQUIRED);
                $editContext=$service->editable($actor,$tenant,$id,$draftId);$editing=$editContext['row'];$expected=$editContext['expected'];
                if(array_diff($editing['document_ids'],array_map('intval',array_column($documents,'id'))))throw new \DomainException('Für diese Bearbeitung fehlen Dokumentrechte.');
                $initialRecipient=$service->people($actor,$tenant,$id,'',(int)$editing['assigned_user_id'])[0]??null;
            }
            $base=['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'tender_request_draft','workspace'=>$revision];
            $fields=PermissionFormContext::sign($base+['draft_id'=>$draftId,'expected'=>$expected,'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            $cancelForms=[];$activateForms=[];
            if($canWrite)foreach($requests as $request){
                try{$editable=$service->editable($actor,$tenant,$id,(int)$request['id']);}catch(\DomainException){continue;}
                if($canCreate)$activateForms[$request['id']]=PermissionFormContext::sign($base+['operation'=>'activate','draft_id'=>(int)$request['id'],'expected'=>$editable['expected'],'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
                $cancelForms[$request['id']]=PermissionFormContext::sign($base+['operation'=>'cancel','draft_id'=>(int)$request['id'],'expected'=>$editable['expected'],'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            }
            $conversation=null;$replyFields=null;$withdrawFields=null;$resultForms=[];
            if(isset($_GET['conversation'])){
                $requestId=filter_var($_GET['conversation'],FILTER_VALIDATE_INT);if(!$requestId||$requestId<1)throw new \InvalidArgumentException('Ungültige Anfrage.');
                $conversation=$service->conversation($actor,$tenant,$id,$requestId);
                if($canWrite&&$conversation['row']['status_code']==='internal_open')$withdrawFields=PermissionFormContext::sign($base+['operation'=>'withdraw','draft_id'=>$requestId,'expected'=>$conversation['expected'],'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
                if($canWrite&&$hasOriginals&&$conversation['row']['status_code']==='internal_open')foreach($conversation['messages'] as $message){
                    if((int)$message['sender_user_id']!==(int)$conversation['row']['assigned_user_id'])continue;
                    $resultForms[$message['id']]=PermissionFormContext::sign($base+['operation'=>'accept_result','draft_id'=>$requestId,'message_id'=>(int)$message['id'],'expected'=>$conversation['expected'],'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
                }
                if($canWrite&&$hasOriginals){try{
                    $replyContext=$service->conversation($actor,$tenant,$id,$requestId,true);
                    $replyFields=PermissionFormContext::sign($base+['operation'=>'reply','draft_id'=>$requestId,'expected'=>$replyContext['expected'],'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
                }catch(\DomainException){}}
            }
            return $this->render('tenancy/tender-requests',compact('hasOriginals','canCreate','embedded','id','tenant','row','canWrite','requests','documents','fields','editing','initialRecipient','cancelForms','activateForms','conversation','replyFields','resultForms','canUpload','withdrawFields'));
        }catch(\Throwable $error){$status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));if(!$status)throw $error;http_response_code($status);return $json?json_encode(['items'=>[],'error'=>$error->getMessage()],JSON_THROW_ON_ERROR):\e($error->getMessage());}
    }
}
