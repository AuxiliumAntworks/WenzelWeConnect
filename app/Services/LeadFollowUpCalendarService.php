<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use App\Core\Audit;
use App\Services\OfferSettingStore;

final class LeadFollowUpCalendarService
{
    public static function sources(PDO $pdo,array $lead): array {
        $leadId=(int)($lead['id']??0);
        if($leadId<1) return [];
        $status=(string)($lead['status_code']??'');
        if(!empty($lead['deleted_at'])) return [];
        $sources=[];
        // Eine allgemeine Wiedervorlage ist nur bei einem aktiven Lead gültig.
        // Explizite künftige Wiedervorlagen aus dem Bearbeitungsverlauf bleiben
        // auch bei einem historisch bereits als erledigt markierten Lead wirksam.
        $leadFollowUp=trim((string)($lead['follow_up_at']??''));
        if(!in_array($status,['completed','cancelled'],true) && $leadFollowUp!==''){
            $sources['lead:'.$leadId]=[
                'source_type'=>'lead','source_id'=>$leadId,'follow_up_at'=>$leadFollowUp,
                'context'=>'Wiedervorlage aus den Lead-Stammdaten'
            ];
        }
        $st=$pdo->prepare('SELECT id,entry_text,follow_up_at FROM lead_entries WHERE lead_id=:lead_id AND follow_up_at IS NOT NULL ORDER BY follow_up_at ASC,id ASC');
        $st->execute([':lead_id'=>$leadId]);
        $now=new DateTimeImmutable('now',new DateTimeZone('Europe/Vienna'));
        foreach($st->fetchAll() as $entry){
            $entryId=(int)($entry['id']??0); $at=trim((string)($entry['follow_up_at']??''));
            if($entryId<1 || $at==='') continue;
            if(in_array($status,['completed','cancelled'],true)){
                try{$entryDate=new DateTimeImmutable($at,new DateTimeZone('Europe/Vienna'));}catch(Throwable $e){continue;}
                if($entryDate<$now) continue;
            }
            $excerpt=trim(\App\Services\MailEditorService::plain((string)($entry['entry_text']??'')));
            if($excerpt!=='') $excerpt=mb_substr($excerpt,0,500);
            $sources['entry:'.$entryId]=[
                'source_type'=>'entry','source_id'=>$entryId,'follow_up_at'=>$at,
                'context'=>'Wiedervorlage aus dem Bearbeitungsverlauf','excerpt'=>$excerpt
            ];
        }
        return $sources;
    }

    public static function deleteRow(?int $actorId, PDO $pdo,array $row,bool $throw=false): bool {
        try{
            $userId=(int)($row['responsible_user_id']??0);
            $calendarId=trim((string)($row['calendar_id']??''));
            $eventId=trim((string)($row['outlook_event_id']??''));
            if($eventId!=='' && $calendarId!=='' && $userId>0){
                $access=\App\Services\M365LegacyCalendarConnectionService::accessToken($pdo,$userId);
                \App\Services\LeadCalendarGraphService::deleteIfExists($access,$calendarId,$eventId);
            }
            $pdo->prepare('DELETE FROM lead_follow_up_outlook_events WHERE id=:id')->execute([':id'=>(int)$row['id']]);
            return true;
        }catch(Throwable $e){
            try{$pdo->prepare('UPDATE lead_follow_up_outlook_events SET sync_status="error",sync_error=:error,updated_at=NOW() WHERE id=:id')->execute([':error'=>mb_substr($e->getMessage(),0,2000),':id'=>(int)$row['id']]);}catch(Throwable $ignored){}
            Audit::log('lead.outlook.follow_up_delete_failed',$actorId,'lead',(string)($row['lead_id']??''),['source_type'=>$row['source_type']??null,'source_id'=>$row['source_id']??null,'error'=>$e->getMessage()]);
            if($throw) throw $e;
            return false;
        }
    }

