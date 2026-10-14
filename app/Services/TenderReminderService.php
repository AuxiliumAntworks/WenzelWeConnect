<?php

declare(strict_types=1);

namespace App\Services;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use DateInterval;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class TenderReminderService
{
    public static function generalReminderKinds(): array {
        return ['deadline_before' => 'x Tage vor Abgabe', 'deadline_followup' => 'Folgereminder für rechtzeitige Abgabe', 'annual_followup' => 'Folgejahr-Reminder'];
    }

    public static function generalReminderKindLabel(string $code): string { $m=\App\Services\TenderReminderService::generalReminderKinds(); return $m[$code] ?? ($code !== '' ? $code : 'Reminder'); }

    public static function generalReminderUnits(): array { return ['days' => 'Tage', 'months' => 'Monate']; }

    public static function generalReminderRecipients(): array { return ['processor'=>'Innendienst','sales'=>'Kundenbetreuer','all_responsible'=>'Innendienst + Kundenbetreuer']; }

    public static function generalReminderRecipientLabel(string $code): string { if ($code === 'owner') { return 'Innendienst'; } $m=\App\Services\TenderReminderService::generalReminderRecipients(); return $m[$code] ?? 'Innendienst'; }

    public static function generalReminderDueAt(array $tender, array $rule, ?\DateTimeZone $timezone = null): ?DateTimeImmutable {
        $deadline = trim((string)($tender['submission_deadline'] ?? ''));
        if ($deadline === '' || $deadline === '0000-00-00 00:00:00') { return null; }
        try { $base = new DateTimeImmutable($deadline, $timezone); } catch (Throwable) { return null; }
        $value = max(0, (int)($rule['offset_value'] ?? 0));
        $unit = (string)($rule['offset_unit'] ?? 'days');
        try { $interval = new DateInterval(($unit === 'months' ? 'P'.$value.'M' : 'P'.$value.'D')); } catch (Throwable) { $interval = new DateInterval('P0D'); }
        $kind = (string)($rule['reminder_kind'] ?? 'deadline_before');
        return $kind === 'annual_followup' ? $base->add($interval) : $base->sub($interval);
    }

    public static function generalReminderDueLabel(array $tender, array $rule): string {
        $due = \App\Services\TenderReminderService::generalReminderDueAt($tender, $rule);
        return $due ? $due->format('d.m.Y H:i') : 'Keine Abgabefrist gesetzt';
    }

    public static function submissionDeadlineAt(array $tender): ?DateTimeImmutable {
        $deadline = trim((string)($tender['submission_deadline'] ?? ''));
        if ($deadline === '' || $deadline === '0000-00-00 00:00:00') { return null; }
        try { return new DateTimeImmutable($deadline); } catch (Throwable) { return null; }
    }

    public static function generalReminderDeadlineDistanceLabel(array $tender, array $rule): string {
        $deadline = \App\Services\TenderReminderService::submissionDeadlineAt($tender);
        $due = \App\Services\TenderReminderService::generalReminderDueAt($tender, $rule);
        if (!$deadline || !$due) { return 'Abstand nicht berechenbar'; }
        $dueDay = $due->setTime(0, 0, 0);
        $deadlineDay = $deadline->setTime(0, 0, 0);
        $days = (int)$dueDay->diff($deadlineDay)->format('%r%a');
        if ($days > 0) { return $days.' '.($days === 1 ? 'Tag' : 'Tage').' vor Abgabefrist'; }
        if ($days < 0) { $abs = abs($days); return $abs.' '.($abs === 1 ? 'Tag' : 'Tage').' nach Abgabefrist'; }
        return 'am Tag der Abgabefrist';
    }

    public static function generalReminderDueStateLabel(array $tender, array $rule): string {
        $due = \App\Services\TenderReminderService::generalReminderDueAt($tender, $rule);
        if (!$due) { return 'Nicht geplant'; }
        $today = (new DateTimeImmutable('today'))->setTime(0, 0, 0);
        $dueDay = $due->setTime(0, 0, 0);
        $days = (int)$today->diff($dueDay)->format('%r%a');
        if ($days > 0) { return 'fällig in '.$days.' '.($days === 1 ? 'Tag' : 'Tagen'); }
        if ($days < 0) { $abs = abs($days); return 'seit '.$abs.' '.($abs === 1 ? 'Tag' : 'Tagen').' fällig'; }
        return 'heute fällig';
    }

    public static function generalReminderRecipientsFor(PDO $pdo, array $tender, array $rule): array {
        $mode = (string)($rule['recipient_mode'] ?? 'processor');
        $items = [];
        $add = static function (?string $email, ?string $name) use (&$items): void {
            $email = trim((string)$email);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { return; }
            $items[strtolower($email)] = ['email'=>$email, 'name'=>trim((string)$name) ?: $email];
        };
        if ($mode === 'owner' || $mode === 'processor' || $mode === 'all_responsible') { $add($tender['processor_email'] ?? '', $tender['processor_name'] ?? ''); }
        if ($mode === 'sales' || $mode === 'all_responsible') { $add($tender['sales_email'] ?? '', $tender['sales_name'] ?? ''); }
        return array_values($items);
    }

