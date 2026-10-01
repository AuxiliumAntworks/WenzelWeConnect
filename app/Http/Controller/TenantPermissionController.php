<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\TenantAdministrationAvailability;
use App\Tenancy\{AccessLevel,PermissionConflict,PermissionFormContext,TenantPermissionAdministration,TenantPermissionPage};
use DomainException;
use InvalidArgumentException;
final class TenantPermissionController extends AbstractController
{
    public function index(): string
    {
        if (!TenantAdministrationAvailability::enabled()) {
            http_response_code(404);return 'Nicht gefunden.';
        }
        Auth::requireLogin();
        if (Auth::isViewAsActive() || Auth::isImpersonating()) {
            http_response_code(403);return 'Rechteverwaltung ist im Ansichtswechsel gesperrt.';
        }
        header('Cache-Control: no-store');
        $actor=(int)Auth::user()['id'];
        $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
        $secret=$_SESSION['tenant_permission_form_key'];
        $page=new TenantPermissionPage(Database::pdo());
        $contexts=$page->contexts($actor);
        if ($contexts===[]) { http_response_code(403);return 'Keine delegierte Rechteverwaltung vorhanden.'; }
        $tenant=filter_var($_GET['tenant']??0,FILTER_VALIDATE_INT) ?: 0;
        $scope=is_string($_GET['scope']??null)?$_GET['scope']:'';
        $error='';
        try {
            if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                \csrf_check();
                $input=static function(string $key): string {
                    if (!is_string($_POST[$key]??null)) { throw new InvalidArgumentException('Ungültiges Formular.'); }
                    return $_POST[$key];
                };
                $context=PermissionFormContext::verify($input('context'),$input('signature'),$secret,$actor);
                $tenant=$context['tenant'];$scope=$context['scope'];
                $raw=$input('level');
                if (!in_array($raw,['inherit','0','1','2','3'],true)) { throw new InvalidArgumentException('Ungültige Zugriffsstufe.'); }
                $value=$raw==='inherit'?null:AccessLevel::from((int)$raw);
                $expected=$context['expected']===null?null:AccessLevel::from($context['expected']);
                $admin=new TenantPermissionAdministration(Database::pdo());
                if ($context['type']==='approval_requirement') {
                    (new \App\Services\ApprovalRequirementService(Database::pdo()))->saveTenantRole($actor,$tenant,$context['subject'],$scope,$value?->value,$expected?->value);
                }
                elseif ($context['type']==='user_override') { $admin->setUserOverride($actor,$tenant,$scope,$context['subject'],$value,$expected); }
                elseif ($context['type']==='role_default') { $admin->setRoleDefault($actor,$tenant,$scope,$context['subject'],$value,$expected); }
                else { throw new InvalidArgumentException('Ungültige Aktion.'); }
                $this->redirect('/system/tenant-permissions?'.http_build_query(['tenant'=>$tenant,'scope'=>$scope,'saved'=>1]),303);
            }
            $panel=$tenant>0 && $scope!==''?$page->load($actor,$tenant,$scope):null;
        } catch (PermissionConflict $e) {
            http_response_code(409);$error=$e->getMessage();$panel=$page->load($actor,$tenant,$scope);
        } catch (DomainException $e) {
            http_response_code(403);return \e($e->getMessage());
        } catch (InvalidArgumentException $e) {
            http_response_code(422);return \e($e->getMessage());
        }
        $form=static fn(string $type,int $subject,?int $expected): array=>PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>$scope,'type'=>$type,'subject'=>$subject,'expected'=>$expected],$secret);
        return $this->render('tenancy/permissions',compact('contexts','panel','actor','tenant','scope','error','form'));
    }
}
