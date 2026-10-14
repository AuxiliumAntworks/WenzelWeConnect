<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use App\Core\Audit;

final class SalesAssignmentSettingsService
{
    public const CONFIG_KEY='sales_assignment_access';

    public static function users(PDO $pdo): array
    {
        return $pdo->query("SELECT id,name,email,".PersonNameQueryService::columns($pdo,'users')." FROM users WHERE status='active' ORDER BY name,id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    public static function config(PDO $pdo): array
    {
        $value=json_decode(OfferSettingStore::get($pdo,self::CONFIG_KEY,'{}'),true);
        $ids=is_array($value)&&is_array($value['user_ids']??null)?$value['user_ids']:[];
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int $id): bool=>$id>0)));
        return ['user_ids'=>$ids,'recipient_id'=>is_array($value)?max(0,(int)($value['recipient_id']??0)):0];
    }
    public static function allows(PDO $pdo,int $userId): bool
    {
        if(\App\Auth\SysadminAccess::allows($pdo,$userId))return true;
        if($userId<1 || !in_array($userId,self::config($pdo)['user_ids'],true))return false;
        $stmt=$pdo->prepare("SELECT id FROM users WHERE id=:id AND status='active'");
        $stmt->execute([':id'=>$userId]);return (bool)$stmt->fetchColumn();
    }
    public static function recipient(PDO $pdo,?int $id=null): ?array
    {
        $config=self::config($pdo);$id=$id??$config['recipient_id'];
        if(!in_array($id,$config['user_ids'],true))return null;
        foreach(self::users($pdo) as $user){if((int)$user['id']===$id && filter_var((string)$user['email'],FILTER_VALIDATE_EMAIL))return $user;}
        return null;
    }
    public static function save(PDO $pdo,array $userIds,int $recipientId,?int $actorId,bool $canConfigure): void
    {
        if(!$canConfigure)throw new RuntimeException('Nur Superadmins und Sysadmins dürfen die Konfiguration ändern.');
        $ids=array_values(array_unique(array_filter(array_map('intval',$userIds),static fn(int $id): bool=>$id>0)));
        $users=array_column(self::users($pdo),null,'id');
        foreach($ids as $id){if(!isset($users[$id]))throw new RuntimeException('Bitte ausschließlich aktive Benutzer auswählen.');}
        if($recipientId>0 && (!in_array($recipientId,$ids,true)||!filter_var((string)($users[$recipientId]['email']??''),FILTER_VALIDATE_EMAIL))) {
            throw new RuntimeException('Bitte einen der berechtigten Benutzer mit gültiger E-Mail-Adresse als Empfänger auswählen.');
        }
        if(!$ids && $recipientId!==0)throw new RuntimeException('Der Empfänger muss auch zur Änderung berechtigt sein.');
        sort($ids);
        // One setting keeps the allowed users and recipient consistent on every read.
        OfferSettingStore::save($pdo,self::CONFIG_KEY,json_encode(['user_ids'=>$ids,'recipient_id'=>$recipientId],JSON_THROW_ON_ERROR),'json','Kundenbetreuer-Zuordnungen: Benutzer und Empfänger');
        Audit::log('sales_assignment.configuration.updated',$actorId,'setting',self::CONFIG_KEY,['user_ids'=>$ids,'recipient_id'=>$recipientId]);
    }
}
