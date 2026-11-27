<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,PermissionConflict,PermissionFormContext,TenantCustomerRelation,TenantOfferPublicLink,TenantOfferPublicLinkDelivery};

final class TenantOfferPublicLinkController extends AbstractController
{
    /**
     * Existing link-mail form offers/send-mail in the tenant path (decisions 25.11.2026): the former
     * "Kundenlinks" page is gone; sending creates the secure customer link (V4) for the recipient.
     */
    public function index(): string
    {
        if(!OfferReadMode::enabled()){(new OfferController())->sendLinkMail();return '';}
        if(!TenantOfferPublicLink::enabled()){http_response_code(404);return '';}
        return (new TenantOfferMailController())->mail('link');
    }

    /**
     * Nutzerentscheidung 27.11.2026: button "Kundenlink" on the offer page opens the real customer link and creates
     * it before the first link mail. Signed form reference (actor, tenant, offer, workspace); no other fields.
     */
    public function open(): string
    {
        if(!OfferReadMode::enabled()||!TenantOfferPublicLink::enabled()){http_response_code(404);return '';}
        Auth::requireLogin();Auth::requirePermission('offers.mail');header('Cache-Control: no-store');
        try{
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new \InvalidArgumentException('Ungültige Anfrage.');
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel gesperrt.');
            \csrf_check();
            if(array_diff(array_keys($_POST),['_csrf','context','signature'])!==[]||!is_string($_POST['context']??null)||!is_string($_POST['signature']??null))throw new \InvalidArgumentException('Nicht unterstützte Formularfelder.');
            $pdo=Database::pdo();$context=TenantCustomerRelation::context($pdo);$actor=$context['actor'];$tenant=$context['tenant'];
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$form=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key'],$actor);
            if(($form['type']??null)!=='offer_customer_link_open'||($form['tenant']??null)!==$tenant||($form['workspace']??null)!==$context['workspace']||!is_int($form['subject']??null))throw new \DomainException('Formularbezug ungültig. Bitte neu laden.');
            $link=(new TenantOfferPublicLink($pdo,dirname(__DIR__,3)))->openOrCreate($actor,$tenant,$form['subject']);
            // Same host as the link tenant: relative redirect (CSP form-action 'self'); otherwise show the link.
            $codes=\App\Tenancy\TenantDomain::tenants((string)($_SERVER['HTTP_HOST']??''),\App\Core\Env::get('APP_ENV')==='local',$pdo);
            $s=$pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$s->execute([$tenant]);
            if(in_array((string)$s->fetchColumn(),$codes,true))$this->redirect($link['path'],303);
            return '<p>Kundenlink: <a href="'.\e($link['url']).'" rel="noopener noreferrer">'.\e($link['url']).'</a></p>';
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(\DomainException $error){http_response_code(403);return \e($error->getMessage());}
        catch(\InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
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
