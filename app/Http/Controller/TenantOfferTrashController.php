<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantOfferTrash,TenantAccess,TenantWorkspace,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;
final class TenantOfferTrashController extends AbstractController
{
    private function gate():bool
    {
        Auth::requireLogin();header('Cache-Control: no-store');
        if(!TenantOfferTrash::enabled()||Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return false;}return true;
    }
    public function index():string
    {
        if(!OfferReadMode::enabled())return (new OfferController())->trash();
        if(!$this->gate())return 'Mandantenbezogener Papierkorb ist nicht freigegeben.';
        try {
            $tenantId=filter_var($_GET['tenant']??null,FILTER_VALIDATE_INT)?:0;$after=filter_var($_GET['after']??0,FILTER_VALIDATE_INT);$query=$_GET['q']??'';
            if($after===false||!is_string($query))throw new InvalidArgumentException('Ungültige Suche.');
            $actor=(int)Auth::user()['id'];$pdo=Database::pdo();$tenant=(new TenantAccess($pdo))->requireForUser($actor,$tenantId);$workspace=new TenantWorkspace($pdo);$workspace->requireCurrent($actor,$tenantId,$_SESSION);$state=$workspace->state($actor,$_SESSION);
            $service=new TenantOfferTrash($pdo);$page=$service->page($actor,$tenantId,$query,$after);$forms=[];
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            foreach($page['rows'] as $row){$expected=$service->context($actor,$tenantId,(int)$row['id'],true);if($expected!==null)$forms[(int)$row['id']]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenantId,'scope'=>'offers','type'=>'offer_trash_restore','subject'=>(int)$row['id'],'expected'=>$expected,'workspace'=>$state['revision']],$_SESSION['tenant_permission_form_key']);}
            return $this->render('tenancy/offer-trash',compact('tenant','tenantId','page','forms','query'));
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
    public function hide():string{return $this->change(false);}
    public function restore():string{return $this->change(true);}
    private function change(bool $restore):string
    {
        if(!OfferReadMode::enabled()){$legacy=new OfferController();if($restore)$legacy->restore();else $legacy->hide();return '';}
        if(!$this->gate())return 'Mandantenbezogener Papierkorb ist nicht freigegeben.';
        \csrf_check();$actor=(int)Auth::user()['id'];
        try {
            if(array_diff(array_keys($_POST),$restore?['_csrf','context','signature']:['_csrf','context','signature','reason']))throw new InvalidArgumentException('Nicht unterstützte Formularfelder.');
            foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
            $reason=$_POST['reason']??'';if(!is_string($reason))throw new InvalidArgumentException('Ungültiger Grund.');
            $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
            if(($c['type']??null)!==($restore?'offer_trash_restore':'offer_trash_hide')||($c['scope']??null)!=='offers'||!is_int($c['tenant']??null)||!is_int($c['subject']??null)||!is_string($c['expected']??null)||!is_string($c['workspace']??null))throw new DomainException('Falscher Formularbezug.');
            $pdo=Database::pdo();$workspace=new TenantWorkspace($pdo);$workspace->requireCurrent($actor,$c['tenant'],$_SESSION);$state=$workspace->state($actor,$_SESSION);
            if(!hash_equals($state['revision'],$c['workspace']))throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
            (new TenantOfferTrash($pdo))->change($actor,$c['tenant'],$c['subject'],$restore,$c['expected'],$reason);
            $this->redirect(($restore?'/admin/offers/trash':'/admin/offers').'?tenant='.$c['tenant'].'&'.($restore?'restored':'hidden').'=1',303);return '';
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
}
