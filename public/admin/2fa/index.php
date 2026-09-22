<?php
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Totp;
use App\Auth\TwoFactorSessionThrottle;

require __DIR__ . '/../_direct_bootstrap.php';
direct_verify_csrf();

$error = '';
$errorReference = '';

try {
    $uid = $_SESSION['pre_2fa_user_id'] ?? null;
    if (!$uid) {
        direct_clear_two_factor();
        direct_redirect('/system/login/');
    }

    $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int)$uid]);
    $user = $stmt->fetch();
    if (!$user) {
        direct_clear_two_factor();
        direct_redirect('/system/login/');
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (TwoFactorSessionThrottle::isAccountLocked($user)) {
            Audit::log('login.2fa_account_locked', (int)$user['id'], 'users', (string)$user['id']);
            direct_clear_two_factor();
            direct_redirect('/system/login/?two_factor_locked=1');
        }

        $code = preg_replace('/\D+/', '', (string)($_POST['code'] ?? ''));
        $twoFactorEnabled = !empty($user['two_factor_enabled']) && (string)$user['two_factor_enabled'] !== '0';
        $secret = (string)($user['two_factor_secret_encrypted'] ?? '');

        if (!$twoFactorEnabled || ($secret !== '' && Totp::verify($secret, $code))) {
            direct_reset_two_factor_failures((int)$user['id']);
            direct_clear_two_factor();
            Audit::log('login.2fa_success', (int)$user['id']);
            direct_finalize_login($user);
        }

        $failure = direct_record_two_factor_failure();
        $attempts = $failure['session_attempts'];
        Audit::log('login.2fa_failed', (int)$user['id'], 'users', (string)$user['id'], [
            'attempt'=>$attempts,
            'attempt_limit'=>TwoFactorSessionThrottle::ATTEMPT_LIMIT,
            'account_failed_count'=>$failure['account_failed_count'],
            'account_lock_seconds'=>$failure['account_lock_seconds'],
        ]);
        direct_two_factor_failure_delay();
        if (TwoFactorSessionThrottle::isExhausted($attempts) || $failure['account_lock_seconds'] > 0) {
            Audit::log('login.2fa_locked', (int)$user['id'], 'users', (string)$user['id'], [
                'attempt_limit'=>TwoFactorSessionThrottle::ATTEMPT_LIMIT,
                'account_failed_count'=>$failure['account_failed_count'],
                'account_lock_seconds'=>$failure['account_lock_seconds'],
            ]);
            direct_clear_two_factor();
            direct_redirect('/system/login/?two_factor_locked=1');
        }
        $error = '2FA-Code ungültig.';
    }
} catch (\App\Tenancy\TenantLoginDenied $e) {
    http_response_code(403);
    $error = $e->getMessage();
} catch (Throwable $e) {
    error_log('Admin 2FA failed: ' . $e->getMessage());
    http_response_code(500);
    $error = 'Technischer Fehler bei der 2FA-Prüfung.';
    $errorReference = \App\Core\PublicErrorReference::record($e, 'Direct authentication failed');
}

direct_admin_html_start('2FA Prüfung');
echo '<main class="uk-section uk-section-muted uk-flex uk-flex-center uk-flex-middle w-auth-shell">';
echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card">';
direct_auth_brand();
echo '<h2 class="uk-margin-remove-bottom">Zwei-Faktor-Prüfung</h2>';
echo '<p class="w-muted uk-margin-small-top">Benutzer: ' . e((string)($user['username'] ?? '')) . '</p>';
if ($error !== '') echo '<div class="uk-alert-danger" uk-alert>' . e($error) . '</div>';
if ($errorReference !== '') echo '<div class="w-muted">Fehlerreferenz: ' . e($errorReference) . '</div>';
if (empty($user['two_factor_enabled']) || (string)$user['two_factor_enabled'] === '0') {
    echo '<div class="uk-alert-primary" uk-alert>Für diesen Benutzer ist 2FA noch nicht aktiv. Mit „Weiter“ wird der Login abgeschlossen.</div>';
}
echo '<form method="post">' . direct_csrf_field();
echo '<div class="uk-margin"><label>2FA-Code</label><input class="uk-input" name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="6-stelliger Code"></div>';
echo '<button class="uk-button w-primary uk-width-1-1">Weiter</button>';
echo '</form>';
echo '<p class="uk-margin-top"><a href="/system/login/">Zurück zum Login</a></p>';
echo '</div></main>';
direct_admin_html_end();
