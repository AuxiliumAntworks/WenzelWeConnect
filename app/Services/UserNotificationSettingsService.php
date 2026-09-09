<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Audit;
use PDO;
use RuntimeException;

final class UserNotificationSettingsService
{
    public static function save(PDO $pdo,int $targetId,array $input,int $actorId,bool $canManage,bool $isSysadmin): void
    {
        if (!$canManage) { throw new RuntimeException('Keine Berechtigung zur Benutzerverwaltung.'); }
        $stmt=$pdo->prepare('SELECT id FROM users WHERE id=:id');$stmt->execute([':id'=>$targetId]);
        if (!$stmt->fetchColumn()) { throw new RuntimeException('Benutzer nicht gefunden.'); }
        $stmt=$pdo->prepare("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:id AND (LOWER(r.code)='sysadmin' OR LOWER(r.name)='sysadmin')");
        $stmt->execute([':id'=>$targetId]);
        if ($stmt->fetchColumn() && !$isSysadmin) { throw new RuntimeException('Sysadmin-Konten dürfen ausschließlich von einem Sysadmin verwaltet werden.'); }
        $saved=UserPreferenceService::saveDefined($pdo,$targetId,$input,array_keys(UserNotificationPreferenceService::definitions()));
        Audit::log('user.notification_preferences.updated',$actorId,'user',(string)$targetId,['preferences'=>$saved]);
    }
}
