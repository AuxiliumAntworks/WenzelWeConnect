<?php
declare(strict_types=1);

use App\Core\Database;

require __DIR__ . '/../_direct_bootstrap.php';
direct_verify_csrf();

$error = '';
$debugMessage = '';


function direct_offer_setting_value(string $key, string $default = ''): string {
    try {
        $stmt = Database::pdo()->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:k AND is_active=1 LIMIT 1');
        $stmt->execute([':k'=>$key]);
        $value = $stmt->fetchColumn();
        return $value === false ? $default : (string)$value;
    } catch (Throwable) { return $default; }
}


try {
    Database::pdo()->query('SELECT 1');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $login = trim((string)($_POST['login'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE username = :username OR email = :email LIMIT 1');
        $stmt->execute([':username' => $login, ':email' => $login]);
        $user = $stmt->fetch();

        if ($user && (string)$user['status'] === 'active' && password_verify($password, (string)$user['password_hash'])) {
            // Session-Regeneration kann auf manchen Hosts Probleme machen. Daher nur optional versuchen.
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_regenerate_id(true);
            }

            $twoFactorEnabled = !empty($user['two_factor_enabled']) && (string)$user['two_factor_enabled'] !== '0';

            if ($twoFactorEnabled) {
                $_SESSION['pre_2fa_user_id'] = (int)$user['id'];
                direct_redirect('/admin/2fa/');
            }

            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['2fa_passed'] = true;

            try {
                Database::pdo()->prepare('UPDATE users SET last_login_at=NOW(), last_login_ip=:ip, failed_login_count=0, updated_at=NOW() WHERE id=:id')
                    ->execute([':ip' => $_SERVER['REMOTE_ADDR'] ?? null, ':id' => (int)$user['id']]);
            } catch (Throwable $ignored) {
                // Login darf nicht an einer optionalen Statistik scheitern.
            }

            direct_redirect('/admin/');
        }

        $error = 'Login fehlgeschlagen. Bitte Benutzername/E-Mail und Passwort prüfen.';
    }
} catch (Throwable $e) {
    error_log('Admin login failed: ' . $e->getMessage());
    http_response_code(500);
    $error = 'Technischer Fehler im Login.';
    $debugMessage = $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine();
}

direct_admin_html_start('Admin Login');
echo '<main class="uk-section uk-section-muted uk-flex uk-flex-center uk-flex-middle w-auth-shell w-auth-shell-image" style="background-image:linear-gradient(rgba(17,20,41,.46),rgba(17,20,41,.38)),url(/asset/login-background);background-size:cover;background-position:center;background-repeat:no-repeat;">';
echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card">';
direct_auth_brand();
echo '<h2 class="uk-margin-remove-bottom">Backend Login</h2><p class="w-muted uk-margin-small-top">Wenzel Angebots- und Kalkulationstool</p>';
if (!empty($_GET['oauth_error'])) {
    echo '<div class="uk-alert-danger" uk-alert>' . e((string)$_GET['oauth_error']) . '</div>';
}
if ($error !== '') {
    echo '<div class="uk-alert-danger" uk-alert>' . e($error) . '</div>';
}
if ($debugMessage !== '') {
    echo '<div class="w-debug">' . e($debugMessage) . '</div>';
}
if (direct_offer_setting_value('auth_m365_enabled','0') === '1') {
    echo '<p><a class="uk-button uk-button-default uk-width-1-1" href="/admin/login/microsoft/start">Mit Microsoft 365 anmelden</a></p>';
    echo '<div class="uk-text-center uk-margin-small-top"><a class="w-muted" href="/admin/login/password/" style="text-decoration:underline;text-underline-offset:3px;">Mit Benutzername und Passwort anmelden</a></div>';
} else {
    echo '<form method="post" action="/admin/login/">' . direct_csrf_field();
    echo '<div class="uk-margin"><label>Benutzername oder E-Mail</label><input class="uk-input" name="login" required autofocus autocomplete="username"></div>';
    echo '<div class="uk-margin"><label>Passwort</label><input class="uk-input" type="password" name="password" required autocomplete="current-password"></div>';
    echo '<button class="uk-button w-primary uk-width-1-1">Einloggen</button>';
    echo '</form>';
}
echo '<hr><div class="w-muted" style="font-size:12px">Direkte Login-Route v15 · PHP ' . e(PHP_VERSION) . '</div>';
echo '</div></main>';
direct_admin_html_end();
