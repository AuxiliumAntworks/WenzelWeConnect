<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Services\OfferSettingStore;

final class OfferReminderSettingsService
{
    public static function salesEnabled(PDO $pdo, ?int $tenant = null): bool {
        return OfferSettingStore::get($pdo, 'offer_sales_reminder_enabled', '1',$tenant) === '1';
    }

    public static function customerEnabled(PDO $pdo, ?int $tenant = null): bool {
        return OfferSettingStore::get($pdo, 'offer_customer_reminder_enabled', '0',$tenant) === '1';
    }

    public static function salesDays(PDO $pdo, ?int $tenant = null): int {
        if (!self::salesEnabled($pdo,$tenant)) { return 0; }
        return max(0, (int)OfferSettingStore::get($pdo, 'offer_sales_reminder_default_days', '7',$tenant));
    }

    public static function customerDays(PDO $pdo, ?int $tenant = null): int {
        if (!self::customerEnabled($pdo,$tenant)) { return 0; }
        return max(0, (int)OfferSettingStore::get($pdo, 'offer_customer_reminder_default_days', '5',$tenant));
    }

    public static function salesRepeatDays(PDO $pdo, ?int $tenant = null): int {
        if (!self::salesEnabled($pdo,$tenant)) { return 0; }
        return max(0, (int)OfferSettingStore::get($pdo, 'offer_sales_reminder_repeat_days', '0',$tenant));
    }

    public static function customerRepeatDays(PDO $pdo, ?int $tenant = null): int {
        if (!self::customerEnabled($pdo,$tenant)) { return 0; }
        return max(0, (int)OfferSettingStore::get($pdo, 'offer_customer_reminder_repeat_days', '0',$tenant));
    }
}
