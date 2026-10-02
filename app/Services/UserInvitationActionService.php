<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use App\Core\DatabaseSchema;
use App\Core\Audit;

final class UserInvitationActionService
{
    public static function send(PDO $pdo, array $actor, ?int $actorId, bool $isSysadmin, array $query, array $input, array $server): array
    {

    $id = (int)($input['id'] ?? $input['user_id'] ?? $query['id'] ?? $query['user_id'] ?? 0);
    if ($id <= 0 && !empty($server['HTTP_REFERER'])) {
        $refQuery = parse_url((string)$server['HTTP_REFERER'], PHP_URL_QUERY);
        if ($refQuery) { parse_str($refQuery, $refParams); $id = (int)($refParams['id'] ?? 0); }
    }
    if ($id <= 0) { return ['redirect'=>'/system/users?invite_failed='.urlencode('Benutzer-ID fehlt. Bitte Einladung direkt aus der Benutzerliste oder aus einem gespeicherten Benutzer heraus senden.')]; }
    if (UserAccountPolicy::isSysadmin($pdo, $id) && !$isSysadmin) {
        return ['status'=>403, 'error'=>'Sysadmin-Konten dürfen ausschließlich von einem Sysadmin verwaltet werden.'];
    }
    $inviteDeletionSelect = 'status';
    if (DatabaseSchema::hasColumn($pdo, 'users', 'deleted_at')) { $inviteDeletionSelect .= ', deleted_at'; }
    $inviteUserStmt = $pdo->prepare('SELECT '.$inviteDeletionSelect.' FROM users WHERE id=:id LIMIT 1');
    $inviteUserStmt->execute([':id'=>$id]);
    $inviteUser = $inviteUserStmt->fetch() ?: [];
    $inviteUserStatus = strtolower(trim((string)($inviteUser['status'] ?? '')));
    if (!empty($inviteUser['deleted_at']) || in_array($inviteUserStatus, ['disabled', 'archived', 'deleted'], true)) {
        return ['redirect'=>'/system/users?status=deleted&invite_failed='.urlencode('Gelöschte oder deaktivierte Benutzer können nicht eingeladen werden.')];
    }
    try {
        $send=static fn()=>\App\Services\UserInvitationService::send($actorId, $actor, $pdo, $id, $server);
        if(TenantMailTemplateStore::active($pdo)&&\App\Tenancy\TenantWorkspace::enabled()){
            $workspace=(new \App\Tenancy\TenantWorkspace($pdo))->state((int)$actorId,$_SESSION);
            if(!$workspace['current'])throw new \DomainException('Bitte für die Einladung einen Arbeitsmandanten wählen.');
            TenantMailTemplateStore::within($pdo,(int)$workspace['current']['id'],$send);
        }else $send();
        return ['redirect'=>'/system/users?invite_sent=1'];
    } catch (Throwable $e) {
        Audit::log('user.invitation.failed', $actorId, 'user', (string)$id, ['error'=>$e->getMessage()]);
        return ['redirect'=>'/system/users?invite_failed='.urlencode($e->getMessage())];
    }

    }
}
