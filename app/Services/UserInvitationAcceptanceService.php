<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class UserInvitationAcceptanceService
{
    public static function process(PDO $pdo, string $token, ?array $input = null): array
    {
        UserInvitationSchemaService::ensure($pdo);
        $deletedColumn = DatabaseSchema::hasColumn($pdo, 'users', 'deleted_at') ? ', u.deleted_at' : '';
        $invite = null;
        if ($token !== '') {
            $stmt = $pdo->prepare('SELECT t.*, u.username, u.email, u.name, u.status'.$deletedColumn.' FROM user_invitation_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=:hash LIMIT 1');
            $stmt->execute([':hash'=>hash('sha256', $token)]);
            $invite = $stmt->fetch() ?: null;
        }
        $user = $invite;
        $validInvite = $invite && empty($invite['used_at']) && strtotime((string)$invite['expires_at']) >= time()
            && empty($invite['deleted_at']) && in_array((string)$invite['status'], ['invited', 'active'], true);
        $error = $validInvite ? '' : 'Der Einladungslink ist ungültig, bereits verwendet oder abgelaufen.';
        if ($input !== null && $validInvite) {
            $pdo->beginTransaction();
            try {
                $account = $pdo->prepare('SELECT u.status'.$deletedColumn.' FROM users u WHERE u.id=:uid FOR UPDATE');
                $account->execute([':uid'=>(int)$invite['user_id']]);
                $current = $account->fetch();
                if (!$current || !empty($current['deleted_at']) || !in_array((string)$current['status'], ['invited', 'active'], true)) {
                    throw new RuntimeException('Das Benutzerkonto ist gesperrt oder deaktiviert.');
                }
                $claim = $pdo->prepare('UPDATE user_invitation_tokens SET used_at=NOW(), updated_at=NOW() WHERE id=:id AND used_at IS NULL AND expires_at>=NOW()');
                $claim->execute([':id'=>(int)$invite['id']]);
                if ($claim->rowCount() !== 1) { throw new RuntimeException('Der Einladungslink ist ungültig, bereits verwendet oder abgelaufen.'); }
                $pdo->prepare('UPDATE users SET status="active", force_password_change=0, updated_at=NOW() WHERE id=:uid')->execute([':uid'=>(int)$invite['user_id']]);
                $pdo->commit();
                Audit::log('user.invitation.accepted', null, 'user', (string)$invite['user_id'], ['email'=>(string)$invite['email']]);
                return ['redirect'=>'/system/login/microsoft/start'];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $error = 'Der Zugang konnte nicht aktiviert werden: '.$e->getMessage();
            }
        }
        return ['data'=>compact('token', 'user', 'validInvite', 'error')];
    }
}
