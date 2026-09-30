<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderApprovalReadiness};
final class TenantTenderApprovalCheckController extends AbstractController
{
    public function index(): string
    {
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            ['actor'=>$actor,'tenant'=>$tenant]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige Ausschreibung.');
            $result=(new TenantTenderApprovalReadiness(Database::pdo(),dirname(__DIR__,3)))->inspect($actor,$tenant,$id);
            return $this->render('tenancy/tender-approval-check',compact('tenant','id','result'));
        }catch(\Throwable $error){
            $status=$error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0));
            if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());
        }
    }
}
