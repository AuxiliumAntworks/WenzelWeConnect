<?php
declare(strict_types=1);

namespace App\Services;


final class LeadCalendarBucketService
{
    public static function name(string $bucket): string {
        return $bucket === 'appointments' ? 'Wenzel WeConnect' : 'Wenzel WeLead';
    }

    public static function forType(string $leadType): string {
        return $leadType === 'appointment' ? 'appointments' : 'leads';
    }

    public static function forLead(array $lead): string {
        return \App\Services\LeadCalendarBucketService::forType((string)($lead['lead_type_code'] ?? ''));
    }
}
