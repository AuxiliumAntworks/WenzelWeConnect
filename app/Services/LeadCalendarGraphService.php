<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;

final class LeadCalendarGraphService
{
    public static function isMissing(string $message): bool {
        $m=mb_strtolower($message);
        foreach([
            'erroritemnotfound',
            'resourcenotfound',
            'resource not found',
            'itemnotfound',
            'item not found',
            'not found',
            'object was not found',
            'specified object was not found',
            'not found in the store',
            'the specified object was not found in the store',
        ] as $needle){
            if($needle!=='' && mb_strpos($m,$needle)!==false) return true;
        }
        return false;
    }

    public static function deleteIfExists(string $access,string $calendarId,string $eventId,?LeadCalendarContext $context=null): bool {
        $calendarId=trim($calendarId); $eventId=trim($eventId);
        if($calendarId==='' || $eventId==='') return false;
        try{
            \App\Services\GraphClient::request('DELETE',($context?$context->calendarUrl($calendarId):'https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId)).'/events/'.rawurlencode($eventId),$access);
            return true;
        }catch(Throwable $e){
            if(\App\Services\LeadCalendarGraphService::isMissing($e->getMessage())) return false;
            throw $e;
        }
    }

    public static function cancelIfExists(string $access,string $calendarId,string $eventId,string $comment='',?LeadCalendarContext $context=null): bool {
        $calendarId=trim($calendarId); $eventId=trim($eventId);
        if($calendarId==='' || $eventId==='') return false;
        $comment=trim($comment);
        if($comment==='') $comment='Der Termin wurde abgesagt.';
        try{
            \App\Services\GraphClient::request('POST',($context?$context->calendarUrl($calendarId):'https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId)).'/events/'.rawurlencode($eventId).'/cancel',$access,['comment'=>$comment]);
            return true;
        }catch(Throwable $cancelError){
            if(\App\Services\LeadCalendarGraphService::isMissing($cancelError->getMessage())) return false;
            try{
                return \App\Services\LeadCalendarGraphService::deleteIfExists($access,$calendarId,$eventId,$context);
            }catch(Throwable $deleteError){
                throw $cancelError;
            }
        }
    }
}
