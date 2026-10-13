<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderWorkspace,TenantTenderDocuments,PermissionFormContext,PermissionConflict};

final class TenantTenderDocumentController extends AbstractController
{
    public function index(bool $embedded=false,int $guideStep=2): string {return $this->handle('index',$embedded,$guideStep);}
    public function remove(): string {return $this->handle('remove');}
    public function upload(): string {return $this->handle('upload');}
    public function groupDownload(): string {return $this->handle('group');}
    public function download(): string {return $this->handle('download');}
    private function handle(string $action,bool $embedded=false,int $guideStep=2): string
    {
        if($embedded&&(($action!=='index')||($_SERVER['REQUEST_METHOD']??'GET')!=='GET'||!in_array($guideStep,[2,4,5],true)))throw new \LogicException('Document fragments are read-only.');
        if(!TenantTenderMode::enabled()){
            if($action==='index'){http_response_code(404);return '';}
            $legacy=new TenderController();$method=match($action){'upload'=>'documentUpload','remove'=>'documentDelete','group'=>'documentGroupDownload',default=>'documentDownload'};$legacy->{$method}();return '';
        }
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ausschreibungs-ID fehlt.');
            $service=new TenantTenderDocuments(Database::pdo(),dirname(__DIR__,3));
            if($action==='group'){
                $group=$_GET['group']??null;if(!is_string($group))throw new \InvalidArgumentException('Dokumentgruppe fehlt.');
                $file=$service->groupDownload($actor,$tenant,$id,$group);
                header('Content-Type: application/zip');header('X-Content-Type-Options: nosniff');
                header('Content-Disposition: attachment; filename="'.$file['name'].'"');header('Content-Length: '.strlen($file['bytes']));return $file['bytes'];
            }
            if($action==='download'){
                $document=filter_var($_GET['document_id']??null,FILTER_VALIDATE_INT);if(!$document||$document<1)throw new \InvalidArgumentException('Dokument-ID fehlt.');
                $file=$service->download($actor,$tenant,$id,$document);
                header('Content-Type: application/octet-stream');header('X-Content-Type-Options: nosniff');
                header("Content-Disposition: attachment; filename=\"dokument-".$document."\"; filename*=UTF-8''".rawurlencode($file['name']));header('Content-Length: '.strlen($file['bytes']));return $file['bytes'];
            }
            $row=$service->authorize($actor,$tenant,$id);$canUpload=false;
            if(Auth::can('tenders.edit')&&!Auth::isViewAsActive()&&!Auth::isImpersonating()){
                try{$service->authorize($actor,$tenant,$id,true);$canUpload=true;}catch(\DomainException){}
            }
            $availableDocuments=$service->listing($actor,$tenant,$id);
            $originalsAvailable=(new \App\Tenancy\TenantTenderRequests(Database::pdo()))->originalsAvailable($actor,$availableDocuments);
            $requestedGroup=$embedded?[2=>'original',4=>'working',5=>'final'][$guideStep]:($_POST['document_group']??$_POST['group']??$_GET['group']??'original');
            if(!$originalsAvailable&&in_array($requestedGroup,['working','final','request','archive'],true)){
                if(($_SERVER['REQUEST_METHOD']??'GET')==='POST')throw new \DomainException(\App\Tenancy\TenantTenderRequests::ORIGINALS_REQUIRED);
                return $this->render('tenancy/tender-originals-required',compact('row','id','tenant','embedded'));
            }
            if($action==='remove'){
                Auth::requirePermission('tenders.edit');if(!$canUpload)throw new \DomainException('Kein Dokument-Schreibrecht.');\csrf_check();
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
                if(($signed['type']??null)!=='tender_document_remove'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_int($signed['document']??null)||!is_string($signed['expected']??null)||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                $removedGroup=array_column($availableDocuments,'document_group','id')[$signed['document']]??null;
                if(!$originalsAvailable&&$removedGroup!=='original')throw new \DomainException(\App\Tenancy\TenantTenderRequests::ORIGINALS_REQUIRED);
                $service->remove($actor,$tenant,$id,$signed['document'],$signed['expected'],$signed['request']);
                $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/documents?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'removed'=>1]),$_GET),303);
            }
            if($action==='upload'){
                Auth::requirePermission('tenders.edit');if(!$canUpload)throw new \DomainException('Kein Uploadrecht.');\csrf_check();
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
                if(!in_array($signed['type']??null,['tender_document','tender_document_batch'],true)||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_string($signed['expected']??null)||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                $effectiveGroup=$signed['type']==='tender_document_batch'?($_POST['document_group']??null):($_POST['group']??null);
                if(!$originalsAvailable&&$effectiveGroup!=='original')throw new \DomainException(\App\Tenancy\TenantTenderRequests::ORIGINALS_REQUIRED);
                if($signed['type']==='tender_document_batch'){
                    if(!is_string($_POST['document_group']??null)||!is_string($_POST['note']??null))throw new \InvalidArgumentException('Ungültige Uploadfelder.');
                    $files=self::batchFiles($_FILES['tender_files']??null);
                    $ids=$service->storeBatch($actor,$tenant,$id,$signed['expected'],$signed['request'],$_POST['document_group'],$files,trim($_POST['note']));
                    $guideStep=['original'=>2,'working'=>4,'final'=>5][$_POST['document_group']]??null;
                    if(in_array((int)($_GET['guide']??0),[2,4,5],true)&&$guideStep!==null)$this->uploadRedirect('/system/tenders/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'documents_uploaded'=>count($ids),'step'=>$guideStep]),303);
                    $this->uploadRedirect('/system/tenders/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'documents_uploaded'=>count($ids),'tab'=>'documents']).'#tender-documents',303);
                }
                if(!is_string($_POST['group']??null))throw new \InvalidArgumentException('Ungültige Dokumentgruppe.');
                $upload=$_FILES['document']??null;
                if(!is_array($upload)||($upload['error']??null)!==UPLOAD_ERR_OK||!is_string($upload['tmp_name']??null)||!is_string($upload['name']??null)||!is_uploaded_file($upload['tmp_name']))throw new \InvalidArgumentException('Eine vollständig übertragene Datei auswählen.');
                if(filesize($upload['tmp_name'])>TenantTenderDocuments::LIMIT)throw new \InvalidArgumentException('Datei ist größer als 64 MiB.');
                $bytes=file_get_contents($upload['tmp_name'],false,null,0,TenantTenderDocuments::LIMIT+1);if($bytes===false)throw new \InvalidArgumentException('Upload nicht lesbar.');
                $previous=$signed['previous']??0;$versionExpected=$signed['version_expected']??'';
                if(!is_int($previous)||!is_string($versionExpected))throw new \DomainException('Ungültiger Versionsbezug.');
                $service->store($actor,$tenant,$id,$signed['expected'],$signed['request'],$upload['name'],$_POST['group'],$bytes,$previous,$versionExpected);
                $this->uploadRedirect(\App\Views\TenderGuide::returnUrl('/system/tenders/documents?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'saved'=>1]),$_GET),303);
            }
            $uploadFlash=$_SESSION['tender_document_upload_errors'][$actor.':'.$tenant.':'.$id]??[];
            unset($_SESSION['tender_document_upload_errors'][$actor.':'.$tenant.':'.$id]);
            $uploadError=$uploadFlash['message']??'';$uploadNote=$uploadFlash['note']??'';
            $documents=$service->listing($actor,$tenant,$id);
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $versionSelection=null;$previous=0;$versionExpected='';
            if(isset($_GET['version_of'])){
                $previous=filter_var($_GET['version_of'],FILTER_VALIDATE_INT);if(!$previous||$previous<1)throw new \InvalidArgumentException('Ungültige Vorversion.');
                if(!$canUpload)throw new \DomainException('Kein Dokument-Schreibrecht.');
                $selection=$service->versionContext($actor,$tenant,$id,$previous);$versionSelection=$selection['document'];$versionExpected=$selection['expected'];
                if(!$originalsAvailable&&$versionSelection['document_group']!=='original')throw new \DomainException(\App\Tenancy\TenantTenderRequests::ORIGINALS_REQUIRED);
            }
            $fields=PermissionFormContext::sign(['previous'=>$previous,'version_expected'=>$versionExpected,'actor'=>$actor,'tenant'=>$tenant,'type'=>'tender_document','subject'=>$id,'workspace'=>$revision,'expected'=>TenantTenderWorkspace::version($row),'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            $removalForms=[];
            if($canUpload)foreach($documents as $document){
                if(!$originalsAvailable&&$document['document_group']!=='original')continue;
                try{$expected=$service->removalVersion($actor,$tenant,$id,(int)$document['id']);}
                catch(\DomainException){continue;}
                $removalForms[$document['id']]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'tender_document_remove','subject'=>$id,'document'=>(int)$document['id'],'workspace'=>$revision,'expected'=>$expected,'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            }
            $versionable=[];
            if($canUpload)foreach($documents as $document){if(!$originalsAvailable&&$document['document_group']!=='original')continue;try{$service->versionContext($actor,$tenant,$id,(int)$document['id']);$versionable[$document['id']]=true;}catch(\DomainException){}}
            // Display-only additions must never enter upload, removal, version or workflow inputs.
            $documents=array_merge($documents,$service->hiddenListing($actor,$tenant,$id));
            $groups=\App\Services\TenderDocumentService::documentGroups();
            $uploadGroups=$originalsAvailable?$groups:array_intersect_key($groups,['original'=>true]);
            $selectedGroup=is_string($_GET['group']??null)&&isset($groups[$_GET['group']])?$_GET['group']:array_key_first($groups);
            if($embedded){
                $selectedGroup=[2=>'original',4=>'working',5=>'final'][$guideStep];
                if($versionSelection&&$versionSelection['document_group']!==$selectedGroup)throw new \DomainException('Vorversion gehört zu einem anderen Bereich.');
                $documents=array_values(array_filter($documents,static fn(array $document):bool=>$document['document_group']===$selectedGroup));
                $batchFields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision,'type'=>'tender_document_batch','subject'=>$id,'expected'=>TenantTenderWorkspace::version($row),'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
                $customerOriginalsPanel=$selectedGroup==='original'&&!$versionSelection&&$canUpload?(new TenderCustomerOriginalController())->panel($row,true):'';
                $resultTextPanel=$guideStep===5?(new TenantTenderResultTextController())->index(true):'';
                return $resultTextPanel.$this->render('tenancy/tender-documents-guide',compact('customerOriginalsPanel','uploadError','uploadNote','originalsAvailable','guideStep','selectedGroup','tenant','id','row','canUpload','documents','fields','batchFields','groups','removalForms','versionable','versionSelection'));
            }
            $customerOriginalsPanel=$selectedGroup==='original'&&!$versionSelection&&$canUpload?(new TenderCustomerOriginalController())->panel($row,false):'';
            $resultTextPanel=$selectedGroup==='final'?(new TenantTenderResultTextController())->index(true):'';
            return $this->render('tenancy/tender-documents',compact('customerOriginalsPanel','resultTextPanel','uploadError','uploadNote','uploadGroups','selectedGroup','tenant','id','row','canUpload','documents','fields','groups','removalForms','versionable','versionSelection'));
        }catch(\Throwable $error){
            $status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));
            if(!$status)throw $error;
            if($action==='upload'&&self::jsonUpload()){
                http_response_code($status);header('Content-Type: application/json; charset=utf-8');
                return json_encode(['error'=>$error->getMessage()],JSON_THROW_ON_ERROR);
            }
            if($action==='upload'&&$error instanceof \InvalidArgumentException&&!empty($canUpload)&&isset($actor,$tenant,$id)){
                $_SESSION['tender_document_upload_errors'][$actor.':'.$tenant.':'.$id]=['message'=>$error->getMessage(),'note'=>is_string($_POST['note']??null)?mb_substr($_POST['note'],0,10000):''];
                $extra=[];if(isset($signed)&&is_int($signed['previous']??null)&&$signed['previous']>0)$extra['version_of']=$signed['previous'];
                $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/documents?'.http_build_query(['id'=>$id,'tenant'=>$tenant]+$extra),$_GET).'#tender-document-upload',303);
            }
            http_response_code($status);return \e($error->getMessage());
        }
    }
    private static function jsonUpload(): bool
    {
        return str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT']??'')),'application/json');
    }
    private function uploadRedirect(string $url,int $status=303): never
    {
        if(self::jsonUpload()){
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['redirect'=>\App\Http\SystemUrl::canonical($url)],JSON_THROW_ON_ERROR);exit;
        }
        $this->redirect($url,$status);
    }
    private static function batchFiles(mixed $upload): array
    {
        if(!is_array($upload)||!is_array($upload['name']??null)||!$upload['name']||count($upload['name'])>20)throw new \InvalidArgumentException('Bitte 1 bis 20 Dateien auswählen.');
        $files=[];$total=0;
        foreach($upload['name'] as $key=>$name){
            $path=$upload['tmp_name'][$key]??null;
            if(!is_string($name)||!is_string($path)||($upload['error'][$key]??null)!==UPLOAD_ERR_OK||!is_uploaded_file($path))throw new \InvalidArgumentException('Alle Dateien müssen vollständig übertragen sein.');
            $size=filesize($path);$total+=$size;
            if(!$size||$size>TenantTenderDocuments::LIMIT||$total>64*1024*1024)throw new \InvalidArgumentException('Maximal 64 MiB je Datei und 64 MiB insgesamt.');
            $bytes=file_get_contents($path,false,null,0,TenantTenderDocuments::LIMIT+1);
            if($bytes===false||strlen($bytes)!==$size)throw new \InvalidArgumentException('Upload nicht vollständig lesbar.');
            $files[]=['name'=>$name,'bytes'=>$bytes];
        }
        return $files;
    }
}
