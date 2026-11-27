<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantCustomerRelation,TenantOfferLinkRecipientInvalid,TenantOfferMailPageData,TenantOfferMailSubmission,PermissionConflict};

/** Existing customer PDF/link mail form (offers/send-mail) in the tenant offer path. */
final class TenantOfferMailController extends AbstractController
{
    public function mail(string $mode='pdf'): string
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
            $fieldErrors=[];
            if($method==='POST'){
                try{
                    $url=(new TenantOfferMailSubmission($pdo,dirname(__DIR__,3)))->submit($actor,$tenant,$id,$context['workspace'],$secret,$_POST,$mode);
                    $this->redirect($url,303);
                }catch(TenantOfferLinkRecipientInvalid $error){
                    // Stay on the form with the entered values; the field is marked (global form rule).
                    http_response_code(422);$fieldErrors[TenantOfferLinkRecipientInvalid::FIELD]=$error->getMessage();
                }
            }
            $page=(new TenantOfferMailPageData($pdo))->data($actor,$tenant,$id,$context['workspace'],$secret,$fieldErrors?$_POST:[],$mode);
            if($page['error']!=='')return $this->render('offers/mail-unavailable',$page);
            if($fieldErrors){
                $posted=static fn(string $key,string $default):string=>is_string($_POST[$key]??null)?$_POST[$key]:$default;
                $page=['toDefault'=>$posted('to_email',$page['toDefault']),'ccDefault'=>$posted('cc_email',$page['ccDefault']),'bccDefault'=>$posted('bcc_email',''),
                    'replyToDefault'=>$posted('reply_to_email',$page['replyToDefault']),'subjectDefault'=>$posted('subject',$page['subjectDefault']),
                    'bodyDefault'=>$posted('body',$page['bodyDefault']),'fieldErrors'=>$fieldErrors]+$page;
            }
            $_SESSION['tenant_permission_form_key']=$secret;
            return $this->render('offers/send-mail',$page);
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(\DomainException $error){http_response_code(403);return \e($error->getMessage());}
        catch(\InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
    }
}
