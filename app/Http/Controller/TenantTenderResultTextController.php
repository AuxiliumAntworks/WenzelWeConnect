<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderDocuments,TenantTenderRequests,TenantTenderResultText,PermissionFormContext,PermissionConflict};

final class TenantTenderResultTextController extends AbstractController
{
    public function index(bool $embedded=false): string
    {
        if($embedded&&($_SERVER['REQUEST_METHOD']??'GET')!=='GET')throw new \LogicException('Result fragments are read-only.');
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige Ausschreibung.');
            $pdo=Database::pdo();$root=dirname(__DIR__,3);$service=new TenantTenderResultText($pdo,$root);$documents=new TenantTenderDocuments($pdo,$root);
            $row=$documents->authorize($actor,$tenant,$id);
            if(!$service->ready())return $embedded?'':'Ergebnistext ist noch nicht eingerichtet. Migration 377 fehlt.';
            $canEdit=false;
            if(Auth::can('tenders.edit')&&!Auth::isViewAsActive()&&!Auth::isImpersonating()){
                try{$documents->authorize($actor,$tenant,$id,true);(new TenantTenderRequests($pdo))->requireOriginalDocuments($actor,$tenant,$id);$canEdit=true;}catch(\DomainException){}
            }
            $resultText=$service->current($actor,$tenant,$id);$body=$resultText['body']??'';$error='';
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                Auth::requirePermission('tenders.edit');if(!$canEdit)throw new \DomainException('Der Ergebnistext kann mit diesen Rechten oder in diesem Status nicht geändert werden.');
                \csrf_check();
                foreach(['context','signature','body'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($signed['type']??null)!=='tender_result_text'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_string($signed['expected']??null)||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                $body=$_POST['body'];
                try{
                    $service->save($actor,$tenant,$id,$signed['expected'],$signed['request'],$body);
                    $this->redirect('/system/tenders/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'step'=>5,'result_text_saved'=>1]).'#tender-result-text',303);
                }catch(PermissionConflict|\InvalidArgumentException $exception){
                    $error=$exception->getMessage();http_response_code($exception instanceof PermissionConflict?409:422);
                    $resultText=$service->current($actor,$tenant,$id);
                }
            }
            $fields=$canEdit?PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'tender_result_text','workspace'=>$revision,'expected'=>$service->version($actor,$tenant,$id),'request'=>bin2hex(random_bytes(16))],$secret):[];
            return $this->render('tenancy/tender-result-text',compact('embedded','id','tenant','row','resultText','body','error','fields','canEdit'));
        }catch(\Throwable $error){
            $status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));
            if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());
        }
    }
}
