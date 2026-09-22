<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantCustomerRelation,TenantOfferAccess,TenantOfferWriter,TenantOfferClone,PermissionFormContext,PermissionConflict};
final class TenantOfferCloneController extends AbstractController
{
    public function duplicate(): ?string{return $this->handle('duplicate');}
    public function version(): ?string{return $this->handle('version');}
    private function handle(string $mode): ?string
    {
        if(!OfferReadMode::enabled()){$legacy=new OfferController();if($mode==='duplicate')$legacy->duplicate();else $legacy->createVersion();return null;}
        Auth::requireLogin();Auth::requirePermission('offers.edit');header('Cache-Control: no-store');
        try{
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $pdo=Database::pdo();$c=TenantCustomerRelation::context($pdo);$source=filter_var($_GET['source_id']??0,FILTER_VALIDATE_INT)?:0;
            $access=new TenantOfferAccess($pdo);$access->requireAction($c['actor'],$c['tenant'],'create');
            $offer=$access->sameTenantSource($c['actor'],$c['tenant'],$source,$mode==='duplicate'?'duplicate':'version.create');
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                if(!is_string($_SESSION['tenant_permission_form_key']??null)||strlen($_SESSION['tenant_permission_form_key'])<64)throw new \DomainException('Bitte neu öffnen.');
                if(!is_string($_POST['context']??null)||!is_string($_POST['signature']??null))throw new \DomainException('Bitte neu öffnen.');
                $f=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$c['actor']);
                if(($f['type']??null)!=='offer_clone_'.$mode||($f['subject']??null)!==$source||($f['tenant']??null)!==$c['tenant']||($f['workspace']??null)!==$c['workspace'])throw new PermissionConflict('Formularbezug oder Arbeitsmandant geändert.');
                $id=(new TenantOfferClone($pdo))->create($c['actor'],$c['tenant'],$source,$mode,$f['expected'],$f['request']);
                $this->redirect('/system/offers/edit?id='.$id.'&tenant='.$c['tenant'].'&saved=1');
            }
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $fields=PermissionFormContext::sign(['type'=>'offer_clone_'.$mode,'actor'=>$c['actor'],'tenant'=>$c['tenant'],'subject'=>$source,'workspace'=>$c['workspace'],'expected'=>(new TenantOfferWriter($pdo))->version($c['tenant'],$source),'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            return $this->render('tenancy/offer-clone',compact('offer','mode','fields','c'));
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(\DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(\RuntimeException $e){if($e->getCode()!==403)throw $e;http_response_code(403);return \e($e->getMessage());}
    }
}
