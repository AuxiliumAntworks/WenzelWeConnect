<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class LeadOfferMailEventService
{
    public static function create(\PDO $pdo, array $offer, array $user, string $to, string $subject, string $mailMode, array $server = []): void
    {
        if ($mailMode === 'internal') { return; }
        \App\Services\LeadSchemaService::ensure($pdo);
        $offerId=(int)($offer['id'] ?? 0); $customerId=(int)($offer['customer_id'] ?? 0); $userId=(int)($user['id'] ?? 0);
        if ($offerId < 1 || $customerId < 1 || $userId < 1) { return; }
        $sourceRef='offer-mail:'.$offerId.':'.bin2hex(random_bytes(16));
        $description='Angebot '.trim((string)($offer['offer_number'] ?? '')).' wurde per '.($mailMode === 'link' ? 'Kundenportal-Link' : 'PDF-Mail').' versendet.';
        $meta=json_encode(['to'=>$to,'mail_mode'=>$mailMode,'offer_number'=>$offer['offer_number'] ?? null], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $leadTenantInsert = \App\Tenancy\LeadCreationTenant::parts($pdo, 'offer', $offerId);
        $st=$pdo->prepare("INSERT IGNORE INTO leads (customer_id".$leadTenantInsert['column'].",customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,is_teams_meeting,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id".$leadTenantInsert['value'].",:contact_id,:offer_id,:responsible_user_id,:created_by,:updated_by,'mail','completed',:subject,NULL,0,:description,'Erfolgreich versendet',NOW(),NOW(),NULL,NOW(),'offer_mail',:source_reference,:metadata,NOW(),NOW())");
        $st->execute([':customer_id'=>$customerId,':contact_id'=>($offer['customer_contact_id'] ?? null) ?: null,':offer_id'=>$offerId,':responsible_user_id'=>$userId,':created_by'=>$userId,':updated_by'=>$userId,':subject'=>$subject !== '' ? $subject : ('Angebot '.($offer['offer_number'] ?? '').' versendet'),':description'=>$description,':source_reference'=>$sourceRef,':metadata'=>$meta]);
        // v1035: Angebotsversände sofort als geschütztes Systemereignis
        // in den persönlichen Kalender „Wenzel WeLead“ übertragen.
        try {
            $leadLookup=$pdo->prepare('SELECT id FROM leads WHERE source_reference=:source_reference LIMIT 1');
            $leadLookup->execute([':source_reference'=>$sourceRef]);
            $createdLeadId=(int)($leadLookup->fetchColumn() ?: 0);
            CustomerActivityNotificationService::notify($pdo,'customer_lead_created',$createdLeadId,$userId);
            if($createdLeadId>0){ \App\Services\LeadCalendarSyncService::sync($userId, $server, $pdo,$createdLeadId,false); }
        } catch (Throwable $ignored) {
            // Der Mailversand selbst darf durch einen temporären Kalenderfehler
            // nicht als fehlgeschlagen gelten. Der Cronlauf übernimmt den Nachlauf.
        }
    }
}
