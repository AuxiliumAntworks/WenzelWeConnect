<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,TenantCustomerRelation,TenantTenderInbox};

final class TenantTenderInboxController extends AbstractController
{
    public function index(): string
    {
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            ['actor'=>$actor,'tenant'=>$tenant]=TenantCustomerRelation::tenderContext(Database::pdo());
            $q=$_GET['q']??'';$state=$_GET['state']??'open';$page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT);
            if(!is_string($q)||!is_string($state)||$page===false)throw new \InvalidArgumentException('Ungültiger Posteingangsfilter.');
            $result=(new TenantTenderInbox(Database::pdo()))->page($actor,$tenant,$q,$state,$page);
            return $this->render('tenancy/tender-inbox',compact('tenant','q','state','page','result'));
        }catch(\Throwable $error){
            $status=$error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0));
            if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());
        }
    }
}
