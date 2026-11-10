<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantOfferStatus,TenantOfferStatusTransition,TenantCustomerRelation,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;
final class TenantOfferStatusController extends AbstractController
{
    public function update():string
    {
        // Preserve the legacy workflow outside the explicitly enabled local tenant pilot.
        if(!OfferReadMode::enabled()){(new OfferController())->statusUpdate();return '';}
        Auth::requireLogin();header('Cache-Control: no-store');
        // Statusformular der bestehenden Angebotsdetailseite (offer_id): vollständiger Statusablauf im Arbeitsmandanten.
        if(array_key_exists('offer_id',$_POST))return $this->updateFromOfferPage();
        if(!TenantOfferStatus::enabled()){http_response_code(403);return 'Mandantenbezogene Statusänderungen sind nicht freigegeben.';}
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Statusänderung ist im Ansichtswechsel gesperrt.';}
        \csrf_check();$actor=(int)Auth::user()['id'];
        try {
            if(array_diff(array_keys($_POST),['_csrf','context','signature','status']))throw new InvalidArgumentException('Nicht unterstützte Formularfelder.');
            foreach(['context','signature','status'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
            $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
            if(($c['type']??null)!=='offer_status'||($c['scope']??null)!=='offers'||!is_int($c['tenant']??null)||!is_int($c['subject']??null)||!is_string($c['expected']??null)||!is_string($c['workspace']??null))throw new DomainException('Falscher Formularbezug.');
            $pdo=Database::pdo();TenantCustomerRelation::context($pdo,$c['tenant'],$c['workspace']);
            (new TenantOfferStatus($pdo))->update($actor,$c['tenant'],$c['subject'],$c['expected'],$_POST['status']);
            $this->redirect('/system/offers/show?tenant='.$c['tenant'].'&id='.$c['subject'].'&status_saved=1',303);
            return '';
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(\RuntimeException $e){if($e->getCode()!==403)throw $e;http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }

    private function updateFromOfferPage():string
    {
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Statusänderung ist im Ansichtswechsel gesperrt.';}
        // Wie bisher: Statuswechsel setzt das Bearbeitungsrecht voraus; zusätzlich Mandanten-/Objekt-/Aktionsrecht im Service.
        Auth::requirePermission('offers.edit');
        \App\Http\OfferModuleAccess::requireReady();
        \csrf_check();
        try {
            if(array_diff(array_keys($_POST),['_csrf','offer_id','status','rejection_reason_id','rejection_note']))throw new InvalidArgumentException('Nicht unterstützte Formularfelder.');
            $rawId=$_POST['offer_id']??null;
            if(!is_string($rawId)||!ctype_digit($rawId)||(int)$rawId<1||(string)(int)$rawId!==$rawId)throw new InvalidArgumentException('Ungültiges Angebotsformular.');
            $pdo=Database::pdo();
            $context=TenantCustomerRelation::context($pdo);
            $tenant=(int)$context['tenant'];$offerId=(int)$rawId;
            $result=(new TenantOfferStatusTransition($pdo,dirname(__DIR__,3)))->update((int)$context['actor'],$tenant,$offerId,$_POST);
            $base='/system/offers/show?tenant='.$tenant.'&id='.$offerId;
            if($result['error']==='rejection_reason')$target=$base.'&status_error=rejection_reason#offer-rejection-modal';
            elseif($result['error']!=='')$target=$base.'&status_error=1';
            else $target=$base.'&status_saved=1'.($result['archive_error']!==''?'&pdf_archive_error=1':($result['archived']?'&pdf_archived=1':''));
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){
            if(!isset($offerId,$tenant)){http_response_code(422);return \e($e->getMessage());}
            $target='/system/offers/show?tenant='.$tenant.'&id='.$offerId.'&status_error=1';
        }
        $this->redirect($target,303);
        return '';
    }
}
