<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use DateTimeImmutable;
use App\Core\Audit;
use App\Services\OfferSettingStore;

final class UserInvitationService
{
    public static function send(?int $actorId, array $actor, PDO $pdo, int $userId, array $server = []): void {
        \App\Services\UserInvitationSchemaService::ensure($pdo);
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$userId]);
        $user = $stmt->fetch();
        if (!$user) { throw new RuntimeException('Benutzer wurde nicht gefunden.'); }
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Benutzer hat keine gültige E-Mail-Adresse.'); }

        $rawToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $tokenHash = hash('sha256', $rawToken);
        $expiresDays = \App\Services\UserInvitationTemplateService::expiresDays($pdo);
        $expiresAt = (new DateTimeImmutable('+'.$expiresDays.' days'))->format('Y-m-d H:i:s');
        $pdo->prepare('UPDATE user_invitation_tokens SET used_at=COALESCE(used_at, NOW()), updated_at=NOW() WHERE user_id=:uid AND used_at IS NULL')
            ->execute([':uid'=>$userId]);
        $pdo->prepare('INSERT INTO user_invitation_tokens (user_id, token_hash, created_by, expires_at, sent_at, created_at, updated_at) VALUES (:uid,:hash,:created_by,:expires_at,NOW(),NOW(),NOW())')
            ->execute([':uid'=>$userId, ':hash'=>$tokenHash, ':created_by'=>$actorId, ':expires_at'=>$expiresAt]);

        if ((string)($user['status'] ?? '') !== 'active') {
            $pdo->prepare('UPDATE users SET status="invited", force_password_change=1, updated_at=NOW() WHERE id=:id')->execute([':id'=>$userId]);
        } else {
            $pdo->prepare('UPDATE users SET force_password_change=1, updated_at=NOW() WHERE id=:id')->execute([':id'=>$userId]);
        }

        $link = \App\Services\ApplicationUrlService::absoluteAdmin($server, '/system/login/invite?token=' . rawurlencode($rawToken));
        $subject = \App\Services\UserInvitationTemplateService::subject($pdo, $user);
        $body = \App\Services\UserInvitationTemplateService::bodyHtml($pdo, $user, $link);
        $fromEmail = trim((string)OfferSettingStore::get($pdo, 'offer_mail_from_email', 'angebote@wenzel-logistics.com'));
        $fromName = trim((string)OfferSettingStore::get($pdo, 'offer_mail_from_name', 'Wenzel Logistics'));
        $replyTo = \App\Services\MailSenderService::replyTo($actor ?: []);
        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Technische Absenderadresse ist nicht korrekt gesetzt.'); }
        if (!\App\Services\MailDeliveryService::text($email, $subject, $body, $fromEmail, $fromName, $replyTo, '', '', true)) { throw new RuntimeException('Mailversand wurde nicht bestätigt.'); }
        Audit::log('user.invitation.sent', $actorId, 'user', (string)$userId, ['email'=>$email, 'expires_at'=>$expiresAt]);
    }
}
