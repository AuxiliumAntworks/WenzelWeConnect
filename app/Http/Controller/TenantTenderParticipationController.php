<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderParticipation,PermissionFormContext,PermissionConflict};

final class TenantTenderParticipationController extends AbstractController
{
    public function change(): string
    {
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.edit');
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('In dieser Ansicht ist keine Änderung erlaubt.');
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new \DomainException('Ungültiger Aufruf.');
            \csrf_check();
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige Ausschreibung.');
            foreach(['context','signature','reason'] as $field)if(!is_string($_POST[$field]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
            $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
            if(($signed['type']??null)!=='tender_participation'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||!is_string($signed['expected']??null)||!is_string($signed['request']??null)||!in_array($signed['operation']??null,['not_offer','resume'],true)||!is_int($signed['step']??null)||$signed['step']<1||$signed['step']>7)throw new \DomainException('Falscher Formularbezug.');
            if(($signed['workspace']??null)!==$revision)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
            (new TenantTenderParticipation(Database::pdo()))->change($actor,$tenant,$id,$signed['operation'],$signed['expected'],$signed['request'],$_POST['reason']);
            $this->redirect('/system/tenders/show?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'step'=>$signed['operation']==='resume'?1:$signed['step']]),303);
            return '';
        }catch(\Throwable $error){$status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());}
    }
}
