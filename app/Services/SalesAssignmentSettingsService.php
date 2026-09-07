<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use App\Core\Audit;
final class SalesAssignmentSettingsService
{
    public const RECIPIENT_KEY='sales_assignment_request_superadmin_id';
    public static function superadmins(PDO $pdo): array
    {
        return $pdo->query("SELECT DISTINCT u.id,u.name,u.email FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.status='active' AND (LOWER(r.code) IN ('superadmin','sysadmin') OR LOWER(r.name) IN ('superadmin','sysadmin')) ORDER BY u.name,u.id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    public static function recipient(PDO $pdo,?int $id=null): ?array
    {
        $id=$id??(int)OfferSettingStore::get($pdo,self::RECIPIENT_KEY,'0');
        foreach(self::superadmins($pdo) as $user){if((int)$user['id']===$id && filter_var((string)$user['email'],FILTER_VALIDATE_EMAIL))return $user;}
        return null;
    }
    public static function save(PDO $pdo,int $id,?int $actorId,bool $isSuperadmin): void
    {
        if(!$isSuperadmin)throw new RuntimeException('Nur Superadmins dürfen den Empfänger festlegen.');
        if(!self::recipient($pdo,$id))throw new RuntimeException('Bitte einen aktiven Superadmin mit gültiger E-Mail-Adresse auswählen.');
        OfferSettingStore::save($pdo,self::RECIPIENT_KEY,(string)$id,'number','Außendienst-Änderungen: Superadmin','Empfänger für angeforderte Änderungen der Außendienst-Zuordnung.');
        Audit::log('sales_assignment.recipient.updated',$actorId,'user',(string)$id);
    }
}
