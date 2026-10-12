<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;
use Throwable;

/** Global policy; deliberately independent of tenant settings and session role views. */
final class SysadminDeviceAuthenticationPolicy
{
    public const KEY = 'auth_sysadmin_device_required';

    public static function enabled(PDO $pdo): bool
    {
        // Only an explicit, active zero disables the policy. Missing/invalid values fail closed.
        return OfferSettingStore::get($pdo, self::KEY, '1') !== '0';
    }

    public static function enforced(PDO $pdo, int $userId, bool $lock = false): bool
    {
        return self::enabled($pdo) && SysadminAccess::allows($pdo, $userId, $lock);
    }

    public static function save(PDO $pdo, int $actor, mixed $value, mixed $expected, array $session): void
    {
        if (!in_array($value, ['0', '1'], true) || !in_array($expected, ['0', '1'], true)) {
            throw new DomainException('Bitte einen gültigen Wert für die Sysadmin-Gerätepflicht wählen.');
        }
        $pdo->beginTransaction();
        try {
            if (!SysadminAccess::allows($pdo, $actor, true)
                || !empty($session['superadmin_view_role_id'])
                || !empty($session['superadmin_impersonation_origin_user_id'])) {
                throw new DomainException('Nur ein aktiver Sysadmin in seiner eigenen Rollenansicht darf diese Einstellung ändern.');
            }
            $pdo->prepare("INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES (?,'1','bool','Sysadmin immer mit Geräteauthentifizierung','',1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_key=setting_key")->execute([self::KEY]);
            $stmt = $pdo->prepare('SELECT setting_value, is_active FROM offer_settings WHERE setting_key=? FOR UPDATE');
            $stmt->execute([self::KEY]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) { throw new \RuntimeException('Einstellungsspeicher nicht verfügbar.'); }
            $before = (int)$row['is_active'] === 1 && $row['setting_value'] === '0' ? '0' : '1';
            if ($before !== $expected) {
                throw new DomainException('Die Sysadmin-Gerätepflicht wurde inzwischen geändert. Bitte die Seite neu laden.');
            }
            if ($before !== $value) {
                $pdo->prepare('UPDATE offer_settings SET setting_value=?, is_active=1, updated_at=NOW() WHERE setting_key=?')->execute([$value, self::KEY]);
                // Security setting and evidence commit together; a failed audit must abort the change.
                $pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES (?,?,?,?,?,NOW())')
                    ->execute([$actor, 'settings.sysadmin_device_authentication.changed', 'offer_settings', self::KEY,
                        json_encode(['before'=>(int)$before,'after'=>(int)$value], JSON_THROW_ON_ERROR)]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }
}
