<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use RuntimeException;
use App\Core\Audit;

final class LeadCalendarProvisionService
{
    public static function findByName(array $calendars,string $name): ?array {
        $needle=mb_strtolower(trim($name),'UTF-8');
        foreach($calendars as $cal){
            if(mb_strtolower(trim((string)($cal['name']??'')),'UTF-8')===$needle){ return is_array($cal)?$cal:null; }
        }
        return null;
    }

    public static function create(string $access,string $name): string {
        $created=\App\Services\GraphClient::request('POST','https://graph.microsoft.com/v1.0/me/calendars',$access,['name'=>$name]);
        return (string)($created['id']??'');
    }

    public static function ids(?int $actorId, \PDO $pdo,int $userId,bool $forceRefresh=false): array {
        \App\Services\LeadCalendarSchemaService::ensure($pdo);
        $c=\App\Services\M365LegacyCalendarConnectionService::find($pdo,$userId); $access=\App\Services\M365LegacyCalendarConnectionService::accessToken($pdo,$userId);
        $appointmentName=\App\Services\LeadCalendarBucketService::name('appointments');
        $leadName=\App\Services\LeadCalendarBucketService::name('leads');
        $appointmentId=trim((string)($c['appointment_calendar_id']??''));
        $leadId=trim((string)($c['lead_calendar_id']??''));
        if(!$forceRefresh && $appointmentId!=='' && $leadId!==''){
            return ['appointments'=>$appointmentId,'leads'=>$leadId,'appointment_name'=>$appointmentName,'lead_name'=>$leadName];
        }
        $list=\App\Services\GraphClient::request('GET','https://graph.microsoft.com/v1.0/me/calendars?$select=id,name',$access);
        $calendars=is_array($list['value']??null)?$list['value']:[];
        $appointmentCal=\App\Services\LeadCalendarProvisionService::findByName($calendars,$appointmentName);
        $leadCal=\App\Services\LeadCalendarProvisionService::findByName($calendars,$leadName);
        $legacyOffer=\App\Services\LeadCalendarProvisionService::findByName($calendars,'Wenzel Offer');
        $legacyLeads=\App\Services\LeadCalendarProvisionService::findByName($calendars,'Wenzel Leads');

        if(!$leadCal && $legacyLeads){
            $leadCal=$legacyLeads;
            if(!empty($leadCal['id'])){
                try{ \App\Services\GraphClient::request('PATCH','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode((string)$leadCal['id']),$access,['name'=>$leadName]); $leadCal['name']=$leadName; }
                catch(Throwable $e){ Audit::log('lead.outlook.calendar_rename_failed',$actorId,'outlook_calendar',(string)$leadCal['id'],['from'=>'Wenzel Leads','to'=>$leadName,'error'=>$e->getMessage()]); }
            }
        }
        if(!$leadCal && $legacyOffer){
            $leadCal=$legacyOffer;
            if(!empty($leadCal['id'])){
                try{ \App\Services\GraphClient::request('PATCH','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode((string)$leadCal['id']),$access,['name'=>$leadName]); $leadCal['name']=$leadName; }
                catch(Throwable $e){ Audit::log('lead.outlook.calendar_rename_failed',$actorId,'outlook_calendar',(string)$leadCal['id'],['from'=>'Wenzel Offer','to'=>$leadName,'error'=>$e->getMessage()]); }
            }
        }
        $leadId=(string)($leadCal['id']??'');
        if($leadId==='') $leadId=\App\Services\LeadCalendarProvisionService::create($access,$leadName);
        if($leadId==='') throw new RuntimeException('Der Outlook-Kalender „'.$leadName.'“ konnte nicht angelegt werden.');

        $appointmentId=(string)($appointmentCal['id']??'');
        if($appointmentId==='') $appointmentId=\App\Services\LeadCalendarProvisionService::create($access,$appointmentName);
        if($appointmentId==='') throw new RuntimeException('Der Outlook-Kalender „'.$appointmentName.'“ konnte nicht angelegt werden.');

        $pdo->prepare('UPDATE user_m365_calendar_connections SET calendar_id=:legacy_calendar_id,calendar_name=:legacy_calendar_name,appointment_calendar_id=:appointment_calendar_id,appointment_calendar_name=:appointment_calendar_name,lead_calendar_id=:lead_calendar_id,lead_calendar_name=:lead_calendar_name,updated_at=NOW() WHERE user_id=:user_id')->execute([
            ':legacy_calendar_id'=>$leadId,':legacy_calendar_name'=>$leadName,':appointment_calendar_id'=>$appointmentId,':appointment_calendar_name'=>$appointmentName,':lead_calendar_id'=>$leadId,':lead_calendar_name'=>$leadName,':user_id'=>$userId
        ]);
        return ['appointments'=>$appointmentId,'leads'=>$leadId,'appointment_name'=>$appointmentName,'lead_name'=>$leadName];
    }

    public static function forBucket(?int $actorId, \PDO $pdo,int $userId,string $bucket): string {
        $ids=\App\Services\LeadCalendarProvisionService::ids($actorId, $pdo,$userId,false);
        return (string)($ids[$bucket==='appointments'?'appointments':'leads'] ?? '');
    }

    public static function forType(?int $actorId, \PDO $pdo,int $userId,string $leadType): string {
        return \App\Services\LeadCalendarProvisionService::forBucket($actorId, $pdo,$userId,\App\Services\LeadCalendarBucketService::forType($leadType));
    }

    public static function main(?int $actorId, \PDO $pdo,int $userId): string {
        return \App\Services\LeadCalendarProvisionService::forBucket($actorId, $pdo,$userId,'appointments');
    }
}
