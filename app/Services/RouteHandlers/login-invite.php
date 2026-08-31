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
    wenzel_user_invitation_schema_ensure($pdo);
    $token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
    $tokenHash = $token !== '' ? hash('sha256', $token) : '';
    $error = '';
    $invite = null;
    $user = null;
    if ($tokenHash !== '') {
        $stmt = $pdo->prepare('SELECT t.*, u.username, u.email, u.name, u.status FROM user_invitation_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=:hash LIMIT 1');
        $stmt->execute([':hash'=>$tokenHash]);
        $invite = $stmt->fetch();
        if ($invite) { $user = $invite; }
    }
    $validInvite = $invite && empty($invite['used_at']) && strtotime((string)$invite['expires_at']) >= time();
    if (!$validInvite) { $error = 'Der Einladungslink ist ungültig, bereits verwendet oder abgelaufen.'; }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $validInvite) {
        $password = (string)($_POST['password'] ?? '');
        $password2 = (string)($_POST['password2'] ?? '');
        if (strlen($password) < 10) {
            $error = 'Bitte ein Passwort mit mindestens 10 Zeichen vergeben.';
        } elseif ($password !== $password2) {
            $error = 'Die Passwort-Wiederholung stimmt nicht überein.';
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE users SET password_hash=:hash, status="active", force_password_change=0, updated_at=NOW() WHERE id=:uid')
                    ->execute([':hash'=>password_hash($password, PASSWORD_DEFAULT), ':uid'=>(int)$invite['user_id']]);
                $pdo->prepare('UPDATE user_invitation_tokens SET used_at=NOW(), updated_at=NOW() WHERE id=:id')
                    ->execute([':id'=>(int)$invite['id']]);
                $pdo->commit();
                Audit::log('user.invitation.accepted', null, 'user', (string)$invite['user_id'], ['email'=>(string)$invite['email']]);
                redirect('/admin/login?invitation_accepted=1');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $error = 'Der Zugang konnte nicht aktiviert werden: '.$e->getMessage();
            }
        }
    }

    view_header('Zugang aktivieren');
    echo '<main class="uk-section uk-section-muted uk-flex uk-flex-center uk-flex-middle w-auth-shell" style="min-height:100vh">';
    echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card" style="max-width:520px;width:100%">';
    echo '<h2 class="uk-margin-remove-bottom">Zugang aktivieren</h2><p class="w-muted uk-margin-small-top">Wenzel Angebots- und Kalkulationstool</p>';
    if ($error !== '') { echo '<div class="uk-alert-danger" uk-alert>'.e($error).'</div>'; }
    if ($validInvite) {
        echo '<p>Benutzer: <strong>'.e((string)$user['name']).'</strong><br><span class="w-muted">'.e((string)$user['email']).'</span></p>';
        echo '<form method="post" action="/admin/login/invite">'.csrf_field().'<input type="hidden" name="token" value="'.e($token).'">';
        echo '<div class="uk-margin"><label>Neues Passwort</label><input class="uk-input" type="password" name="password" required minlength="10" autocomplete="new-password"></div>';
        echo '<div class="uk-margin"><label>Passwort wiederholen</label><input class="uk-input" type="password" name="password2" required minlength="10" autocomplete="new-password"></div>';
        echo '<button class="uk-button w-primary uk-width-1-1">Zugang aktivieren</button>';
        echo '</form>';
    }
    echo '<div class="uk-text-center uk-margin-top"><a href="/admin/login">Zum Login</a></div>';
    echo '</div></main>';
    view_footer();
    exit;

};
