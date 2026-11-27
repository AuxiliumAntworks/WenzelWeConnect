<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderDelivery,TenantTenderApproval,TenantTenderSubmission,TenantTenderDocuments,TenantTenderWorkspace,PermissionFormContext,PermissionConflict};
final class TenantTenderDeliveryController extends AbstractController
{
    public function index(bool $embedded = false, int $guideStep = 6): string
    {
        if($embedded&&($_SERVER['REQUEST_METHOD']??'GET')!=='GET')throw new \LogicException('Workflow fragments are read-only.');
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige Ausschreibung.');
            $pdo=Database::pdo();$root=dirname(__DIR__,3);$service=new TenantTenderDelivery($pdo,$root);$approval=new TenantTenderApproval($pdo,$root);
            $row=(new TenantTenderDocuments($pdo,$root))->authorize($actor,$tenant,$id);$round=$approval->current($actor,$tenant,$id);$submission=(new TenantTenderSubmission($pdo,$root))->current($actor,$tenant,$id);
            $originalsAvailable=(new \App\Tenancy\TenantTenderRequests($pdo))->originalsAvailable($actor,(new TenantTenderDocuments($pdo,$root))->listing($actor,$tenant,$id));
            $canAct=!Auth::isViewAsActive()&&!Auth::isImpersonating()&&Auth::can('tenders.edit');$canWrite=false;if($canAct)try{(new TenantTenderWorkspace($pdo))->requireWrite($actor,$tenant);$canWrite=true;}catch(\DomainException){}
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($signed['type']??null)!=='tender_delivery'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||($signed['workspace']??null)!==$revision||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(!$canWrite)throw new \DomainException('Kein Schreibrecht für diese Ausschreibung.');
                if(($signed['operation']??null)==='send'&&is_int($signed['round']??null)&&is_string($signed['expected']??null)){
                    (new \App\Tenancy\TenantTenderRequests($pdo))->requireOriginalDocuments($actor,$tenant,$id);
                    $contact=filter_var($_POST['recipient_contact_id']??null,FILTER_VALIDATE_INT);if(!$contact||$contact<1||!is_string($_POST['subject']??null)||!is_string($_POST['body']??null))throw new \InvalidArgumentException('Empfänger und Nachricht prüfen.');
                    $selectedIds=null;
                    // Old signed forms retain the previous all-files behavior during upload.
                    if(($signed['file_selection']??null)===1){
                        if(($_POST['document_selection_present']??null)!=='1')throw new \InvalidArgumentException('Dateiauswahl fehlt. Bitte das Versandformular neu laden.');
                        $posted=$_POST['document_ids']??[];
                        if(!is_array($posted)||count($posted)>100)throw new \InvalidArgumentException('Ungültige Dateiauswahl.');
                        $selectedIds=[];
                        foreach($posted as $value){$document=is_string($value)?filter_var($value,FILTER_VALIDATE_INT):false;if(!$document||$document<1)throw new \InvalidArgumentException('Ungültige Dateiauswahl.');$selectedIds[]=$document;}
                    }
                    $result=$service->send($actor,$tenant,$id,$signed['round'],$signed['expected'],$signed['request'],$contact,$_POST['subject'],$_POST['body'],$selectedIds);
                }elseif(in_array($signed['operation']??null,['confirmed_sent','confirmed_failed'],true)&&is_int($signed['delivery']??null)){
                    if(!is_string($_POST['reconciliation_reason']??null))throw new \InvalidArgumentException('Klärungsbegründung prüfen.');
                    $result=$service->reconcile($actor,$tenant,$id,$signed['delivery'],$signed['operation'],$_POST['reconciliation_reason'],$signed['request']);
                }else throw new \DomainException('Ungültige Aktion.');
                $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/delivery?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'result'=>$result]),$_GET),303);
            }
            $deliveries=$service->history($actor,$tenant,$id);$recipients=[];$forms=[];$unresolved=(bool)array_filter($deliveries,static fn(array $delivery):bool=>in_array($delivery['status'],['sending','uncertain'],true));
            $submissionRound=$service->sendableRound($actor,$tenant,$id);
            if($originalsAvailable&&$canWrite&&$submissionRound!==null&&!$unresolved&&$service->allowed($actor,$tenant,$id)){
                $recipients=$service->recipients($actor,$tenant,$id);$forms['send']=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'tender_delivery','operation'=>'send','file_selection'=>1,'round'=>$submissionRound,'workspace'=>$revision,'expected'=>$approval->version($actor,$tenant,$id),'request'=>bin2hex(random_bytes(16))],$secret);
            }
            if($canWrite&&$service->allowed($actor,$tenant,$id,'tenders.delivery.reconcile'))foreach($deliveries as $delivery)if(TenantTenderDelivery::reconcilable($delivery))foreach(['confirmed_sent','confirmed_failed'] as $operation)$forms['reconcile'][(int)$delivery['id']][$operation]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'tender_delivery','operation'=>$operation,'delivery'=>(int)$delivery['id'],'workspace'=>$revision,'request'=>bin2hex(random_bytes(16))],$secret);
            $deliveryDocuments=array_values(array_filter((new TenantTenderDocuments($pdo,$root))->listing($actor,$tenant,$id,false),static fn(array $document):bool=>$document['document_group']==='final'&&empty($document['successor_id'])));
            $resultText=(new \App\Tenancy\TenantTenderResultText($pdo,$root))->current($actor,$tenant,$id);
            $mailDefaults=\App\Services\TenantMailTemplateStore::submissionDefaults($pdo,$tenant,$row);
            return $this->render('tenancy/tender-delivery',compact('resultText','deliveryDocuments','mailDefaults','originalsAvailable','embedded','guideStep','tenant','id','row','round','submission','recipients','forms','deliveries'));
        }catch(\Throwable $error){$status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());}
    }

    /** Mail-Vorschau (Nutzerauftrag 26.11.2026): nur lesend, gleiche Formularbindung wie der Versand. */
    public function preview(): string
    {
        header('Cache-Control: no-store');header('Content-Type: application/json; charset=utf-8');
        $json=static fn(array $data):string=>json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if(!TenantTenderMode::enabled()){http_response_code(404);return $json(['error'=>'Nicht verfügbar.']);}
        try{
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new \InvalidArgumentException('Ungültige Anfrage.');
            Auth::requireLogin();Auth::requirePermission('tenders.view');\csrf_check();
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige Ausschreibung.');
            if(Auth::isViewAsActive()||Auth::isImpersonating()||!Auth::can('tenders.edit'))throw new \DomainException('Kein Recht, die Ausschreibung per E-Mail einzureichen.');
            foreach(['context','signature','subject','body'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
            $secret=$_SESSION['tenant_permission_form_key']??null;if(!is_string($secret))throw new \DomainException('Formularbezug abgelaufen. Bitte neu laden.');
            $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
            if(($signed['type']??null)!=='tender_delivery'||($signed['operation']??null)!=='send'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||($signed['workspace']??null)!==$revision)throw new \DomainException('Falscher Formularbezug.');
            $contact=null;$rawContact=$_POST['recipient_contact_id']??'';
            if($rawContact!==''){$contact=is_string($rawContact)?filter_var($rawContact,FILTER_VALIDATE_INT):false;if(!$contact||$contact<1)throw new \InvalidArgumentException('Ungültiger Kundenansprechpartner.');}
            $selectedIds=null;
            if(($signed['file_selection']??null)===1){
                $posted=$_POST['document_ids']??[];if(!is_array($posted)||count($posted)>100)throw new \InvalidArgumentException('Ungültige Dateiauswahl.');
                $selectedIds=[];foreach($posted as $value){$document=is_string($value)?filter_var($value,FILTER_VALIDATE_INT):false;if(!$document||$document<1)throw new \InvalidArgumentException('Ungültige Dateiauswahl.');$selectedIds[]=$document;}
            }
            $pdo=Database::pdo();(new TenantTenderWorkspace($pdo))->requireWrite($actor,$tenant);
            $preview=(new TenantTenderDelivery($pdo,dirname(__DIR__,3)))->preview($actor,$tenant,$id,$contact,$_POST['subject'],$_POST['body'],$selectedIds);
            return $json(['subject'=>$preview['subject'],'html'=>$preview['html']?$preview['body']:'<pre style="white-space:pre-wrap;font-family:inherit">'.\e($preview['body']).'</pre>','recipient'=>$preview['recipient'],'hints'=>$preview['hints']]);
        }catch(\Throwable $error){$status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));if(!$status)throw $error;http_response_code($status);return $json(['error'=>$error->getMessage()]);}
    }
}
