<?php
declare(strict_types=1);

use App\Core\Database;

require __DIR__ . '/../_direct_bootstrap.php';
direct_verify_csrf();

$error = '';
$errorReference = '';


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

        $user = direct_password_login_user($login, $password);

        if ($user) {
            // Session-Regeneration kann auf manchen Hosts Probleme machen. Daher nur optional versuchen.
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_regenerate_id(true);
            }

            direct_finalize_login($user);
        }

        $error = 'Login fehlgeschlagen. Bitte Benutzername/E-Mail und Passwort prüfen.';
    }
} catch (\App\Tenancy\TenantLoginDenied $e) {
    http_response_code(403);
    $error = $e->getMessage();
} catch (Throwable $e) {
    error_log('Admin login failed: ' . $e->getMessage());
    http_response_code(500);
    $error = 'Technischer Fehler im Login.';
    $errorReference = \App\Core\PublicErrorReference::record($e, 'Direct authentication failed');
}

direct_admin_html_start('Admin Login');
echo '<main class="uk-section uk-section-muted uk-flex uk-flex-center uk-flex-middle w-auth-shell w-auth-shell-image" style="background-image:linear-gradient(rgba(17,20,41,.46),rgba(17,20,41,.38)),url(' . e(\App\Services\LoginBranding::assetUrl('login_background_image', '/asset/login-background')) . ');background-size:cover;background-position:center;background-repeat:no-repeat;">';
echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card">';
direct_auth_brand();
echo '<h2 class="uk-margin-remove-bottom">Backend Login</h2><p class="w-muted uk-margin-small-top">' . e(\App\Services\LoginBranding::subtitle()) . '</p>';
if (!empty($_GET['oauth_error'])) {
    echo '<div class="uk-alert-danger" uk-alert>' . e((string)$_GET['oauth_error']) . '</div>';
}
if (!empty($_GET['device_error'])) {
    echo '<div class="uk-alert-danger" uk-alert>' . e((string)$_GET['device_error']) . '</div>';
}
if (!empty($_GET['two_factor_locked'])) {
    echo '<div class="uk-alert-danger" uk-alert>Zu viele ungültige 2FA-Codes. Bitte melden Sie sich erneut mit Ihrem Passwort an.</div>';
}
if (!empty($_GET['device_paired'])) {
    echo '<div class="uk-alert-success" uk-alert>Gerät wurde erfolgreich registriert. Sie können sich jetzt anmelden.</div>';
}
if (\App\Auth\Auth::peekIntendedUrl(null) === '/system/device-requests/new') {
    echo '<div class="uk-alert-primary" role="status">Antrag gestartet. Melden Sie sich jetzt an, um die Gerätefreigabe zu beantragen.</div>';
}
if ($error !== '') {
    echo '<div class="uk-alert-danger" uk-alert>' . e($error) . '</div>';
}
if ($errorReference !== '') {
    echo '<div class="w-muted">Fehlerreferenz: ' . e($errorReference) . '</div>';
}
if (direct_offer_setting_value('auth_m365_enabled','0') === '1') {
    echo '<p><a class="uk-button uk-button-default uk-width-1-1" href="/system/login/microsoft/start">Mit Microsoft 365 anmelden</a></p>';
} else {
    echo '<form method="post" action="/system/login/">' . direct_csrf_field();
    echo '<div class="uk-margin"><label>Benutzername oder E-Mail</label><input class="uk-input" name="login" value="' . e(\App\Auth\AccountLinkService::sessionLoginHint($_SESSION)) . '" required autofocus autocomplete="username"></div>';
    echo '<div class="uk-margin"><label>Passwort</label><input class="uk-input" type="password" name="password" required autocomplete="current-password"></div>';
    echo '<button class="uk-button w-primary uk-width-1-1">Einloggen</button>';
    echo '</form>';
}

if (\App\Services\DeviceRegistrationRequestService::available(Database::pdo())
    && \App\Services\DeviceRegistrationRequestService::networkAllowed($_SERVER)) {
    echo '<p><a class="uk-button uk-button-default uk-width-1-1" href="/system/login/device-request">Gerätefreigabe beantragen</a></p>';
}
echo '</div></main>';
direct_admin_html_end();
