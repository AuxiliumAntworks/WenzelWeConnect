<?php
declare(strict_types=1);

namespace App\Services;


final class LeadCalendarInboxService
{
    public static function upsert(\PDO $pdo,int $userId,string $calendarId,string $eventId,array $event): bool {
        if($eventId==='') return false;
        $categories=array_map(static fn($v)=>mb_strtolower(trim((string)$v),'UTF-8'),is_array($event['categories']??null)?$event['categories']:[]);
        $bodyPreview=trim((string)($event['bodyPreview']??''));
        if(in_array('angebot gesendet',$categories,true) || stripos($bodyPreview,'Systemeintrag aus Wenzel Offer')!==false || stripos($bodyPreview,'Systemeintrag aus Wenzel WeLead')!==false) return false;
        $start=\App\Services\LeadCalendarDateService::fromGraph(is_array($event['start']??null)?$event['start']:null);
        $end=\App\Services\LeadCalendarDateService::fromGraph(is_array($event['end']??null)?$event['end']:null);
        if(!$start || !$end) return false;
        $modified=\App\Services\LeadCalendarDateService::isoToDatabase((string)($event['lastModifiedDateTime']??''));
        $subject=trim((string)($event['subject']??'')); if($subject==='')$subject='Outlook-Termin';
        $sql='INSERT INTO lead_outlook_inbox (user_id,calendar_id,outlook_event_id,subject,body_preview,start_at,end_at,outlook_modified_at,status,created_at,updated_at) VALUES (:uid,:cid,:eid,:subject,:body,:start_at,:end_at,:modified,"pending",NOW(),NOW()) ON DUPLICATE KEY UPDATE subject=VALUES(subject),body_preview=VALUES(body_preview),start_at=VALUES(start_at),end_at=VALUES(end_at),outlook_modified_at=VALUES(outlook_modified_at),updated_at=NOW()';
        $pdo->prepare($sql)->execute([':uid'=>$userId,':cid'=>$calendarId,':eid'=>$eventId,':subject'=>$subject,':body'=>$bodyPreview!==''?$bodyPreview:null,':start_at'=>$start->format('Y-m-d H:i:s'),':end_at'=>$end->format('Y-m-d H:i:s'),':modified'=>$modified]);
        return true;
    }
}
