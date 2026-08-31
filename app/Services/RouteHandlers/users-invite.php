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
    require_login(); Auth::requirePermission('users.manage');
    $pdo = Database::pdo();
    $id = (int)($_POST['id'] ?? $_POST['user_id'] ?? $_GET['id'] ?? $_GET['user_id'] ?? 0);
    if ($id <= 0 && !empty($_SERVER['HTTP_REFERER'])) {
        $refQuery = parse_url((string)$_SERVER['HTTP_REFERER'], PHP_URL_QUERY);
        if ($refQuery) { parse_str($refQuery, $refParams); $id = (int)($refParams['id'] ?? 0); }
    }
    if ($id <= 0) { redirect('/admin/users?invite_failed='.urlencode('Benutzer-ID fehlt. Bitte Einladung direkt aus der Benutzerliste oder aus einem gespeicherten Benutzer heraus senden.')); }
    if (Auth::isSysadmin($id) && !current_user_is_sysadmin()) {
        http_response_code(403);
        exit('Sysadmin-Konten dürfen ausschließlich von einem Sysadmin verwaltet werden.');
    }
    $inviteDeletionSelect = 'status';
    if (db_column_exists('users', 'deleted_at')) { $inviteDeletionSelect .= ', deleted_at'; }
    $inviteUserStmt = $pdo->prepare('SELECT '.$inviteDeletionSelect.' FROM users WHERE id=:id LIMIT 1');
    $inviteUserStmt->execute([':id'=>$id]);
    $inviteUser = $inviteUserStmt->fetch() ?: [];
    $inviteUserStatus = strtolower(trim((string)($inviteUser['status'] ?? '')));
    if (!empty($inviteUser['deleted_at']) || in_array($inviteUserStatus, ['disabled', 'archived', 'deleted'], true)) {
        redirect('/admin/users?status=deleted&invite_failed='.urlencode('Gelöschte oder deaktivierte Benutzer können nicht eingeladen werden.'));
    }
    try {
        wenzel_send_user_invitation($pdo, $id);
        redirect('/admin/users?invite_sent=1');
    } catch (Throwable $e) {
        Audit::log('user.invitation.failed', current_user_id(), 'user', (string)$id, ['error'=>$e->getMessage()]);
        redirect('/admin/users?invite_failed='.urlencode($e->getMessage()));
    }

};
