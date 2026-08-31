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
    require_login();
    if (!current_user_is_superadmin()) { http_response_code(403); exit('Nur Superadmins dürfen Nutzer impersonieren.'); }
    $pdo = Database::pdo();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $currentUserId = (int)(current_user_id() ?? 0);
        if ($targetUserId <= 0 || $targetUserId === $currentUserId) {
            redirect('/admin/users?impersonate_failed='.urlencode('Bitte einen anderen aktiven Benutzer auswählen.'));
        }

        $stmt = $pdo->prepare('SELECT id, name, username, email, status FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $targetUserId]);
        $targetUser = $stmt->fetch();
        if (!$targetUser || (string)($targetUser['status'] ?? '') !== 'active') {
            redirect('/admin/users?impersonate_failed='.urlencode('Der ausgewählte Benutzer ist nicht aktiv.'));
        }
        if (Auth::isSysadmin($targetUserId) && !current_user_is_sysadmin()) {
            http_response_code(403);
            exit('Sysadmin-Konten dürfen nicht von Superadmins übernommen werden.');
        }

        session_regenerate_id(true);
        unset($_SESSION['superadmin_view_role_id']);
        $_SESSION['superadmin_impersonation_origin_user_id'] = $currentUserId;
        $_SESSION['superadmin_impersonated_user_id'] = $targetUserId;
        $_SESSION['user_id'] = $targetUserId;
        $_SESSION['2fa_passed'] = true;
        Audit::log('superadmin.impersonation.started', $currentUserId, 'user', (string)$targetUserId, ['target_name' => (string)($targetUser['name'] ?? $targetUser['username'] ?? '')]);
        redirect('/admin?impersonated=1');
    }

    $users = $pdo->query('SELECT u.id, u.name, u.username, u.email, u.status FROM users u WHERE u.status="active" AND u.id <> ' . (int)current_user_id() . (current_user_is_sysadmin() ? '' : ' AND NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND LOWER(r.code)="sysadmin")') . ' ORDER BY u.name, u.username')->fetchAll() ?: [];
    page_start('Als Benutzer arbeiten', 'Superadmins können ein anderes aktives Nutzerkonto temporär übernehmen.');
    echo '<div class="uk-alert-primary" uk-alert><strong>Hinweis:</strong> Die Impersonation ist nur für die aktuelle Session aktiv. Über den Rückweg unten gelangen Sie wieder zu Ihrem eigenen Konto.</div>';
    echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Name</th><th>Benutzername</th><th>E-Mail</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach ($users as $user) {
        echo '<tr><td><strong>'.e((string)($user['name'] ?? '')).'</strong><div class="w-small w-muted">'.e((string)($user['email'] ?? '')).'</div></td><td>'.e((string)($user['username'] ?? '')).'</td><td>'.e((string)($user['email'] ?? '')).'</td><td><span class="uk-label w-badge-active">aktiv</span></td><td class="uk-text-right"><form method="post" style="display:inline">'.csrf_field().'<input type="hidden" name="user_id" value="'.(int)$user['id'].'"><button class="uk-button uk-button-default uk-button-small"><span uk-icon="sign-in"></span> Als diesen Nutzer arbeiten</button></form></td></tr>';
    }
    if (!$users) { echo '<tr><td colspan="5"><div class="w-empty">Keine aktiven Nutzer verfügbar.</div></td></tr>'; }
    echo '</tbody></table></div>';
    page_end(); exit;

};
