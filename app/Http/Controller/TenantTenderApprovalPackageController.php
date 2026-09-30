<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderApproval,PermissionConflict};
final class TenantTenderApprovalPackageController extends AbstractController
{
    public function download(): string
    {
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            ['actor'=>$actor,'tenant'=>$tenant]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);$round=filter_var($_GET['round']??null,FILTER_VALIDATE_INT);
            if(!$id||$id<1||!$round||$round<1)throw new \InvalidArgumentException('Ausschreibung und Freigaberunde fehlen.');
            $file=(new TenantTenderApproval(Database::pdo(),dirname(__DIR__,3)))->approvedDownload($actor,$tenant,$id,$round);
            header('Content-Type: application/zip');header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: attachment; filename="'.$file['name'].'"');header('Content-Length: '.strlen($file['bytes']));return $file['bytes'];
        }catch(\Throwable $error){
            $status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));
            if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());
        }
    }
}
