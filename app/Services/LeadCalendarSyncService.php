<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use DateTime;
use DateTimeZone;
use App\Core\Audit;
use App\Core\DatabaseSchema;
use App\Services\OfferSettingStore;

final class LeadCalendarSyncService
{
    public static function sync(?int $actorId, array $server, \PDO $pdo,int $leadId,bool $throw=false,bool $appointmentChanged=false): bool {
        try{
            \App\Services\LeadCalendarSchemaService::ensure($pdo);
            $st=$pdo->prepare('SELECT l.*,COALESCE(c.name,"Öffentliche Anfrage / Kunde fehlt") customer_name,o.offer_number,o.title offer_title FROM leads l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN offers o ON o.id=l.offer_id WHERE l.id=:lead_id LIMIT 1');
            $st->execute([':lead_id'=>$leadId]); $lead=$st->fetch(); if(!$lead) throw new RuntimeException('Lead nicht gefunden.');
            $lead=LeadCalendarContext::protectLead($pdo,$lead,$actorId);
            $leadType=(string)$lead['lead_type_code'];
            $isOfferSent=(string)($lead['source'] ?? '') === 'offer_mail';
            if((string)($lead['status_code'] ?? '')==='cancelled' && !$isOfferSent){
                return \App\Services\LeadCalendarSyncService::cancel($actorId, $server, $pdo,$leadId,$throw);
            }
            // Ein bereits bestehender Kundentermin wird nur dann an Microsoft
            // übertragen, wenn beim Speichern tatsächlich terminrelevante Daten
            // geändert wurden. Reine Status-, Ergebnis- oder Wiedervorlagenänderungen
            // dürfen keine erneute Terminmail an Teilnehmer auslösen.
            if($leadType==='appointment' && !$isOfferSent && !$appointmentChanged){
                Audit::log('lead.outlook.appointment_unchanged_skipped',$actorId,'lead',(string)$leadId,[
                    'reason'=>'no_saved_appointment_change',
                    'event_linked'=>trim((string)($lead['outlook_event_id']??''))!==''
                ]);
                return \App\Services\LeadFollowUpCalendarService::sync($actorId, $server, $pdo,$leadId,false);
            }
            // Angebotsversände sind eine eigene, geschützte Kalenderkategorie.
            // Sie werden immer synchronisiert, sobald die globale Kalendersynchronisierung aktiv ist.
            if(!\App\Services\LeadCalendarSettingsService::enabled($pdo) || (!$isOfferSent && !\App\Services\LeadCalendarSettingsService::typeEnabled($pdo, $leadType))){
                LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_sync_status="not_required",outlook_sync_error=NULL WHERE id=:lead_id',[':lead_id'=>$leadId],$calendarContext??null);
                return \App\Services\LeadFollowUpCalendarService::sync($actorId, $server, $pdo,$leadId,false);
            }
            $userId=(int)($lead['responsible_user_id']??0); if($userId<1) throw new RuntimeException('Kein verantwortlicher Benutzer zugeordnet.');
            $startSource=(string)($lead['start_at']??'');
            if($startSource==='') $startSource=(string)($lead['follow_up_at']??'');
            if($startSource==='') $startSource=(string)($lead['created_at']??'');
            if($startSource==='') throw new RuntimeException('Für die Kalendersynchronisierung ist kein Datum verfügbar.');
            $start=new DateTime($startSource,new DateTimeZone('Europe/Vienna'));
            $duration=\App\Services\LeadCalendarSettingsService::duration($pdo, $leadType);
            $end=!empty($lead['end_at'])?new DateTime((string)$lead['end_at'],new DateTimeZone('Europe/Vienna')):(clone $start)->modify('+'.$duration.' minutes');
            if($end<=$start) $end=(clone $start)->modify('+'.$duration.' minutes');
            $calendarBucket=LeadCalendarBucketService::forLead($lead); $calendarContext=LeadCalendarContext::forLead($pdo,$lead,$calendarBucket); $lead=$calendarContext->protectForOwner($lead); $access=$calendarContext->token(); $calendarId=$calendarContext->calendar($actorId,$calendarBucket);
            $base=trim((string)OfferSettingStore::get($pdo, 'app_url','')); if($base==='') $base=((!empty($server['HTTPS'])&&$server['HTTPS']!=='off')?'https':'http').'://'.($server['HTTP_HOST']??'localhost');
            $base=LeadCalendarLabels::baseUrl($pdo,(int)($lead['tenant_id']??0),$base);
            if($isOfferSent){
                $offerNumber=trim((string)($lead['offer_number']??''));
                $offerTitle=trim((string)($lead['offer_title']??''));
                $title=trim((string)$lead['customer_name']).' * Angebot '.($offerNumber!==''?$offerNumber:'ohne Nummer').' * '.($offerTitle!==''?$offerTitle.' ':'').'gesendet';
                $body=LeadCalendarLabels::intro($pdo,$calendarContext,false);
                $body.='Kunde: '.(string)$lead['customer_name']."\n";
                if($offerNumber!=='') $body.='Angebot: '.$offerNumber."\n";
                if($offerTitle!=='') $body.='Titel: '.$offerTitle."\n";
                $body.="\nAngebot öffnen: ".rtrim($base,'/').'/system/offers/show?id='.(int)$lead['offer_id'];
            }else{
                $title=trim((string)$lead['customer_name']).' * '.trim((string)$lead['subject']).' * '.\App\Services\LeadCatalogService::typeLabel((string)$lead['lead_type_code']);

                $publicDescription=trim(LeadContentService::text($lead['description']??''));

                $body='Kunde: '.(string)$lead['customer_name']."\n";
                if(!empty($lead['offer_number'])) $body.='Angebot: '.(string)$lead['offer_number']."\n";
                $body.='Terminart: '.\App\Services\LeadCatalogService::typeLabel((string)$lead['lead_type_code']);
                if($publicDescription!=='') $body.="\n\n".$publicDescription;
            }
            $body.="\n\n".\App\Views\LeadCalendarDescriptionRenderer::contacts(LeadCalendarContactService::load($pdo, $lead), $leadId, $base, \App\Tenancy\LeadTenantMode::enabled()?(int)$lead['tenant_id']:null);
            $appointmentWithoutReminder=(!$isOfferSent && $leadType==='appointment');
            $payload=['subject'=>$title,'body'=>['contentType'=>'text','content'=>$body],'start'=>['dateTime'=>$start->format('Y-m-d\TH:i:s'),'timeZone'=>\App\Services\LeadCalendarDateService::graphTimezone()],'end'=>['dateTime'=>$end->format('Y-m-d\TH:i:s'),'timeZone'=>\App\Services\LeadCalendarDateService::graphTimezone()],'showAs'=>$isOfferSent?'free':'busy','isReminderOn'=>($isOfferSent||$appointmentWithoutReminder)?false:(\App\Services\LeadCalendarSettingsService::reminderMinutes($pdo)>0),'reminderMinutesBeforeStart'=>($isOfferSent||$appointmentWithoutReminder)?0:\App\Services\LeadCalendarSettingsService::reminderMinutes($pdo)];
            if(!$isOfferSent && $leadType==='appointment'){
                $isTeams=!empty($lead['is_teams_meeting']);
                if($isTeams){
                    $payload['isOnlineMeeting']=true;
                    $payload['onlineMeetingProvider']='teamsForBusiness';
                    $payload['location']=['displayName'=>'Microsoft Teams'];
                }elseif(trim((string)($lead['location']??''))!==''){
                    $payload['location']=['displayName'=>trim((string)$lead['location'])];
                }
            }
            // Only explicit appointment participants receive Outlook invitations.
            // Other lead types are internal calendar notes, even with stored attendees.
            if(!$isOfferSent && $leadType==='appointment'){$organizerEmail='';$mailStmt=$pdo->prepare('SELECT microsoft_email FROM user_m365_calendar_connections WHERE user_id=:uid LIMIT 1');$mailStmt->execute([':uid'=>$userId]);$organizerEmail=(string)($mailStmt->fetchColumn()?:'');if($calendarContext->binding)$organizerEmail=$calendarContext->sharedMailbox()?$calendarContext->binding['mailbox_context']['graph_user']:$calendarContext->binding['microsoft_email'];$payload['attendees']=\App\Services\LeadAttendeeService::graphPayload($pdo,$leadId,$organizerEmail,\App\Tenancy\LeadRecordAccess::forRecord($pdo,$calendarContext->user,$leadId));}
            $category=\App\Services\LeadCalendarCategoryService::config($pdo, $leadType,$isOfferSent,(int)($calendarContext->binding['tenant_id']??0));
            if(trim((string)$category['name'])!==''){
                LeadCalendarMutation::authorize($pdo,$actorId,$leadId,$calendarContext);
                \App\Services\LeadCalendarCategoryService::ensure($actorId, $access,(string)$category['name'],(string)$category['color'],$calendarContext);
                $payload['categories']=[(string)$category['name']];
            }
            if($isOfferSent){$payload['sensitivity']='normal';}
            $eventId=trim((string)($lead['outlook_event_id']??''));
            $storedCalendarId=trim((string)($lead['outlook_calendar_id']??''));
            if($eventId!=='' && $storedCalendarId!=='' && $storedCalendarId!==$calendarId){
                // Der Lead gehört nach der neuen Zwei-Kalender-Logik in einen anderen Outlook-Kalender.
                // Event-IDs sind kalenderbezogen; deshalb wird im Zielkalender ein neues Ereignis angelegt.
                $eventId='';
            }
            if($eventId!==''){
                try{
                    LeadCalendarMutation::authorize($pdo,$actorId,$leadId,$calendarContext);
                    \App\Services\GraphClient::request('PATCH',$calendarContext->calendarUrl($calendarId).'/events/'.rawurlencode($eventId),$access,$payload);
                }catch(Throwable $patchError){
                    $message=$patchError->getMessage();
                    if(\App\Services\LeadCalendarGraphService::isMissing($message)){
                        // Der in Wenzel gespeicherte Outlook-Termin existiert nicht mehr.
                        // In diesem Fall darf nicht auf dem alten Objekt gepatcht werden;
                        // stattdessen wird unten ein neuer Outlook-Termin angelegt.
                        LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_event_id=NULL,outlook_event_modified_at=NULL,outlook_sync_status="deleted_in_outlook",outlook_sync_error=:error,outlook_change_source="outlook",updated_at=NOW() WHERE id=:lead_id',[':error'=>'Der verknüpfte Outlook-Termin wurde in Outlook nicht gefunden und wird neu angelegt.',':lead_id'=>$leadId],$calendarContext??null);
                        $eventId='';
                    }else{ throw $patchError; }
                }
            }
            $created=[];
            if($eventId===''){
                $access=$calendarContext->token();LeadCalendarMutation::authorize($pdo,$actorId,$leadId,$calendarContext);
                $created=\App\Services\GraphClient::request('POST',$calendarContext->calendarUrl($calendarId).'/events',$access,$payload);
                $eventId=(string)($created['id']??''); if($eventId==='') throw new RuntimeException('Microsoft hat keine Termin-ID geliefert.');
            }
            $eventState=$created;
            try{$eventState=\App\Services\GraphClient::request('GET',$calendarContext->calendarUrl($calendarId).'/events/'.rawurlencode($eventId).'?%24select=id,lastModifiedDateTime,isOnlineMeeting,onlineMeeting,onlineMeetingUrl',$access);}catch(Throwable $ignored){}
            $eventModified=\App\Services\LeadCalendarDateService::isoToDatabase((string)($eventState['lastModifiedDateTime']??''));
            $teamsJoinUrl=trim((string)($eventState['onlineMeeting']['joinUrl']??$eventState['onlineMeetingUrl']??$lead['teams_join_url']??''));
            $teamsMeetingId=trim((string)($eventState['onlineMeeting']['conferenceId']??$lead['teams_online_meeting_id']??''));
            $bindingUpdate=DatabaseSchema::hasColumn($pdo,'leads','outlook_binding_id')?',outlook_binding_id='.$calendarContext->id():'';
            LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_calendar_id=:calendar_id'.$bindingUpdate.',outlook_event_id=:event_id,teams_join_url=:teams_join_url,teams_online_meeting_id=:teams_meeting_id,outlook_sync_status="synced",outlook_last_synced_at=NOW(),outlook_event_modified_at=:event_modified,outlook_change_source="wenzel",outlook_conflict_data=NULL,outlook_sync_error=NULL WHERE id=:lead_id',[':calendar_id'=>$calendarId,':event_id'=>$eventId,':teams_join_url'=>$teamsJoinUrl!==''?$teamsJoinUrl:null,':teams_meeting_id'=>$teamsMeetingId!==''?$teamsMeetingId:null,':event_modified'=>$eventModified,':lead_id'=>$leadId],$calendarContext??null);
            if(!$calendarContext->binding)$pdo->prepare('UPDATE user_m365_calendar_connections SET last_synced_at=NOW(),connection_status="connected",last_error=NULL,updated_at=NOW() WHERE user_id=:user_id')->execute([':user_id'=>$userId]);
            Audit::log('lead.outlook.synced',$actorId,'lead',(string)$leadId,['calendar'=>$calendarContext->name($calendarBucket)]);
            return \App\Services\LeadFollowUpCalendarService::sync($actorId, $server, $pdo,$leadId,false);
        }catch(Throwable $e){
            try{LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_sync_status="error",outlook_sync_error=:error WHERE id=:lead_id',[':error'=>mb_substr($e->getMessage(),0,2000),':lead_id'=>$leadId],$calendarContext??null);}catch(Throwable $ignored){}
            Audit::log('lead.outlook.sync_failed',$actorId,'lead',(string)$leadId,['error'=>$e->getMessage()]); if($throw) throw $e; return false;
        }
    }

    public static function pull(?int $actorId, array $server, \PDO $pdo,int $leadId,bool $throw=false): string {
        try{
            \App\Services\LeadCalendarSchemaService::ensure($pdo);
            if(!\App\Services\LeadCalendarSettingsService::reverseEnabled($pdo)) return 'disabled';
            $st=$pdo->prepare('SELECT * FROM leads WHERE id=:lead_id LIMIT 1');$st->execute([':lead_id'=>$leadId]);$lead=$st->fetch();
            if(!$lead) throw new RuntimeException('Lead nicht gefunden.');
            $lead=LeadCalendarContext::protectLead($pdo,$lead,$actorId);
            if((string)($lead['source'] ?? '') === 'offer_mail'){ return \App\Services\LeadCalendarSyncService::sync($actorId, $server, $pdo,$leadId,false)?'updated':'failed'; }
            $eventId=trim((string)($lead['outlook_event_id']??''));$calendarId=trim((string)($lead['outlook_calendar_id']??''));
            if($eventId===''||$calendarId==='') return 'not_linked';
            $userId=(int)($lead['responsible_user_id']??0);if($userId<1) throw new RuntimeException('Kein verantwortlicher Benutzer zugeordnet.');
            $calendarContext=LeadCalendarContext::forLead($pdo,$lead,LeadCalendarBucketService::forLead($lead),existingOnly:true);$access=$calendarContext->token();
            try{
                $event=\App\Services\GraphClient::request('GET',$calendarContext->calendarUrl($calendarId).'/events/'.rawurlencode($eventId).'?%24select=id,subject,start,end,lastModifiedDateTime,isCancelled,attendees,location,isOnlineMeeting,onlineMeeting,onlineMeetingUrl',$access);
            }catch(Throwable $e){
                $msg=$e->getMessage();
                if(\App\Services\LeadCalendarGraphService::isMissing($msg)){
                    LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_sync_status="deleted_in_outlook",outlook_last_pulled_at=NOW(),outlook_change_source="outlook",outlook_sync_error=:error WHERE id=:lead_id',[':error'=>'Der verknüpfte Outlook-Termin wurde gelöscht oder in Outlook nicht gefunden.',':lead_id'=>$leadId],$calendarContext??null);
                    Audit::log('lead.outlook.deleted',$actorId,'lead',(string)$leadId,['graph_error'=>$msg]); return 'deleted';
                }
                throw $e;
            }
            $eventModified=\App\Services\LeadCalendarDateService::isoToDatabase((string)($event['lastModifiedDateTime']??''));
            $storedModified=(string)($lead['outlook_event_modified_at']??'');
            if($eventModified && $storedModified && strtotime($eventModified)<=strtotime($storedModified)){
                LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_last_pulled_at=NOW(),outlook_sync_status="synced",outlook_sync_error=NULL WHERE id=:lead_id',[':lead_id'=>$leadId],$calendarContext??null); return 'unchanged';
            }
            $start=\App\Services\LeadCalendarDateService::fromGraph(is_array($event['start']??null)?$event['start']:null);
            $end=\App\Services\LeadCalendarDateService::fromGraph(is_array($event['end']??null)?$event['end']:null);
            if(!$start||!$end) throw new RuntimeException('Outlook-Termin enthält kein gültiges Datum.');
            $lastSync=(string)($lead['outlook_last_synced_at']??'');
            $leadUpdated=(string)($lead['updated_at']??'');
            $conflictSeconds=\App\Services\LeadCalendarSettingsService::conflictMinutes($pdo)*60; $localChanged=$lastSync!==''&&$leadUpdated!==''&&strtotime($leadUpdated)>strtotime($lastSync)+2; if($localChanged && $eventModified && $conflictSeconds>0){$localChanged=abs(strtotime($leadUpdated)-strtotime($eventModified))<=$conflictSeconds;}
            if($localChanged){
                $conflict=['outlook_start'=>$start->format('Y-m-d H:i:s'),'outlook_end'=>$end->format('Y-m-d H:i:s'),'outlook_subject'=>(string)($event['subject']??''),'outlook_modified'=>$eventModified,'wenzel_start'=>$lead['start_at']??null,'wenzel_end'=>$lead['end_at']??null,'wenzel_updated'=>$leadUpdated];
                LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_sync_status="conflict",outlook_last_pulled_at=NOW(),outlook_conflict_data=:conflict,outlook_sync_error=:error WHERE id=:lead_id',[':conflict'=>json_encode($conflict,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),':error'=>LeadCalendarLabels::conflict($pdo,$calendarContext),':lead_id'=>$leadId],$calendarContext??null);
                Audit::log('lead.outlook.conflict',$actorId,'lead',(string)$leadId,$conflict); return 'conflict';
            }
            $subject=trim((string)($event['subject']??''));
            $isTeamsEvent=!empty($event['isOnlineMeeting']) || !empty($event['onlineMeeting']['joinUrl']) || !empty($event['onlineMeetingUrl']);
            $teamsJoinUrl=trim((string)($event['onlineMeeting']['joinUrl']??$event['onlineMeetingUrl']??''));
            $teamsMeetingId=trim((string)($event['onlineMeeting']['conferenceId']??''));
            $eventLocation=trim((string)($event['location']['displayName']??''));
            if($isTeamsEvent && $eventLocation==='') $eventLocation='Microsoft Teams';
            $params=[':start_at'=>$start->format('Y-m-d H:i:s'),':end_at'=>$end->format('Y-m-d H:i:s'),':event_modified'=>$eventModified,':is_teams_meeting'=>$isTeamsEvent?1:0,':teams_join_url'=>$teamsJoinUrl!==''?$teamsJoinUrl:null,':teams_meeting_id'=>$teamsMeetingId!==''?$teamsMeetingId:null,':location'=>$eventLocation!==''?$eventLocation:($lead['location']??null),':lead_id'=>$leadId];
            $set='start_at=:start_at,end_at=:end_at,location=:location,is_teams_meeting=:is_teams_meeting,teams_join_url=:teams_join_url,teams_online_meeting_id=:teams_meeting_id,outlook_sync_status="synced",outlook_last_synced_at=NOW(),outlook_last_pulled_at=NOW(),outlook_event_modified_at=:event_modified,outlook_change_source="outlook",outlook_conflict_data=NULL,outlook_sync_error=NULL';
            if(\App\Services\LeadCalendarSettingsService::reverseTitleEnabled($pdo) && $subject!==''){$set.=',subject=:subject';$params[':subject']=$subject;}
            LeadCalendarMutation::run($pdo,$actorId,$leadId,function()use($pdo,$actorId,$leadId,$set,$params,$calendarContext,$event):void {
            LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET '.$set.',updated_at=NOW() WHERE id=:lead_id',$params,$calendarContext);
            if(isset($event['attendees']) && is_array($event['attendees'])) \App\Services\LeadAttendeeService::syncFromGraph($pdo,$leadId,$event['attendees'],\App\Tenancy\LeadRecordAccess::forRecord($pdo,$actorId?:$calendarContext->user,$leadId));
            },$calendarContext);
            if(!$calendarContext->binding)$pdo->prepare('UPDATE user_m365_calendar_connections SET last_synced_at=NOW(),connection_status="connected",last_error=NULL,updated_at=NOW() WHERE user_id=:user_id')->execute([':user_id'=>$userId]);
            CustomerActivityNotificationService::notify($pdo,'customer_lead_changed',$leadId,$actorId,'Termin aus Outlook aktualisiert.');
            Audit::log('lead.outlook.pulled',$actorId,'lead',(string)$leadId,['start_at'=>$params[':start_at'],'end_at'=>$params[':end_at'],'title_synced'=>\App\Services\LeadCalendarSettingsService::reverseTitleEnabled($pdo)]); return 'updated';
        }catch(Throwable $e){
            try{LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_sync_status="error",outlook_last_pulled_at=NOW(),outlook_sync_error=:error WHERE id=:lead_id',[':error'=>mb_substr($e->getMessage(),0,2000),':lead_id'=>$leadId],$calendarContext??null);}catch(Throwable $ignored){}
            Audit::log('lead.outlook.pull_failed',$actorId,'lead',(string)$leadId,['error'=>$e->getMessage()]); if($throw) throw $e; return 'error';
        }
    }

    public static function pullAll(?int $actorId, array $server, \PDO $pdo,?int $userId=null): array {
        \App\Services\LeadCalendarSchemaService::ensure($pdo);
        $sql='SELECT id FROM leads WHERE outlook_event_id IS NOT NULL AND outlook_event_id<>""';$params=[]; if(DatabaseSchema::hasColumn($pdo, 'leads','deleted_at')){$sql.=' AND deleted_at IS NULL';}
        if($userId){$sql.=' AND responsible_user_id=:user_id';$params[':user_id']=$userId;}$sql.=' ORDER BY id ASC';
        $st=$pdo->prepare($sql);$st->execute($params);$result=['updated'=>0,'unchanged'=>0,'conflict'=>0,'deleted'=>0,'failed'=>0,'not_linked'=>0,'disabled'=>0];
        foreach($st->fetchAll() as $row){$status=\App\Services\LeadCalendarSyncService::pull($actorId, $server, $pdo,(int)$row['id'],false);if(isset($result[$status]))$result[$status]++;else$result['failed']++;}
        return $result;
    }

    public static function cancel(?int $actorId, array $server, \PDO $pdo,int $leadId,bool $throw=false): bool {
        try{
            \App\Services\LeadCalendarSchemaService::ensure($pdo);
            $st=$pdo->prepare('SELECT * FROM leads WHERE id=:lead_id LIMIT 1');
            $st->execute([':lead_id'=>$leadId]);
            $lead=$st->fetch();
            if(!$lead) throw new RuntimeException('Lead nicht gefunden.');
            $lead=LeadCalendarContext::protectLead($pdo,$lead,$actorId);
            $calendarId=trim((string)($lead['outlook_calendar_id']??''));
            $eventId=trim((string)($lead['outlook_event_id']??''));
            $deleted=false;
            if($calendarId!=='' && $eventId!==''){
                $userId=(int)($lead['responsible_user_id']??0);
                if($userId<1) throw new RuntimeException('Kein verantwortlicher Benutzer zugeordnet.');
                $calendarContext=LeadCalendarContext::forLead($pdo,$lead,LeadCalendarBucketService::forLead($lead),existingOnly:true);$access=$calendarContext->token();
                $comment=LeadCalendarLabels::cancellation($pdo,$calendarContext);
                $subject=trim((string)($lead['subject']??''));
                if($subject!=='') $comment.="\n\n".$subject;
                LeadCalendarMutation::authorize($pdo,$actorId,$leadId,$calendarContext);
                $deleted=\App\Services\LeadCalendarGraphService::cancelIfExists($access,$calendarId,$eventId,$comment,$calendarContext);
            }
            LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_event_id=NULL,outlook_event_modified_at=NULL,teams_join_url=NULL,teams_online_meeting_id=NULL,outlook_sync_status=:status,outlook_sync_error=NULL,outlook_change_source="wenzel",outlook_last_synced_at=NOW(),updated_at=NOW() WHERE id=:lead_id',[
                ':status'=>$deleted?'cancelled':'not_required',
                ':lead_id'=>$leadId,
            ],$calendarContext??null);
            \App\Services\LeadFollowUpCalendarService::sync($actorId, $server, $pdo,$leadId,false);
            Audit::log('lead.outlook.cancelled',$actorId,'lead',(string)$leadId,['event_deleted'=>$deleted,'calendar_id'=>$calendarId,'event_id'=>$eventId]);
            return true;
        }catch(Throwable $e){
            try{LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_sync_status="error",outlook_sync_error=:error WHERE id=:lead_id',[':error'=>mb_substr($e->getMessage(),0,2000),':lead_id'=>$leadId],$calendarContext??null);}catch(Throwable $ignored){}
            Audit::log('lead.outlook.cancel_failed',$actorId,'lead',(string)$leadId,['error'=>$e->getMessage()]);
            if($throw) throw $e;
            return false;
        }
    }

    public static function resyncAppointments(?int $actorId, PDO $pdo,?int $onlyUserId=null): array {
        \App\Services\LeadCalendarSchemaService::ensure($pdo);
        $result=['processed'=>0,'resynced'=>0,'moved'=>0,'recreated'=>0,'old_deleted'=>0,'skipped'=>0,'failed'=>0];
        $where=['l.lead_type_code="appointment"'];
        if(DatabaseSchema::hasColumn($pdo, 'leads','deleted_at')) $where[]='l.deleted_at IS NULL';
        $params=[];
        if($onlyUserId && $onlyUserId>0){$where[]='l.responsible_user_id=:only_user_id';$params[':only_user_id']=$onlyUserId;}
        $tenantAccess=\App\Tenancy\LeadRequestContext::access($pdo);
        if($tenantAccess){$filter=$tenantAccess->filter(true);$where[]=$filter['where'];$params+=$filter['params'];}
        $sql='SELECT l.* FROM leads l WHERE '.implode(' AND ',$where).' ORDER BY l.id ASC';
        $st=$pdo->prepare($sql);$st->execute($params);
        $calendarCache=[];$accessCache=[];
        foreach($st->fetchAll() as $row){
            $result['processed']++;
            $leadId=(int)$row['id']; $userId=(int)($row['responsible_user_id']??0);
            if($userId<1){$result['skipped']++;continue;}
            $calendarContext=null;
            try{
                if(\App\Tenancy\LeadTenantMode::enabled()){
                    $calendarContext=LeadCalendarContext::forLead($pdo,$row,'appointments');$targetCalendarId=$calendarContext->calendar($actorId,'appointments');
                }else{
                if(!isset($calendarCache[$userId])){
                    // ForceRefresh stellt sicher, dass die beiden Zielkalender wirklich existieren
                    // und alte Namen vor dem Resync sauber aufgelöst sind.
                    $calendarCache[$userId]=\App\Services\LeadCalendarProvisionService::ids($actorId, $pdo,$userId,true);
                }
                $targetCalendarId=(string)($calendarCache[$userId]['appointments']??'');
                }
                if($targetCalendarId==='') throw new RuntimeException('Zielkalender '.LeadCalendarLabels::calendarName($pdo,$calendarContext,'appointments').' konnte nicht ermittelt werden.');
                $oldCalendarId=trim((string)($row['outlook_calendar_id']??''));
                $oldEventId=trim((string)($row['outlook_event_id']??''));
                $needsMove=($oldEventId!=='' && $oldCalendarId!=='' && $oldCalendarId!==$targetCalendarId);
                $hadEvent=($oldEventId!=='' && $oldCalendarId!=='');

                // Bestehende Kundentermine werden beim Massen-Resync nicht verschoben
                // oder neu geschrieben, weil Microsoft dadurch Teilnehmer-Mails auslösen
                // könnte. Eine bewusste Neuanlage erfolgt ausschließlich über die Aktion
                // „Outlook-Termin neu erstellen“ am einzelnen Lead.
                if($hadEvent){
                    $result['skipped']++;
                    Audit::log('lead.outlook.resync_appointment_skipped',$actorId,'lead',(string)$leadId,[
                        'reason'=>$needsMove?'calendar_move_requires_explicit_recreate':'customer_notification_protection',
                        'old_calendar_id'=>$oldCalendarId,
                        'target_calendar_id'=>$targetCalendarId,
                        'event_id'=>$oldEventId
                    ]);
                    continue;
                }
                $result['skipped']++;
                Audit::log('lead.outlook.resync_appointment_skipped',$actorId,'lead',(string)$leadId,[
                    'reason'=>'missing_event_requires_explicit_recreate',
                    'target_calendar_id'=>$targetCalendarId
                ]);
            }catch(Throwable $e){
                $result['failed']++;
                try{LeadCalendarMutation::execute($pdo,$actorId,$leadId,'UPDATE leads SET outlook_sync_status="error",outlook_sync_error=:error WHERE id=:lead_id',[':error'=>mb_substr($e->getMessage(),0,2000),':lead_id'=>$leadId],$calendarContext??null);}catch(Throwable $ignored){}
                Audit::log('lead.outlook.resync_appointment_failed',$actorId,'lead',(string)$leadId,['error'=>$e->getMessage()]);
            }
        }
        Audit::log('lead.outlook.resync_appointments',$actorId,'lead',null,$result);
        return $result;
    }
}
