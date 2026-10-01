<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{TenderDocumentService,TenderNoteService};
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderNotes,TenantTenderWorkspace,TenantTenderDocuments,PermissionFormContext,PermissionConflict};

final class TenantTenderNoteController extends AbstractController
{
    public function noteEdit(): string{return $this->handle('noteEdit');}
    public function noteCreate(): string{return $this->handle('noteCreate');}
    public function noteUpdate(): string{return $this->handle('noteUpdate');}
    public function noteDelete(): string{return $this->handle('noteDelete');}
    public function noteImageUpload(): string{return $this->handle('noteImageUpload');}
    public function noteImage(): string{return $this->handle('noteImage');}
    public static function fields(int $actor,int $tenant,string $workspace,int $tender,int $note,string $expected): array
    {
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        return PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace,'type'=>'tender_note','tender'=>$tender,'subject'=>$note,'expected'=>$expected,'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
    }
    private function handle(string $action): string
    {
        if(!TenantTenderMode::enabled()){(new TenderController())->{$action}();return '';}
        $json=$action==='noteImageUpload';header('Cache-Control: private, no-store');if($json)header('Content-Type: application/json; charset=utf-8');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            $write=$action!=='noteImage';
            if($write){Auth::requirePermission('tenders.edit');if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Bearbeitung ist im Ansichtswechsel gesperrt.');}
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $service=new TenantTenderNotes(Database::pdo(),TenderDocumentService::storageRoot());
            if($action==='noteImage'){
                $image=$service->image($actor,$tenant,self::id($_GET['id']??null));header('Content-Type: '.$image['mime']);header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($image['bytes']));return $image['bytes'];
            }
            if($action==='noteEdit'){
                $noteId=self::id($_GET['id']??null);$note=$service->note($actor,$tenant,$noteId,true);$tenderId=(int)$note['tender_id'];
                $tender=$service->authorize($actor,$tenant,$tenderId);$customer=(new TenantTenderWorkspace(Database::pdo()))->customer($actor,$tenant,(int)$tender['customer_id']);
                $note['customer_name']=$customer['name'];$note['tender_title']=$tender['title'];
                try{$documents=(new TenantTenderDocuments(Database::pdo(),dirname(__DIR__,3)))->listing($actor,$tenant,$tenderId);}catch(\DomainException){$documents=[];}
                if($note['document_id']&&!in_array((int)$note['document_id'],array_map('intval',array_column($documents,'id')),true))$documents[]=['id'=>$note['document_id'],'original_name'=>'Bestehender Dokumentbezug','document_group'=>'original'];
                $imageIds=$service->imageIds($actor,$tenant,$tenderId,$noteId);$bodyHtml=TenderNoteService::noteSanitizeHtml($note['body_html'],$imageIds);
                $noteFields=self::fields($actor,$tenant,$revision,$tenderId,$noteId,TenantTenderNotes::version($note));
                $noteReturnStep=isset($_GET['step'])?\App\Views\TenderGuide::selectedStep($_GET):null;
                ob_start();\App\Views\TenderRenderer::renderNoteEdit(compact('noteId','note','tenderId','documents','imageIds','bodyHtml','noteFields','noteReturnStep'));return (string)ob_get_clean();
            }
            if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new \InvalidArgumentException('POST erforderlich.');
            \csrf_check();
            foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Signierter Notizbezug fehlt.');
            $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
            $tender=self::id($_POST['tender_id']??null);
            if(($signed['type']??null)!=='tender_note'||($signed['tenant']??null)!==$tenant||($signed['tender']??null)!==$tender)throw new \DomainException('Falscher Notizbezug.');
            if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
            if($action==='noteImageUpload'){
                $file=$_FILES['image']??[];
                if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||filesize($file['tmp_name'])>8*1024*1024)throw new \InvalidArgumentException('Ungültiger Bild-Upload (maximal 8 MB).');
                $id=$service->upload($actor,$tenant,$tender,(string)($file['name']??'bild'),(string)file_get_contents($file['tmp_name']));
                return json_encode(['ok'=>true,'id'=>$id,'url'=>'/system/tenders/note-image?id='.$id],JSON_THROW_ON_ERROR);
            }
            $note=$action==='noteCreate'?0:self::id($_POST['note_id']??null);
            if(($signed['subject']??null)!==$note)throw new \DomainException('Falsche Notiz.');
            $body=$_POST['body_html']??'';$status=$_POST['status_code']??'note';$images=$_POST['image_ids']??[];$document=$_POST['document_id']??'';
            if(!is_string($body)||!is_string($status)||!is_array($images)||!is_string($document)||($document!==''&&!ctype_digit($document)))throw new \InvalidArgumentException('Ungültige Notizfelder.');
            $service->save($actor,$tenant,$tender,$note,$signed['expected'],$signed['request'],$body,$status,(int)$document,$images,$action==='noteDelete');
            $returnStep=isset($_POST['step'])?'&step='.\App\Views\TenderGuide::selectedStep($_POST):'';
            $this->redirect('/system/tenders/show?id='.$tender.'&tenant='.$tenant.$returnStep.'&tab=notes&'.match($action){'noteDelete'=>'note_deleted','noteUpdate'=>'note_updated',default=>'note_saved'}.'=1#tender-notes',303);
        }catch(\Throwable $error){
            $code=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:0));if(!$code)throw $error;
            http_response_code($code);return $json?json_encode(['ok'=>false,'error'=>$error->getMessage()],JSON_THROW_ON_ERROR):\e($error->getMessage());
        }
    }
    private static function id(mixed $value): int{$id=filter_var($value,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige Kennung.');return $id;}
}
