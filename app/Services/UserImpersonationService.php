<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use App\Core\Audit;
final class UserImpersonationService
{
    public static function start(PDO $pdo, ?int $actorId, bool $isSuperadmin, bool $isSysadmin, array $server, array $input, array &$state): array
    {

    if (!$isSuperadmin) { return ['status'=>403, 'error'=>'Nur Superadmins dürfen Nutzer impersonieren.']; }

    if ($server['REQUEST_METHOD'] === 'POST') {
        $targetUserId = (int)($input['user_id'] ?? 0);
        $currentUserId = (int)($actorId ?? 0);
        if ($targetUserId <= 0 || $targetUserId === $currentUserId) {
            return ['redirect'=>'/system/users?impersonate_failed='.urlencode('Bitte einen anderen aktiven Benutzer auswählen.')];
        }

        $stmt = $pdo->prepare('SELECT id, name, username, email, status FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $targetUserId]);
        $targetUser = $stmt->fetch();
        if (!$targetUser || (string)($targetUser['status'] ?? '') !== 'active') {
            return ['redirect'=>'/system/users?impersonate_failed='.urlencode('Der ausgewählte Benutzer ist nicht aktiv.')];
        }
        if (UserAccountPolicy::isSysadmin($pdo, $targetUserId) && !$isSysadmin) {
            return ['status'=>403, 'error'=>'Sysadmin-Konten dürfen nicht von Superadmins übernommen werden.'];
        }

        unset($state['superadmin_view_role_id']);
        $state['superadmin_impersonation_origin_user_id'] = $currentUserId;
        $state['superadmin_impersonated_user_id'] = $targetUserId;
        $state['user_id'] = $targetUserId;
        $state['2fa_passed'] = true;
        Audit::log('superadmin.impersonation.started', $currentUserId, 'user', (string)$targetUserId, ['target_name' => (string)($targetUser['name'] ?? $targetUser['username'] ?? '')]);
        return ['redirect'=>'/system?impersonated=1'];
    }

    $users = $pdo->query('SELECT u.id, u.name, u.username, u.email, u.status FROM users u WHERE u.status="active" AND u.id <> ' . (int)$actorId . ($isSysadmin ? '' : ' AND NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND LOWER(r.code)="sysadmin")') . ' ORDER BY u.name, u.username')->fetchAll() ?: [];

    return ['data'=>compact('users')];
    }
    public static function stop(array &$state): array
    {

    $originUserId = (int)($state['superadmin_impersonation_origin_user_id'] ?? 0);
    $targetUserId = (int)($state['superadmin_impersonated_user_id'] ?? 0);
    if ($originUserId > 0) {
        $state['user_id'] = $originUserId;
        $state['2fa_passed'] = true;
        Audit::log('superadmin.impersonation.stopped', $originUserId, 'user', (string)$targetUserId, []);
    }
    unset($state['superadmin_impersonated_user_id']);
    unset($state['superadmin_impersonation_origin_user_id']);
    unset($state['superadmin_view_role_id']);
    return ['redirect'=>'/system?impersonation_stopped=1'];

    }
}
