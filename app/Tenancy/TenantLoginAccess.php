<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Additional local-pilot gate, independent of password, MFA and device checks. */
final class TenantLoginAccess
{
    public static function allows(PDO $pdo, int $actor, array $server): bool
    {
        if (!TenantWorkspace::enabled()) { return true; }
        $host=$server['HTTP_HOST']??null;
        if ($actor<=0 || !is_string($host) || $host==='') { return false; }
        // Administration must remain reachable before any operational workspace is ready.
        // This does not activate a workspace or accept unregistered/forged hosts.
        if(\App\Auth\SysadminAccess::allows($pdo,$actor)) {
            return TenantDomain::tenants($host,\App\Core\Env::get('APP_ENV')==='local',$pdo)!==[];
        }
        return (new TenantWorkspace($pdo,$host))->available($actor)!==[];
    }

    public static function guardGrant(PDO $pdo, int $actor, array $server, array &$session): void
    {
        if (self::allows($pdo,$actor,$server)) { return; }
        // Failed login must not retain a previous authenticated account or pending factor.
        foreach (['user_id','2fa_passed','pre_2fa_user_id','pre_device_user_id',
            'device_credential_id','device_trusted_network_ip','browser_test_access_id',
            'browser_test_access_bound_ip','browser_test_access_session_expires_at',
            'tenant_workspace','auth_intended_url'] as $key) { unset($session[$key]); }
        throw new TenantLoginDenied('Für dieses Konto ist auf dieser Domain kein Arbeitsmandant freigegeben.');
    }
}
