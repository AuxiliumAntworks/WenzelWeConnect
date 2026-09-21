<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\{Database,Env};
use App\Tenancy\{TenantAccess,OfferActionPermissionResolver,TenantOfferReader};
use DomainException;
use InvalidArgumentException;

/** Local read pilot only; legacy offer routes remain outside this boundary. */
final class TenantOfferController extends AbstractController
{
    public function index(string $listPath = '/admin/tenant-offers'): string
    {
        if(Env::get('APP_ENV')!=='local'||Env::get('TENANT_PERMISSION_UI')!=='1'){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Mandantenprüfung ist im Ansichtswechsel gesperrt.';}
        header('Cache-Control: no-store');$user=(int)Auth::user()['id'];$pdo=Database::pdo();
        $tenantId=filter_var($_GET['tenant']??null,FILTER_VALIDATE_INT)?:0;
        try {
            $tenant=(new TenantAccess($pdo))->requireForUser($user,$tenantId);
            if(!(new OfferActionPermissionResolver($pdo))->resolve($user,$tenantId,'action.offers.view')->permissionGranted)throw new DomainException('Kein Angebotsleserecht.');
            $query=$_GET['q']??'';$after=filter_var($_GET['after']??0,FILTER_VALIDATE_INT);
            if(!is_string($query)||$after===false)throw new InvalidArgumentException('Ungültige Suchanfrage.');
            $reader=new TenantOfferReader($pdo);$offer=null;$page=null;
            if(isset($_GET['id'])) {
                $id=filter_var($_GET['id'],FILTER_VALIDATE_INT)?:0;
                $offer=$reader->find($user,$tenantId,$id);
                if(!$offer){http_response_code(404);return 'Angebot nicht gefunden.';}
            } else {$page=$reader->page($user,$tenantId,$query,$after);}
            return $this->render('tenancy/offers',compact('tenant','tenantId','query','offer','page','listPath'));
        } catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
}
