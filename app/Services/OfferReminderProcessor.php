<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use DateTimeInterface;
use App\Core\DatabaseSchema;
use App\Services\OfferSettingStore;

final class OfferReminderProcessor
{
    public static function sales(PDO $pdo, int $limit = 25, ?MailTransport $transport = null, ?DateTimeInterface $now = null, array $server = [], ?int $tenant = null): array {
        if(TenantMailConfiguration::active($pdo)){ $tenant??=TenantMailConfiguration::tenant($pdo); if(TenantMailTemplateStore::explicitTenant($pdo)!==$tenant)return TenantMailTemplateStore::within($pdo,$tenant,fn()=>self::sales($pdo,$limit,$transport,$now,$server,$tenant)); }
        if (\App\Services\ReminderDateService::isWeekend($now)) {
            return \App\Services\ReminderDateService::deferredResult([], $now);
        }
        $result = ['checked'=>0, 'sent'=>0, 'failed'=>0, 'deferred_weekend'=>false];
        if (!\App\Services\OfferReminderSettingsService::salesEnabled($pdo)) { return $result; }
        $limit = max(1, min(100, $limit));
        if (\App\Services\OfferReminderSettingsService::salesDays($pdo) <= 0) { return $result; }
    
        // v461: Versandroutine und Prüftabelle verwenden dieselbe Logik.
        // Wenn die Diagnose "versandbereit" zeigt, muss genau dieses Angebot auch von "Reminder jetzt prüfen" verarbeitet werden.
        $diagnostics = \App\Services\OfferReminderDiagnosticService::rows($pdo, $limit, $now, $tenant);
        $rows = [];
        foreach ($diagnostics as $offer) {
            $check = (array)($offer['sales_check'] ?? []);
            if ((string)($check['result'] ?? '') === 'fällig' && (string)($check['reason'] ?? '') === 'versandbereit') {
                $offer['sales_reminder_days'] = (int)($check['days'] ?? \App\Services\OfferReminderSettingsService::salesDays($pdo));
                $offer['effective_sales_reminder_due_at'] = (string)($check['due_at'] ?? '');
                $offer['sales_email'] = (string)($check['recipient'] ?? '');
                $rows[] = $offer;
            }
        }
        $result['checked'] = count($rows);
    
        $fromEmail = OfferSettingStore::get($pdo, 'offer_mail_from_email','angebote@wenzel-logistics.com');
        $fromName = OfferSettingStore::get($pdo, 'offer_mail_from_name','Wenzel Logistics');
        $replyTo = OfferSettingStore::get($pdo, 'offer_mail_reply_to_email','');
    
        foreach ($rows as $offer) {
        $subjectTemplate = OfferSettingStore::get($pdo, 'offer_sales_reminder_subject', 'Reminder: Angebot {offer.number} nachfassen', TenantMailTemplateStore::forRecord($pdo, $offer));
        $bodyTemplate = OfferSettingStore::get($pdo, 'offer_sales_reminder_body', "Hallo {sales.name}\n\nbitte das Angebot {offer.number} für {customer.name} nachfassen.\n\nAngebot: {offer.url}\n\nFreundliche Grüße\nWenzel Kalkulation", TenantMailTemplateStore::forRecord($pdo, $offer));

            $offerId = (int)($offer['id'] ?? 0);
            $sales = \App\Services\OfferReminderScheduleService::salesContact($pdo, $offerId);
            $to = trim((string)(($sales['email'] ?? '') ?: ($offer['sales_email'] ?? '')));
            try {
                if ($offerId <= 0) { throw new RuntimeException('Angebots-ID fehlt.'); }
                if (!$sales && $to === '') { throw new RuntimeException('Kein Kundenbetreuer-Ansprechpartner dem Angebot zugeordnet.'); }
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Kundenbetreuer-E-Mail fehlt oder ist ungültig.'); }
                if (!$sales) { $sales = ['name'=>'Kundenbetreuer','email'=>$to]; }
                $subject = \App\Services\OfferReminderTemplateService::sales($subjectTemplate, $offer, [], $sales, $pdo, $server);
                $body = \App\Services\MailBadgeService::withBadge(\App\Services\OfferReminderTemplateService::sales($bodyTemplate, $offer, [], $sales, $pdo, $server), \App\Services\MailBadgeService::value('offer_sales_reminder_eyebrow', '', TenantMailTemplateStore::forRecord($pdo, $offer), $pdo));
                $body = MailFooterService::attach($body, 'offer_sales_reminder', TenantMailTemplateStore::forRecord($pdo, $offer), $pdo);
                if (!UserNotificationPreferenceService::allowsEmail($pdo,$to,'offer_reminder')) { $result['disabled']=($result['disabled']??0)+1; continue; }
                $ok = \App\Services\MailDeliveryService::text($to, $subject, $body, $fromEmail, $fromName, $replyTo, '', '', false, null, $transport);
                if (!$ok) { throw new RuntimeException('Mail konnte nicht übergeben werden.'); }
    
                // v462: Ab hier ist die Mail fachlich versendet.
                // Folgefehler beim Status-Update oder Mail-Log duerfen den erfolgreichen Versand nicht als Fehler zaehlen.
                $postSendWarnings = [];
                $repeatDays = \App\Services\OfferReminderSettingsService::salesRepeatDays($pdo);
                try {
                    $sets = ['sales_reminder_sent_at=NOW()', 'updated_at=NOW()'];
                    if (DatabaseSchema::hasColumn($pdo, 'offers', 'sales_reminder_last_error')) { $sets[] = 'sales_reminder_last_error=NULL'; }
                    if (DatabaseSchema::hasColumn($pdo, 'offers', 'sales_reminder_due_at')) {
                        $sets[] = $repeatDays > 0 ? 'sales_reminder_due_at=DATE_ADD(NOW(), INTERVAL '.(int)$repeatDays.' DAY)' : 'sales_reminder_due_at=NULL';
                    }
                    if (DatabaseSchema::hasColumn($pdo, 'offers', 'sales_reminder_days')) { $sets[] = 'sales_reminder_days='.(int)\App\Services\OfferReminderSettingsService::salesDays($pdo); }
                    $pdo->prepare('UPDATE offers SET '.implode(',', $sets).' WHERE id=:id')->execute([':id'=>$offerId]);
                } catch (Throwable $postSendError) {
                    $postSendWarnings[] = 'Status-Update nach Versand fehlgeschlagen: '.$postSendError->getMessage();
                }
                try {
                    if (DatabaseSchema::tableExists($pdo, 'offer_mail_log')) {
                        $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,NULL,:to_email,"","",:reply_to,:subject,:body,NULL,"sent","",NOW())')->execute([':offer_id'=>$offerId, ':to_email'=>$to, ':reply_to'=>$replyTo, ':subject'=>$subject, ':body'=>$body]);
                    }
                } catch (Throwable $postSendError) {
                    $postSendWarnings[] = 'Mail-Log nach Versand fehlgeschlagen: '.$postSendError->getMessage();
                }
                if ($postSendWarnings && DatabaseSchema::hasColumn($pdo, 'offers', 'sales_reminder_last_error')) {
                    try { $pdo->prepare('UPDATE offers SET sales_reminder_last_error=:err, updated_at=NOW() WHERE id=:id')->execute([':err'=>implode(' | ', $postSendWarnings), ':id'=>$offerId]); } catch (Throwable $ignore) {}
                }
                $result['sent']++;
            } catch (Throwable $e) {
                if ($offerId > 0 && DatabaseSchema::hasColumn($pdo, 'offers', 'sales_reminder_last_error')) {
                    $pdo->prepare('UPDATE offers SET sales_reminder_last_error=:err, updated_at=NOW() WHERE id=:id')->execute([':err'=>$e->getMessage(), ':id'=>$offerId]);
                }
                if (DatabaseSchema::tableExists($pdo, 'offer_mail_log')) {
                    try { $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,NULL,:to_email,"","",:reply_to,:subject,"",NULL,"failed",:error,NOW())')->execute([':offer_id'=>$offerId, ':to_email'=>$to, ':reply_to'=>$replyTo, ':subject'=>$subjectTemplate, ':error'=>$e->getMessage()]); } catch (Throwable $ignore) {}
                }
                $result['failed']++;
            }
        }
        return $result;
    }

    public static function customer(PDO $pdo, int $limit = 25, ?MailTransport $transport = null, ?DateTimeInterface $now = null, array $server = [], ?int $tenant = null): array {
        if(TenantMailConfiguration::active($pdo)){ $tenant??=TenantMailConfiguration::tenant($pdo); if(TenantMailTemplateStore::explicitTenant($pdo)!==$tenant)return TenantMailTemplateStore::within($pdo,$tenant,fn()=>self::customer($pdo,$limit,$transport,$now,$server,$tenant)); }
        $result = ['checked'=>0, 'sent'=>0, 'failed'=>0];
        if (!\App\Services\OfferReminderSettingsService::customerEnabled($pdo)) { return $result; }
        $limit = max(1, min(100, $limit));
        if (\App\Services\OfferReminderSettingsService::customerDays($pdo) <= 0) { return $result; }
    
        // v461: identische Entscheidungslogik wie in der Prüftabelle.
        $diagnostics = \App\Services\OfferReminderDiagnosticService::rows($pdo, $limit, $now, $tenant);
        $rows = [];
        foreach ($diagnostics as $offer) {
            $check = (array)($offer['customer_check'] ?? []);
            if ((string)($check['result'] ?? '') === 'fällig' && (string)($check['reason'] ?? '') === 'versandbereit') {
                $offer['customer_reminder_days'] = (int)($check['days'] ?? \App\Services\OfferReminderSettingsService::customerDays($pdo));
                $offer['effective_customer_reminder_due_at'] = (string)($check['due_at'] ?? '');
                $offer['customer_email'] = (string)($check['recipient'] ?? ($offer['customer_email'] ?? ''));
                $rows[] = $offer;
            }
        }
        $result['checked'] = count($rows);
    
        $fromEmail = OfferSettingStore::get($pdo, 'offer_mail_from_email','angebote@wenzel-logistics.com');
        $fromName = OfferSettingStore::get($pdo, 'offer_mail_from_name','Wenzel Logistics');
        $replyTo = OfferSettingStore::get($pdo, 'offer_mail_reply_to_email','');
    
        foreach ($rows as $offer) {
        $subjectTemplate = OfferSettingStore::get($pdo, 'offer_customer_reminder_subject', 'Erinnerung: Angebot {offer.number}', TenantMailTemplateStore::forRecord($pdo, $offer));
        $bodyTemplate = OfferSettingStore::get($pdo, 'offer_customer_reminder_body', "Sehr geehrte Damen und Herren,\n\nwir möchten Sie freundlich an unser Angebot {offer.number} erinnern.\n\nSie können das Angebot hier abrufen und bearbeiten: {offer.url}\n\nFür Rückfragen stehen wir gerne zur Verfügung.\n\nFreundliche Grüße\nWenzel Logistics", TenantMailTemplateStore::forRecord($pdo, $offer));

            $offerId = (int)($offer['id'] ?? 0);
            $to = trim((string)($offer['customer_email'] ?? ''));
            try {
                if ($offerId <= 0) { throw new RuntimeException('Angebots-ID fehlt.'); }
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Kunden-E-Mail fehlt oder ist ungültig.'); }
                $subject = \App\Services\OfferReminderTemplateService::customer($pdo, $subjectTemplate, $offer, [], $server);
                $body = \App\Services\MailBadgeService::withBadge(\App\Services\OfferReminderTemplateService::customer($pdo, $bodyTemplate, $offer, [], $server), \App\Services\MailBadgeService::value('offer_customer_reminder_eyebrow', '', TenantMailTemplateStore::forRecord($pdo, $offer), $pdo));
                $body = MailFooterService::attach($body, 'offer_customer_reminder', TenantMailTemplateStore::forRecord($pdo, $offer), $pdo);
                $ok = \App\Services\MailDeliveryService::text($to, $subject, $body, $fromEmail, $fromName, $replyTo, '', '', false, null, $transport);
                if (!$ok) { throw new RuntimeException('Mail konnte nicht übergeben werden.'); }
    
                // v462: Mail wurde versendet; nachgelagerte Persistenzfehler nicht als Versandfehler zaehlen.
                $postSendWarnings = [];
                $repeatDays = \App\Services\OfferReminderSettingsService::customerRepeatDays($pdo);
                try {
                    $sets = ['customer_reminder_sent_at=NOW()', 'updated_at=NOW()'];
                    if (DatabaseSchema::hasColumn($pdo, 'offers', 'customer_reminder_last_error')) { $sets[] = 'customer_reminder_last_error=NULL'; }
                    if (DatabaseSchema::hasColumn($pdo, 'offers', 'customer_reminder_due_at')) {
                        $sets[] = $repeatDays > 0 ? 'customer_reminder_due_at=DATE_ADD(NOW(), INTERVAL '.(int)$repeatDays.' DAY)' : 'customer_reminder_due_at=NULL';
                    }
                    if (DatabaseSchema::hasColumn($pdo, 'offers', 'customer_reminder_days')) { $sets[] = 'customer_reminder_days='.(int)\App\Services\OfferReminderSettingsService::customerDays($pdo); }
                    $pdo->prepare('UPDATE offers SET '.implode(',', $sets).' WHERE id=:id')->execute([':id'=>$offerId]);
                } catch (Throwable $postSendError) {
                    $postSendWarnings[] = 'Status-Update nach Versand fehlgeschlagen: '.$postSendError->getMessage();
                }
                try {
                    if (DatabaseSchema::tableExists($pdo, 'offer_mail_log')) {
                        $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,NULL,:to_email,"","",:reply_to,:subject,:body,NULL,"sent","",NOW())')->execute([':offer_id'=>$offerId, ':to_email'=>$to, ':reply_to'=>$replyTo, ':subject'=>$subject, ':body'=>$body]);
                    }
                } catch (Throwable $postSendError) {
                    $postSendWarnings[] = 'Mail-Log nach Versand fehlgeschlagen: '.$postSendError->getMessage();
                }
                if ($postSendWarnings && DatabaseSchema::hasColumn($pdo, 'offers', 'customer_reminder_last_error')) {
                    try { $pdo->prepare('UPDATE offers SET customer_reminder_last_error=:err, updated_at=NOW() WHERE id=:id')->execute([':err'=>implode(' | ', $postSendWarnings), ':id'=>$offerId]); } catch (Throwable $ignore) {}
                }
                $result['sent']++;
            } catch (Throwable $e) {
                if ($offerId > 0 && DatabaseSchema::hasColumn($pdo, 'offers', 'customer_reminder_last_error')) {
                    $pdo->prepare('UPDATE offers SET customer_reminder_last_error=:err, updated_at=NOW() WHERE id=:id')->execute([':err'=>$e->getMessage(), ':id'=>$offerId]);
                }
                $result['failed']++;
            }
        }
        return $result;
    }

    public static function process(PDO $pdo, int $limit = 25, ?MailTransport $transport = null, ?DateTimeInterface $now = null, array $server = [], ?int $tenant = null): array {
        if(TenantMailConfiguration::active($pdo)&&$tenant===null){
            $total=['daily_price_auto_reject'=>[],'customer'=>['checked'=>0,'sent'=>0,'failed'=>0],'sales'=>['checked'=>0,'sent'=>0,'failed'=>0]];
            foreach($pdo->query('SELECT id FROM app_tenants WHERE access_enabled=1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $id){
                $result=TenantMailTemplateStore::within($pdo,(int)$id,fn()=>self::process($pdo,$limit,$transport,$now,$server,(int)$id));
                foreach(['customer','sales'] as $kind)foreach(['checked','sent','failed'] as $key)$total[$kind][$key]+=$result[$kind][$key];
                foreach($result['daily_price_auto_reject'] as $key=>$value){if(is_int($value))$total['daily_price_auto_reject'][$key]=($total['daily_price_auto_reject'][$key]??0)+$value;elseif(is_array($value))$total['daily_price_auto_reject'][$key]=array_merge($total['daily_price_auto_reject'][$key]??[],$value);}
                foreach(['customer','sales'] as $kind)foreach($result[$kind] as $key=>$value)if(!in_array($key,['checked','sent','failed'],true))$total[$kind][$key]=is_int($value)?($total[$kind][$key]??0)+$value:$value;
            }
            return $total;
        }
        if(TenantMailConfiguration::active($pdo)&&$tenant!==null&&TenantMailTemplateStore::explicitTenant($pdo)!==$tenant)return TenantMailTemplateStore::within($pdo,$tenant,fn()=>self::process($pdo,$limit,$transport,$now,$server,$tenant));
        $dailyPriceAutoReject = \App\Services\OfferStaleDailyPriceService::process($pdo, max(50, $limit), $tenant);
        $customer = self::customer($pdo, $limit, $transport, $now, $server, $tenant);
        $sales = self::sales($pdo, $limit, $transport, $now, $server, $tenant);
        return ['daily_price_auto_reject'=>$dailyPriceAutoReject, 'customer'=>$customer, 'sales'=>$sales];
    }
}
