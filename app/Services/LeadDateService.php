<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use DateTimeImmutable;
use DateTimeZone;

final class LeadDateService
{
    public static function local(array $lead, string $field): ?DateTimeImmutable
    {
        $raw=trim((string)($lead[$field] ?? ''));
        if($raw==='') return null;
        $appTz=new DateTimeZone(defined('WENZEL_APP_TIMEZONE') ? WENZEL_APP_TIMEZONE : 'Europe/Vienna');
        $sourceTz=$appTz;
        if((string)($lead['source'] ?? '')==='outlook_mail' && $field==='start_at'){
            $meta=[];
            $decoded=json_decode((string)($lead['metadata_json'] ?? ''),true);
            if(is_array($decoded)) $meta=$decoded;
            if((int)($meta['datetime_schema_version'] ?? 0)<2){
                $sourceTz=new DateTimeZone('UTC');
            }
        }
        try{
            $dt=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$raw,$sourceTz);
            if(!$dt){$dt=new DateTimeImmutable($raw,$sourceTz);}
            return $dt->setTimezone($appTz);
        }catch(Throwable){return null;}
    }

    public static function format(array $lead, string $field, string $format='d.m.Y H:i', string $fallback='—'): string
    {
        $dt=self::local($lead,$field);
        return $dt ? $dt->format($format) : $fallback;
    }

    public static function activity(array $lead): ?DateTimeImmutable
    {
        return !empty($lead['start_at'])
            ? self::local($lead,'start_at')
            : self::local($lead,'created_at');
    }
}
