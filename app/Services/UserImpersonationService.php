<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use App\Core\Audit;
final class UserImpersonationService
{
    public static function start(PDO $pdo, ?int $actorId, bool $isSuperadmin, bool $isSysadmin, array $server, array $input, array &$state, array $query = []): array
    {

    if (!$isSuperadmin) { return ['status'=>403, 'error'=>'Nur Superadmins dürfen Nutzer impersonieren.']; }
    // Nutzerentscheidung 28.11.2026 (GM-5, alle Mandanten): Ohne Sysadmin nur aktive Mitglieder des Arbeitsmandanten.
    // ZM-2b (30.11.2026): in the Grundmandant-Kontext „Verwaltung“ the tenant comes from the page tab (own memberships).
    $pageScope = $isSysadmin ? ['tenant'=>null, 'tabs'=>[]] : \App\Tenancy\TenantBaseContext::pageTenant($pdo, (int)$actorId, ($server['REQUEST_METHOD'] ?? 'GET') === 'POST' ? ($input['tenant'] ?? null) : ($query['tenant'] ?? null));
    $memberTenant = $pageScope['tenant'] === null ? null : (int)$pageScope['tenant'];
    $memberSql = $memberTenant === null ? '' : ' AND EXISTS (SELECT 1 FROM user_tenant_memberships itm WHERE itm.user_id=u.id AND itm.tenant_id='.$memberTenant.' AND itm.status="active")';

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
        if ($memberTenant !== null) {
            $member = $pdo->prepare('SELECT 1 FROM users u WHERE u.id=:id'.$memberSql.' LIMIT 1');
            $member->execute([':id' => $targetUserId]);
            if (!$member->fetchColumn()) {
                return ['redirect'=>'/system/users?impersonate_failed='.urlencode('Der ausgewählte Benutzer ist kein aktives Mitglied dieses Mandanten.')];
            }
        }

        unset($state['superadmin_view_role_id']);
        $state['superadmin_impersonation_origin_user_id'] = $currentUserId;
        $state['superadmin_impersonated_user_id'] = $targetUserId;
        $state['user_id'] = $targetUserId;
        $state['2fa_passed'] = true;
        Audit::log('superadmin.impersonation.started', $currentUserId, 'user', (string)$targetUserId, ['target_name' => (string)($targetUser['name'] ?? $targetUser['username'] ?? '')]);
        return ['redirect'=>'/system?impersonated=1'];
    }

    $users = $pdo->query('SELECT u.id, u.name, u.username, u.email, u.status FROM users u WHERE u.status="active" AND u.id <> ' . (int)$actorId . ($isSysadmin ? '' : ' AND NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND LOWER(r.code)="sysadmin")') . $memberSql . ' ORDER BY u.name, u.username')->fetchAll() ?: [];

    $pageTenantTabs = $pageScope['tabs']; $pageTenant = (int)$pageScope['tenant'];
    return ['data'=>compact('users', 'pageTenantTabs', 'pageTenant')];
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
