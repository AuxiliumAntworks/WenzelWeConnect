<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\WeMailTenderSource;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderResultMail,PermissionFormContext,PermissionConflict};

final class WeMailTenderResultController extends AbstractController
{
    public function index(): string
    {
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('customers.edit');Auth::requirePermission('tenders.edit');
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel nicht verfügbar.');
            $pdo=Database::pdo();$context=TenantCustomerRelation::tenderContext($pdo);
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace]=$context;
            $service=new TenantTenderResultMail($pdo,dirname(__DIR__,3));
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                if(!is_string($_POST['context']??null)||!is_string($_POST['signature']??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($signed['type']??'')!=='tender_result_mail'||($signed['tenant']??0)!==$tenant||($signed['workspace']??'')!==$workspace)throw new PermissionConflict('Arbeitsmandant oder Formularbezug wurde geändert. Bitte neu auswählen.');
                $group=TenantTenderResultMail::group($signed['group']??'final');
                $id=$service->save($actor,$tenant,$signed['subject'],$signed['expected'],$signed['request'],$signed['source'],$signed['change_key'],$group);
                $this->redirect('/system/tenders/show?'.http_build_query(['id'=>$signed['subject'],'tenant'=>$tenant,'documents_uploaded'=>1]+($group==='original'?['step'=>2]:['tab'=>'documents'])),303);
            }
            if(!is_string($_GET['group']??'final'))throw new \InvalidArgumentException('Ungültige Dokumentgruppe.');
            $group=TenantTenderResultMail::group($_GET['group']??'final');
            $source=[];
            foreach(['connection_id','mailbox_id'] as $key){$source[$key]=filter_var($_GET[$key]??0,FILTER_VALIDATE_INT)?:0;}
            foreach(['message_id','folder_id'] as $key){if(!is_string($_GET[$key]??''))throw new \InvalidArgumentException('Ungültiger Mailbezug.');$source[$key]=$_GET[$key]??'';}
            $q=$_GET['q']??'';if(!is_string($q))throw new \InvalidArgumentException('Ungültige Suche.');
            $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
            if($page===false)throw new \InvalidArgumentException('Ungültige Seite.');
            $number=$_GET['tender_number']??'';
            if(!is_string($number))throw new \InvalidArgumentException('Ungültige Ausschreibungsnummer.');
            $number=trim($number);$tenderId=0;
            if($number!==''){
                if(!preg_match('/^#?\s*([0-9]{1,20})$/D',$number,$match))throw new \InvalidArgumentException('Ausschreibungsnummer: eine positive interne Nummer eingeben, zum Beispiel 135 oder #135.');
                $tenderId=filter_var(ltrim($match[1],'0'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if($tenderId===false)throw new \InvalidArgumentException('Ungültige Ausschreibungsnummer.');
            }
            $customerId=filter_var($_GET['customer_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            if($customerId===false)throw new \InvalidArgumentException('Ungültiges Unternehmen.');
            $choices=$service->choices($actor,$tenant,$q,$page,$group,$customerId,$tenderId);
            $customer=$customerId?(new \App\Tenancy\TenantTenderWorkspace($pdo))->customer($actor,$tenant,$customerId):null;
            $message=WeMailTenderSource::metadata($pdo,$actor,$source);
            foreach($choices['rows'] as &$row){
                if(isset($row['blocked']))continue;
                $row['fields']=PermissionFormContext::sign(['actor'=>$actor,'type'=>'tender_result_mail','group'=>$group,'tenant'=>$tenant,'workspace'=>$workspace,'subject'=>(int)$row['id'],'expected'=>$row['expected'],'source'=>$source,'change_key'=>$message['changeKey'],'request'=>bin2hex(random_bytes(16))],$secret);
            }unset($row);
            $backUrl='/mail?'.http_build_query($source);$error='';
            return $this->render('mail/tender-result',compact('group','tenant','source','message','choices','q','page','backUrl','error','customerId','customer','number'));
        }catch(\Throwable $e){
            $status=$e instanceof PermissionConflict?409:($e instanceof \DomainException?403:($e instanceof \InvalidArgumentException?422:($e->getCode()===403?403:0)));
            if(!$status){
                if(!$e instanceof \RuntimeException)throw $e;
                http_response_code(502);$error='Die Mail konnte nicht vollständig geladen oder zugeordnet werden. Bitte die Nachricht in WeMail erneut öffnen und die Zuordnung wiederholen.';$backUrl='/mail';
                return $this->render('mail/tender-result-error',compact('error','backUrl'));
            }
            http_response_code($status);
            $error=$e->getMessage();$backUrl='/mail';
            return $this->render('mail/tender-result-error',compact('error','backUrl'));
        }
    }
}
