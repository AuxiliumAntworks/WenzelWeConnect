<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class MonthlyVatCustomerPolicyService
{
    public const SETTING = 'monthly_vat_check_active_only';

    public static function activeOnly(PDO $pdo): bool
    {
        // Read afresh between batches; read errors must not widen the selection.
        $stmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1');
        $stmt->execute([self::SETTING]);
        $value = $stmt->fetchColumn();
        if ($value === false || $value === null || $value === '' || $value === '0') return false;
        if ((string)$value === '1') return true;
        throw new RuntimeException('Ungültige Einstellung „Nur aktive Unternehmen prüfen“. Bitte erneut speichern.');
    }

    /** Missing marker preserves the setting when an older form is submitted. */
    public static function fromInput(array $input): ?bool
    {
        if (!isset($input['vat_customer_policy_present'])) return null;
        $value = $input['vat_active_only'] ?? '0';
        if (!is_string($value) || !in_array($value, ['0', '1'], true)) {
            throw new RuntimeException('Ungültige Auswahl für „Nur aktive Unternehmen prüfen“.');
        }
        return $value === '1';
    }

    public static function save(PDO $pdo, bool $activeOnly): void
    {
        OfferSettingStore::save($pdo, self::SETTING, $activeOnly ? '1' : '0', 'bool',
            'UID-Prüfung: nur aktive Unternehmen',
            'Beschränkt manuelle und automatische Prüfläufe einschließlich Wiederholungen auf Unternehmen mit Status aktiv.');
    }

    /** All monthly-run queries use the fixed customer alias c. */
    public static function customerCondition(PDO $pdo): string
    {
        return self::activeOnly($pdo) ? "c.status='active'" : '1=1';
    }
}
