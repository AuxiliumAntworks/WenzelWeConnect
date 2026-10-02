<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantCustomerRelation,TenantTenderMode,TenantTenderOverview,TenantTenderOverviewDelivery,PermissionFormContext,PermissionConflict};

final class TenantTenderOverviewController extends AbstractController
{
    public function pdf(): string { return $this->page(false); }
    public function send(): string { return $this->page(true); }

    private function page(bool $send): string
    {
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: private, no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            if($send){Auth::requirePermission('tenders.edit');if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Versand ist im Ansichtswechsel gesperrt.');}
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$id)throw new \InvalidArgumentException('Ungültige Ausschreibung.');
            $root=dirname(__DIR__,3);$overview=new TenantTenderOverview(Database::pdo(),$root);
            $delivery=new TenantTenderOverviewDelivery(Database::pdo(),$root);
            if($send)$delivery->authorize($actor,$tenant,$id);
            $report=$overview->capture($actor,$tenant,$id);
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
            $selected=[];$selectedRecipients=[];$subject=mb_substr('Ausschreibungsübersicht #'.$id.': '.$report['tender']['title'],0,255);$body='';$error='';
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($signed['type']??null)!=='tender_overview'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||($signed['workspace']??null)!==$revision||($signed['send']??null)!==$send)throw new \DomainException('Falscher Formularbezug.');
                try{
                    if($send&&($signed['operation']??'')==='reconcile'){
                        if(!is_int($signed['delivery']??null)||!is_string($_POST['resolution']??null)||!is_string($_POST['reason']??null))throw new \InvalidArgumentException('Klärung prüfen.');
                        $delivery->reconcile($actor,$tenant,$id,$signed['delivery'],$_POST['resolution'],$_POST['reason']);
                        $this->redirect('/system/tenders/overview-send?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),303);
                    }
                    if(($signed['operation']??null)!=='create'||!is_string($signed['expected']??null)||!is_string($signed['request']??null))throw new \DomainException('Ungültige Aktion.');
                    $selected=TenantTenderOverview::ids($_POST['document_ids']??[]);
                    if(!$send){
                        $file=$overview->file($actor,$tenant,$id,$signed['expected'],$selected);
                        header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');
                        header('Content-Disposition: attachment; filename="'.$file['name'].'"');header('Content-Length: '.strlen($file['bytes']));return $file['bytes'];
                    }
                    $selectedRecipients=TenantTenderOverview::ids($_POST['recipient_ids']??[],20);
                    if(!is_string($_POST['subject']??null)||!is_string($_POST['body']??null))throw new \InvalidArgumentException('Nachricht prüfen.');
                    $subject=$_POST['subject'];$body=$_POST['body'];
                    $result=$delivery->send($actor,$tenant,$id,$signed['request'],$signed['expected'],$selectedRecipients,$selected,$subject,$body);
                    $this->redirect('/system/tenders/overview-send?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'result'=>$result]),303);
                }catch(\DomainException|\InvalidArgumentException|PermissionConflict $failure){
                    $error=$failure->getMessage();http_response_code($failure instanceof PermissionConflict?409:422);
                    $report=$overview->capture($actor,$tenant,$id);
                }
            }
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'workspace'=>$revision,'type'=>'tender_overview','send'=>$send,'operation'=>'create','expected'=>TenantTenderOverview::version($report),'request'=>bin2hex(random_bytes(16))],$secret);
            $recipients=$send?$delivery->recipients($actor,$tenant,$id):[];
            $history=$send?$delivery->history($actor,$tenant,$id):[];$ready=!$send||$delivery->ready();$unresolved=$send&&$ready&&$delivery->unresolved($tenant,$id);$resolutionFields=[];
            foreach($history as $attempt)if($attempt['status']==='uncertain'||($attempt['status']==='sending'&&strtotime($attempt['created_at'])<time()-900)){
                $resolutionFields[$attempt['id']]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'workspace'=>$revision,'type'=>'tender_overview','send'=>true,'operation'=>'reconcile','delivery'=>(int)$attempt['id']],$secret);
            }
            return $this->render('tenancy/tender-overview-export',compact('send','id','tenant','report','fields','recipients','selected','selectedRecipients','subject','body','history','resolutionFields','ready','unresolved','error'));
        }catch(\Throwable $error){
            $status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));
            if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());
        }
    }
}
