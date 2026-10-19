<?php
declare(strict_types=1);

use App\Core\Database;

require __DIR__ . '/../../_direct_bootstrap.php';
direct_verify_csrf();

$error = '';

try {
    Database::pdo()->query('SELECT 1');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $login = trim((string)($_POST['login'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $user = direct_password_login_user($login, $password);

        if ($user) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_regenerate_id(true);
            }

            direct_finalize_login($user);
        }

        $error = 'Login fehlgeschlagen. Bitte Benutzername/E-Mail und Passwort prüfen.';
    }
} catch (Throwable $e) {
    error_log(sprintf(
        'Admin password login failed: %s in %s:%d',
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));
    http_response_code(500);
    $error = 'Technischer Fehler im Login.';
}

direct_admin_html_start('Admin Login');
echo '<main class="uk-section uk-section-muted uk-flex uk-flex-center uk-flex-middle w-auth-shell w-auth-shell-image" style="background-image:linear-gradient(rgba(17,20,41,.46),rgba(17,20,41,.38)),url(' . e(\App\Services\LoginBranding::assetUrl('login_background_image', '/asset/login-background')) . ');background-size:cover;background-position:center;background-repeat:no-repeat;">';
echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card">';
direct_auth_brand();
echo '<h2 class="uk-margin-remove-bottom">Login mit Benutzername</h2><p class="w-muted uk-margin-small-top">' . e(\App\Services\LoginBranding::subtitle()) . '</p>';
if (!empty($_GET['two_factor_locked'])) {
    echo '<div class="uk-alert-danger" uk-alert>Zu viele ungültige 2FA-Codes. Bitte melden Sie sich erneut mit Ihrem Passwort an.</div>';
}
if (\App\Auth\Auth::peekIntendedUrl(null) === '/system/device-requests/new') {
    echo '<div class="uk-alert-primary" role="status">Antrag gestartet. Melden Sie sich jetzt an, um die Gerätefreigabe zu beantragen.</div>';
}
if ($error !== '') {
    echo '<div class="uk-alert-danger" uk-alert>' . e($error) . '</div>';
}
echo '<form method="post" action="/system/login/password/">' . direct_csrf_field();
echo '<div class="uk-margin"><label>Benutzername oder E-Mail</label><input class="uk-input" name="login" required autofocus autocomplete="username"></div>';
echo '<div class="uk-margin"><label>Passwort</label><input class="uk-input" type="password" name="password" required autocomplete="current-password"></div>';
echo '<button class="uk-button w-primary uk-width-1-1">Einloggen</button>';
echo '</form>';
echo '<hr><div class="w-muted" style="font-size:12px">Direkte Passwort-Login-Route v1 · PHP ' . e(PHP_VERSION) . '</div>';
if (\App\Services\DeviceRegistrationRequestService::available(Database::pdo())
    && \App\Services\DeviceRegistrationRequestService::networkAllowed($_SERVER)) {
    echo '<p><a class="uk-button uk-button-default uk-width-1-1" href="/system/login/device-request">Gerätefreigabe beantragen</a></p>';
}
echo '</div></main>';
direct_admin_html_end();
