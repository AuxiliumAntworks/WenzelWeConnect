<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use DateTime;
use DateTimeZone;

final class LeadCalendarDateService
{
    public static function appTimezone(): string {
        return defined('WENZEL_APP_TIMEZONE') ? WENZEL_APP_TIMEZONE : 'Europe/Vienna';
    }

    public static function graphTimezone(): string {
        $tz=\App\Services\LeadCalendarDateService::appTimezone();
        return match($tz){
            'Europe/Vienna','Europe/Berlin','Europe/Rome','Europe/Zurich','Europe/Stockholm','Europe/Amsterdam' => 'W. Europe Standard Time',
            default => $tz,
        };
    }

    public static function fromGraph(?array $value): ?DateTime {
        if(!$value || empty($value['dateTime'])) return null;
        $raw=(string)$value['dateTime']; $tzName=trim((string)($value['timeZone']??\App\Services\LeadCalendarDateService::appTimezone())) ?: \App\Services\LeadCalendarDateService::appTimezone();
        if($tzName==='W. Europe Standard Time'){$tzName='Europe/Vienna';}
        try{ $tz=new DateTimeZone($tzName); }catch(Throwable $e){ $tz=new DateTimeZone(\App\Services\LeadCalendarDateService::appTimezone()); }
        try{ $dt=new DateTime($raw,$tz); }catch(Throwable $e){ return null; }
        $dt->setTimezone(new DateTimeZone(\App\Services\LeadCalendarDateService::appTimezone())); return $dt;
    }

    public static function isoToDatabase(?string $value): ?string {
        $value=trim((string)$value); if($value==='') return null;
        try{$dt=new DateTime($value);$dt->setTimezone(new DateTimeZone(\App\Services\LeadCalendarDateService::appTimezone()));return $dt->format('Y-m-d H:i:s');}catch(Throwable $e){return null;}
    }
}
