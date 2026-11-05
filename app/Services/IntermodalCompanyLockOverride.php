<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;
use Throwable;

/**
 * Globaler Schalter (Nutzerauftrag 05.11.2026): hebt ausschließlich die Sperre
 * „Intermodal-Leistung bei einer Firma ohne Intermodal-Leistungsregel“ auf,
 * damit Intermodal-Bausteine konfiguriert werden können, solange der
 * Intermodal-Mandant nicht betriebsbereit ist. Die Gegenrichtung
 * (Standardleistung bei Intermodal-Firma) und die Angebotsprüfung bleiben aktiv.
 */
final class IntermodalCompanyLockOverride
{
    public const KEY = 'offer_intermodal_company_lock_lifted';

    public static function lifted(PDO $pdo): bool
    {
        // Nur ein ausdrücklich aktiver Wert „1“ hebt die Sperre auf; fehlende/ungültige Werte sperren.
        return OfferSettingStore::get($pdo, self::KEY, '0') === '1';
    }

    public static function save(PDO $pdo, int $actor, mixed $value, mixed $expected, array $session): void
    {
        if (!in_array($value, ['0', '1'], true) || !in_array($expected, ['0', '1'], true)) {
            throw new DomainException('Bitte einen gültigen Wert für die Intermodal-Firmensperre wählen.');
        }
        $pdo->beginTransaction();
        try {
            if (!SysadminAccess::allows($pdo, $actor, true)
                || !empty($session['superadmin_view_role_id'])
                || !empty($session['superadmin_impersonation_origin_user_id'])) {
                throw new DomainException('Nur ein aktiver Sysadmin in seiner eigenen Rollenansicht darf diese Einstellung ändern.');
            }
            $pdo->prepare("INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES (?,'0','bool','Intermodal-Firmensperre aufgehoben','Global; nur Sysadmin',1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_key=setting_key")->execute([self::KEY]);
            $stmt = $pdo->prepare('SELECT setting_value, is_active FROM offer_settings WHERE setting_key=? FOR UPDATE');
            $stmt->execute([self::KEY]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) { throw new \RuntimeException('Einstellungsspeicher nicht verfügbar.'); }
            $before = (int)$row['is_active'] === 1 && $row['setting_value'] === '1' ? '1' : '0';
            if ($before !== $expected) {
                throw new DomainException('Die Intermodal-Firmensperre wurde inzwischen geändert. Bitte die Seite neu laden.');
            }
            if ($before !== $value) {
                $pdo->prepare('UPDATE offer_settings SET setting_value=?, is_active=1, updated_at=NOW() WHERE setting_key=?')->execute([$value, self::KEY]);
                // Einstellung und Nachweis gemeinsam; ein fehlgeschlagenes Audit bricht die Änderung ab.
                $pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES (?,?,?,?,?,NOW())')
                    ->execute([$actor, 'settings.intermodal_company_lock.changed', 'offer_settings', self::KEY,
                        json_encode(['lifted_before'=>(int)$before,'lifted_after'=>(int)$value], JSON_THROW_ON_ERROR)]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }
}
