<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    $pdo = Database::pdo();
    wenzel_device_pairing_schema_ensure($pdo);
    $token = trim((string)($_GET['token'] ?? ''));
    $tokenHash = $token !== '' ? hash('sha256', $token) : '';
    $invite = null;
    if ($tokenHash !== '') {
        $stmt = $pdo->prepare('SELECT t.*, u.id AS user_id, u.username, u.email, u.name FROM device_pairing_invites t JOIN users u ON u.id=t.user_id WHERE t.token_hash=:hash LIMIT 1');
        $stmt->execute([':hash' => $tokenHash]);
        $invite = $stmt->fetch();
    }
    $validInvite = $invite && empty($invite['used_at']) && empty($invite['revoked_at']) && strtotime((string)$invite['expires_at']) >= time();

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        if (!$validInvite) {
            http_response_code(410);
            echo json_encode(['ok' => false, 'error' => 'Der Registrierungslink ist ungültig, bereits verwendet oder abgelaufen.']);
            exit;
        }
        if (empty($_SESSION['device_pairing_challenge']) || ($_SESSION['device_pairing_token_hash'] ?? '') !== $tokenHash) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.']);
            exit;
        }
        $body = json_decode((string)file_get_contents('php://input'), true);
        $credential = is_array($body['credential'] ?? null) ? $body['credential'] : null;
        if (!$credential) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Keine Anmeldedaten empfangen.']);
            exit;
        }
        try {
            $result = WebAuthn::verifyRegistration($credential, (string)$_SESSION['device_pairing_challenge']);
            $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
            $deviceType = 'unknown';
            if (preg_match('/iPad|Tablet/i', $ua)) { $deviceType = 'tablet'; }
            elseif (preg_match('/iPhone|Android.*Mobile|Mobile/i', $ua)) { $deviceType = 'mobile'; }
            elseif (preg_match('/Macintosh|Windows|Linux/i', $ua)) { $deviceType = 'laptop'; }

            $attachment = (string)($credential['authenticatorAttachment'] ?? '');
            $attachment = in_array($attachment, ['platform', 'cross-platform'], true) ? $attachment : null;
            $transports = is_array($credential['response']['transports'] ?? null) ? array_values(array_filter(array_map('strval', $credential['response']['transports']))) : [];

            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO user_webauthn_credentials (user_id, credential_id, public_key, sign_count, name, device_type, aaguid, authenticator_attachment, transports, user_agent, registered_ip, created_at, updated_at) VALUES (:uid,:cid,:pk,:sc,:name,:dtype,:aaguid,:attachment,:transports,:ua,:ip,NOW(),NOW())')
                ->execute([
                    ':uid' => (int)$invite['user_id'],
                    ':cid' => $result['credentialId'],
                    ':pk' => $result['publicKeyPem'],
                    ':sc' => $result['signCount'],
                    ':name' => (string)($invite['device_label'] ?: ('Gerät vom ' . date('d.m.Y'))),
                    ':dtype' => $deviceType,
                    ':aaguid' => $result['aaguid'],
                    ':attachment' => $attachment,
                    ':transports' => $transports ? json_encode($transports) : null,
                    ':ua' => $ua !== '' ? $ua : null,
                    ':ip' => $_SERVER['REMOTE_ADDR'] ?? null,
                ]);
            $pdo->prepare('UPDATE device_pairing_invites SET used_at=NOW(), updated_at=NOW() WHERE id=:id')
                ->execute([':id' => (int)$invite['id']]);
            $pdo->commit();
            unset($_SESSION['device_pairing_challenge'], $_SESSION['device_pairing_token_hash']);
            Audit::log('device.paired', (int)$invite['user_id'], 'user', (string)$invite['user_id'], ['device_type' => $deviceType]);
            echo json_encode(['ok' => true, 'redirect' => '/admin/login/?device_paired=1']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            Audit::log('device.pairing_failed', null, 'user', (string)($invite['user_id'] ?? ''), ['error' => $e->getMessage()]);
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Registrierung fehlgeschlagen: ' . $e->getMessage()]);
        }
        exit;
    }

    $optionsJson = '';
    if ($validInvite) {
        $existingIds = [];
        $existingStmt = $pdo->prepare('SELECT credential_id FROM user_webauthn_credentials WHERE user_id=:uid AND revoked_at IS NULL');
        $existingStmt->execute([':uid' => (int)$invite['user_id']]);
        foreach ($existingStmt->fetchAll(PDO::FETCH_COLUMN) as $cid) { $existingIds[] = $cid; }

        $challenge = WebAuthn::newChallenge();
        $_SESSION['device_pairing_challenge'] = $challenge;
        $_SESSION['device_pairing_token_hash'] = $tokenHash;
        $options = WebAuthn::buildRegistrationOptions([
            'id' => (int)$invite['user_id'],
            'username' => $invite['username'],
            'email' => $invite['email'],
            'name' => $invite['name'],
        ], $existingIds, $challenge);
        $optionsJson = json_encode($options);
    }

    view_header('Gerät registrieren');
    echo '<main class="uk-section uk-section-muted uk-flex uk-flex-center uk-flex-middle w-auth-shell w-auth-shell-image" style="background-image:linear-gradient(rgba(17,20,41,.46),rgba(17,20,41,.38)),url(/asset/login-background);background-size:cover;background-position:center;background-repeat:no-repeat;min-height:100vh">';
    echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card" style="max-width:520px;width:100%">';
    echo '<div class="w-auth-brand"><img src="/asset/login-logo?v=337" alt="Wenzel" class="w-login-logo" style="'.login_logo_style().'"><div><strong class="w-auth-brand-title">'.e(admin_brand_title()).'</strong><span class="w-auth-brand-subtitle">'.e(login_brand_subtitle()).'</span></div></div>';
    echo '<h2 class="uk-margin-remove-bottom">Gerät registrieren</h2>';
    if (!$validInvite) {
        echo '<div class="uk-alert-danger" uk-alert>Dieser Registrierungslink ist ungültig, bereits verwendet oder abgelaufen. Bitte einen Administrator um einen neuen Link bitten.</div>';
    } else {
        echo '<p class="w-muted uk-margin-small-top">Für: <strong>'.e((string)$invite['name']).'</strong><br>Dieses Gerät wird über Face ID, Fingerabdruck oder Geräte-PIN als vertrauenswürdig registriert.</p>';
        echo '<div id="device-pairing-error" class="uk-alert-danger" uk-alert hidden></div>';
        echo '<button id="device-pairing-start" class="uk-button w-primary uk-width-1-1" type="button">Dieses Gerät jetzt registrieren</button>';
        echo '<script id="device-pairing-options" type="application/json">' . $optionsJson . '</script>';
        echo '<script src="/assets/admin/webauthn.js?v=4"></script>';
        echo '<script>document.getElementById("device-pairing-start").addEventListener("click", function(){ wenzelDevicePairingStart(document.getElementById("device-pairing-options").textContent, window.location.href, '.json_encode(csrf_token()).'); });</script>';
    }
    echo '<div class="uk-text-center uk-margin-top"><a href="/admin/login/">Zum Login</a></div>';
    echo '</div></main>';
    view_footer();
    exit;

};
