<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\SysadminDeviceAuthenticationPolicy;
use DomainException;
use Throwable;

final class SysadminDevicePolicyController extends AbstractController
{
    public function save(): never
    {
        require_login();
        csrf_check();
        if (!Auth::isSysadmin() || Auth::viewAsRoleId() !== null || Auth::isImpersonating()) {
            http_response_code(403);
            exit('Diese Einstellung darf nur ein Sysadmin ändern.');
        }
        try {
            SysadminDeviceAuthenticationPolicy::save(Database::pdo(), (int)current_user_id(),
                $_POST['sysadmin_device_required'] ?? null, $_POST['sysadmin_device_expected'] ?? null, $_SESSION);
            $_SESSION['sysadmin_device_policy_notice'] = ['success'=>'Sysadmin-Gerätepflicht gespeichert.'];
        } catch (DomainException $error) {
            $_SESSION['sysadmin_device_policy_notice'] = ['error'=>$error->getMessage()];
        } catch (Throwable $error) {
            error_log('Sysadmin device policy save failed: '.$error::class);
            $_SESSION['sysadmin_device_policy_notice'] = ['error'=>'Die Sysadmin-Gerätepflicht konnte nicht gespeichert werden.'];
        }
        $this->redirect('/system/settings/trusted-networks#sysadmin-device-policy');
    }
}
