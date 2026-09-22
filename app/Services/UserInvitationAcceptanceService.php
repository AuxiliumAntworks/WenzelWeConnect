<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;
use App\Core\Audit;

final class UserInvitationAcceptanceService
{
    public static function process(PDO $pdo, string $token, ?array $input = null): array
    {
        UserInvitationSchemaService::ensure($pdo);
        $invite = null;
        if ($token !== '') {
            $stmt = $pdo->prepare('SELECT t.*, u.username, u.email, u.name, u.status FROM user_invitation_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=:hash LIMIT 1');
            $stmt->execute([':hash'=>hash('sha256', $token)]);
            $invite = $stmt->fetch() ?: null;
        }
        $user = $invite;
        $validInvite = $invite && empty($invite['used_at']) && strtotime((string)$invite['expires_at']) >= time();
        $error = $validInvite ? '' : 'Der Einladungslink ist ungültig, bereits verwendet oder abgelaufen.';
        if ($input !== null && $validInvite) {
            $password = (string)($input['password'] ?? '');
            if (strlen($password) < 10) { $error = 'Bitte ein Passwort mit mindestens 10 Zeichen vergeben.'; }
            elseif ($password !== (string)($input['password2'] ?? '')) { $error = 'Die Passwort-Wiederholung stimmt nicht überein.'; }
            else {
                $pdo->beginTransaction();
                try {
                    $claim = $pdo->prepare('UPDATE user_invitation_tokens SET used_at=NOW(), updated_at=NOW() WHERE id=:id AND used_at IS NULL AND expires_at>=NOW()');
                    $claim->execute([':id'=>(int)$invite['id']]);
                    if ($claim->rowCount() !== 1) { throw new RuntimeException('Der Einladungslink ist ungültig, bereits verwendet oder abgelaufen.'); }
                    $pdo->prepare('UPDATE users SET password_hash=:hash, status="active", force_password_change=0, updated_at=NOW() WHERE id=:uid')->execute([':hash'=>password_hash($password, PASSWORD_DEFAULT), ':uid'=>(int)$invite['user_id']]);
                    $pdo->commit();
                    Audit::log('user.invitation.accepted', null, 'user', (string)$invite['user_id'], ['email'=>(string)$invite['email']]);
                    return ['redirect'=>'/system/login?invitation_accepted=1'];
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) { $pdo->rollBack(); }
                    $error = 'Der Zugang konnte nicht aktiviert werden: '.$e->getMessage();
                }
            }
        }
        return ['data'=>compact('token', 'user', 'validInvite', 'error')];
    }
}
