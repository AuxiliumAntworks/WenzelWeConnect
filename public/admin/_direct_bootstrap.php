<?php
// Direkter Admin-Bootstrap fuer physische /admin/*-Fallbacks.
// Stabilisiert Login/Dashboard unabhaengig vom Frontcontroller und protokolliert Fatal Errors.

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

use App\Core\Env;
use App\Core\ErrorDisplay;
use App\Core\Database;
use App\Core\Audit;
use App\Core\SecurityHeaders;
use App\Admin\Layout;
use App\Auth\Auth;
use App\Auth\PasswordLoginThrottle;
use App\Auth\TwoFactorSessionThrottle;
use App\Services\TrustedNetworkService;

register_shutdown_function(static function (): void {
    $error = error_get_last();
    if (!$error) {
        return;
    }
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
    if (!in_array((int)$error['type'], $fatalTypes, true)) {
        return;
    }
    error_log('Admin fatal error: ' . ($error['message'] ?? 'Unbekannter Fehler') . ' in ' . ($error['file'] ?? '') . ':' . ($error['line'] ?? ''));
    while (ob_get_level() > 0) { @ob_end_clean(); }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);
    }
    $errorPages = [
        dirname(__DIR__, 3) . '/_error/500.html',
        dirname(__DIR__, 3) . '/_error/internal_server_error.html',
        dirname(__DIR__, 2) . '/_error/500.html',
        dirname(__DIR__, 3) . '/error_docs/500.html',
        dirname(__DIR__, 3) . '/error_docs/internal_server_error.html',
        dirname(__DIR__, 2) . '/error_docs/500.html',
        dirname(__DIR__) . '/errors/500.html',
    ];
    foreach ($errorPages as $errorPage) {
        if (is_file($errorPage)) {
            readfile($errorPage);
            return;
        }
    }
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fehler 500</title></head><body><h1>Fehler 500</h1><p>Diese Seite konnte nicht geladen werden.</p></body></html>';
});

$projectRoot = realpath(__DIR__ . '/../..');
if (!$projectRoot) {
    http_response_code(500);
    exit('Projektpfad konnte nicht ermittelt werden. Erwartet: public/admin/../..');
}

require_once $projectRoot . '/app/bootstrap.php';
Env::load($projectRoot . '/.env');
ErrorDisplay::configureFromEnvironment();
SecurityHeaders::send();

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function direct_csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['_csrf'];
}

function direct_csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(direct_csrf_token()) . '">';
}

function direct_verify_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    // Fetch()-basierte JSON-Endpunkte (z.B. WebAuthn) senden keinen klassischen
    // Form-Body, daher bleibt $_POST leer. Fallback zuerst auf den
    // X-CSRF-Token-Header, dann auf ein "csrf"-Feld im JSON-Body selbst
    // (falls ein Proxy/CDN benutzerdefinierte Header filtert).
    $token = (string)($_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($token === '' && str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        $jsonBody = json_decode((string)file_get_contents('php://input'), true);
        $token = (string)(is_array($jsonBody) ? ($jsonBody['csrf'] ?? '') : '');
    }
    if (!hash_equals((string)($_SESSION['_csrf'] ?? ''), $token)) {
        http_response_code(419);
        exit('CSRF-Prüfung fehlgeschlagen.');
    }
}

function direct_redirect(string $path): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if (!headers_sent()) {
        header('Location: ' . $path, true, 302);
        exit;
    }
    echo '<script>location.href=' . json_encode($path) . ';</script>';
    echo '<p><a href="' . e($path) . '">Weiter</a></p>';
    exit;
}

function direct_admin_html_start(string $title = 'Wenzel Admin'): void
{
    Layout::htmlStart($title);
}

function direct_asset_url(string $key, string $fallback = '/asset/public-logo'): string
{
    return Layout::assetUrl($key, $fallback);
}

function direct_admin_nav(?array $user = null): void
{
    Layout::nav($user);
}

function direct_auth_brand(): void
{
    Layout::authBrand();
}

/**
 * Gemeinsamer Passwort-Login fuer beide physischen Loginrouten.
 * Fehlertexte bleiben absichtlich identisch, damit keine Konten ermittelt werden können.
 */
