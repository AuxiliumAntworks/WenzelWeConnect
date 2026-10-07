<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantCustomerRelation,TenantOfferMailPageData,TenantOfferMailSubmission,PermissionConflict};

/** Existing customer PDF form in the local tenant pilot. Production mode remains unchanged. */
final class TenantOfferMailController extends AbstractController
{
    public function mail(): string
    {
        if(!OfferReadMode::enabled()){http_response_code(404);return '';}
        Auth::requireLogin();Auth::requirePermission('offers.mail');header('Cache-Control: no-store');
        try{
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $method=$_SERVER['REQUEST_METHOD']??'GET';
            if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');return '';}
            if($method==='POST')\csrf_check();
            $pdo=Database::pdo();$context=TenantCustomerRelation::context($pdo);
            $actor=$context['actor'];$tenant=$context['tenant'];
            $id=filter_var($_GET['id']??$_POST['offer_id']??0,FILTER_VALIDATE_INT);
            if(!$id||$id<1)throw new \InvalidArgumentException('Ungültiger Angebotsbezug.');
            $secret=$_SESSION['tenant_permission_form_key']??bin2hex(random_bytes(32));
            if($method==='POST'){
                $url=(new TenantOfferMailSubmission($pdo,dirname(__DIR__,3)))->submit($actor,$tenant,$id,$context['workspace'],$secret,$_POST);
                $this->redirect($url,303);
            }
            $page=(new TenantOfferMailPageData($pdo))->data($actor,$tenant,$id,$context['workspace'],$secret);
            if($page['error']!=='')return $this->render('offers/mail-unavailable',$page);
            $_SESSION['tenant_permission_form_key']=$secret;
            return $this->render('offers/send-mail',$page);
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(\DomainException $error){http_response_code(403);return \e($error->getMessage());}
        catch(\InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
    }
}
