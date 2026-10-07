<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use DateTime;
use DateTimeZone;
use App\Core\Audit;

final class LeadCalendarDeltaService
{
    public static function apply(?int $actorId, array $server, \PDO $pdo,int $userId,bool $forceFull=false,bool $manual=false,int $bindingId=0): array {
        \App\Services\LeadCalendarSchemaService::ensure($pdo);$result=['processed'=>0,'updated'=>0,'unchanged'=>0,'conflict'=>0,'deleted'=>0,'imported'=>0,'failed'=>0];
        // Neue Outlook-Einträge werden unabhängig von der Rücksynchronisierung
        // bestehender Leads erkannt. Manuelle Abrufe funktionieren auch bei
        // deaktivierter Automatik.
        if(!$manual && !\App\Services\LeadCalendarSettingsService::autoEnabled($pdo))return $result;
        $context=LeadCalendarContext::forBinding($pdo,$userId,$bindingId,$actorId);
        if($context->binding && $context->binding['source_kind']!=='appointments')throw new \DomainException('Nur der Termin-Kalender ist eine Importquelle.');
        $calendarId=$context->calendar($actorId,'appointments');$access=$context->token();
        $stateParts=$context->stateParts('lead_calendar_sync_states');
        $inboxParts=$context->stateParts('lead_outlook_inbox');
        $leadOwnerWhere=$context->binding?'':'responsible_user_id=:uid AND ';
        $leadOwnerParams=$context->binding?[]:[':uid'=>$userId];
        $leadWhere=$context->binding?' AND tenant_id='.(int)$context->binding['tenant_id'].' AND outlook_binding_id='.$context->id():'';
        $st=$pdo->prepare('SELECT * FROM lead_calendar_sync_states WHERE user_id=:uid'.$stateParts['where'].' LIMIT 1');$st->execute([':uid'=>$userId]);$state=$st->fetch()?:null;
        if($state && (string)($state['calendar_id']??'')!==$calendarId){$state['delta_link']=null;$forceFull=true;}
        $start=(new DateTime('now',new DateTimeZone('UTC')))->modify('-30 days');$end=(new DateTime('now',new DateTimeZone('UTC')))->modify('+365 days');
        $url=(!$forceFull && $state && !empty($state['delta_link']))?(string)$state['delta_link']:$context->calendarUrl($calendarId).'/calendarView/delta?startDateTime='.rawurlencode($start->format('Y-m-d\\TH:i:s\\Z')).'&endDateTime='.rawurlencode($end->format('Y-m-d\\TH:i:s\\Z')).'&$select=id,subject,start,end,bodyPreview,location,categories,lastModifiedDateTime,isCancelled';
        $deltaLink='';$guard=0;$seenEventIds=[];
        do{
            if(!str_starts_with($url,'https://graph.microsoft.com/v1.0/'))throw new \RuntimeException('Ungültiger Microsoft-Kalendercursor.');
            $page=\App\Services\GraphClient::request('GET',$url,$access);$guard++;
            foreach(($page['value']??[]) as $event){$eventId=(string)($event['id']??'');if($eventId==='')continue;$result['processed']++;
                if(empty($event['@removed']) && empty($event['isCancelled'])) $seenEventIds[$eventId]=true;
                $q=$pdo->prepare('SELECT id FROM leads WHERE '.$leadOwnerWhere.'outlook_calendar_id=:cid AND outlook_event_id=:eid'.$leadWhere.' LIMIT 1');$q->execute($leadOwnerParams+[':cid'=>$calendarId,':eid'=>$eventId]);$leadId=(int)($q->fetchColumn()?:0);
                if($leadId<1){
                    if(!empty($event['@removed']) || !empty($event['isCancelled'])) continue;
                    $full=$event;
                    if(empty($full['start']) || empty($full['end'])){
                        try{$full=\App\Services\GraphClient::request('GET',$context->calendarUrl($calendarId).'/events/'.rawurlencode($eventId).'?%24select=id,subject,start,end,bodyPreview,location,categories,lastModifiedDateTime,isCancelled',$access);}catch(Throwable $ignored){$result['failed']++;continue;}
                    }
                    if(\App\Services\LeadCalendarInboxService::upsert($pdo,$userId,$calendarId,$eventId,$full,$context))$result['imported']++;
                    continue;
                }
                if(\App\Services\LeadCalendarSettingsService::reverseEnabled($pdo)){
                    $status=\App\Services\LeadCalendarSyncService::pull($actorId, $server, $pdo,$leadId,false);if(isset($result[$status]))$result[$status]++;else$result['failed']++;
                }else{$result['unchanged']++;}
            }
            $url=(string)($page['@odata.nextLink']??'');$deltaLink=(string)($page['@odata.deltaLink']??$deltaLink);
        }while($url!=='' && $guard<100);
        if($url!=='')throw new \RuntimeException('Der Kalenderabgleich ist unvollständig; der bisherige Cursor bleibt erhalten.');

        // Ein erzwungener Vollabgleich liefert nur den aktuellen Kalenderbestand.
        // Gelöschte Termine erscheinen dabei nicht zwingend als @removed-Eintrag.
        // Deshalb werden die bekannten Outlook-IDs innerhalb des Abgleichfensters
        // mit dem tatsächlich vorhandenen Bestand verglichen.
        if($forceFull){
            $windowFrom=$start->setTimezone(new DateTimeZone('Europe/Vienna'))->format('Y-m-d H:i:s');
            $windowTo=$end->setTimezone(new DateTimeZone('Europe/Vienna'))->format('Y-m-d H:i:s');

            $known=$pdo->prepare('SELECT id,outlook_event_id,source FROM leads WHERE '.$leadOwnerWhere.'outlook_calendar_id=:cid AND outlook_event_id IS NOT NULL AND outlook_event_id<>"" AND COALESCE(start_at,follow_up_at,created_at)>=:window_from AND COALESCE(start_at,follow_up_at,created_at)<:window_to'.$leadWhere);
            $known->execute($leadOwnerParams+[':cid'=>$calendarId,':window_from'=>$windowFrom,':window_to'=>$windowTo]);
            foreach($known->fetchAll() as $knownLead){
                $knownEventId=(string)($knownLead['outlook_event_id']??'');
                if($knownEventId==='' || isset($seenEventIds[$knownEventId])) continue;
                if((string)($knownLead['source']??'')==='offer_mail'){
                    // Geschützte Angebotsversände werden wiederhergestellt.
                    if(!\App\Services\LeadCalendarSyncService::sync($actorId, $server, $pdo,(int)$knownLead['id'],false)) $result['failed']++;
                    continue;
                }
                $context->write(function()use($context,$pdo,$knownLead,$actorId):void {
                    if($context->binding) {
                        $access=new \App\Tenancy\LeadRecordAccess($pdo,$context->user,(int)$context->binding['tenant_id']);
                        $access->requireRecord((int)$knownLead['id'],true);
                        if($actorId)(new \App\Tenancy\LeadRecordAccess($pdo,$actorId,$access->tenant))->requireRecord((int)$knownLead['id'],true);
                    }
                    $pdo->prepare('UPDATE leads SET outlook_sync_status="deleted_in_outlook",outlook_last_pulled_at=NOW(),outlook_change_source="outlook",outlook_sync_error=:error WHERE id=:lead_id AND outlook_event_id=:event')->execute([':error'=>'Der verknüpfte Outlook-Termin wurde gelöscht.',':lead_id'=>(int)$knownLead['id'],':event'=>$knownLead['outlook_event_id']]);
                });
                Audit::log('lead.outlook.deleted',$actorId,'lead',(string)$knownLead['id'],['source'=>'full_reconciliation']);
                $result['deleted']++;
            }

            $pending=$pdo->prepare('SELECT id,outlook_event_id FROM lead_outlook_inbox WHERE user_id=:uid AND calendar_id=:cid AND status="pending" AND start_at>=:window_from AND start_at<:window_to'.$inboxParts['where']);
            $pending->execute([':uid'=>$userId,':cid'=>$calendarId,':window_from'=>$windowFrom,':window_to'=>$windowTo]);
            foreach($pending->fetchAll() as $pendingItem){
                $pendingEventId=(string)($pendingItem['outlook_event_id']??'');
                if($pendingEventId==='' || isset($seenEventIds[$pendingEventId])) continue;
                $context->write(fn()=>$pdo->prepare('UPDATE lead_outlook_inbox SET status="deleted_in_outlook",updated_at=NOW() WHERE id=:id AND status="pending"')->execute([':id'=>(int)$pendingItem['id']]));
                $result['deleted']++;
            }
        }
        $sql='INSERT INTO lead_calendar_sync_states (user_id'.$stateParts['column'].',calendar_id,delta_link,window_start,window_end,last_delta_at,last_full_at,last_status,last_error,created_at,updated_at) VALUES (:uid'.$stateParts['value'].',:cid,:delta,:ws,:we,NOW(),'.($forceFull?'NOW()':'NULL').',"success",NULL,NOW(),NOW()) ON DUPLICATE KEY UPDATE calendar_id=VALUES(calendar_id),delta_link=VALUES(delta_link),window_start=VALUES(window_start),window_end=VALUES(window_end),last_delta_at=NOW(),last_full_at='.($forceFull?'NOW()':'last_full_at').',last_status="success",last_error=NULL,updated_at=NOW()';
        $context->write(fn()=>$pdo->prepare($sql)->execute([':uid'=>$userId,':cid'=>$calendarId,':delta'=>$deltaLink?:($state['delta_link']??null),':ws'=>$start->setTimezone(new DateTimeZone('Europe/Vienna'))->format('Y-m-d H:i:s'),':we'=>$end->setTimezone(new DateTimeZone('Europe/Vienna'))->format('Y-m-d H:i:s')]));
        return $result;
    }
}
