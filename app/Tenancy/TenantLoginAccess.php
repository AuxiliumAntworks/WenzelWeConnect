<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Additional local-pilot gate, independent of password, MFA and device checks. */
final class TenantLoginAccess
{
    public static function allows(PDO $pdo, int $actor, array $server): bool
    {
        $host=$server['HTTP_HOST']??null;
        $dedicated = is_string($host) && TenantDomain::dedicatedTenant($host, $pdo) !== null;
        if (!TenantWorkspace::enabled()) { return !$dedicated; }
        if ($actor<=0 || !is_string($host) || $host==='') { return false; }
        // Dedicated hosts require their operational workspace even for a sysadmin.
        // The canonical administration entry remains available before operational release.
        if ($dedicated) { return (new TenantWorkspace($pdo,$host))->available($actor)!==[]; }
        // Administration must remain reachable before any operational workspace is ready.
        // This does not activate a workspace or accept unregistered/forged hosts.
        if(\App\Auth\SysadminAccess::allows($pdo,$actor)) {
            return TenantDomain::tenants($host,\App\Core\Env::get('APP_ENV')==='local',$pdo)!==[];
        }
        return (new TenantWorkspace($pdo,$host))->available($actor)!==[];
    }

    public static function guardGrant(PDO $pdo, int $actor, array $server, array &$session): void
    {
        if (self::allows($pdo,$actor,$server)) {
            // Every new authentication starts at the configured primary tenant.
            // This is a session preference reset, not a membership grant.
            unset($session['tenant_workspace'],$session['tenant_permission_form_key']);
            // Anmeldezeitpunkt für das gemeinsame Abmelden verknüpfter Konten.
            $session[\App\Auth\AccountLinkService::SESSION_AUTH_AT] = microtime(true);
            return;
        }
        // Failed login must not retain a previous authenticated account or pending factor.
        foreach (['user_id','2fa_passed','pre_2fa_user_id','pre_device_user_id',
            'device_credential_id','device_trusted_network_ip','browser_test_access_id',
            'browser_test_access_bound_ip','browser_test_access_session_expires_at',
            'tenant_workspace','auth_intended_url',\App\Auth\AccountLinkService::SESSION_AUTH_AT] as $key) { unset($session[$key]); }
        throw new TenantLoginDenied('Für dieses Konto ist auf dieser Domain kein Arbeitsmandant freigegeben.');
    }
}
