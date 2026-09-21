<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantOfferStatus,TenantWorkspace,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;
final class TenantOfferStatusController extends AbstractController
{
    public function update():string
    {
        // Preserve the legacy workflow outside the explicitly enabled local tenant pilot.
        if(!OfferReadMode::enabled()){(new OfferController())->statusUpdate();return '';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(!TenantOfferStatus::enabled()){http_response_code(403);return 'Mandantenbezogene Statusänderungen sind nicht freigegeben.';}
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Statusänderung ist im Ansichtswechsel gesperrt.';}
        \csrf_check();$actor=(int)Auth::user()['id'];
        try {
            if(array_diff(array_keys($_POST),['_csrf','context','signature','status']))throw new InvalidArgumentException('Nicht unterstützte Formularfelder.');
            foreach(['context','signature','status'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
            $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
            if(($c['type']??null)!=='offer_status'||($c['scope']??null)!=='offers'||!is_int($c['tenant']??null)||!is_int($c['subject']??null)||!is_string($c['expected']??null)||!is_string($c['workspace']??null))throw new DomainException('Falscher Formularbezug.');
            $pdo=Database::pdo();$workspace=new TenantWorkspace($pdo);$workspace->requireCurrent($actor,$c['tenant'],$_SESSION);$state=$workspace->state($actor,$_SESSION);
            if(!hash_equals($state['revision'],$c['workspace']))throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte Angebot neu öffnen.');
            (new TenantOfferStatus($pdo))->update($actor,$c['tenant'],$c['subject'],$c['expected'],$_POST['status']);
            $this->redirect('/admin/offers/show?tenant='.$c['tenant'].'&id='.$c['subject'].'&status_saved=1',303);
            return '';
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
}
