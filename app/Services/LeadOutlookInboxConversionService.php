<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;

final class LeadOutlookInboxConversionService
{
    public static function convert(PDO $pdo,LeadOutlookInboxAccess $inbox,int $id,array $input): array
    {
        $pdo->beginTransaction();
        try {
        $item=$inbox->item($id,true);
        if($item['status']==='converted' && (int)$item['converted_lead_id']>0) {
            $leadId=(int)$item['converted_lead_id'];
            if($inbox->access)$inbox->access->requireRecord($leadId,true);
            $pdo->commit();return ['leadId'=>$leadId,'newCustomerLead'=>false];
        }
        if($item['status']!=='pending')throw new RuntimeException('Dieser Outlook-Eintrag steht nicht mehr zur Übernahme bereit.');
        $customer=(int)($input['customer_id']??0);
        $type=trim((string)($input['lead_type_code']??'appointment'));
        $subject=trim((string)($input['subject']??''));
        $responsible=(int)($input['responsible_user_id']??$item['user_id']);
        if($customer<1 || $subject==='' || ($type==='appointment' && trim((string)($input['location']??''))===''))throw new \InvalidArgumentException('Bitte Kunde und Betreff vollständig angeben.');
        if($inbox->access) {
            $inbox->access->validateReferences($customer,(int)($input['customer_contact_id']??0),0,(int)($input['offer_id']??0),0);
            if(!(new \App\Tenancy\LeadRecordAccess($pdo,$responsible,$inbox->access->tenant))->allowed())throw new RuntimeException('Der Verantwortliche ist für diesen Mandanten nicht zugriffsberechtigt.');
        }
        $creator = $inbox->user;
        $newCustomerLead=false;
        $sourceReference = $inbox->access?'outlook_binding:'.(int)$item['binding_id'].':'.hash('sha256',(string)$item['outlook_event_id']):trim((string)($item['outlook_event_id'] ?? ''));
        if ($sourceReference === '') {
            $sourceReference = 'outlook_inbox:'.$id;
        }
        $metadataJson = json_encode(['origin' => 'outlook_inbox', 'inbox_id' => $id], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $leadResolve = $pdo->prepare('SELECT id FROM leads WHERE source="outlook_import" AND source_reference=:ref LIMIT 1');
        $leadResolve->execute([':ref' => $sourceReference]);
        $leadId = (int)($leadResolve->fetchColumn() ?: 0);
        if ($leadId>0 && $inbox->access) $inbox->access->requireRecord($leadId,true);
        if ($leadId < 1) {
            $newCustomerLead=true;
            $leadTenantInsert = \App\Tenancy\LeadCreationTenant::parts($pdo, 'outlook', (int)($item['binding_id']??0));
            $bindingColumn=\App\Core\DatabaseSchema::hasColumn($pdo,'leads','outlook_binding_id')?',outlook_binding_id':'';
            $bindingValue=$bindingColumn!==''?','.(int)($item['binding_id']??0):'';
            $pdo->prepare('INSERT INTO leads (customer_id'.$leadTenantInsert['column'].$bindingColumn.',customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,is_teams_meeting,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,outlook_calendar_id,outlook_event_id,outlook_sync_status,outlook_last_synced_at,outlook_event_modified_at,outlook_last_pulled_at,outlook_change_source,created_at,updated_at) VALUES (:customer_id'.$leadTenantInsert['value'].$bindingValue.',:contact_id,:offer_id,:uid,:created_by,:updated_by,:type,:status,:subject,:location,0,:description,:result,:start_at,:end_at,:follow_up,NULL,"outlook_import",:source_reference,:metadata,:calendar_id,:event_id,"synced",NOW(),:modified,NOW(),"outlook",NOW(),NOW())')->execute([
                ':customer_id' => $customer,
                ':contact_id' => (int)($input['customer_contact_id'] ?? 0) ?: null,
                ':offer_id' => (int)($input['offer_id'] ?? 0) ?: null,
                ':uid' => $responsible,
                ':created_by' => $creator,
                ':updated_by' => $creator,
                ':type' => $type,
                ':status' => trim((string)($input['status_code'] ?? 'open')),
                ':subject' => $subject,
                ':location' => trim((string)($input['location'] ?? '')),
                ':description' => trim((string)($input['description'] ?? $item['body_preview'] ?? '')),
                ':result' => trim((string)($input['result_text'] ?? '')),
                ':start_at' => $item['start_at'],
                ':end_at' => $item['end_at'],
                ':follow_up' => trim((string)($input['follow_up_at'] ?? '')) !== '' ? str_replace('T', ' ', (string)$input['follow_up_at']).':00' : null,
                ':source_reference' => $sourceReference,
                ':metadata' => $metadataJson,
                ':calendar_id' => $item['calendar_id'],
                ':event_id' => $item['outlook_event_id'],
                ':modified' => $item['outlook_modified_at'],
            ]);
            $leadResolve->execute([':ref' => $sourceReference]);
            $leadId = (int)($leadResolve->fetchColumn() ?: 0);
        }
        if ($leadId < 1) {
            throw new RuntimeException('Der übernommene Outlook-Eintrag wurde gespeichert, die echte Lead-ID konnte aber nicht ermittelt werden.');
        }

        $pdo->prepare('UPDATE lead_outlook_inbox SET status="converted",converted_lead_id=:lead_id,updated_at=NOW() WHERE id=:id')->execute([':lead_id' => $leadId, ':id' => $id]);
        $pdo->commit();
        return compact('leadId','newCustomerLead');
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }
}
