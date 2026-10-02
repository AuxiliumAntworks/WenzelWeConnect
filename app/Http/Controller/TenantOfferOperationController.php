<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantCustomerRelation,TenantOfferAccess,TenantOfferApproval,TenantOfferApprovalWorkflow,TenantOfferApprovalNotification,TenantOfferContentSnapshot,TenantOfferDelivery,TenantOfferSentLead,TenantOfferSentNotification,PermissionFormContext,PermissionConflict,OfferObjectPermission};

final class TenantOfferOperationController extends AbstractController
{
    public function approval(): string {return $this->handle('approval');}
    public function request(): string {return $this->handle('approval.request');}
    public function approve(): string {return $this->handle('approval.approve');}
    public function reject(): string {return $this->handle('approval.reject');}
    public function mail(): string {return $this->handle('pdf.send');}

    public function reconcile(): string
    {
        if(!OfferReadMode::enabled()){http_response_code(404);return '';}
        Auth::requireLogin();Auth::requirePermission('offers.mail');header('Cache-Control: no-store');
        try{
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new \InvalidArgumentException('Ungültige Anfrage.');
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $pdo=Database::pdo();$c=TenantCustomerRelation::context($pdo);$actor=$c['actor'];$tenant=$c['tenant'];
            $id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT)?:0;\csrf_check();
            foreach(['context','signature','reconciliation_reason'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Klärungsformular.');
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $f=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key'],$actor);
            if(($f['type']??null)!=='offer_delivery_reconciliation'||($f['tenant']??null)!==$tenant||($f['subject']??null)!==$id||($f['workspace']??null)!==$c['workspace']||!is_int($f['delivery']??null)||!is_string($f['resolution']??null)||!is_string($f['request']??null))throw new \DomainException('Falscher Formularbezug.');
            $deliveryService=new TenantOfferDelivery($pdo,dirname(__DIR__,3));$result=$deliveryService->reconcile($actor,$tenant,$id,$f['delivery'],$f['resolution'],$_POST['reconciliation_reason'],$f['request']);
            $this->redirect('/system/offers/send-mail?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'result'=>$result,'follow_up'=>$deliveryService->followUpStatus()]),303);
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(\DomainException $error){http_response_code(403);return \e($error->getMessage());}
        catch(\InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
    }

    private function handle(string $operation): string
    {
        if(!OfferReadMode::enabled()){
            $legacy=new OfferController();
            match($operation){'approval'=>$legacy->approval(),'approval.request'=>$legacy->approvalRequest(),'approval.approve'=>$legacy->approvalApprove(),'approval.reject'=>$legacy->approvalReject(),default=>$legacy->sendMail()};return '';
        }
        Auth::requireLogin();
        // The tenant read service enforces view + approval.view; reading needs no edit grant.
        if($operation!=='approval')Auth::requirePermission($operation==='pdf.send'?'offers.mail':'offers.edit');
        header('Cache-Control: no-store');
        try{
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $pdo=Database::pdo();$c=TenantCustomerRelation::context($pdo);$actor=$c['actor'];$tenant=$c['tenant'];
            $id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT)?:0;
            $access=new TenantOfferAccess($pdo);
            $approvalRead = $operation === 'approval'
                ? (new \App\Tenancy\TenantOfferApprovalReadService($pdo))->data($actor,$tenant,$id)
                : null;
            $offer=$approvalRead !== null ? $approvalRead['offer'] : $access->offer($actor,$tenant,$id,$operation);
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $secret=$_SESSION['tenant_permission_form_key'];
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                if(!is_string($_POST['context']??null)||!is_string($_POST['signature']??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $f=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($f['type']??null)!=='offer_operation'||($f['tenant']??null)!==$tenant||($f['subject']??null)!==$id||($f['action']??null)!==$operation)throw new \DomainException('Falscher Formularbezug.');
                if(($f['workspace']??null)!==$c['workspace'])throw new PermissionConflict('Arbeitsmandant gewechselt. Bitte neu öffnen.');
                if(!is_string($f['expected']??null)||!is_string($f['request']??null))throw new \DomainException('Ungültiger Formularstand.');
                $notification='none';$followUp='none';
                if($operation==='pdf.send'){$deliveryService=new TenantOfferDelivery($pdo,dirname(__DIR__,3));$outcome=$deliveryService->send($actor,$tenant,$id,$f['expected'],$f['request'],$_POST);$followUp=$deliveryService->followUpStatus();}
                else{$workflow=new TenantOfferApprovalWorkflow($pdo,dirname(__DIR__,3));$outcome=$workflow->execute($actor,$tenant,$id,substr($operation,9),$f['expected'],$f['request'],$_POST);$notification=$workflow->notificationStatus();}
                $query=['id'=>$id,'tenant'=>$tenant,'result'=>$outcome];if($operation==='pdf.send')$query['follow_up']=$followUp;else $query['notification']=$notification;
                $this->redirect('/system/offers/'.($operation==='pdf.send'?'send-mail':'approval').'?'.http_build_query($query),303);
            }
            $forms=[];$actions=$operation==='pdf.send'?['pdf.send']:['approval.request','approval.approve','approval.reject'];
            foreach($actions as $action)try{
                $access->offer($actor,$tenant,$id,$action);
                $forms[$action]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'offer_operation','action'=>$action,'workspace'=>$c['workspace'],'request'=>bin2hex(random_bytes(16)),'expected'=>(new TenantOfferContentSnapshot($pdo))->fingerprint($tenant,$id)],$secret);
            }catch(\DomainException){}
            $approvers=[];$rows=[];$deliveries=[];$reconcileForms=[];$approvalNotifications=[];$sentNotifications=[];$sentLeadEvents=[];
            if($operation==='approval'){
                foreach((new \App\Tenancy\TenantOfferApprovalContacts($pdo))->forOffer($actor,$tenant,$id) as $person){
                    $approvers[(int)$person['id']]=['id'=>$person['id'],'name'=>$person['name'],'subline'=>$person['email']];
                }
                // Keep the existing operation view's historical row order.
                $ordered=$approvalRead['approvalRows'];usort($ordered,static fn(array $a,array $b):int=>(int)$a['id']<=>(int)$b['id']);
                $rows=array_map(static fn(array $row):array => ['status'=>$row['status'],'comment'=>$row['comment'],'decided_at'=>$row['decided_at'],'name'=>$row['approver_name']],$ordered);
                $approvalNotifications=(new TenantOfferApprovalNotification($pdo))->history($tenant,$id);
            }else{
                $deliveryService=new TenantOfferDelivery($pdo,dirname(__DIR__,3));$deliveries=$deliveryService->history($actor,$tenant,$id);
                $sentNotifications=(new TenantOfferSentNotification($pdo))->history($tenant,$id);$sentLeadEvents=(new TenantOfferSentLead($pdo))->history($tenant,$id);
                if($deliveryService->allowedToReconcile($actor,$tenant,$id))foreach($deliveries as $delivery)if(TenantOfferDelivery::reconcilable($delivery))foreach(['confirmed_sent','confirmed_failed'] as $resolution)$reconcileForms[(int)$delivery['id']][$resolution]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'offer_delivery_reconciliation','delivery'=>(int)$delivery['id'],'resolution'=>$resolution,'workspace'=>$c['workspace'],'request'=>bin2hex(random_bytes(16))],$secret);
            }
            $customerSendAllowed=\App\Services\OfferApprovalService::customerSendAllowed($offer,$pdo,$actor);
            return $this->render('tenancy/offer-operation',compact('customerSendAllowed','operation','offer','tenant','id','forms','approvers','rows','deliveries','reconcileForms','approvalNotifications','sentNotifications','sentLeadEvents'));
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(\DomainException $error){http_response_code(403);return \e($error->getMessage());}
        catch(\InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
    }
}
