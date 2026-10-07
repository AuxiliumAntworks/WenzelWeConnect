<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Services\OfferSettingStore;

final class LeadCalendarSettingsService
{
    public static function get(PDO $pdo, string $key,string $default=''): string { return trim((string)OfferSettingStore::get($pdo, $key,$default)); }

    public static function enabled(PDO $pdo): bool { return \App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_sync_enabled','1')==='1'; }

    public static function typeEnabled(PDO $pdo, string $type): bool {
        $raw=\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_sync_types','phone,appointment,mail,request,comment,introduction');
        $types=array_values(array_filter(array_map('trim',explode(',',$raw))));
        return in_array($type,$types,true);
    }

    public static function duration(PDO $pdo, string $type): int {
        $key=$type==='appointment'?'lead_calendar_duration_appointment':($type==='phone'?'lead_calendar_duration_phone':'lead_calendar_duration_mail');
        $fallback=$type==='appointment'?'60':'30';
        return max(5,min(480,(int)\App\Services\LeadCalendarSettingsService::get($pdo, $key,$fallback)));
    }

    public static function reminderMinutes(PDO $pdo): int { return max(0,min(10080,(int)\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_reminder_minutes','15'))); }

    public static function reverseEnabled(PDO $pdo): bool { return \App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_reverse_sync_enabled','1')==='1'; }

    public static function reverseTitleEnabled(PDO $pdo): bool { return \App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_reverse_sync_title','0')==='1'; }

    public static function autoEnabled(PDO $pdo): bool { return \App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_auto_sync_enabled','1')==='1'; }

    public static function deltaMinutes(PDO $pdo): int { return max(5,min(1440,(int)\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_delta_interval_minutes','10'))); }

    public static function conflictMinutes(PDO $pdo): int { return max(0,min(1440,(int)\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_conflict_minutes','5'))); }

    public static function followUpEnabled(PDO $pdo): bool { return \App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_follow_up_sync_enabled','1')==='1'; }

    public static function followUpDuration(PDO $pdo): int { return max(5,min(480,(int)\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_duration_follow_up','30'))); }

    public static function followUpCategory(PDO $pdo,?int $tenant=null): array {
        return LeadCalendarLabels::category($pdo,[
            'name'=>\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_category_follow_up_name','Wenzel – Wiedervorlage'),
            'color'=>\App\Services\LeadCalendarSettingsService::get($pdo, 'lead_calendar_category_follow_up_color','preset1')
        ],$tenant);
    }
}
