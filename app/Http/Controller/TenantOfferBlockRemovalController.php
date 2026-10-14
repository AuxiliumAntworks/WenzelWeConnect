<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferBlockRemoval,TenantOfferBlockRemovalLink,TenantOfferBlockRemovalRefresh};
use DomainException;
use RuntimeException;
use Throwable;

/** Prepared adapter; activate only with the complete authorized view with both signed action contexts. */
final class TenantOfferBlockRemovalController extends AbstractController
{
    public function remove(): string
    {
        Auth::requireLogin();
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $returnUrl='/system/offers';
        try {
            if(!OfferReadMode::enabled())throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
            if(Auth::isViewAsActive() || Auth::isImpersonating())throw new DomainException('Ansichtswechsel erlaubt keine Angebotsänderung.');
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')throw new DomainException('Ungültiger Entfernen-Aufruf.');
            // Speculative fetches must never trigger the existing click action.
            if(str_contains(strtolower((string)($_SERVER['HTTP_SEC_PURPOSE']??$_SERVER['HTTP_PURPOSE']??'')),'prefetch'))throw new DomainException('Entfernen erfordert einen bewussten Aufruf.');
            \App\Http\OfferModuleAccess::requireReady();
            $pdo=Database::pdo();
            \App\Http\OfferBlockPrerequisites::requireBlocks($pdo);
            \App\Http\OfferBlockPrerequisites::requireEditor($pdo);
            foreach($_GET as $value)if(!is_string($value))throw new DomainException('Ungültiger Entfernen-Link.');
            $actor=(int)(Auth::user()['id']??0);
            // Only wholly unsigned legacy links may refresh. Partial/broken signatures fail below.
            if(!array_key_exists('tenant_context',$_GET) && !array_key_exists('tenant_signature',$_GET)){
                $offer=filter_var($_GET['offer_id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                $block=filter_var($_GET['id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if(!$offer || !$block || (string)$offer!==($_GET['offer_id']??'') || (string)$block!==($_GET['id']??''))throw new DomainException('Ungültiger Entfernen-Link.');
                $context=TenantCustomerRelation::context($pdo);
                $tenant=(int)$context['tenant'];
                (new TenantOfferBlockRemovalRefresh($pdo))->authorize($actor,$tenant,$offer,$block);
                $suffix=($_GET['confirm_sent_block_edit']??'')==='1'?'&confirm_sent_block_edit=1':'';
                $this->redirect('/system/offers/show?tenant='.$tenant.'&id='.$offer.'&remove_link_refreshed=1'.$suffix.'#offer-blocks',303);
            }
            $secret=$_SESSION['tenant_permission_form_key']??'';
            $signed=TenantOfferBlockRemovalLink::verify($_GET,is_string($secret)?$secret:'',$actor);
            $context=TenantCustomerRelation::context($pdo,$signed['tenant'],$signed['workspace']);
            $tenant=(int)$context['tenant'];$offer=$signed['subject'];
            $returnUrl='/system/offers/show?tenant='.$tenant.'&id='.$offer.'#offer-blocks';
            // AuditedPDO captures REQUEST_URI: retain object attribution without storing link signatures.
            $originalUri=$_SERVER['REQUEST_URI']??null;
            $_SERVER['REQUEST_URI']='/system/offers/remove-block?offer_id='.$offer.'&id='.$signed['block'].'&tenant='.$tenant;
            try {
            $result=(new TenantOfferBlockRemoval($pdo))->remove($actor,$tenant,$offer,$signed['expected'],$signed['block'],$_SERVER['REMOTE_ADDR']??null,$_SERVER['HTTP_USER_AGENT']??null);
            }finally{
                if($originalUri===null)unset($_SERVER['REQUEST_URI']);else $_SERVER['REQUEST_URI']=$originalUri;
            }
            if($result['action']==='group_dialog')$this->redirect('/system/offers/service-groups?offer_id='.$offer.'&action=delete&group_id='.$result['group_id'].'&tenant='.$tenant,303);
            $this->redirect('/system/offers/show?tenant='.$tenant.'&id='.$offer.'&saved=1#offer-blocks',303);
        }catch(PermissionConflict $e){http_response_code(409);$error=$e->getMessage();}
        catch(DomainException $e){http_response_code(403);$error=$e->getMessage();}
        catch(RuntimeException $e){
            if($e->getCode()===403){http_response_code(403);$error=$e->getMessage();}
            else{http_response_code(500);$error='Der Baustein konnte nicht entfernt werden. Bitte erneut versuchen.';error_log('Tenant offer block removal failed: '.get_class($e));}
        }catch(Throwable $e){http_response_code(500);$error='Der Baustein konnte nicht entfernt werden. Bitte erneut versuchen.';error_log('Tenant offer block removal failed: '.get_class($e));}
        return $this->render('offers/block-removal-error',compact('returnUrl','error'));
    }
}
