<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Audit;
use App\Auth\WebAuthn;

require __DIR__ . '/../_direct_bootstrap.php';
direct_verify_csrf();

$error = '';
$errorReference = '';

try {
    $uid = $_SESSION['pre_device_user_id'] ?? null;
    if (!$uid) {
        direct_redirect('/system/login/');
    }

    $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int)$uid]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['pre_device_user_id']);
        direct_redirect('/system/login/');
    }

    // Geräte sind je Domain registriert (Migration 531); nur Geräte dieser Domain kommen in Frage.
    $rpId = WebAuthn::relyingPartyId(Database::pdo(), $_SERVER);
    [$rpWhere, $rpParams] = WebAuthn::rpCondition(Database::pdo(), $rpId);
    $credStmt = Database::pdo()->prepare('SELECT * FROM user_webauthn_credentials WHERE user_id=? AND revoked_at IS NULL AND ' . $rpWhere);
    $credStmt->execute(array_merge([(int)$uid], $rpParams));
    $credentials = $credStmt->fetchAll();
    if (!$credentials) {
        unset($_SESSION['pre_device_user_id']);
        Audit::log('login.device_required_blocked', (int)$uid);
        direct_redirect('/system/login/?device_error=' . rawurlencode('Für dieses Konto ist kein Gerät registriert. Bitte einen Administrator um einen Registrierungslink bitten.'));
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        if (empty($_SESSION['device_verify_challenge'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.']);
            exit;
        }
        $body = json_decode((string)file_get_contents('php://input'), true);
        $credential = is_array($body['credential'] ?? null) ? $body['credential'] : null;
        $rawId = (string)($credential['rawId'] ?? '');
        $credentialId = $rawId !== '' ? WebAuthn::base64urlDecode($rawId) : '';

        $matched = null;
        foreach ($credentials as $row) {
            if (hash_equals((string)$row['credential_id'], $credentialId)) {
                $matched = $row;
                break;
            }
        }

        if (!$credential || !$matched) {
            Audit::log('login.device_verify_failed', (int)$uid, 'user', (string)$uid, ['reason' => 'unknown_credential']);
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Dieses Gerät ist für dieses Konto nicht registriert.']);
            exit;
        }

        try {
            $result = WebAuthn::verifyAssertion($credential, (string)$_SESSION['device_verify_challenge'], (string)$matched['public_key'], (int)$matched['sign_count'], $rpId);
            Database::pdo()->prepare('UPDATE user_webauthn_credentials SET sign_count=:sc, last_used_at=NOW(), updated_at=NOW() WHERE id=:id')
                ->execute([':sc' => $result['signCount'], ':id' => (int)$matched['id']]);
            unset($_SESSION['device_verify_challenge']);
            Audit::log('login.device_verify_success', (int)$uid, 'user', (string)$uid, ['credential_id' => (int)$matched['id']]);
            $redirectTarget = direct_grant_session($user, false, (int)$matched['id']);
            echo json_encode(['ok' => true, 'redirect' => $redirectTarget]);
        } catch (\App\Tenancy\TenantLoginDenied $e) {
            http_response_code(403);
            echo json_encode(['ok'=>false,'error'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            Audit::log('login.device_verify_failed', (int)$uid, 'user', (string)$uid, ['error' => $e->getMessage()]);
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Geräte-Bestätigung fehlgeschlagen: ' . $e->getMessage()]);
        }
        exit;
    }

    $allowIds = array_map(static fn(array $row): string => (string)$row['credential_id'], $credentials);
    $challenge = WebAuthn::newChallenge();
    $_SESSION['device_verify_challenge'] = $challenge;
    $optionsJson = json_encode(WebAuthn::buildAuthenticationOptions($allowIds, $challenge, $rpId));
} catch (Throwable $e) {
    error_log('Admin device-verify failed: ' . $e->getMessage());
    http_response_code(500);
    $error = 'Technischer Fehler bei der Geräte-Prüfung.';
    $errorReference = \App\Core\PublicErrorReference::record($e, 'Direct authentication failed');
}

direct_admin_html_start('Geräte-Bestätigung');
echo '<main class="uk-section uk-section-muted uk-flex uk-flex-center uk-flex-middle w-auth-shell">';
echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card">';
direct_auth_brand();
echo '<h2 class="uk-margin-remove-bottom">Gerät bestätigen</h2>';
echo '<p class="w-muted uk-margin-small-top">Benutzer: ' . e((string)($user['username'] ?? '')) . '</p>';
if ($error !== '') echo '<div class="uk-alert-danger" uk-alert>' . e($error) . '</div>';
if ($errorReference !== '') echo '<div class="w-muted">Fehlerreferenz: ' . e($errorReference) . '</div>';
if (empty($error)) {
    echo '<p class="w-muted">Die Geräte-Abfrage (Face ID, Fingerabdruck oder Geräte-PIN) wird automatisch angefragt. Falls sich nichts öffnet oder die Abfrage abgebrochen wurde, erneut versuchen:</p>';
    echo '<div id="device-verify-error" class="uk-alert-danger" uk-alert hidden></div>';
    echo '<button id="device-verify-start" class="uk-button w-primary uk-width-1-1" type="button">Gerät bestätigen</button>';
    echo '<script id="device-verify-options" type="application/json">' . (string)($optionsJson ?? '') . '</script>';
    echo '<script src="/assets/admin/webauthn.js?v=4-system1"></script>';
    echo '<script>
        function wenzelStartDeviceVerify(){ wenzelDeviceVerifyStart(document.getElementById("device-verify-options").textContent, window.location.href, ' . json_encode(direct_csrf_token()) . '); }
        document.getElementById("device-verify-start").addEventListener("click", wenzelStartDeviceVerify);
        wenzelStartDeviceVerify();
    </script>';
}
echo '<p class="uk-margin-top"><a href="/system/login/">Zurück zum Login</a></p>';
echo '</div></main>';
direct_admin_html_end();
