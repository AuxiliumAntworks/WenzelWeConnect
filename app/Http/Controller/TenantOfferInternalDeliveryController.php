<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\{Database,Env};
use App\Tenancy\{OfferReadMode,PermissionConflict,PermissionFormContext,TenantCustomerRelation,TenantOfferContentSnapshot,TenantOfferInternalDelivery};

final class TenantOfferInternalDeliveryController extends AbstractController
{
    public function index(): string
    {
        if(!OfferReadMode::enabled()){(new OfferController())->sendInternalMail();return '';}
        Auth::requireLogin();Auth::requirePermission('offers.mail');header('Cache-Control: no-store');
        try{
            $pdo=Database::pdo();$context=TenantCustomerRelation::context($pdo);$actor=$context['actor'];$tenant=$context['tenant'];$id=filter_var($_GET['id']??$_POST['offer_id']??0,FILTER_VALIDATE_INT)?:0;
            $service=new TenantOfferInternalDelivery($pdo,dirname(__DIR__,3));$offer=$service->offer($actor,$tenant,$id);$canWrite=!Auth::isViewAsActive()&&!Auth::isImpersonating();
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                if(!$canWrite)throw new \DomainException('Im Ansichtswechsel gesperrt.');\csrf_check();foreach(['context','signature','subject','body'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Versandformular.');
                $form=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);$recipient=filter_var($_POST['recipient_user_id']??null,FILTER_VALIDATE_INT);
                if(($form['type']??null)!=='offer_internal_delivery'||($form['tenant']??null)!==$tenant||($form['subject']??null)!==$id||($form['workspace']??null)!==$context['workspace']||!is_string($form['expected']??null)||!is_string($form['request']??null)||!$recipient)throw new \DomainException('Falscher Formularbezug.');
                $result=$service->send($actor,$tenant,$id,$recipient,$form['expected'],$form['request'],$_POST['subject'],$_POST['body']);$this->redirect('/system/offers/send-internal-mail?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'result'=>$result]),303);
            }
            $recipients=$service->recipients($actor,$tenant,$id);$deliveries=$service->history($actor,$tenant,$id);$sendForm=$canWrite?PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'offer_internal_delivery','workspace'=>$context['workspace'],'expected'=>(new TenantOfferContentSnapshot($pdo))->fingerprint($tenant,$id),'request'=>bin2hex(random_bytes(16))],$secret):null;$reconcileForms=[];
            if($canWrite&&$service->allowedToReconcile($actor,$tenant,$id))foreach($deliveries as $delivery)if(TenantOfferInternalDelivery::reconcilable($delivery))foreach(['confirmed_sent','confirmed_failed'] as $resolution)$reconcileForms[(int)$delivery['id']][$resolution]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'offer_internal_delivery_reconciliation','delivery'=>(int)$delivery['id'],'resolution'=>$resolution,'workspace'=>$context['workspace'],'request'=>bin2hex(random_bytes(16))],$secret);
            $externalMailBlocked=Env::get('APP_ENV')==='local';return $this->render('tenancy/offer-internal-delivery',compact('tenant','id','offer','recipients','deliveries','sendForm','reconcileForms','externalMailBlocked'));
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(\DomainException $error){http_response_code(403);return \e($error->getMessage());}
        catch(\InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
    }

    public function reconcile(): string
    {
        if(!OfferReadMode::enabled()){http_response_code(404);return '';}
        Auth::requireLogin();Auth::requirePermission('offers.mail');header('Cache-Control: no-store');
        try{
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new \InvalidArgumentException('Ungültige Anfrage.');if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $pdo=Database::pdo();$context=TenantCustomerRelation::context($pdo);$actor=$context['actor'];$tenant=$context['tenant'];$id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT)?:0;\csrf_check();foreach(['context','signature','reconciliation_reason'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Klärungsformular.');
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$form=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key'],$actor);
            if(($form['type']??null)!=='offer_internal_delivery_reconciliation'||($form['tenant']??null)!==$tenant||($form['subject']??null)!==$id||($form['workspace']??null)!==$context['workspace']||!is_int($form['delivery']??null)||!is_string($form['resolution']??null)||!is_string($form['request']??null))throw new \DomainException('Falscher Formularbezug.');
            $result=(new TenantOfferInternalDelivery($pdo,dirname(__DIR__,3)))->reconcile($actor,$tenant,$id,$form['delivery'],$form['resolution'],$_POST['reconciliation_reason'],$form['request']);$this->redirect('/system/offers/send-internal-mail?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'result'=>$result]),303);
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(\DomainException $error){http_response_code(403);return \e($error->getMessage());}
        catch(\InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
    }
}
