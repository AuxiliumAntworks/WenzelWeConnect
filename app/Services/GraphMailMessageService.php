<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use DateTime;
use DateTimeZone;

final class GraphMailMessageService
{
    public static function recipientsText(array $items): string
    {
        $parts=[];
        foreach($items as $item){
            $addr=is_array($item['emailAddress']??null)?$item['emailAddress']:[];
            $name=trim((string)($addr['name']??''));
            $mail=trim((string)($addr['address']??''));
            if($mail==='') continue;
            $parts[]=$name!==''?$name.' <'.$mail.'>':$mail;
        }
        return implode(', ',$parts);
    }

    public static function addressText(?array $from): string
    {
        $addr=is_array($from['emailAddress']??null)?$from['emailAddress']:[];
        $name=trim((string)($addr['name']??''));
        $mail=trim((string)($addr['address']??''));
        if($mail==='') return '';
        return $name!==''?$name.' <'.$mail.'>':$mail;
    }

    public static function addressParts(?array $from): array
    {
        $addr=is_array($from['emailAddress']??null)?$from['emailAddress']:[];
        return [
            'name'=>trim((string)($addr['name']??'')),
            'email'=>mb_strtolower(trim((string)($addr['address']??'')),'UTF-8'),
        ];
    }

    public static function dateToDatabase(?string $iso): ?string
    {
        $iso=trim((string)$iso);
        if($iso==='') return null;
        try {
            $dt=new DateTime($iso);
            $dt->setTimezone(new DateTimeZone(defined('WENZEL_APP_TIMEZONE') ? WENZEL_APP_TIMEZONE : 'Europe/Vienna'));
            return $dt->format('Y-m-d H:i:s');
        } catch(Throwable $e){ return null; }
    }
}
