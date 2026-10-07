<?php
declare(strict_types=1);

namespace App\Services;


final class LeadCalendarInboxService
{
    public static function upsert(\PDO $pdo,int $userId,string $calendarId,string $eventId,array $event,?LeadCalendarContext $context=null): bool {
        if($eventId==='') return false;
        $categories=array_map(static fn($v)=>mb_strtolower(trim((string)$v),'UTF-8'),is_array($event['categories']??null)?$event['categories']:[]);
        $bodyPreview=trim((string)($event['bodyPreview']??''));
        if(in_array('angebot gesendet',$categories,true) || LeadCalendarLabels::systemEntry($bodyPreview)) return false;
        $start=\App\Services\LeadCalendarDateService::fromGraph(is_array($event['start']??null)?$event['start']:null);
        $end=\App\Services\LeadCalendarDateService::fromGraph(is_array($event['end']??null)?$event['end']:null);
        if(!$start || !$end) return false;
        $modified=\App\Services\LeadCalendarDateService::isoToDatabase((string)($event['lastModifiedDateTime']??''));
        $subject=trim((string)($event['subject']??'')); if($subject==='')$subject='Outlook-Termin';
        $context??=LeadCalendarContext::forBinding($pdo,$userId,0);
        $parts=$context->stateParts('lead_outlook_inbox');
        $tenantColumn='';$tenantValue='';
        if(\App\Core\DatabaseSchema::hasColumn($pdo,'lead_outlook_inbox','tenant_id')) {
            $tenantColumn=',tenant_id';$tenantValue=','.(int)($context->binding['tenant_id']??(new \App\Tenancy\LeadTenantOwnership($pdo))->legacyTenant());
        }
        $ownsTransaction=!$pdo->inTransaction();if($ownsTransaction)$pdo->beginTransaction();
        try {
        $context->revalidate();
        if($context->binding) {
            $binding=(new \App\Tenancy\LeadMicrosoftBindings($pdo))->requireBinding($context->id(),user:$userId,kind:'appointments');
            if($binding['source_id']!==$calendarId)throw new \DomainException('Importkalender und Zuordnung stimmen nicht überein.');
            $current=$pdo->prepare("SELECT binding_id FROM tenant_lead_microsoft_defaults WHERE user_id=? AND tenant_id=? AND source_kind='appointments' FOR UPDATE");
            $current->execute([$userId,$binding['tenant_id']]);
            // Historic event bindings survive an account switch, but only the selected
            // current source creates new inbox entries.
            if((int)$current->fetchColumn()!==$context->id()){
                if($ownsTransaction)$pdo->commit();
                return false;
            }
        }
        $sql='INSERT INTO lead_outlook_inbox (user_id'.$parts['column'].$tenantColumn.',calendar_id,outlook_event_id,subject,body_preview,start_at,end_at,outlook_modified_at,status,created_at,updated_at) VALUES (:uid'.$parts['value'].$tenantValue.',:cid,:eid,:subject,:body,:start_at,:end_at,:modified,"pending",NOW(),NOW()) ON DUPLICATE KEY UPDATE subject=VALUES(subject),body_preview=VALUES(body_preview),start_at=VALUES(start_at),end_at=VALUES(end_at),outlook_modified_at=VALUES(outlook_modified_at),updated_at=NOW()';
        $pdo->prepare($sql)->execute([':uid'=>$userId,':cid'=>$calendarId,':eid'=>$eventId,':subject'=>$subject,':body'=>$bodyPreview!==''?$bodyPreview:null,':start_at'=>$start->format('Y-m-d H:i:s'),':end_at'=>$end->format('Y-m-d H:i:s'),':modified'=>$modified]);
        if($ownsTransaction)$pdo->commit();
        } catch(\Throwable $error) {if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();throw $error;}
        return true;
    }
}
