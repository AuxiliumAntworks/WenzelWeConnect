<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantAdministrationAvailability;
use App\Tenancy\{TenantRegistry,TenantMembershipAdministration,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;
final class TenantMembershipController extends AbstractController
{
    public function index():string
    {
        if(!TenantAdministrationAvailability::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Mitgliedschaftspflege ist im Ansichtswechsel gesperrt.';}
        $actor=(int)Auth::user()['id'];$pdo=Database::pdo();$service=new TenantMembershipAdministration($pdo);
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        try {
            (new TenantRegistry($pdo))->authorize($actor);
            $tenant=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT);$user=filter_var($_GET['user']??0,FILTER_VALIDATE_INT);
            if($tenant===false||$user===false||$tenant<0||$user<0)throw new InvalidArgumentException('Ungültiger Bezug.');
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                if(array_diff(array_keys($_POST),['_csrf','context','signature','status','roles']))throw new InvalidArgumentException('Nicht unterstützte Felder.');
                foreach(['context','signature','status'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??null)!=='tenant_membership'||($c['scope']??null)!=='registry'||!is_int($c['tenant']??null)||!is_int($c['subject']??null)||!is_string($c['expected']??null))throw new DomainException('Falscher Formularbezug.');
                $tenant=$c['tenant'];$user=$c['subject'];$raw=$_POST['roles']??[];
                if(!is_array($raw))throw new InvalidArgumentException('Ungültige Rollen.');
                $roles=[];foreach($raw as $value){if(!is_string($value)||!ctype_digit($value)||($r=filter_var($value,FILTER_VALIDATE_INT))===false||$r<1)throw new InvalidArgumentException('Ungültige Rolle.');$roles[]=$r;}
                $service->save($actor,$tenant,$user,$c['expected'],$_POST['status'],$roles);
                $this->redirect('/system/settings/tenant-memberships?tenant='.$tenant.'&user='.$user.'&saved=1',303);
            }
            $registry=(new TenantRegistry($pdo))->load($actor);
            $panel=$tenant?$service->load($actor,$tenant,$user):null;
            $fields=$panel&&$user?PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>'registry','type'=>'tenant_membership','subject'=>$user,'expected'=>TenantMembershipAdministration::version($panel['state'])],$secret):[];
            return $this->render('tenancy/memberships',compact('registry','panel','tenant','user','actor','fields'));
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
}
