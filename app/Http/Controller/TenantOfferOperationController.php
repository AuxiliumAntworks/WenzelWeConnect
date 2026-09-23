<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantCustomerRelation,TenantOfferAccess,TenantOfferApproval,TenantOfferApprovalWorkflow,TenantOfferContentSnapshot,TenantOfferDelivery,PermissionFormContext,PermissionConflict,OfferObjectPermission};

final class TenantOfferOperationController extends AbstractController
{
    public function approval(): string {return $this->handle('approval');}
    public function request(): string {return $this->handle('approval.request');}
    public function approve(): string {return $this->handle('approval.approve');}
    public function reject(): string {return $this->handle('approval.reject');}
    public function mail(): string {return $this->handle('pdf.send');}

    private function handle(string $operation): string
    {
        if(!OfferReadMode::enabled()){
            $legacy=new OfferController();
            match($operation){'approval'=>$legacy->approval(),'approval.request'=>$legacy->approvalRequest(),'approval.approve'=>$legacy->approvalApprove(),'approval.reject'=>$legacy->approvalReject(),default=>$legacy->sendMail()};return '';
        }
        Auth::requireLogin();Auth::requirePermission($operation==='pdf.send'?'offers.mail':'offers.edit');
        header('Cache-Control: no-store');
        try{
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $pdo=Database::pdo();$c=TenantCustomerRelation::context($pdo);$actor=$c['actor'];$tenant=$c['tenant'];
            $id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT)?:0;
            $access=new TenantOfferAccess($pdo);
            $offer=$access->offer($actor,$tenant,$id,$operation==='approval'?'view':$operation);
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $secret=$_SESSION['tenant_permission_form_key'];
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                if(!is_string($_POST['context']??null)||!is_string($_POST['signature']??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $f=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($f['type']??null)!=='offer_operation'||($f['tenant']??null)!==$tenant||($f['subject']??null)!==$id||($f['action']??null)!==$operation)throw new \DomainException('Falscher Formularbezug.');
                if(($f['workspace']??null)!==$c['workspace'])throw new PermissionConflict('Arbeitsmandant gewechselt. Bitte neu öffnen.');
                if(!is_string($f['expected']??null)||!is_string($f['request']??null))throw new \DomainException('Ungültiger Formularstand.');
                if($operation==='pdf.send')$outcome=(new TenantOfferDelivery($pdo,dirname(__DIR__,3)))->send($actor,$tenant,$id,$f['expected'],$f['request'],$_POST);
                else $outcome=(new TenantOfferApprovalWorkflow($pdo,dirname(__DIR__,3)))->execute($actor,$tenant,$id,substr($operation,9),$f['expected'],$f['request'],$_POST);
                $this->redirect('/system/offers/'.($operation==='pdf.send'?'send-mail':'approval').'?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'result'=>$outcome]),303);
            }
            $forms=[];$actions=$operation==='pdf.send'?['pdf.send']:['approval.request','approval.approve','approval.reject'];
            foreach($actions as $action)try{
                $access->offer($actor,$tenant,$id,$action);
                $forms[$action]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'offer_operation','action'=>$action,'workspace'=>$c['workspace'],'request'=>bin2hex(random_bytes(16)),'expected'=>(new TenantOfferContentSnapshot($pdo))->fingerprint($tenant,$id)],$secret);
            }catch(\DomainException){}
            $approvers=[];$rows=[];$deliveries=[];
            if($operation==='approval'){
                $s=$pdo->prepare("SELECT DISTINCT u.id AS user_id,w.id,w.name,w.email AS subline FROM users u JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? AND m.status='active' JOIN wenzel_contacts w ON w.id=u.wenzel_contact_id AND w.is_active=1 JOIN tenant_internal_contacts tc ON tc.contact_id=w.id AND tc.tenant_id=m.tenant_id WHERE u.status='active' ORDER BY w.name,w.id");$s->execute([$tenant]);
                foreach($s->fetchAll(\PDO::FETCH_ASSOC) as $person){$permissions=new OfferObjectPermission($pdo);if($permissions->permits((int)$person['user_id'],$tenant,$id,'action.offers.approval.approve')||$permissions->permits((int)$person['user_id'],$tenant,$id,'action.offers.approval.reject'))$approvers[$person['id']]=array_intersect_key($person,array_flip(['id','name','subline']));}
                $s=$pdo->prepare('SELECT a.status,a.comment,a.decided_at,w.name FROM offer_approvals a LEFT JOIN wenzel_contacts w ON w.id=a.approver_contact_id WHERE a.offer_id=? ORDER BY a.id');$s->execute([$id]);$rows=$s->fetchAll(\PDO::FETCH_ASSOC);
            }else{
                $s=$pdo->prepare('SELECT status,recipient,subject,created_at,completed_at FROM tenant_offer_deliveries WHERE tenant_id=? AND offer_id=? ORDER BY id DESC');$s->execute([$tenant,$id]);$deliveries=$s->fetchAll(\PDO::FETCH_ASSOC);
            }
            return $this->render('tenancy/offer-operation',compact('operation','offer','tenant','id','forms','approvers','rows','deliveries'));
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(\DomainException $error){http_response_code(403);return \e($error->getMessage());}
        catch(\InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
    }
}