    public static function sync(?int $actorId, array $server, PDO $pdo,int $leadId,bool $throw=false): bool {
        try{
            \App\Services\LeadCalendarSchemaService::ensure($pdo);
            $st=$pdo->prepare('SELECT l.*,COALESCE(c.name,"Öffentliche Anfrage / Kunde fehlt") customer_name,o.offer_number FROM leads l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN offers o ON o.id=l.offer_id WHERE l.id=:lead_id LIMIT 1');
            $st->execute([':lead_id'=>$leadId]); $lead=$st->fetch();
            if(!$lead) throw new RuntimeException('Lead für die Wiedervorlagen-Synchronisierung nicht gefunden.');
            $existingStmt=$pdo->prepare('SELECT * FROM lead_follow_up_outlook_events WHERE lead_id=:lead_id ORDER BY id ASC');
            $existingStmt->execute([':lead_id'=>$leadId]);
            $existing=[]; foreach($existingStmt->fetchAll() as $row){$existing[(string)$row['source_type'].':'.(int)$row['source_id']]=$row;}

            if(!\App\Services\LeadCalendarSettingsService::enabled($pdo) || !\App\Services\LeadCalendarSettingsService::followUpEnabled($pdo)){
                return true;
            }
            $sources=\App\Services\LeadFollowUpCalendarService::sources($pdo,$lead);
            $ok=true;
            foreach($existing as $key=>$row){
                if(!isset($sources[$key])){
                    if(!\App\Services\LeadFollowUpCalendarService::deleteRow($actorId, $pdo,$row,false)) $ok=false;
                    unset($existing[$key]);
                }
            }
            if(!$sources) return $ok;
            $userId=(int)($lead['responsible_user_id']??0);
            if($userId<1) throw new RuntimeException('Für die Wiedervorlage ist kein verantwortlicher Benutzer zugeordnet.');
            $access=\App\Services\M365LegacyCalendarConnectionService::accessToken($pdo,$userId);
            $calendarId=\App\Services\LeadCalendarProvisionService::forBucket($actorId, $pdo,$userId,'leads');
            if($calendarId==='') throw new RuntimeException('Der Outlook-Kalender „Wenzel WeLead“ konnte nicht ermittelt werden.');
            $base=trim((string)OfferSettingStore::get($pdo, 'app_url',''));
            if($base==='') $base=((!empty($server['HTTPS'])&&$server['HTTPS']!=='off')?'https':'http').'://'.($server['HTTP_HOST']??'localhost');
            $contactDescription=\App\Views\LeadCalendarDescriptionRenderer::contacts(LeadCalendarContactService::load($pdo, $lead), $leadId, $base);
            $category=\App\Services\LeadCalendarSettingsService::followUpCategory($pdo);
            if(trim((string)$category['name'])!=='') \App\Services\LeadCalendarCategoryService::ensure($actorId, $access,(string)$category['name'],(string)$category['color']);
            $duration=\App\Services\LeadCalendarSettingsService::followUpDuration($pdo);
            foreach($sources as $key=>$source){
                $row=$existing[$key]??null;
                try{
                    $start=new DateTime((string)$source['follow_up_at'],new DateTimeZone('Europe/Vienna'));
                    $end=(clone $start)->modify('+'.$duration.' minutes');
                    $title=trim((string)$lead['customer_name']).' * '.trim((string)$lead['subject']).' * Wiedervorlage';
                    $body="Systemeintrag aus Wenzel WeLead.\nDiese Wiedervorlage wird im Wenzel-System verwaltet.\n\n";
                    $body.='Kunde: '.(string)$lead['customer_name']."\n";
                    $body.='Leadart: '.\App\Services\LeadCatalogService::typeLabel((string)$lead['lead_type_code'])."\n";
                    $body.='Quelle: '.(string)$source['context']."\n";
                    if(!empty($lead['offer_number'])) $body.='Angebot: '.(string)$lead['offer_number']."\n";
                    if(!empty($source['excerpt'])) $body.="\nNotiz:\n".(string)$source['excerpt']."\n";
                    $body.="\n\n".$contactDescription;
                    $payload=[
                        'subject'=>$title,
                        'body'=>['contentType'=>'text','content'=>$body],
                        'start'=>['dateTime'=>$start->format('Y-m-d\TH:i:s'),'timeZone'=>\App\Services\LeadCalendarDateService::graphTimezone()],
                        'end'=>['dateTime'=>$end->format('Y-m-d\TH:i:s'),'timeZone'=>\App\Services\LeadCalendarDateService::graphTimezone()],
                        'showAs'=>'free',
                        'isReminderOn'=>\App\Services\LeadCalendarSettingsService::reminderMinutes($pdo)>0,
                        'reminderMinutesBeforeStart'=>\App\Services\LeadCalendarSettingsService::reminderMinutes($pdo),
                        'sensitivity'=>'normal'
                    ];
                    if(trim((string)$category['name'])!=='') $payload['categories']=[(string)$category['name']];
                    $eventId=trim((string)($row['outlook_event_id']??''));
                    $storedCalendarId=trim((string)($row['calendar_id']??''));
                    $storedUserId=(int)($row['responsible_user_id']??0);
                    if($row && ($storedUserId!==$userId || ($storedCalendarId!=='' && $storedCalendarId!==$calendarId))){
                        if(!\App\Services\LeadFollowUpCalendarService::deleteRow($actorId, $pdo,$row,false)){
                            throw new RuntimeException('Die bestehende Wiedervorlage konnte nicht aus dem bisherigen Outlook-Kalender entfernt werden.');
                        }
                        $row=null; $eventId=''; $storedCalendarId='';
                    }
                    $created=[];
                    if($eventId!==''){
                        try{
                            \App\Services\GraphClient::request('PATCH','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode($eventId),$access,$payload);
                        }catch(Throwable $patchError){
                            if(\App\Services\LeadCalendarGraphService::isMissing($patchError->getMessage())) $eventId=''; else throw $patchError;
                        }
                    }
                    if($eventId===''){
                        $created=\App\Services\GraphClient::request('POST','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events',$access,$payload);
                        $eventId=trim((string)($created['id']??''));
                        if($eventId==='') throw new RuntimeException('Microsoft hat keine Termin-ID für die Wiedervorlage geliefert.');
                    }
                    $eventState=$created;
                    try{$eventState=\App\Services\GraphClient::request('GET','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode($eventId).'?%24select=id,lastModifiedDateTime',$access);}catch(Throwable $ignored){}
                    $eventModified=\App\Services\LeadCalendarDateService::isoToDatabase((string)($eventState['lastModifiedDateTime']??''));
                    $sql='INSERT INTO lead_follow_up_outlook_events (lead_id,source_type,source_id,responsible_user_id,follow_up_at,calendar_id,outlook_event_id,outlook_event_modified_at,sync_status,sync_error,last_synced_at,created_at,updated_at) VALUES (:lead_id,:source_type,:source_id,:user_id,:follow_up_at,:calendar_id,:event_id,:event_modified,"synced",NULL,NOW(),NOW(),NOW()) ON DUPLICATE KEY UPDATE lead_id=VALUES(lead_id),responsible_user_id=VALUES(responsible_user_id),follow_up_at=VALUES(follow_up_at),calendar_id=VALUES(calendar_id),outlook_event_id=VALUES(outlook_event_id),outlook_event_modified_at=VALUES(outlook_event_modified_at),sync_status="synced",sync_error=NULL,last_synced_at=NOW(),updated_at=NOW()';
                    $pdo->prepare($sql)->execute([
                        ':lead_id'=>$leadId,':source_type'=>$source['source_type'],':source_id'=>$source['source_id'],':user_id'=>$userId,
                        ':follow_up_at'=>$start->format('Y-m-d H:i:s'),':calendar_id'=>$calendarId,':event_id'=>$eventId,':event_modified'=>$eventModified
                    ]);
                }catch(Throwable $sourceError){
                    $ok=false;
                    $sql='INSERT INTO lead_follow_up_outlook_events (lead_id,source_type,source_id,responsible_user_id,follow_up_at,sync_status,sync_error,created_at,updated_at) VALUES (:lead_id,:source_type,:source_id,:user_id,:follow_up_at,"error",:error,NOW(),NOW()) ON DUPLICATE KEY UPDATE lead_id=VALUES(lead_id),responsible_user_id=VALUES(responsible_user_id),follow_up_at=VALUES(follow_up_at),sync_status="error",sync_error=VALUES(sync_error),updated_at=NOW()';
                    $pdo->prepare($sql)->execute([':lead_id'=>$leadId,':source_type'=>$source['source_type'],':source_id'=>$source['source_id'],':user_id'=>$userId,':follow_up_at'=>$source['follow_up_at'],':error'=>mb_substr($sourceError->getMessage(),0,2000)]);
                    Audit::log('lead.outlook.follow_up_sync_failed',$actorId,'lead',(string)$leadId,['source_type'=>$source['source_type'],'source_id'=>$source['source_id'],'error'=>$sourceError->getMessage()]);
                    if($throw) throw $sourceError;
                }
            }
            if($ok) Audit::log('lead.outlook.follow_up_synced',$actorId,'lead',(string)$leadId,['count'=>count($sources),'calendar'=>'Wenzel WeLead']);
            return $ok;
        }catch(Throwable $e){
            Audit::log('lead.outlook.follow_up_sync_failed',$actorId,'lead',(string)$leadId,['error'=>$e->getMessage()]);
            if($throw) throw $e;
            return false;
        }
    }
}
