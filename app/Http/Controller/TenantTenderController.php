<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Core\Database;
use App\Auth\Auth;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderWorkspace,PermissionFormContext,PermissionConflict};

final class TenantTenderController extends AbstractController
{
    public function index(): string {return $this->dispatch('index');}
    public function show(): string {return $this->dispatch('show');}
    public function create(): string {return $this->dispatch('create');}
    public function edit(): string {return $this->dispatch('edit');}
    public function customers(): string {return $this->dispatch('customers');}
    public function contacts(): string {return $this->dispatch('contacts');}
    private function dispatch(string $action): string
    {
        if(!TenantTenderMode::enabled()){
            if(in_array($action,['customers','contacts'],true)){http_response_code(404);return '';}
            $legacy=new TenderController();return (string)$legacy->{$action}();
        }
        header('Cache-Control: no-store');
        $json=in_array($action,['customers','contacts'],true);
        if($json)header('Content-Type: application/json; charset=utf-8');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            $write=in_array($action,['create','edit','customers','contacts'],true);
            if($write){Auth::requirePermission('tenders.edit');if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Bearbeitung ist im Ansichtswechsel gesperrt.');}
            $context=TenantCustomerRelation::tenderContext(Database::pdo());
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=$context;
            $service=new TenantTenderWorkspace(Database::pdo());
            if($write)$service->requireWrite($actor,$tenant);
            if($json){
                $q=$_GET['q']??'';if(!is_string($q))throw new \InvalidArgumentException('Ungültige Suche.');
                $items=$action==='customers'?$service->customers($actor,$tenant,$q):$service->contacts($actor,$tenant,self::id($_GET['customer_id']??null),$q);
                return json_encode(['items'=>$items],JSON_THROW_ON_ERROR);
            }
            $canWrite=Auth::can('tenders.edit')&&!Auth::isViewAsActive()&&!Auth::isImpersonating()&&$service->allowed($actor,$tenant,3);
            $statuses=$service->statuses(!in_array($action,['index','show'],true));
            if($action==='index'){
                $canViewTenderSalesPotential=\App\Services\TenderSalesPotentialService::canView()&&\App\Services\TenderSalesPotentialService::ready(Database::pdo());
                $listing=(new \App\Tenancy\TenantTenderList(Database::pdo()))->page($actor,$tenant,$_GET,$canViewTenderSalesPotential);
                return $this->render('tenders/index',$listing+compact('tenant','canWrite','canViewTenderSalesPotential'));
            }
            $edit=$action==='edit';$id=$action==='create'?0:self::id($_GET['id']??null);
            $row=$id?$service->find($actor,$tenant,$id):['title'=>'','description'=>'','status_code'=>'draft','priority_code'=>'normal','customer_id'=>(int)($_GET['customer_id']??0),'customer_contact_id'=>null,'submission_deadline'=>null];
            if($id&&TenantTenderWorkspace::workflowLocked((string)$row['status_code'])){
                $canWrite=false;
                if($edit)throw new \DomainException('Dieser Stand benötigt den Freigabe-, Abgabe- oder Ergebnisablauf und ist hier nicht bearbeitbar.');
            }
            if($action==='show'){
                $salesPotential=\App\Services\TenderSalesPotentialService::canView()&&\App\Services\TenderSalesPotentialService::ready(Database::pdo());
                $detail=(new \App\Tenancy\TenantTenderDetail(Database::pdo()))->page($actor,$tenant,$id,$salesPotential);
                $canUploadDocuments=false;$documentUploadFields=[];
                if($canWrite&&$detail['canDocuments']){
                    try{
                        (new \App\Tenancy\TenantTenderDocuments(Database::pdo(),dirname(__DIR__,3)))->authorize($actor,$tenant,$id,true);
                        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
                        $documentUploadFields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision,'type'=>'tender_document_batch','subject'=>$id,'expected'=>TenantTenderWorkspace::version($row),'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
                        $canUploadDocuments=true;
                    }catch(\DomainException){}
                }
                $canEditNotes=Auth::can('tenders.edit')&&!Auth::isViewAsActive()&&!Auth::isImpersonating()&&$service->allowed($actor,$tenant,3);
                $noteFields=$canEditNotes?TenantTenderNoteController::fields($actor,$tenant,$revision,$id,0,''):[];
                if($canEditNotes){
                    $notes=new \App\Tenancy\TenantTenderNotes(Database::pdo(),\App\Services\TenderDocumentService::storageRoot());
                    foreach($detail['tenderNotes'] as &$noteRow){$full=$notes->note($actor,$tenant,(int)$noteRow['id']);$noteRow['form_fields']=TenantTenderNoteController::fields($actor,$tenant,$revision,$id,(int)$noteRow['id'],\App\Tenancy\TenantTenderNotes::version($full));}unset($noteRow);
                }
                return $this->render('tenancy/tender-detail',$detail+compact('canWrite','canEditNotes','noteFields','canUploadDocuments','documentUploadFields'));
            }
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                if(array_diff(array_keys($_POST),['_csrf','context','signature','customer_id',...TenantTenderWorkspace::FIELDS]))throw new \InvalidArgumentException('Nicht unterstützte Formularfelder.');
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiger Formularbezug.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
                if(($signed['type']??null)!=='tender_write'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_string($signed['expected']??null)||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                $customerId=self::id($_POST['customer_id']??null);
                $saved=$service->save($actor,$tenant,$id,$customerId,$signed['expected'],$signed['request'],array_intersect_key($_POST,array_flip(TenantTenderWorkspace::FIELDS)));
                $this->redirect('/system/tenders/show?'.http_build_query(['id'=>$saved,'tenant'=>$tenant,'saved'=>1]),303);
            }
            $customer=$row['customer_id']?$service->customer($actor,$tenant,(int)$row['customer_id']):null;
            $contact=$row['customer_contact_id']?($service->contacts($actor,$tenant,(int)$row['customer_id'],'',(int)$row['customer_contact_id'])[0]??['id'=>$row['customer_contact_id'],'name'=>'Bisherigen Ansprechpartner neu auswählen oder entfernen']):null;
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'tender_write','subject'=>$id,'workspace'=>$revision,'expected'=>$id?TenantTenderWorkspace::version($row):'','request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            if(!isset($statuses[$row['status_code']]))$statuses[$row['status_code']]=$row['status_code'].' (bestehender Stand)';
            return $this->render('tenancy/tender-form',compact('tenant','edit','id','row','customer','contact','statuses','fields'));
        }catch(\Throwable $error){
            $status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));
            if(!$status)throw $error;
            http_response_code($status);return $json?json_encode(['items'=>[],'error'=>$error->getMessage()],JSON_THROW_ON_ERROR):\e($error->getMessage());
        }
    }
    private static function id(mixed $value): int
    {
        $id=filter_var($value,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige Kennung.');return $id;
    }
}
