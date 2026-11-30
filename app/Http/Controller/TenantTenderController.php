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
    public function edit(bool $embedded = false): string {return $this->dispatch('edit', $embedded);}
    public function customers(): string {return $this->dispatch('customers');}
    public function processors(): string {return $this->dispatch('processors');}
    public function portals(): string {return $this->dispatch('portals');}
    public function contacts(): string {return $this->dispatch('contacts');}
    private function dispatch(string $action, bool $embedded = false): string
    {
        if($embedded&&($_SERVER['REQUEST_METHOD']??'GET')!=='GET')throw new \LogicException('Workflow fragments are read-only.');
        if(!TenantTenderMode::enabled()){
            if(in_array($action,['customers','contacts','portals','processors'],true)){http_response_code(404);return '';}
            $legacy=new TenderController();return (string)$legacy->{$action}();
        }
        header('Cache-Control: no-store');
        $json=in_array($action,['customers','contacts','portals','processors'],true);
        if($json)header('Content-Type: application/json; charset=utf-8');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            $write=in_array($action,['create','edit','customers','contacts','portals','processors'],true);
            if($write){Auth::requirePermission('tenders.edit');if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Bearbeitung ist im Ansichtswechsel gesperrt.');}
            $context=TenantCustomerRelation::tenderContext(Database::pdo());
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=$context;
            $service=new TenantTenderWorkspace(Database::pdo());
            if($write)$service->requireWrite($actor,$tenant);
            if($json){
                $q=$_GET['q']??'';if(!is_string($q))throw new \InvalidArgumentException('Ungültige Suche.');
                $items=$action==='processors'?(new \App\Tenancy\TenantTenderProcessor(Database::pdo()))->choices($actor,$tenant,$q):($action==='portals'?(new \App\Tenancy\TenantTenderPortalLink(Database::pdo()))->choices($actor,$tenant,self::id($_GET['customer_id']??null)):($action==='customers'?$service->customers($actor,$tenant,$q):$service->contacts($actor,$tenant,self::id($_GET['customer_id']??null),$q)));
                return json_encode(['items'=>$items],JSON_THROW_ON_ERROR);
            }
            $tenantWritable=null;$writable=static function()use(&$tenantWritable,$service,$actor,$tenant):bool{return $tenantWritable??=$service->allowed($actor,$tenant,3);};
            $canWrite=Auth::can('tenders.edit')&&!Auth::isViewAsActive()&&!Auth::isImpersonating()&&$writable();
            $statuses=$service->statuses(!in_array($action,['index','show'],true));
            $canTrash=in_array($action,['index','show'],true)&&TenantTenderDeleteController::allowed()&&$writable()&&\App\Tenancy\TenantTenderTrash::ready(Database::pdo());
            if($action==='index'){
                $reminderPreview=null;
                if(isset($_GET['send_reminders'])){$service->requireWrite($actor,$tenant);$reminderPreview=(new \App\Tenancy\TenantTenderReminderWorker(Database::pdo()))->run('deadline',preview:true,tenant:$tenant);}
                $canViewTenderSalesPotential=\App\Services\TenderSalesPotentialService::canView()&&\App\Services\TenderSalesPotentialService::ready(Database::pdo());
                $listing=(new \App\Tenancy\TenantTenderList(Database::pdo()))->page($actor,$tenant,$_GET,$canViewTenderSalesPotential);
                $submittedAt=\App\Services\TenderSubmittedDeadline::submittedAt(Database::pdo(),$listing['rows']??[]);
                return $this->render('tenders/index',$listing+compact('submittedAt','tenant','canWrite','canViewTenderSalesPotential','reminderPreview','canTrash'));
            }
            $edit=$action==='edit';$id=$action==='create'?0:self::id($_GET['id']??null);
            $row=$id?$service->find($actor,$tenant,$id):['title'=>'','description'=>'','status_code'=>'draft','priority_code'=>'normal','customer_id'=>(int)($_GET['customer_id']??0),'customer_contact_id'=>null,'submission_deadline'=>null,'category_code'=>null];
            $canParticipate=$canWrite;
            if($id&&TenantTenderWorkspace::workflowLocked((string)$row['status_code'])){
                $canWrite=false;
                if($edit)return (new TenantTenderStatusController())->form($actor,$tenant,$revision,$row,$embedded);
            }
            if($action==='show'){
                $deleteFields=$canTrash?TenantTenderDeleteController::fields($actor,$tenant,$revision,$row):[];
                $salesPotential=\App\Services\TenderSalesPotentialService::canView()&&\App\Services\TenderSalesPotentialService::ready(Database::pdo());
                $detail=(new \App\Tenancy\TenantTenderDetail(Database::pdo()))->page($actor,$tenant,$id,$salesPotential);
                $workflow=$detail['canDocuments']?(new \App\Tenancy\TenantTenderWorkflow(Database::pdo(),dirname(__DIR__,3)))->summary($actor,$tenant,$id):null;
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
                $portalCredentialFields=null;
                if(Auth::can('tenders.credentials.reveal')&&!Auth::isViewAsActive()&&!Auth::isImpersonating()){
                    $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
                    $portalCredentialFields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision,'type'=>'tender_portal_tenderCredentials','subject'=>$id],$_SESSION['tenant_permission_form_key']);
                }
                $reminderFields=$canEditNotes?static fn(array $rule=[]):string=>TenantTenderReminderController::fields($actor,$tenant,$revision,$id,$rule):null;
                $guideStep=\App\Views\TenderGuide::selectedStep($_GET);
                $guide=\App\Views\TenderGuide::build($detail,$workflow,\App\Services\UserTenderOriginalPolicy::requiredFor(Database::pdo(),$actor));
                $participation=new \App\Tenancy\TenantTenderParticipation(Database::pdo());
                $participationHistory=$participation->history($actor,$tenant,$id);
                $overviewStatusForm='';
                if($canParticipate&&\App\Views\TenderGuide::overviewSelected($_GET)){
                    $overviewStatusForm=(new TenantTenderStatusController())->form($actor,$tenant,$revision,$row,true,true);
                }
                $guidePanel='';$guideDelivery='';$guideLinks='';
                if($guideStep===1&&$canParticipate)$guidePanel=$this->edit(true);
                if($detail['canDocuments']&&($guideStep<3||$guide['requestsAvailable'])){
                    if(in_array($guideStep,[2,4,5],true))$guidePanel=(new TenantTenderDocumentController())->index(true,$guideStep);
                    if($guideStep===3&&$guide['requestsAvailable'])$guidePanel=(new TenantTenderRequestController())->index(true);
                    if($guideStep===7){
                        $guideDelivery=(new TenantTenderDeliveryController())->index(true,7);
                        $guideLinks=(new TenantTenderPublicLinkController())->index(true,7);
                    }
                    if(in_array($guideStep,[6,7],true))$guidePanel=(new TenantTenderApprovalController())->index(true,$guideStep,['delivery'=>$guideDelivery,'links'=>$guideLinks]);
                }
                return $this->render('tenancy/tender-detail',$detail+compact('deleteFields','overviewStatusForm','participationHistory','guideStep','guide','guidePanel','guideDelivery','guideLinks','workflow','portalCredentialFields','reminderFields','canWrite','canEditNotes','noteFields','canUploadDocuments','documentUploadFields'));
            }
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                if(array_diff(array_keys($_POST),['_csrf','context','signature','reason','customer_id','customer_contact_ids','processor_contact_id',...TenantTenderWorkspace::FIELDS,...\App\Tenancy\TenantTenderSubmissionPreference::FIELDS,...\App\Tenancy\TenantTenderPortalLink::FIELDS]))throw new \InvalidArgumentException('Nicht unterstützte Formularfelder.');
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiger Formularbezug.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
                if(($signed['type']??null)!=='tender_write'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_string($signed['expected']??null)||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                $customerId=self::id($_POST['customer_id']??null);
                $saved=$service->save($actor,$tenant,$id,$customerId,$signed['expected'],$signed['request'],array_intersect_key($_POST,array_flip(TenantTenderWorkspace::FIELDS)),array_key_exists('tender_link',$_POST)?array_intersect_key($_POST,array_flip(\App\Tenancy\TenantTenderPortalLink::FIELDS)):null,(string)($signed['portal_expected']??''),isset($_POST['customer_contact_ids'])?(is_array($_POST['customer_contact_ids'])?$_POST['customer_contact_ids']:throw new \InvalidArgumentException('Ungültige Ansprechpartner.')):null,isset($_POST['processor_contact_id'])?(is_string($_POST['processor_contact_id'])?$_POST['processor_contact_id']:throw new \InvalidArgumentException('Ungültiger Innendienst.')):null,(string)($signed['processor_expected']??''),array_key_exists('submission_type',$_POST)?array_intersect_key($_POST,array_flip(\App\Tenancy\TenantTenderSubmissionPreference::FIELDS)):null,(string)($signed['submission_expected']??''),statusReason: is_string($_POST['reason']??'')?($_POST['reason']??''):throw new \InvalidArgumentException('Ungültige Begründung.'));
                $this->redirect('/system/tenders/show?'.http_build_query(['id'=>$saved,'tenant'=>$tenant,'saved'=>1]),303);
            }
            $customer=$row['customer_id']?$service->customer($actor,$tenant,(int)$row['customer_id']):null;
            $processor=$id?(new \App\Tenancy\TenantTenderProcessor(Database::pdo()))->read($actor,$tenant,$id):['id'=>0,'name'=>'','expected'=>''];
            $contacts=$id?(new \App\Tenancy\TenantTenderContacts(Database::pdo()))->listing($actor,$tenant,$row):[];
            $contactsReady=\App\Tenancy\TenantTenderContacts::ready(Database::pdo());
            $portalData=\App\Tenancy\TenantTenderPortalLink::ready(Database::pdo())?($id?(new \App\Tenancy\TenantTenderPortalLink(Database::pdo()))->read($actor,$tenant,$id):['tender_link'=>'','portal_username'=>'','has_password'=>false,'expected'=>'','portal_id'=>0]):null;
            $submissionData=\App\Tenancy\TenantTenderSubmissionPreference::ready(Database::pdo())?($id?(new \App\Tenancy\TenantTenderSubmissionPreference(Database::pdo()))->read($actor,$tenant,$id):['submission_type'=>'','submission_email'=>'','expected'=>'']):null;
            $portals=$portalData&&$customer?(new \App\Tenancy\TenantTenderPortalLink(Database::pdo()))->choices($actor,$tenant,(int)$customer['id']):[];
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'tender_write','submission_expected'=>$submissionData['expected']??'','processor_expected'=>$processor['expected'],'portal_expected'=>$portalData['expected']??'','subject'=>$id,'workspace'=>$revision,'expected'=>$id?TenantTenderWorkspace::version($row):'','request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            if(!isset($statuses[$row['status_code']]))$statuses[$row['status_code']]=$row['status_code'].' (bestehender Stand)';
            $categories=[''=>'Ohne Kategorie']+\App\Services\TenderCategoryService::options($row['category_code']??null,Database::pdo());
            return $this->render('tenancy/tender-form',compact('embedded','tenant','edit','id','row','customer','contacts','contactsReady','processor','portals','statuses','categories','fields','portalData','submissionData'));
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