function direct_password_login_user(string $login, string $password): ?array
{
    $pdo = Database::pdo();
    $clientIp = TrustedNetworkService::resolveClientIp($_SERVER);
    $networkKey = PasswordLoginThrottle::networkKey($clientIp);
    $stmt = $pdo->prepare('SELECT id,status FROM users WHERE username=:username OR email=:email LIMIT 1');
    $stmt->execute([':username'=>trim($login), ':email'=>trim($login)]);
    $candidate = $stmt->fetch() ?: null;
    $dummyHash = '$2y$12$cR3F5wVhaMhFwa478ZCBQe79JFzTnYaPdPQ2tJkH3sjB19KqmQigi';

    if (!$candidate || (string)($candidate['status'] ?? '') !== 'active') {
        password_verify($password, $dummyHash);
        direct_password_login_failure_delay();
        return null;
    }

    $state = null;
    $user = null;
    $pdo->beginTransaction();
    try {
        $lockedUser = $pdo->prepare('SELECT * FROM users WHERE id=:id LIMIT 1 FOR UPDATE');
        $lockedUser->execute([':id'=>(int)$candidate['id']]);
        $user = $lockedUser->fetch() ?: null;
        if (!$user || (string)($user['status'] ?? '') !== 'active' || PasswordLoginThrottle::isLocked($user, $networkKey)) {
            $pdo->rollBack();
            password_verify($password, $dummyHash);
            direct_password_login_failure_delay();
            return null;
        }
        if (password_verify($password, (string)$user['password_hash'])) {
            $pdo->commit();
            return $user;
        }

        $state = PasswordLoginThrottle::nextFailureState(
            (int)($user['failed_login_count'] ?? 0),
            null,
            $networkKey,
            ($user['failed_login_network_key'] ?? null) !== null ? (string)$user['failed_login_network_key'] : null
        );
        $update = $pdo->prepare('UPDATE users SET failed_login_count=:failed_count,locked_until=:locked_until,failed_login_network_key=:network_key,updated_at=NOW() WHERE id=:id');
        $update->execute([
            ':failed_count'=>$state['failed_login_count'],
            ':locked_until'=>$state['locked_until'],
            ':network_key'=>$state['failed_login_network_key'],
            ':id'=>(int)$user['id'],
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $exception;
    }

    try {
        Audit::log('login.password_failed', (int)$user['id'], 'users', (string)$user['id'], [
            'failed_login_count'=>$state['failed_login_count'],
            'temporarily_locked'=>$state['lock_seconds'] > 0,
            'lock_seconds'=>$state['lock_seconds'],
            'ip'=>$clientIp ?: null,
        ]);
    } catch (Throwable) {}
    if ($state !== null) {
        direct_password_login_failure_delay();
        return null;
    }
    return null;
}

function direct_password_login_failure_delay(): void
{
    // Ergänzende Bremse pro Request/IP ohne dauerhafte Fremdsperre unbekannter Konten.
    usleep(random_int(180000, 320000));
}

function direct_begin_two_factor(int $userId): void
{
    $_SESSION['pre_2fa_user_id'] = $userId;
    $_SESSION['2fa_attempts'] = 0;
}

function direct_clear_two_factor(): void
{
    unset($_SESSION['pre_2fa_user_id'], $_SESSION['2fa_attempts']);
}

/** @return array{session_attempts:int,account_failed_count:int,account_lock_seconds:int} */
function direct_record_two_factor_failure(): array
{
    $userId = (int)($_SESSION['pre_2fa_user_id'] ?? 0);
    if ($userId <= 0) { throw new RuntimeException('2FA-Sitzung enthält keinen Benutzer.'); }

    $attempts = TwoFactorSessionThrottle::nextAttempt((int)($_SESSION['2fa_attempts'] ?? 0));
    $_SESSION['2fa_attempts'] = $attempts;

    $pdo = Database::pdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT two_factor_failed_count FROM users WHERE id=:id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id'=>$userId]);
        $currentFailures = $stmt->fetchColumn();
        if ($currentFailures === false) { throw new RuntimeException('2FA-Benutzer wurde nicht gefunden.'); }

        $state = TwoFactorSessionThrottle::nextAccountFailureState((int)$currentFailures);
        $update = $pdo->prepare('UPDATE users SET two_factor_failed_count=:failed_count,two_factor_locked_until=:locked_until,updated_at=NOW() WHERE id=:id');
        $update->execute([
            ':failed_count'=>$state['two_factor_failed_count'],
            ':locked_until'=>$state['two_factor_locked_until'],
            ':id'=>$userId,
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $exception;
    }

    return [
        'session_attempts'=>$attempts,
        'account_failed_count'=>$state['two_factor_failed_count'],
        'account_lock_seconds'=>$state['lock_seconds'],
    ];
}

function direct_reset_two_factor_failures(int $userId): void
{
    Database::pdo()->prepare('UPDATE users SET two_factor_failed_count=0,two_factor_locked_until=NULL,updated_at=NOW() WHERE id=:id')
        ->execute([':id'=>$userId]);
}

function direct_two_factor_failure_delay(): void
{
    usleep(random_int(180000, 320000));
}

function direct_admin_html_end(): void
{
    Layout::htmlEnd();
}

/**
 * Schliesst den Login ab: falls fuer den Benutzer Geraete-Authentifizierung
 * erforderlich ist, wird zur WebAuthn-Pruefung umgeleitet statt die Session
 * sofort zu vergeben. Ersetzt den zuvor dreifach duplizierten
 * "Session setzen + Redirect"-Block in login/, login/password/ und 2fa/.
 */
function direct_finalize_login(array $user): void
{
    $userId = (int)$user['id'];
    $deviceRequired = !empty($user['device_pairing_required']) && (string)$user['device_pairing_required'] !== '0';

    if ($deviceRequired) {
        $clientIp = TrustedNetworkService::resolveClientIp($_SERVER);
        if ($clientIp !== '' && TrustedNetworkService::isTrusted($clientIp)) {
            direct_clear_two_factor();
            unset($_SESSION['pre_device_user_id']);
            $_SESSION['device_trusted_network_ip'] = $clientIp;
            try {
                Audit::log('login.device_trusted_network_bypass', $userId, 'users', (string)$userId, ['ip' => $clientIp]);
            } catch (Throwable) {
                // Der Login darf nicht an der optionalen Audit-Protokollierung scheitern.
            }
            direct_grant_session($user);
            return;
        }

        $stmt = Database::pdo()->prepare('SELECT 1 FROM user_webauthn_credentials WHERE user_id=:uid AND revoked_at IS NULL LIMIT 1');
        $stmt->execute([':uid' => $userId]);
        $hasCredential = (bool)$stmt->fetchColumn();

        if (!$hasCredential) {
            direct_clear_two_factor();
            Audit::log('login.device_required_blocked', $userId);
            direct_redirect('/admin/login/?device_error=' . rawurlencode('Für dieses Konto ist eine Geräte-Registrierung erforderlich. Bitte einen Administrator um einen Registrierungslink bitten.'));
        }

        direct_clear_two_factor();
        $_SESSION['pre_device_user_id'] = $userId;
        direct_redirect('/admin/device-verify/');
    }

    direct_grant_session($user);
}

/**
 * Vergibt die finale, authentifizierte Session. Wird sowohl direkt (kein
 * Geraet erforderlich) als auch nach erfolgreicher WebAuthn-Pruefung genutzt.
 * $redirect=false wird von JSON/fetch-Endpunkten genutzt, die die
 * Weiterleitung selbst im Response-Body kommunizieren (ein serverseitiger
 * 302 wuerde von fetch() transparent gefolgt und liefert dann HTML statt JSON).
 * $deviceCredentialId wird von Auth::check() bei jedem Seitenaufruf erneut
 * geprueft - wird das Geraet spaeter widerrufen, wird die laufende Session
 * dadurch sofort ungueltig (siehe app/Auth/Auth.php).
 */
function direct_grant_session(array $user, bool $redirect = true, ?int $deviceCredentialId = null): string
{
    $userId = (int)$user['id'];
    unset(
        $_SESSION['pre_2fa_user_id'],
        $_SESSION['2fa_attempts'],
        $_SESSION['pre_device_user_id'],
        $_SESSION['browser_test_access_id'],
        $_SESSION['browser_test_access_bound_ip'],
        $_SESSION['browser_test_access_session_expires_at']
    );
    if ($deviceCredentialId !== null) {
        $_SESSION['device_credential_id'] = $deviceCredentialId;
    } else {
        unset($_SESSION['device_credential_id']);
    }
    $_SESSION['user_id'] = $userId;
    $_SESSION['2fa_passed'] = true;

    try {
        Database::pdo()->prepare('UPDATE users SET last_login_at=NOW(), last_login_ip=:ip, failed_login_count=0, locked_until=NULL, failed_login_network_key=NULL, updated_at=NOW() WHERE id=:id')
            ->execute([':ip' => TrustedNetworkService::resolveClientIp($_SERVER) ?: null, ':id' => $userId]);
    } catch (Throwable $ignored) {
        // Login darf nicht an einer optionalen Statistik scheitern.
    }

    Audit::log('login.session_granted', $userId);
    $redirectTarget = Auth::consumeIntendedUrl('/admin/');
    if ($redirect) {
        direct_redirect($redirectTarget);
    }
    return $redirectTarget;
}
