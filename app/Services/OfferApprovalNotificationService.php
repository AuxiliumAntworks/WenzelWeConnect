<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;
use RuntimeException;

final class OfferApprovalNotificationService
{
    public static function url(PDO $pdo, int $offerId, array $server = []): string {
        return str_replace('/system/offers/show?id=', '/system/offers/approval?id=', \App\Services\ApplicationUrlService::offer($pdo, $server, $offerId));
    }

    public static function request(PDO $pdo, int $offerId, int $responsibleContactId, string $note = '', array $actor = [], ?MailTransport $transport = null, array $server = []): array {
        $result = ['ok'=>false, 'to'=>'', 'error'=>''];
        try {
            if ($offerId <= 0 || $responsibleContactId <= 0) { throw new RuntimeException('Angebot oder Freigabeverantwortlicher fehlt.'); }
            $offerStmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.email AS customer_email, cc.email AS contact_email, cc.first_name, cc.last_name FROM offers o LEFT JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id WHERE o.id=:id LIMIT 1');
            $offerStmt->execute([':id'=>$offerId]);
            $offer = $offerStmt->fetch();
            if (!$offer) { throw new RuntimeException('Angebot für Freigabemail nicht gefunden.'); }
            if (!DatabaseSchema::tableExists($pdo, 'wenzel_contacts')) { throw new RuntimeException('Ansprechpartner-Tabelle fehlt.'); }
            $contactStmt = $pdo->prepare('SELECT * FROM wenzel_contacts WHERE id=:id LIMIT 1');
            $contactStmt->execute([':id'=>$responsibleContactId]);
            $contact = $contactStmt->fetch();
            if (!$contact) { throw new RuntimeException('Freigabeverantwortlicher wurde nicht gefunden.'); }
            $to = trim((string)($contact['email'] ?? ''));
            $result['to'] = $to;
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Freigabeverantwortlicher hat keine gültige E-Mail-Adresse.'); }

            if (!UserNotificationPreferenceService::allowsEmail($pdo,$to,'offer_approval_requested',$responsibleContactId)) { return array_replace($result,['ok'=>true,'skipped'=>true]); }
            $user = $actor;
            $fromEmail = trim((string)OfferSettingStore::get($pdo, 'offer_mail_from_email','angebote@wenzel-logistics.com'));
            $fromName = trim((string)OfferSettingStore::get($pdo, 'offer_mail_from_name','Wenzel Logistics'));
            $replyTo = \App\Services\MailSenderService::replyTo($user);
            // Wichtig: Absender und Empfänger dürfen gleich sein. Kein Self-Send-Block.
            $approvalUrl = \App\Services\OfferApprovalNotificationService::url($pdo, $offerId, $server);
            $subjectTpl = OfferSettingStore::get($pdo, 'offer_approval_request_subject', 'Freigabe erforderlich: Angebot {offer.number}', TenantMailTemplateStore::forRecord($pdo, $offer));
            $bodyTpl = OfferSettingStore::get($pdo, 'offer_approval_request_body', "Hallo,\n\nfür das Angebot {offer.number} ist eine Freigabe erforderlich.\n\nKunde: {customer.name}\nAngebot: {offer.title}\n\nFreigabeseite: {approval.url}\n\nNachricht:\n{approval.note}\n\nFreundliche Grüße\n{user.name}", TenantMailTemplateStore::forRecord($pdo, $offer));
            $map = [
                '{approval.url}' => $approvalUrl,
                '{approval.note}' => $note !== '' ? $note : '—',
                '{approval.responsible.name}' => (string)($contact['name'] ?? ''),
                '{approval.responsible.email}' => $to,
            ];
            $subject = strtr(\App\Services\OfferMailTemplateService::plain($subjectTpl, $offer, $user), $map);
            $htmlMap = array_map(static fn(string $value): string => nl2br(e($value)), $map);
            $bodyHtml = \App\Services\MailBadgeService::withBadge(strtr(\App\Services\OfferMailTemplateService::html($bodyTpl, $offer, $user), $htmlMap), \App\Services\MailBadgeService::value('offer_approval_request_eyebrow', '', TenantMailTemplateStore::forRecord($pdo, $offer), $pdo));
            $bodyHtml = MailFooterService::attach($bodyHtml, 'offer_approval_request', TenantMailTemplateStore::forRecord($pdo, $offer), $pdo);
            $ok = \App\Services\MailDeliveryService::text($to, $subject, $bodyHtml, $fromEmail, $fromName, $replyTo, '', '', true, transportAdapter: $transport);
            if (!$ok) { throw new RuntimeException('Mail konnte nicht an den Freigabeverantwortlichen übergeben werden.'); }
            if (DatabaseSchema::tableExists($pdo, 'offer_mail_log')) {
                try {
                    $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,:sent_by,:to_email,"","",:reply_to,:subject,:body,NULL,"sent","",NOW())')->execute([
                        ':offer_id'=>$offerId, ':sent_by'=>((int)($actor['id'] ?? 0) ?: null), ':to_email'=>$to, ':reply_to'=>$replyTo, ':subject'=>$subject, ':body'=>$bodyHtml
                    ]);
                } catch (Throwable $ignore) {}
            }
            $result['ok'] = true;
            return $result;
        } catch (Throwable $e) {
            $result['error'] = $e->getMessage();
            if (DatabaseSchema::tableExists($pdo, 'offer_mail_log')) {
                try {
                    $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,:sent_by,:to_email,"","","","Freigabeanforderung","",NULL,"failed",:error,NOW())')->execute([
                        ':offer_id'=>$offerId, ':sent_by'=>((int)($actor['id'] ?? 0) ?: null), ':to_email'=>$result['to'], ':error'=>$result['error']
                    ]);
                } catch (Throwable $ignore) {}
            }
            return $result;
        }
    }

    public static function granted(PDO $pdo, int $offerId, string $note = '', array $actor = [], ?MailTransport $transport = null, array $server = []): array {
        $result = ['ok'=>false, 'to'=>'', 'cc'=>'', 'recipients'=>[], 'error'=>''];
        try {
            if ($offerId <= 0) { throw new RuntimeException('Angebot fehlt.'); }

            $offerStmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.email AS customer_email, cc.email AS contact_email, cc.first_name, cc.last_name, req.name AS approval_requester_name, req.email AS approval_requester_email FROM offers o LEFT JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id LEFT JOIN users req ON req.id=o.approval_requested_by WHERE o.id=:id LIMIT 1');
            $offerStmt->execute([':id'=>$offerId]);
            $offer = $offerStmt->fetch();
            if (!$offer) { throw new RuntimeException('Angebot für Freigabebenachrichtigung nicht gefunden.'); }

            $recipients = [];
            $addRecipient = static function(string $email, string $name, string $role) use (&$recipients): void {
                $email = trim($email);
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { return; }
                $key = strtolower($email);
                if (!isset($recipients[$key])) {
                    $recipients[$key] = ['email'=>$email, 'name'=>trim($name), 'roles'=>[$role]];
                    return;
                }
                if (!in_array($role, $recipients[$key]['roles'], true)) { $recipients[$key]['roles'][] = $role; }
                if ($recipients[$key]['name'] === '' && trim($name) !== '') { $recipients[$key]['name'] = trim($name); }
            };

            $requesterName = trim((string)($offer['approval_requester_name'] ?? ''));
            $requesterEmail = trim((string)($offer['approval_requester_email'] ?? ''));
            $addRecipient($requesterEmail, $requesterName, 'requester');

            $sales = \App\Services\OfferContactAssignmentService::contactByRole($offerId, 'sales', $pdo);
            $salesName = trim((string)($sales['name'] ?? ''));
            $salesEmail = trim((string)($sales['email'] ?? ''));
            $addRecipient($salesEmail, $salesName, 'sales');

            if (!$recipients) {
                throw new RuntimeException('Weder der Anforderer noch der zugeordnete Kundenbetreuer hat eine gültige E-Mail-Adresse.');
            }

            $recipients=array_filter($recipients,static fn(array $recipient): bool=>UserNotificationPreferenceService::allowsEmail($pdo,(string)$recipient['email'],'offer_approval_granted'));
            if (!$recipients) { return array_replace($result,['ok'=>true,'skipped'=>true]); }
            $recipientRows = array_values($recipients);
            $to = (string)$recipientRows[0]['email'];
            $cc = implode(', ', array_map(static fn(array $row): string => (string)$row['email'], array_slice($recipientRows, 1)));
            $result['to'] = $to;
            $result['cc'] = $cc;
            $result['recipients'] = array_map(static fn(array $row): array => [
                'email'=>(string)$row['email'],
                'name'=>(string)$row['name'],
                'roles'=>array_values($row['roles']),
            ], $recipientRows);

            $approver = $actor;
            [$fromEmail, $fromName, $replyTo] = \App\Services\MailSenderService::context($approver);
            if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Technische Absenderadresse ist nicht korrekt gesetzt.');
            }
            $bcc = trim((string)OfferSettingStore::get($pdo, 'offer_mail_archive_bcc', ''));
            $approvalUrl = \App\Services\OfferApprovalNotificationService::url($pdo, $offerId, $server);
            $subjectTpl = OfferSettingStore::get($pdo, 'offer_approval_granted_subject', 'Freigabe erteilt: Angebot {offer.number}', TenantMailTemplateStore::forRecord($pdo, $offer));
            $bodyTpl = OfferSettingStore::get($pdo, 'offer_approval_granted_body', "Hallo,\n\ndas Angebot {offer.number} wurde freigegeben und kann nun an den Kunden versendet werden.\n\nKunde: {customer.name}\nAngebot: {offer.title}\nFreigegeben von: {approval.approved_by.name}\n\nFreigabekommentar:\n{approval.note}\n\nAngebot und Freigabe öffnen:\n{approval.url}\n\nFreundliche Grüße\nWenzel WeConnect", TenantMailTemplateStore::forRecord($pdo, $offer));
            $map = [
                '{approval.url}' => $approvalUrl,
                '{approval.note}' => $note !== '' ? $note : '—',
                '{approval.approved_by.name}' => trim((string)($approver['name'] ?? $approver['username'] ?? '')),
                '{approval.approved_by.email}' => trim((string)($approver['email'] ?? '')),
                '{approval.requester.name}' => $requesterName,
                '{approval.requester.email}' => $requesterEmail,
                '{sales.name}' => $salesName,
                '{sales.email}' => $salesEmail,
            ];
            $subject = trim(strtr(\App\Services\OfferMailTemplateService::plain($subjectTpl, $offer, $approver), $map));
            if ($subject === '') { $subject = 'Freigabe erteilt: Angebot '.(string)($offer['offer_number'] ?? ''); }
            $htmlMap = [];
            foreach ($map as $placeholder => $value) {
                $htmlMap[$placeholder] = $placeholder === '{approval.note}'
                    ? nl2br(e((string)$value))
                    : e((string)$value);
            }
            $bodyHtml = \App\Services\MailBadgeService::withBadge(strtr(\App\Services\OfferMailTemplateService::html($bodyTpl, $offer, $approver), $htmlMap), \App\Services\MailBadgeService::value('offer_approval_granted_eyebrow', '', TenantMailTemplateStore::forRecord($pdo, $offer), $pdo));
            $bodyHtml = MailFooterService::attach($bodyHtml, 'offer_approval_granted', TenantMailTemplateStore::forRecord($pdo, $offer), $pdo);

            if (!\App\Services\MailDeliveryService::text($to, $subject, $bodyHtml, $fromEmail, $fromName, $replyTo, $cc, $bcc, true, transportAdapter: $transport)) {
                throw new RuntimeException('Freigabebenachrichtigung konnte nicht an den Mailserver übergeben werden.');
            }

            if (DatabaseSchema::tableExists($pdo, 'offer_mail_log')) {
                try {
                    $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,:sent_by,:to_email,:cc_email,:bcc_email,:reply_to,:subject,:body,NULL,"sent","",NOW())')->execute([
                        ':offer_id'=>$offerId,
                        ':sent_by'=>((int)($actor['id'] ?? 0) ?: null),
                        ':to_email'=>$to,
                        ':cc_email'=>$cc,
                        ':bcc_email'=>$bcc,
                        ':reply_to'=>$replyTo,
                        ':subject'=>$subject,
                        ':body'=>$bodyHtml,
                    ]);
                } catch (Throwable $ignore) {}
            }

            $result['ok'] = true;
            return $result;
        } catch (Throwable $e) {
            $result['error'] = $e->getMessage();
            if (DatabaseSchema::tableExists($pdo, 'offer_mail_log')) {
                try {
                    $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,:sent_by,:to_email,:cc_email,"","","Freigabe erteilt","",NULL,"failed",:error,NOW())')->execute([
                        ':offer_id'=>$offerId,
                        ':sent_by'=>((int)($actor['id'] ?? 0) ?: null),
                        ':to_email'=>$result['to'],
                        ':cc_email'=>$result['cc'],
                        ':error'=>$result['error'],
                    ]);
                } catch (Throwable $ignore) {}
            }
            return $result;
        }
    }
}
