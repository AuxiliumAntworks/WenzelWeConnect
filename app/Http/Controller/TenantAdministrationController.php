<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantAdministrationAvailability;
use App\Tenancy\TenantPermissionPage;
use DomainException;
final class TenantAdministrationController extends AbstractController
{
    public function index(): string
    {
        if(!TenantAdministrationAvailability::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Rechteverwaltung ist im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$service=new TenantPermissionPage(Database::pdo());
        $contexts=$service->contexts($actor);$tenant=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT)?:0;$userId=filter_var($_GET['user']??0,FILTER_VALIDATE_INT)?:0;
        $contexts=array_values(array_filter($contexts,static fn($c)=>$c['scope_code']==='offers'));
        if(!$contexts){http_response_code(403);return 'Keine delegierte Rechteverwaltung vorhanden.';}
        try {
            $panel=$tenant?$service->load($actor,$tenant,'offers'):null;
            if($panel && $userId) {
                $panel['users']=array_values(array_filter($panel['users'],static fn($u)=>(int)$u['id']===$userId));
                if(!$panel['users'])throw new DomainException('Benutzer ist in diesem verwalteten Mandanten nicht verfügbar.');
            }
            return $this->render('tenancy/administration',compact('contexts','panel','tenant','userId'));
        } catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
    }
}
