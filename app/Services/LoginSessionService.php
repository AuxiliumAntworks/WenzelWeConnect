<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\Audit;
use App\Services\TrustedNetworkService;

final class LoginSessionService
{
    public static function completeMicrosoft(PDO $pdo, array $server, array &$session, array $user, string $email, array $graphUser = []): ?string {
        $userId = (int)$user['id'];
        \App\Tenancy\TenantLoginAccess::guardGrant($pdo,$userId,$server,$session);
        // Eine neue Anmeldung darf keine Freigabe eines vorherigen Kontos erben.
        unset($session['user_id'], $session['2fa_passed'], $session['pre_2fa_user_id'],
            $session['pre_device_user_id'], $session['device_credential_id'],
            $session['device_trusted_network_ip'], $session['browser_test_access_id'],
            $session['browser_test_access_bound_ip'], $session['browser_test_access_session_expires_at']);
        $twoFactorEnabled = !empty($user['two_factor_enabled']) && (string)$user['two_factor_enabled'] !== '0';
        if ($twoFactorEnabled) {
            unset(
                $session['user_id'],
                $session['2fa_passed'],
                $session['pre_device_user_id'],
                $session['device_credential_id'],
                $session['browser_test_access_id'],
                $session['browser_test_access_bound_ip'],
                $session['browser_test_access_session_expires_at']
            );
            $session['pre_2fa_user_id'] = $userId;
            $session['2fa_attempts'] = 0;
            Audit::log('login.microsoft_2fa_required', $userId, 'users', (string)$userId, ['email'=>$email]);
            return '/system/2fa/';
        }

        $deviceRedirect = \App\Services\LoginSessionService::deviceRedirect($pdo, $server, $session, $user);
        if ($deviceRedirect !== null) { return $deviceRedirect; }

        unset(
            $session['pre_2fa_user_id'],
            $session['device_credential_id'],
            $session['browser_test_access_id'],
            $session['browser_test_access_bound_ip'],
            $session['browser_test_access_session_expires_at']
        );
        $session['user_id'] = $userId;
        $session['2fa_passed'] = true;
        Audit::log('login.microsoft_success', $userId, 'users', (string)$userId, ['email'=>$email]);
        return null;
    }

    public static function deviceRedirect(PDO $pdo, array $server, array &$session, array $user): ?string {
        $deviceRequired = !empty($user['device_pairing_required']) && (string)$user['device_pairing_required'] !== '0';
        if (!$deviceRequired) { return null; }
        $clientIp = TrustedNetworkService::resolveClientIp($server);
        if ($clientIp !== '' && TrustedNetworkService::isTrusted($clientIp)) {
            unset($session['pre_device_user_id']);
            $session['device_trusted_network_ip'] = $clientIp;
            try { Audit::log('login.device_trusted_network_bypass', (int)$user['id'], 'users', (string)$user['id'], ['ip'=>$clientIp]); } catch (Throwable) {}
            return null;
        }

        $stmt = $pdo->prepare('SELECT 1 FROM user_webauthn_credentials WHERE user_id=:uid AND revoked_at IS NULL LIMIT 1');
        $stmt->execute([':uid' => (int)$user['id']]);
        if (!$stmt->fetchColumn()) {
            Audit::log('login.device_required_blocked', (int)$user['id']);
            return '/system/login/?device_error=' . rawurlencode('Für dieses Konto ist eine Geräte-Registrierung erforderlich. Bitte einen Administrator um einen Registrierungslink bitten.');
        }

        unset($session['pre_2fa_user_id']);
        $session['pre_device_user_id'] = (int)$user['id'];
        return '/system/device-verify/';
    }
}
