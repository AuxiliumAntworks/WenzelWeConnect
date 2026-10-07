<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use App\Core\Audit;

final class LeadCalendarAutoService
{
    public static function run(?int $actorId, array $server, \PDO $pdo,bool $force=false,?float $deadline=null): array {
        \App\Services\LeadCalendarSchemaService::ensure($pdo);
        $total=['users'=>0,'processed'=>0,'updated'=>0,'unchanged'=>0,'conflict'=>0,'deleted'=>0,'imported'=>0,'failed'=>0,'subscriptions'=>0,'partial'=>false];
        $deadlineReached=static fn(): bool=>$deadline!==null&&microtime(true)>=$deadline;
        $rows=\App\Tenancy\LeadTenantMode::enabled()?(new \App\Tenancy\LeadMicrosoftBindings($pdo))->calendarJobs():$pdo->query('SELECT user_id,last_synced_at FROM user_m365_calendar_connections WHERE connection_status="connected" ORDER BY user_id ASC')->fetchAll();
        $repaired=[];
        foreach($rows as $row){
            if($deadlineReached()){$total['partial']=true;break;}
            $uid=(int)$row['user_id'];
            $total['users']++;
            try {
                $context=LeadCalendarContext::forBinding($pdo,$uid,(int)($row['binding_id']??0),$actorId);
                $stateParts=$context->stateParts('lead_calendar_sync_states');
            } catch(Throwable $error) {$total['failed']++;continue;}
            $tenantWhere=$context->binding?' AND tenant_id='.(int)$context->binding['tenant_id']:'';
            $tenantLeadWhere=$context->binding?' AND l.tenant_id='.(int)$context->binding['tenant_id']:'';
            if(!$context->binding || $context->binding['source_kind']==='appointments'){
            try{
                $sub=\App\Services\LeadCalendarSubscriptionService::ensure($actorId, $server, $pdo,$uid,false,$context->id());
                if(($sub['status']??'')==='active')$total['subscriptions']++;
            }catch(Throwable $e){$total['failed']++;}

            // Delta zuerst verarbeiten: Änderungen aus Outlook dürfen nicht hinter
            // umfangreichen Wiederholungsjobs warten.
            if($deadlineReached()){$total['partial']=true;break;}
            $st=$pdo->prepare('SELECT last_delta_at,last_full_at FROM lead_calendar_sync_states WHERE user_id=:uid'.$stateParts['where']);
            $st->execute([':uid'=>$uid]);
            $state=$st->fetch()?:[];
            $due=$force||empty($state['last_delta_at'])||strtotime((string)$state['last_delta_at'])<=time()-\App\Services\LeadCalendarSettingsService::deltaMinutes($pdo)*60;
            if($due){
                $full=empty($state['last_full_at'])||strtotime((string)$state['last_full_at'])<=time()-86400;
                try{
                    $r=\App\Services\LeadCalendarDeltaService::apply($actorId, $server, $pdo,$uid,$full,false,$context->id());
                    foreach(['processed','updated','unchanged','conflict','deleted','imported','failed'] as $k)$total[$k]+=(int)$r[$k];
                }catch(Throwable $e){
                    $total['failed']++;
                    try{$context->write(fn()=>$pdo->prepare('INSERT INTO lead_calendar_sync_states (user_id'.$stateParts['column'].',calendar_id,last_status,last_error,created_at,updated_at) VALUES (:uid'.$stateParts['value'].',"","error",:err,NOW(),NOW()) ON DUPLICATE KEY UPDATE last_status="error",last_error=VALUES(last_error),updated_at=NOW()')->execute([':uid'=>$uid,':err'=>$e->getMessage()]));}catch(Throwable){}
                }
            }

            }
            $repairKey=$uid.':'.(int)($context->binding['tenant_id']??0);
            if(isset($repaired[$repairKey]))continue;
            $repaired[$repairKey]=true;

            // Nur fehlende, fehlerhafte oder seit der letzten Übertragung geänderte
            // Angebotsversände nachholen. Erfolgreiche Einträge werden nicht bei jedem
            // Fünf-Minuten-Lauf erneut an Microsoft gesendet.
            if($deadlineReached()){$total['partial']=true;break;}
            try{
                $protected=$pdo->prepare('SELECT id FROM leads WHERE responsible_user_id=:uid AND source="offer_mail" AND created_at>=DATE_SUB(NOW(),INTERVAL 365 DAY) AND (outlook_event_id IS NULL OR COALESCE(outlook_sync_status,"")<>"synced" OR outlook_last_synced_at IS NULL OR updated_at>outlook_last_synced_at) '.$tenantWhere.' ORDER BY id ASC LIMIT 25');
                $protected->execute([':uid'=>$uid]);
                foreach($protected->fetchAll() as $protectedLead){
                    if($deadlineReached()){$total['partial']=true;break 2;}
                    if(!\App\Services\LeadCalendarSyncService::sync($actorId, $server, $pdo,(int)$protectedLead['id'],false))$total['failed']++;
                }
            }catch(Throwable $e){$total['failed']++;}

            // Wiedervorlagen sind ebenfalls ein inkrementeller Reparaturlauf.
            if($deadlineReached()){$total['partial']=true;break;}
            try{
                $followUps=$pdo->prepare('SELECT DISTINCT l.id FROM leads l LEFT JOIN lead_entries le ON le.lead_id=l.id WHERE l.responsible_user_id=:uid AND (l.follow_up_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) OR le.follow_up_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)) AND (NOT EXISTS (SELECT 1 FROM lead_follow_up_outlook_events foe WHERE foe.lead_id=l.id) OR EXISTS (SELECT 1 FROM lead_follow_up_outlook_events foe WHERE foe.lead_id=l.id AND foe.sync_status<>"synced")) '.$tenantLeadWhere.' ORDER BY l.id ASC LIMIT 25');
                $followUps->execute([':uid'=>$uid]);
                foreach($followUps->fetchAll() as $followUpLead){
                    if($deadlineReached()){$total['partial']=true;break 2;}
                    if(!\App\Services\LeadFollowUpCalendarService::sync($actorId, $server, $pdo,(int)$followUpLead['id'],false))$total['failed']++;
                }
            }catch(Throwable $e){
                $total['failed']++;
                Audit::log('lead.outlook.follow_up_retry_failed',$actorId,'user',(string)$uid,['error'=>$e->getMessage()]);
            }
        }
        return $total;
    }
}
