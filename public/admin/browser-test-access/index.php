<?php
declare(strict_types=1);

use App\Core\Audit;
use App\Core\Database;
use App\Services\BrowserTestAccessService;
use App\Services\TrustedNetworkService;

require __DIR__ . '/../_direct_bootstrap.php';
direct_verify_csrf();

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $clientIp = TrustedNetworkService::resolveClientIp($_SERVER);
    try {
        $access = BrowserTestAccessService::consume(
            trim((string)($_POST['token'] ?? '')),
            $clientIp,
            (string)($_SERVER['HTTP_USER_AGENT'] ?? '')
        );
    } catch (\App\Tenancy\TenantLoginDenied $e) {
        http_response_code(403);
        $error = $e->getMessage();
        $access = null;
    }
    if ($access !== null) {
        $user = $access['user'];
        $userId = (int)$user['id'];
        @session_regenerate_id(true);
        unset(
            $_SESSION['pre_2fa_user_id'],
            $_SESSION['2fa_attempts'],
            $_SESSION['pre_device_user_id'],
            $_SESSION['device_credential_id'],
            $_SESSION['device_trusted_network_ip']
        );
        $_SESSION['user_id'] = $userId;
        $_SESSION['2fa_passed'] = true;
        $_SESSION['browser_test_access_id'] = (int)$access['token_id'];
        $_SESSION['browser_test_access_bound_ip'] = $clientIp;
        $_SESSION['browser_test_access_session_expires_at'] = time() + BrowserTestAccessService::SESSION_TTL_SECONDS;
        try {
            Database::pdo()->prepare('UPDATE users SET last_login_at=NOW(), last_login_ip=:ip, failed_login_count=0, updated_at=NOW() WHERE id=:id')
                ->execute([':ip' => $clientIp, ':id' => $userId]);
        } catch (Throwable) {
            // Der Testzugang darf nicht an optionalen Login-Statistiken scheitern.
        }
        Audit::log('login.browser_test_access_success', $userId, 'browser_test_access_tokens', (string)$access['token_id'], [
            'bound_ip' => $clientIp,
            'session_expires_at' => date('Y-m-d H:i:s', (int)$_SESSION['browser_test_access_session_expires_at']),
        ]);
        direct_redirect('/system/');
    }
    Audit::log('login.browser_test_access_failed', null, null, null, ['ip' => $clientIp, 'reason' => $error !== '' ? 'tenant_admission_denied' : 'invalid_expired_used_or_ip_mismatch']);
    if ($error === '') $error = 'Der Testlink ist ungültig, abgelaufen, bereits verwendet oder für eine andere IP-Adresse ausgestellt.';
}

direct_admin_html_start('Sicherer Browser-Testzugang');
echo '<main class="uk-section uk-section-muted uk-flex uk-flex-center uk-flex-middle w-auth-shell w-auth-shell-image" style="background-image:linear-gradient(rgba(17,20,41,.46),rgba(17,20,41,.38)),url(/asset/login-background);background-size:cover;background-position:center;background-repeat:no-repeat;">';
echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card">';
direct_auth_brand();
echo '<h2 class="uk-margin-remove-bottom">Browser-Testzugang</h2>';
echo '<p class="w-muted uk-margin-small-top">Einmaliger, IP-gebundener Zugang für den eingebetteten Entwicklungsbrowser.</p>';
if ($error !== '') {
    echo '<div class="uk-alert-danger" uk-alert>' . e($error) . '</div>';
}
echo '<div id="browser-test-status" class="uk-alert-primary" uk-alert>Testlink wird sicher geprüft …</div>';
echo '<form id="browser-test-form" method="post" action="/system/browser-test-access/">' . direct_csrf_field() . '<input id="browser-test-token" type="hidden" name="token"></form>';
echo '<p class="uk-margin-top"><a href="/system/login/">Zum normalen Login</a></p>';
echo '<script>(function(){
    var status=document.getElementById("browser-test-status");
    if (' . json_encode(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') . ') {
        var params=new URLSearchParams(window.location.hash.substring(1));
        var token=params.get("token") || "";
        history.replaceState(null,"",window.location.pathname+window.location.search);
        if (/^[A-Za-z0-9_-]{43}$/.test(token)) {
            document.getElementById("browser-test-token").value=token;
            document.getElementById("browser-test-form").submit();
        } else {
            status.className="uk-alert-danger";
            status.textContent="Im Link wurde kein gültiger Zugangsschlüssel gefunden.";
        }
    } else {
        status.hidden=true;
    }
})();</script>';
echo '</div></main>';
direct_admin_html_end();
