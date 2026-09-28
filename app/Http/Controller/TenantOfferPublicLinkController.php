<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\{Database,Env};
use App\Tenancy\{OfferReadMode,PermissionConflict,PermissionFormContext,TenantCustomerRelation,TenantOfferAccess,TenantOfferContentSnapshot,TenantOfferPublicLink,TenantOfferPublicLinkDelivery};

final class TenantOfferPublicLinkController extends AbstractController
{
    public function index(): string
    {
        if(!OfferReadMode::enabled()){(new OfferController())->sendLinkMail();return '';}
        if(!TenantOfferPublicLink::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('offers.mail');
            $pdo=Database::pdo();['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::context($pdo);
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültiges Angebot.');
            $service=new TenantOfferPublicLink($pdo,dirname(__DIR__,3));$offer=(new TenantOfferAccess($pdo))->offer($actor,$tenant,$id,'link.send');
            $canWrite=!Auth::isViewAsActive()&&!Auth::isImpersonating()&&$service->allowed($actor,$tenant,$id);
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($signed['type']??null)!=='offer_public_link'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||($signed['workspace']??null)!==$revision||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(!$canWrite)throw new \DomainException('Kein Schreibrecht für Kundenlinks dieses Angebots.');
                if(($signed['operation']??null)==='create'&&is_string($signed['expected']??null)){
                    $contact=filter_var($_POST['recipient_contact_id']??null,FILTER_VALIDATE_INT);$days=filter_var($_POST['valid_days']??null,FILTER_VALIDATE_INT);
                    if(!$contact||$contact<1||!$days)throw new \InvalidArgumentException('Empfänger und Laufzeit prüfen.');
                    $created=$service->create($actor,$tenant,$id,$signed['expected'],$signed['request'],$contact,$days);
                    if($created['token']!==null)$_SESSION['tenant_offer_public_link_once']=['actor'=>$actor,'tenant'=>$tenant,'offer'=>$id,'link'=>$created['id'],'token'=>$created['token']];
                    $this->redirect('/system/offers/send-link-mail?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'result'=>'created']),303);
                }
                if(($signed['operation']??null)==='revoke'&&is_int($signed['link']??null)&&is_string($_POST['revoke_reason']??null)){
                    $service->revoke($actor,$tenant,$id,$signed['link'],$_POST['revoke_reason'],$signed['request']);
                    $this->redirect('/system/offers/send-link-mail?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'result'=>'revoked']),303);
                }
                throw new \DomainException('Ungültige Aktion.');
            }
            $createdUrl=null;$deliveryForm=null;$deliveryToken=null;$deliveryRecipient=null;$once=$_SESSION['tenant_offer_public_link_once']??null;unset($_SESSION['tenant_offer_public_link_once']);
            if(is_array($once)&&($once['actor']??null)===$actor&&($once['tenant']??null)===$tenant&&($once['offer']??null)===$id&&is_int($once['link']??null)&&is_string($once['token']??null)){
                $createdUrl=$service->url($tenant,$once['link'],$once['token']);$deliveryToken=$once['token'];
                $deliveryForm=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'offer_public_link_delivery','link'=>$once['link'],'workspace'=>$revision,'expected'=>(new TenantOfferContentSnapshot($pdo))->fingerprint($tenant,$id),'request'=>bin2hex(random_bytes(16))],$secret);
            }
            $links=$service->listing($actor,$tenant,$id);$recipients=[];$forms=[];
            if($deliveryForm)foreach($links as $link)if((int)$link['id']===(int)$once['link']){$deliveryRecipient=(string)$link['recipient_email'];break;}
            if($canWrite&&($offer['approval_status']??'')==='approved'&&in_array((string)$offer['status'],['approved','sent'],true)){
                $recipients=$service->recipients($actor,$tenant,$id);
                $forms['create']=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'offer_public_link','operation'=>'create','workspace'=>$revision,'expected'=>(new TenantOfferContentSnapshot($pdo))->fingerprint($tenant,$id),'request'=>bin2hex(random_bytes(16))],$secret);
                foreach($links as $link)if($link['revoked_at']===null)$forms['revoke'][(int)$link['id']]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'offer_public_link','operation'=>'revoke','link'=>(int)$link['id'],'workspace'=>$revision,'request'=>bin2hex(random_bytes(16))],$secret);
            }
            $deliveryService=new TenantOfferPublicLinkDelivery($pdo,dirname(__DIR__,3));$deliveries=$deliveryService->history($actor,$tenant,$id);$deliveryReconcileForms=[];
            if($deliveryService->allowedToReconcile($actor,$tenant,$id))foreach($deliveries as $delivery)if(TenantOfferPublicLinkDelivery::reconcilable($delivery))foreach(['confirmed_sent','confirmed_failed'] as $resolution)$deliveryReconcileForms[(int)$delivery['id']][$resolution]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'offer_public_link_delivery_reconciliation','delivery'=>(int)$delivery['id'],'resolution'=>$resolution,'workspace'=>$revision,'request'=>bin2hex(random_bytes(16))],$secret);
            $externalMailBlocked=Env::get('APP_ENV')==='local';
            return $this->render('tenancy/offer-public-links',compact('tenant','id','offer','recipients','forms','links','createdUrl','deliveryForm','deliveryToken','deliveryRecipient','deliveries','deliveryReconcileForms','externalMailBlocked'));
        }catch(\Throwable $error){$status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());}
    }

    public function deliver(): string
    {
        return $this->deliveryAction(false);
    }

    public function reconcile(): string
    {
        return $this->deliveryAction(true);
    }

    private function deliveryAction(bool $reconcile): string
    {
        if(!OfferReadMode::enabled()||!TenantOfferPublicLink::enabled()){http_response_code(404);return '';}
        Auth::requireLogin();Auth::requirePermission('offers.mail');header('Cache-Control: no-store');
        try{
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new \InvalidArgumentException('Ungültige Anfrage.');
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $pdo=Database::pdo();$context=TenantCustomerRelation::context($pdo);$actor=$context['actor'];$tenant=$context['tenant'];$id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT)?:0;
            \csrf_check();foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Versandformular.');
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$form=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key'],$actor);
            $service=new TenantOfferPublicLinkDelivery($pdo,dirname(__DIR__,3));
            if($reconcile){
                if(($form['type']??null)!=='offer_public_link_delivery_reconciliation'||($form['tenant']??null)!==$tenant||($form['subject']??null)!==$id||($form['workspace']??null)!==$context['workspace']||!is_int($form['delivery']??null)||!is_string($form['resolution']??null)||!is_string($form['request']??null)||!is_string($_POST['reconciliation_reason']??null))throw new \DomainException('Falscher Formularbezug.');
                $result=$service->reconcile($actor,$tenant,$id,$form['delivery'],$form['resolution'],$_POST['reconciliation_reason'],$form['request']);
            }else{
                if(($form['type']??null)!=='offer_public_link_delivery'||($form['tenant']??null)!==$tenant||($form['subject']??null)!==$id||($form['workspace']??null)!==$context['workspace']||!is_int($form['link']??null)||!is_string($form['expected']??null)||!is_string($form['request']??null))throw new \DomainException('Falscher Formularbezug.');
                foreach(['link_token','subject','body'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Versandformular.');
                $result=$service->send($actor,$tenant,$id,$form['link'],$_POST['link_token'],$form['expected'],$form['request'],$_POST['subject'],$_POST['body']);
            }
            $this->redirect('/system/offers/send-link-mail?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'result'=>'delivery_'.$result]),303);
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(\DomainException $error){http_response_code(403);return \e($error->getMessage());}
        catch(\InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
    }
}
