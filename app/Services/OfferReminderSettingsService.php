<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Services\OfferSettingStore;

final class OfferReminderSettingsService
{
    public static function salesEnabled(PDO $pdo): bool {
        return OfferSettingStore::get($pdo, 'offer_sales_reminder_enabled', '1') === '1';
    }

    public static function customerEnabled(PDO $pdo): bool {
        return OfferSettingStore::get($pdo, 'offer_customer_reminder_enabled', '0') === '1';
    }

    public static function salesDays(PDO $pdo): int {
        if (!self::salesEnabled($pdo)) { return 0; }
        return max(0, (int)OfferSettingStore::get($pdo, 'offer_sales_reminder_default_days', '7'));
    }

    public static function customerDays(PDO $pdo): int {
        if (!self::customerEnabled($pdo)) { return 0; }
        return max(0, (int)OfferSettingStore::get($pdo, 'offer_customer_reminder_default_days', '5'));
    }

    public static function salesRepeatDays(PDO $pdo): int {
        if (!self::salesEnabled($pdo)) { return 0; }
        return max(0, (int)OfferSettingStore::get($pdo, 'offer_sales_reminder_repeat_days', '0'));
    }

    public static function customerRepeatDays(PDO $pdo): int {
        if (!self::customerEnabled($pdo)) { return 0; }
        return max(0, (int)OfferSettingStore::get($pdo, 'offer_customer_reminder_repeat_days', '0'));
    }
}