    public static function sendGeneralReminders(PDO $pdo): array {
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        $sent=0; $failed=0; $checked=0; $skipped=0;
        $sql='SELECT gr.*, t.customer_id,t.title AS tender_title,t.status_code AS tender_status,t.submission_deadline,t.owner_user_id,t.processor_contact_id,t.sales_contact_id, c.name AS customer_name, u.email AS owner_email, u.name AS owner_name, pc.name AS processor_name, pc.email AS processor_email, sc.name AS sales_name, sc.email AS sales_email FROM tender_general_reminders gr JOIN tenders t ON t.id=gr.tender_id LEFT JOIN customers c ON c.id=t.customer_id LEFT JOIN users u ON u.id=t.owner_user_id LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id LEFT JOIN wenzel_contacts sc ON sc.id=t.sales_contact_id WHERE '.\App\Tenancy\TenantTenderTrash::activeSql($pdo).' AND gr.status_code="active" AND gr.last_sent_at IS NULL ORDER BY gr.id ASC LIMIT 300';
        foreach($pdo->query($sql)->fetchAll() ?: [] as $rule){
            $checked++;
            $kind=(string)($rule['reminder_kind'] ?? 'deadline_before');
            $tenderStatus=(string)($rule['tender_status'] ?? '');
            if(in_array($kind, ['deadline_before','deadline_followup'], true) && in_array($tenderStatus, \App\Services\TenderCatalogService::finalStatuses(), true)){ $skipped++; continue; }
            if($kind === 'annual_followup' && $tenderStatus === 'cancelled'){ $skipped++; continue; }
            $tender=['submission_deadline'=>$rule['submission_deadline'] ?? null,'owner_email'=>$rule['owner_email'] ?? null,'owner_name'=>$rule['owner_name'] ?? null,'processor_email'=>$rule['processor_email'] ?? null,'processor_name'=>$rule['processor_name'] ?? null,'sales_email'=>$rule['sales_email'] ?? null,'sales_name'=>$rule['sales_name'] ?? null];
            $due=\App\Services\TenderReminderService::generalReminderDueAt($tender,$rule);
            if(!$due || $due > new DateTimeImmutable('now')){ $skipped++; continue; }
            $recipients=\App\Services\TenderReminderService::generalReminderRecipientsFor($pdo,$tender,$rule);
            if(!$recipients){
                $failed++;
                $pdo->prepare('INSERT INTO tender_reminders (tender_id,reminder_type,rule_id,title,scheduled_for,sent_to,status,error_message,created_at) VALUES (:tid,:type,:rule,:title,:due,"","failed","Kein gültiger Empfänger",NOW())')->execute([':tid'=>(int)$rule['tender_id'],':type'=>$kind,':rule'=>(int)$rule['id'],':title'=>(string)$rule['title'],':due'=>$due->format('Y-m-d H:i:s')]);
                continue;
            }
            $title=trim((string)($rule['title'] ?? '')) ?: \App\Services\TenderReminderService::generalReminderKindLabel($kind);
            $subject='Reminder Ausschreibung: '.$title.' · '.(string)$rule['tender_title'];
            $link=\App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/system/tenders/show?id='.(int)$rule['tender_id'].'#tender-general-reminders');
            $body='<div style="'.\App\Services\MailStyleService::base('1.55').'"><p><strong>'.e($title).'</strong></p><p><strong>Kunde:</strong> '.e((string)($rule['customer_name'] ?? '')).'<br><strong>Ausschreibung:</strong> '.e((string)$rule['tender_title']).'<br><strong>Abgabefrist:</strong> '.(!empty($rule['submission_deadline'])?e(date('d.m.Y H:i',strtotime((string)$rule['submission_deadline']))):'—').'<br><strong>Reminder fällig:</strong> '.e($due->format('d.m.Y H:i')).'</p><p><a href="'.e($link).'">Ausschreibung öffnen</a></p></div>';
            $fromEmail=\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_email','angebote@wenzel-logistics.com'); $fromName=\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_name','Wenzel Logistics'); $reply=\App\Services\SettingsReader::offer($pdo, 'offer_mail_reply_to',''); $bcc=trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc',''));
            $ruleSent=0; $ruleFailed=0;
            foreach($recipients as $recipient){
                if (!UserNotificationPreferenceService::allowsEmail($pdo,(string)$recipient['email'],'tender_reminder')) { continue; }
                $status='failed'; $error='';
                try{ if(!\App\Services\MailDeliveryService::text((string)$recipient['email'],$subject,$body,$fromEmail,$fromName,$reply,'',$bcc,true)) throw new RuntimeException('Mail konnte nicht übergeben werden.'); $status='sent'; $sent++; $ruleSent++; }
                catch(Throwable $e){ $error=$e->getMessage(); $failed++; $ruleFailed++; }
                $ins=$pdo->prepare('INSERT INTO tender_reminders (tender_id,reminder_type,rule_id,title,scheduled_for,sent_to,status,error_message,created_at) VALUES (:tid,:type,:rule,:title,:due,:to,:status,:error,NOW())');
                $ins->execute([':tid'=>(int)$rule['tender_id'],':type'=>$kind,':rule'=>(int)$rule['id'],':title'=>$title,':due'=>$due->format('Y-m-d H:i:s'),':to'=>(string)$recipient['email'],':status'=>$status,':error'=>$error]);
            }
            if($ruleSent>0){
                $pdo->prepare('UPDATE tender_general_reminders SET last_sent_at=NOW(), sent_count=sent_count+1, updated_at=NOW() WHERE id=:id')->execute([':id'=>(int)$rule['id']]);
                \App\Services\TenderRepository::activity($pdo,(int)$rule['tender_id'],'tender.reminder.sent','Allgemeiner Reminder gesendet: '.$title,['reminder_id'=>(int)$rule['id'],'sent'=>$ruleSent,'failed'=>$ruleFailed]);
            }
        }
        return ['sent'=>$sent,'failed'=>$failed,'checked'=>$checked,'skipped'=>$skipped];
    }

    public static function sendDueReminders(PDO $pdo): array {
        if(\App\Tenancy\TenantTenderMode::enabled())return (new \App\Tenancy\TenantTenderReminderWorker($pdo))->run('deadline');
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        if (\App\Services\ReminderDateService::isWeekend()) {
            return \App\Services\ReminderDateService::deferredResult([
                'general_checked' => 0,
                'general_skipped' => 0,
            ]);
        }
        $general=\App\Services\TenderReminderService::sendGeneralReminders($pdo);
        $sent=(int)$general['sent']; $failed=(int)$general['failed'];
        $sql='SELECT t.*, c.name AS customer_name, pc.email AS processor_email, pc.name AS processor_name FROM tenders t JOIN customers c ON c.id=t.customer_id LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id WHERE '.\App\Tenancy\TenantTenderTrash::activeSql($pdo).' AND t.submission_deadline IS NOT NULL AND t.status_code NOT IN ("done","submitted","won","lost","cancelled") AND DATE_SUB(t.submission_deadline, INTERVAL t.reminder_days_before DAY) <= NOW() AND NOT EXISTS (SELECT 1 FROM tender_general_reminders gr WHERE gr.tender_id=t.id AND gr.status_code="active") AND NOT EXISTS (SELECT 1 FROM tender_reminders tr WHERE tr.tender_id=t.id AND tr.reminder_type="deadline" AND tr.status="sent") ORDER BY t.submission_deadline ASC LIMIT 50';
        foreach($pdo->query($sql)->fetchAll() ?: [] as $t){ $to=trim((string)($t['processor_email'] ?? '')); if (!UserNotificationPreferenceService::allowsEmail($pdo,$to,'tender_reminder')) { continue; } if(!filter_var($to,FILTER_VALIDATE_EMAIL)){ $failed++; continue; } $subject='Reminder Ausschreibung: '.(string)$t['title']; $link=\App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/system/tenders/show?id='.(int)$t['id']); $body='<div style="'.\App\Services\MailStyleService::base('1.55').'"><p>Die Abgabefrist der Ausschreibung nähert sich.</p><p><strong>Kunde:</strong> '.e((string)$t['customer_name']).'<br><strong>Titel:</strong> '.e((string)$t['title']).'<br><strong>Frist:</strong> '.e(date('d.m.Y H:i',strtotime((string)$t['submission_deadline']))).'</p><p><a href="'.e($link).'">Ausschreibung öffnen</a></p></div>'; $fromEmail=\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_email','angebote@wenzel-logistics.com'); $fromName=\App\Services\SettingsReader::offer($pdo, 'offer_mail_from_name','Wenzel Logistics'); $reply=\App\Services\SettingsReader::offer($pdo, 'offer_mail_reply_to',''); $bcc=trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc','')); $status='failed'; $error=''; try{ if(!\App\Services\MailDeliveryService::text($to,$subject,$body,$fromEmail,$fromName,$reply,'',$bcc,true)) throw new RuntimeException('Mail konnte nicht übergeben werden.'); $status='sent'; $sent++; }catch(Throwable $e){ $error=$e->getMessage(); $failed++; } $ins=$pdo->prepare('INSERT INTO tender_reminders (tender_id,reminder_type,title,scheduled_for,sent_to,status,error_message,created_at) VALUES (:id,"deadline","Standard-Reminder",:due,:to,:status,:error,NOW())'); $ins->execute([':id'=>(int)$t['id'],':due'=>(string)$t['submission_deadline'],':to'=>$to,':status'=>$status,':error'=>$error]); }
        return ['sent'=>$sent,'failed'=>$failed,'general_checked'=>(int)$general['checked'],'general_skipped'=>(int)$general['skipped']];
    }
}
