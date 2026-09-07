<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;

final class SalesAssignmentUserService
{
    public static function save(PDO $pdo,int $targetId,array $input,int $actorId,bool $canConfigure,bool $isSysadmin): void
    {
        if(!$canConfigure)throw new RuntimeException('Nur Superadmins und Sysadmins dürfen die Konfiguration ändern.');
        $stmt=$pdo->prepare("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:id AND (LOWER(r.code)='sysadmin' OR LOWER(r.name)='sysadmin')");
        $stmt->execute([':id'=>$targetId]);
        if($stmt->fetchColumn()&&!$isSysadmin)throw new RuntimeException('Sysadmin-Konten dürfen ausschließlich von einem Sysadmin verwaltet werden.');
        $stmt=$pdo->prepare('SELECT id,status FROM users WHERE id=:id');$stmt->execute([':id'=>$targetId]);$user=$stmt->fetch(PDO::FETCH_ASSOC);
        if(!$user)throw new RuntimeException('Benutzer nicht gefunden.');
        $allowed=!empty($input['sales_assignment_allowed']);$recipient=!empty($input['sales_assignment_recipient']);
        if($recipient&&!$allowed)throw new RuntimeException('Der Benachrichtigungsempfänger muss auch zur Änderung berechtigt sein.');
        if($allowed&&$user['status']!=='active')throw new RuntimeException('Nur aktive Benutzer können zur Änderung berechtigt werden.');
        // Ensure before the transaction; update the single settings row under a lock.
        OfferSettingStore::ensure($pdo,SalesAssignmentSettingsService::CONFIG_KEY,'{}','json');
        $pdo->beginTransaction();
        try {
            $lock=$pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:key FOR UPDATE');
            $lock->execute([':key'=>SalesAssignmentSettingsService::CONFIG_KEY]);$lock->fetchColumn();
            $config=SalesAssignmentSettingsService::config($pdo);
            $activeIds=array_map('intval',array_column(SalesAssignmentSettingsService::users($pdo),'id'));
            $ids=array_values(array_intersect($config['user_ids'],$activeIds));
            $ids=array_values(array_diff($ids,[$targetId]));if($allowed)$ids[]=$targetId;
            $recipientId=$recipient?$targetId:($config['recipient_id']===$targetId?0:$config['recipient_id']);
            if(!in_array($recipientId,$ids,true))$recipientId=0;
            SalesAssignmentSettingsService::save($pdo,$ids,$recipientId,$actorId,true);
            $pdo->commit();
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }
}
