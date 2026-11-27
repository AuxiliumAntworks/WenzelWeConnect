<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\SysadminAccess;
use PDO;
use Throwable;

/**
 * Nutzerauftrag 26.11.2026: einheitliche Wartezeit aller Livesuchen mit Serversuche.
 * Ein globaler Wert für alle Mandanten, gepflegt ausschließlich von aktiven globalen Sysadmins.
 */
final class LiveSearchDelaySettings
{
    public const KEY = 'live_search_delay_ms';
    public const DEFAULT_MS = 300;
    public const MIN_MS = 100;
    public const MAX_MS = 1000;

    private static ?\WeakMap $memo = null;

    /** Wirksamer Wert; eine gezielte Abfrage je Request und Verbindung, bei Fehlern der Grundwert. */
    public static function delay(?PDO $pdo): int
    {
        if ($pdo === null) return self::DEFAULT_MS;
        self::$memo ??= new \WeakMap();
        if (isset(self::$memo[$pdo])) return self::$memo[$pdo];
        $value = self::DEFAULT_MS;
        try {
            $stmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1 LIMIT 1');
            $stmt->execute([self::KEY]);
            $stored = $stmt->fetchColumn();
            if ($stored !== false && $stored !== null && self::valid((string)$stored)) $value = (int)$stored;
        } catch (Throwable) {
            // Ohne lesbare Einstellung bleibt der Grundwert wirksam.
        }
        return self::$memo[$pdo] = $value;
    }

    public static function valid(string $value): bool
    {
        $value = trim($value);
        return preg_match('/^\d{1,4}$/', $value) === 1 && (int)$value >= self::MIN_MS && (int)$value <= self::MAX_MS;
    }

    /** Speichert den Wert; Sysadmin-Status wird innerhalb der Transaktion mit Sperre erneut geprüft. */
    public static function save(PDO $pdo, int $actor, string $value): int
    {
        $value = trim($value);
        if (!self::valid($value)) {
            throw new \InvalidArgumentException('Bitte eine ganze Zahl von '.self::MIN_MS.' bis '.self::MAX_MS.' Millisekunden eingeben.');
        }
        $ms = (int)$value;
        $pdo->beginTransaction();
        try {
            if (!SysadminAccess::allows($pdo, $actor, true)) {
                throw new \DomainException('Nur aktive Sysadmins dürfen die Livesuche-Verzögerung ändern.');
            }
            $before = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? LIMIT 1 FOR UPDATE');
            $before->execute([self::KEY]);
            $previous = $before->fetchColumn();
            OfferSettingStore::save($pdo, self::KEY, (string)$ms, 'number', 'Livesuche: Verzögerung in Millisekunden',
                'Wartezeit nach der letzten Eingabe, bis eine Livesuche startet (alle Mandanten).');
            // Atomar in derselben Transaktion und Verbindung wie die Änderung protokollieren.
            $pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,ip_address,user_agent,new_data,created_at) VALUES (?,?,?,?,?,?,?,NOW())')
                ->execute([$actor, 'settings.live_search_delay.updated', 'setting', self::KEY, $_SERVER['REMOTE_ADDR'] ?? null,
                    isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
                    json_encode(['before' => $previous === false ? null : (string)$previous, 'after' => (string)$ms], JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        if (self::$memo !== null) unset(self::$memo[$pdo]);
        return $ms;
    }
}
