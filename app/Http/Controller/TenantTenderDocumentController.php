<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderWorkspace,TenantTenderDocuments,PermissionFormContext,PermissionConflict};

final class TenantTenderDocumentController extends AbstractController
{
    public function index(): string {return $this->handle('index');}
    public function remove(): string {return $this->handle('remove');}
    public function upload(): string {return $this->handle('upload');}
    public function groupDownload(): string {return $this->handle('group');}
    public function download(): string {return $this->handle('download');}
    private function handle(string $action): string
    {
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
            if($action==='remove'){
                Auth::requirePermission('tenders.edit');if(!$canUpload)throw new \DomainException('Kein Dokument-Schreibrecht.');\csrf_check();
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
                if(($signed['type']??null)!=='tender_document_remove'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_int($signed['document']??null)||!is_string($signed['expected']??null)||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                $service->remove($actor,$tenant,$id,$signed['document'],$signed['expected'],$signed['request']);
                $this->redirect('/system/tenders/documents?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'removed'=>1]),303);
            }
            if($action==='upload'){
                Auth::requirePermission('tenders.edit');if(!$canUpload)throw new \DomainException('Kein Uploadrecht.');\csrf_check();
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
                if(!in_array($signed['type']??null,['tender_document','tender_document_batch'],true)||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_string($signed['expected']??null)||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                if($signed['type']==='tender_document_batch'){
                    if(!is_string($_POST['document_group']??null)||!is_string($_POST['note']??null))throw new \InvalidArgumentException('Ungültige Uploadfelder.');
                    $files=self::batchFiles($_FILES['tender_files']??null);
                    $ids=$service->storeBatch($actor,$tenant,$id,$signed['expected'],$signed['request'],$_POST['document_group'],$files,trim($_POST['note']));
                    $this->redirect('/system/tenders/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'documents_uploaded'=>count($ids),'tab'=>'documents']).'#tender-documents',303);
                }
                if(!is_string($_POST['group']??null))throw new \InvalidArgumentException('Ungültige Dokumentgruppe.');
                $upload=$_FILES['document']??null;
                if(!is_array($upload)||($upload['error']??null)!==UPLOAD_ERR_OK||!is_string($upload['tmp_name']??null)||!is_string($upload['name']??null)||!is_uploaded_file($upload['tmp_name']))throw new \InvalidArgumentException('Eine vollständig übertragene Datei auswählen.');
                if(filesize($upload['tmp_name'])>TenantTenderDocuments::LIMIT)throw new \InvalidArgumentException('Datei ist größer als 20 MiB.');
                $bytes=file_get_contents($upload['tmp_name'],false,null,0,TenantTenderDocuments::LIMIT+1);if($bytes===false)throw new \InvalidArgumentException('Upload nicht lesbar.');
                $previous=$signed['previous']??0;$versionExpected=$signed['version_expected']??'';
                if(!is_int($previous)||!is_string($versionExpected))throw new \DomainException('Ungültiger Versionsbezug.');
                $service->store($actor,$tenant,$id,$signed['expected'],$signed['request'],$upload['name'],$_POST['group'],$bytes,$previous,$versionExpected);
                $this->redirect('/system/tenders/documents?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'saved'=>1]),303);
            }
            $documents=$service->listing($actor,$tenant,$id);
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $versionSelection=null;$previous=0;$versionExpected='';
            if(isset($_GET['version_of'])){
                $previous=filter_var($_GET['version_of'],FILTER_VALIDATE_INT);if(!$previous||$previous<1)throw new \InvalidArgumentException('Ungültige Vorversion.');
                if(!$canUpload)throw new \DomainException('Kein Dokument-Schreibrecht.');
                $selection=$service->versionContext($actor,$tenant,$id,$previous);$versionSelection=$selection['document'];$versionExpected=$selection['expected'];
            }
            $fields=PermissionFormContext::sign(['previous'=>$previous,'version_expected'=>$versionExpected,'actor'=>$actor,'tenant'=>$tenant,'type'=>'tender_document','subject'=>$id,'workspace'=>$revision,'expected'=>TenantTenderWorkspace::version($row),'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            $removalForms=[];
            if($canUpload)foreach($documents as $document){
                try{$expected=$service->removalVersion($actor,$tenant,$id,(int)$document['id']);}
                catch(\DomainException){continue;}
                $removalForms[$document['id']]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'tender_document_remove','subject'=>$id,'document'=>(int)$document['id'],'workspace'=>$revision,'expected'=>$expected,'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            }
            $versionable=[];
            if($canUpload)foreach($documents as $document){try{$service->versionContext($actor,$tenant,$id,(int)$document['id']);$versionable[$document['id']]=true;}catch(\DomainException){}}
            $groups=\App\Services\TenderDocumentService::documentGroups();
            $selectedGroup=is_string($_GET['group']??null)&&isset($groups[$_GET['group']])?$_GET['group']:array_key_first($groups);
            return $this->render('tenancy/tender-documents',compact('selectedGroup','tenant','id','row','canUpload','documents','fields','groups','removalForms','versionable','versionSelection'));
        }catch(\Throwable $error){
            $status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));
            if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());
        }
    }
    private static function batchFiles(mixed $upload): array
    {
        if(!is_array($upload)||!is_array($upload['name']??null)||!$upload['name']||count($upload['name'])>20)throw new \InvalidArgumentException('Bitte 1 bis 20 Dateien auswählen.');
        $files=[];$total=0;
        foreach($upload['name'] as $key=>$name){
            $path=$upload['tmp_name'][$key]??null;
            if(!is_string($name)||!is_string($path)||($upload['error'][$key]??null)!==UPLOAD_ERR_OK||!is_uploaded_file($path))throw new \InvalidArgumentException('Alle Dateien müssen vollständig übertragen sein.');
            $size=filesize($path);$total+=$size;
            if(!$size||$size>TenantTenderDocuments::LIMIT||$total>64*1024*1024)throw new \InvalidArgumentException('Maximal 20 MiB je Datei und 64 MiB insgesamt.');
            $bytes=file_get_contents($path,false,null,0,TenantTenderDocuments::LIMIT+1);
            if($bytes===false||strlen($bytes)!==$size)throw new \InvalidArgumentException('Upload nicht vollständig lesbar.');
            $files[]=['name'=>$name,'bytes'=>$bytes];
        }
        return $files;
    }
}
