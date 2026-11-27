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

final class TenderMailService
{
    public static function sendMailLog(PDO $pdo, int $tenderId, ?int $requestId, string $to, string $subject, string $body, string $status, string $error=''): void {
        try{ $st=$pdo->prepare('INSERT INTO tender_mail_log (tender_id,request_id,sent_by,to_email,subject,body,status,error_message,created_at) VALUES (:tender_id,:request_id,:sent_by,:to,:subject,:body,:status,:error,NOW())'); $st->execute([':tender_id'=>$tenderId,':request_id'=>$requestId,':sent_by'=>current_user_id(),':to'=>$to,':subject'=>$subject,':body'=>$body,':status'=>$status,':error'=>$error]); }catch(Throwable $e){ error_log('Tender mail log failed: '.$e->getMessage()); }
    }

    public static function priceRequestMailTemplateReplace($value, array $variables) {
        if (is_string($value)) { return strtr($value, $variables); }
        if (!is_array($value)) { return $value; }
        foreach ($value as $key => $item) {
            $value[$key] = \App\Services\TenderMailService::priceRequestMailTemplateReplace($item, $variables);
        }
        return $value;
    }

    public static function priceRequestMailTextHtml(array $data, string $recipientName, bool $informationOnly = false): string {
        $template=trim((string)($data['price_request_mail_text'] ?? ''));
        if($template===''){
            $template=$informationOnly
                ? "Guten Tag {name},\n\nim Zuge der Preisabfrage informieren wir Sie über die Ausschreibung {ausschreibung}."
                : "Guten Tag {name},\n\nbitte prüfen Sie die Ausschreibung {ausschreibung} und geben Sie uns bis {frist} eine Rückmeldung.";
        }
        $deadline=!empty($data['internal_due_at'])?date('d.m.Y H:i',strtotime((string)$data['internal_due_at'])):(!empty($data['submission_deadline'])?date('d.m.Y H:i',strtotime((string)$data['submission_deadline'])):'—');
        $variables=[
            '{name}'=>$recipientName!==''?$recipientName:'Damen und Herren',
            '{ausschreibung}'=>(string)($data['tender_title'] ?? $data['title'] ?? ''),
            '{kunde}'=>(string)($data['customer_name'] ?? ''),
            '{frist}'=>$deadline,
        ];
        // {mandant.name}: Firmenname der Mandantenzentrale (Altweg = Wenzel bzw. tenant_id der Ausschreibung); nur bei Verwendung gelesen (25.11.2026).
        if(preg_match('/\{\{?(?:mandant|wenzel)[._]name\}\}?/',$template)===1){
            $name='';
            try{$name=(string)(\App\Services\MailCompanyVariableService::values(\App\Core\Database::optionalPdo(),['tenant_id'=>(int)($data['tenant_id']??0)])['{company.name}']??'');}
            catch(\Throwable $error){error_log('Tender request tenant name failed: '.$error->getMessage());}
            foreach(['{mandant.name}','{{mandant.name}}','{mandant_name}','{{mandant_name}}','{wenzel.name}','{wenzel_name}'] as $token)$variables[$token]=$name;
        }
        $editorData=json_decode($template, true);
        if(is_array($editorData) && isset($editorData['blocks']) && is_array($editorData['blocks'])){
            $editorVariables=[];
            foreach($variables as $placeholder=>$replacement){
                $editorVariables[$placeholder]=e((string)$replacement);
            }
            $editorData=\App\Services\TenderMailService::priceRequestMailTemplateReplace($editorData, $editorVariables);
            $editorJson=json_encode($editorData, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            if(is_string($editorJson)){
                return \App\Services\MailEditorService::html($editorJson);
            }
        }
        return nl2br(e(strtr($template, $variables)));
    }

    public static function sendPriceRequestMail(PDO $pdo, int $requestId, bool $isUpdate = false): array {
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        $st=$pdo->prepare('SELECT r.*, COALESCE(t.title, "") AS tender_title, t.submission_deadline, t.price_request_mail_text, COALESCE(c.name, "") AS customer_name, wc.name AS contact_name, wc.email AS contact_email FROM tender_price_requests r LEFT JOIN tenders t ON t.id=r.tender_id LEFT JOIN customers c ON c.id=t.customer_id LEFT JOIN wenzel_contacts wc ON wc.id=r.assigned_contact_id WHERE r.id=:id LIMIT 1');
        $st->execute([':id'=>$requestId]); $r=$st->fetch(); if(!$r) return ['ok'=>false,'error'=>'Preisanfrage wurde für den Mailversand nicht gefunden.'];
        $to=trim((string)($r['contact_email'] ?? ''));
        if (!UserNotificationPreferenceService::allowsEmail($pdo,$to,'tender_price_request',(int)($r['assigned_contact_id']??0))) { return ['ok'=>true,'skipped'=>true,'error'=>'']; }
        $subjectPrefix = $isUpdate ? 'Aktualisierte Preisanfrage zur Ausschreibung: ' : 'Neue Preisanfrage zur Ausschreibung: ';
        $subject=$subjectPrefix.(string)$r['tender_title'];
        $link=\App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/tender/request?token='.rawurlencode((string)$r['access_token']));
        $docs=[];
        try {
            $ds=$pdo->prepare('SELECT d.original_name,d.document_group,d.size_bytes,d.note FROM tender_documents d JOIN tender_price_request_documents rd ON rd.document_id=d.id WHERE rd.request_id=:rid ORDER BY d.document_group ASC,d.created_at DESC,d.id DESC');
            $ds->execute([':rid'=>$requestId]);
            $docs=$ds->fetchAll() ?: [];
        } catch (Throwable $e) { error_log('Tender request mail documents failed: '.$e->getMessage()); }
        $docsHtml='';
        if($docs){
            $docsHtml='<p><strong>Freigegebene Dokumente:</strong></p><ul>';
            foreach($docs as $d){
                $size=(int)($d['size_bytes'] ?? 0);
                $docsHtml.='<li>'.e((string)$d['original_name']).' <span style="color:#667085">('.e(\App\Services\TenderDocumentService::documentGroupLabel((string)$d['document_group'])).($size>0?' · '.e(number_format($size/1024,1,',','.')).' KB':'').')</span></li>';
            }
            $docsHtml.='</ul>';
        } else {
            $docsHtml='<p style="color:#b42318"><strong>Hinweis:</strong> Für diese Anfrage wurden keine Dokumente freigegeben.</p>';
        }
        $customText=\App\Services\TenderMailService::priceRequestMailTextHtml($r,(string)($r['contact_name'] ?? ''),false);
        $updateNote=$isUpdate?'<p><strong>Hinweis:</strong> Die Preisanfrage wurde aktualisiert.</p>':'';
        $body='<div style="'.\App\Services\MailStyleService::base('1.55').'"><p>'.$customText.'</p>'.$updateNote.'<p><strong>Ausschreibung:</strong> '.e((string)$r['tender_title']).'<br><strong>Kunde:</strong> '.e((string)$r['customer_name']).'<br><strong>Art:</strong> '.e(\App\Services\TenderCatalogService::requestTypeLabel((string)$r['request_type'])).'<br><strong>Status:</strong> '.e(\App\Services\TenderCatalogService::requestStatusLabel((string)$r['status_code'])).(!empty($r['internal_due_at'])?'<br><strong>Interne Antwortfrist:</strong> '.e(date('d.m.Y H:i',strtotime((string)$r['internal_due_at']))):'').'</p><div style="margin:12px 0">'.\App\Views\TenderRenderer::richHtml((string)$r['description'], '').'</div>'.$docsHtml.'<p><a href="'.e($link).'" style="display:inline-block;background:#82BC21;color:#111429;text-decoration:none;font-weight:700;padding:10px 16px;border-radius:8px">Preisanfrage öffnen</a></p><p style="color:#667085;font-size:13px">Sie sehen über diesen Link nur Ihre Anfrage und die dafür freigegebenen Dokumente.</p></div>';
        if(!filter_var($to,FILTER_VALIDATE_EMAIL)){
            \App\Services\TenderMailService::sendMailLog($pdo,(int)$r['tender_id'],$requestId,$to,$subject,$body,'failed','Keine gültige Empfänger-E-Mail beim Ansprechpartner hinterlegt.');
            \App\Services\TenderRepository::activity($pdo,(int)$r['tender_id'],'price_request.mail_failed','Mail an Ansprechpartner der Preisanfrage fehlgeschlagen',['request_id'=>$requestId,'to'=>$to,'link'=>$link,'error'=>'Keine gültige Empfänger-E-Mail beim Ansprechpartner hinterlegt.']);
            return ['ok'=>false,'error'=>'Keine gültige Empfänger-E-Mail beim Ansprechpartner hinterlegt.'];
        }
        $mailUser = Auth::user() ?: [];
        $fromEmail=''; $fromName=''; $reply=''; $m365Sender=null;
        $bcc=trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc',''));
        $status='failed'; $error='';
        try{
            [$fromEmail,$fromName,$reply,$m365Sender] = \App\Services\M365SenderService::context($pdo,(int)current_user_id(),0,$mailUser);
            $mailTransport = (string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_transport', 'php_mail');
            if(!\App\Services\MailDeliveryService::text($to,$subject,$body,$fromEmail,$fromName,$reply,'',$bcc,true,$m365Sender)) {
                if($m365Sender === null && $mailTransport === 'php_mail') {
                    throw new RuntimeException('Für den angemeldeten Benutzer ist kein versandfähiges Microsoft-Postfach mit Mail.Send verfügbar; der ersatzweise PHP-Mailversand wurde vom Server abgelehnt.');
                }
                throw new RuntimeException('Der konfigurierte Mailversand ('.$mailTransport.') hat die Nachricht nicht angenommen.');
            }
            $status='sent';
        }catch(Throwable $e){ $error=$e->getMessage(); error_log('Tender price request mail failed: '.$error); }
        \App\Services\TenderMailService::sendMailLog($pdo,(int)$r['tender_id'],$requestId,$to,$subject,$body,$status,$error);
        \App\Services\TenderRepository::activity($pdo,(int)$r['tender_id'],$status === 'sent' ? 'price_request.mail_sent' : 'price_request.mail_failed',$status === 'sent' ? 'Ansprechpartner über Preisanfrage per Mail informiert' : 'Mail an Ansprechpartner der Preisanfrage fehlgeschlagen',['request_id'=>$requestId,'to'=>$to,'link'=>$link,'error'=>$error]);
        return ['ok'=>$status === 'sent','error'=>$error];
    }

    public static function sendPriceRequestInfoMails(PDO $pdo, int $tenderId, int $requestId, array $contactIds): array {
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        $contactIds=array_values(array_unique(array_filter(array_map('intval',$contactIds),static fn($id)=>$id>0)));
        if(!$contactIds){ return ['sent'=>0,'failed'=>0,'error'=>'']; }
        $st=$pdo->prepare('SELECT t.title AS tender_title,t.submission_deadline,t.price_request_mail_text,c.name AS customer_name,r.internal_due_at FROM tenders t LEFT JOIN customers c ON c.id=t.customer_id LEFT JOIN tender_price_requests r ON r.id=:request_id AND r.tender_id=t.id WHERE t.id=:tender_id LIMIT 1');
        $st->execute([':request_id'=>$requestId,':tender_id'=>$tenderId]);
        $tender=$st->fetch() ?: [];
        if(!$tender){ return ['sent'=>0,'failed'=>count($contactIds),'error'=>'Ausschreibung für Info-Mail nicht gefunden.']; }
        $in=implode(',',array_fill(0,count($contactIds),'?'));
        $contactsStmt=$pdo->prepare('SELECT id,name,email FROM wenzel_contacts WHERE id IN ('.$in.') ORDER BY name');
        $contactsStmt->execute($contactIds);
        $contacts=$contactsStmt->fetchAll() ?: [];
        $documentsStmt=$pdo->prepare('SELECT d.* FROM tender_documents d JOIN tender_price_request_documents rd ON rd.document_id=d.id WHERE rd.request_id=:request_id ORDER BY d.document_group ASC,d.created_at DESC,d.id DESC');
        $documentsStmt->execute([':request_id'=>$requestId]);
        $documents=$documentsStmt->fetchAll() ?: [];
        $documentLinksExpireAt=time() + \App\Services\TenderMailService::finalDocumentLinkValidDays() * 86400;
        $mailUser=Auth::user() ?: [];
        try{ [$fromEmail,$fromName,$reply,$m365Sender]=\App\Services\M365SenderService::context($pdo,(int)current_user_id(),0,$mailUser); }
        catch(Throwable $e){ return ['sent'=>0,'failed'=>count($contacts),'error'=>$e->getMessage()]; }
        $bcc=trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc',''));
        $subject='Information zur Ausschreibung: '.(string)$tender['tender_title'];
        $sent=0; $failed=0; $errors=[];
        foreach($contacts as $contact){
            $to=trim((string)($contact['email'] ?? ''));
            if (!UserNotificationPreferenceService::allowsEmail($pdo,$to,'tender_price_request',(int)$contact['id'])) { continue; }
            $customText=\App\Services\TenderMailService::priceRequestMailTextHtml($tender,(string)($contact['name'] ?? ''),true);
            $documentsHtml='<p><strong>Freigegebene Dokumente:</strong></p>';
            if(!$documents){
                $documentsHtml.='<p style="color:#667085">Für diese Ausschreibung wurden keine Dokumente freigegeben.</p>';
            }else{
                $documentsHtml.='<ul>';
                foreach($documents as $document){
                    $documentLink=\App\Services\TenderPublicService::infoDocumentDownloadLink($document,$requestId,(int)$contact['id'],$documentLinksExpireAt);
                    $documentSize=(int)($document['size_bytes'] ?? 0);
                    $documentsHtml.='<li><a href="'.e($documentLink).'" style="color:#4f7416;font-weight:700">'.e((string)$document['original_name']).'</a><br><span style="color:#667085;font-size:12px">'.e(\App\Services\TenderDocumentService::documentGroupLabel((string)$document['document_group'])).($documentSize>0?' · '.e(number_format($documentSize/1024,1,',','.')).' KB':'').'</span></li>';
                }
                $documentsHtml.='</ul><p style="color:#667085;font-size:12px">Die Dokumentlinks sind bis '.e(date('d.m.Y H:i',$documentLinksExpireAt)).' gültig.</p>';
            }
            $body='<div style="'.\App\Services\MailStyleService::base('1.55').'"><div>'.$customText.'</div><p><strong>Ausschreibung:</strong> '.e((string)$tender['tender_title']).'<br><strong>Kunde:</strong> '.e((string)$tender['customer_name']).(!empty($tender['submission_deadline'])?'<br><strong>Abgabefrist:</strong> '.e(date('d.m.Y H:i',strtotime((string)$tender['submission_deadline']))):'').'</p>'.$documentsHtml.'<p style="color:#667085;font-size:13px"><strong>Nur zur Information:</strong> Sie können die freigegebenen Dokumente lesen, erhalten aber keine Preisanfrage und können über diese Nachricht keine Preisantwort abgeben.</p></div>';
            $status='failed'; $error='';
            if(!filter_var($to,FILTER_VALIDATE_EMAIL)){ $error='Keine gültige E-Mail-Adresse hinterlegt.'; }
            else{
                try{
                    if(!\App\Services\MailDeliveryService::text($to,$subject,$body,$fromEmail,$fromName,$reply,'',$bcc,true,$m365Sender)){ throw new RuntimeException('Der konfigurierte Mailversand hat die Info-Nachricht nicht angenommen.'); }
                    $status='sent'; $sent++;
                }catch(Throwable $e){ $error=$e->getMessage(); }
            }
            if($status!=='sent'){ $failed++; if($error!=='')$errors[]=$error; }
            \App\Services\TenderMailService::sendMailLog($pdo,$tenderId,$requestId,$to,$subject,$body,$status,$error);
            \App\Services\TenderRepository::activity($pdo,$tenderId,$status==='sent'?'price_request.info_mail_sent':'price_request.info_mail_failed',$status==='sent'?'Info-Empfänger '.(string)$contact['name'].' über Ausschreibung informiert':'Info-Mail an '.(string)$contact['name'].' fehlgeschlagen',['request_id'=>$requestId,'contact_id'=>(int)$contact['id'],'to'=>$to,'documents'=>count($documents),'document_links_expire_at'=>date('Y-m-d H:i:s',$documentLinksExpireAt),'error'=>$error]);
        }
        return ['sent'=>$sent,'failed'=>$failed,'error'=>implode(' | ',array_values(array_unique($errors)))];
    }

    public static function sendResultMail(PDO $pdo, int $requestId, int $messageId): void {
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        $st=$pdo->prepare('SELECT r.*, t.title AS tender_title, c.name AS customer_name, wc.name AS contact_name, wc.email AS contact_email, m.message_text FROM tender_price_requests r JOIN tenders t ON t.id=r.tender_id JOIN customers c ON c.id=t.customer_id LEFT JOIN wenzel_contacts wc ON wc.id=r.assigned_contact_id LEFT JOIN tender_price_request_messages m ON m.id=:message_id WHERE r.id=:id LIMIT 1');
        $st->execute([':id'=>$requestId,':message_id'=>$messageId]); $r=$st->fetch(); if(!$r) return;
        $to=trim((string)($r['contact_email'] ?? '')); if(!filter_var($to,FILTER_VALIDATE_EMAIL)) return;
        if (!UserNotificationPreferenceService::allowsEmail($pdo,$to,'tender_result')) { return; }
        $link=\App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/tender/request?token='.rawurlencode((string)$r['access_token']));
        $subject='Antwort übernommen: '.(string)$r['tender_title'];
        $body='<div style="'.\App\Services\MailStyleService::base('1.55').'"><p>Guten Tag '.e((string)($r['contact_name'] ?: '')).',</p><p>Ihre Antwort zur Preisanfrage wurde als gewünschtes Ergebnis markiert.</p><p><strong>Ausschreibung:</strong> '.e((string)$r['tender_title']).'<br><strong>Kunde:</strong> '.e((string)$r['customer_name']).'</p><p><a href="'.e($link).'" style="display:inline-block;background:#82BC21;color:#111429;text-decoration:none;font-weight:700;padding:10px 16px;border-radius:8px">Anfrage öffnen</a></p></div>';
        [$fromEmail,$fromName,$reply]=\App\Services\MailSenderService::context(Auth::user() ?: []); $bcc=trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc',''));
        $status='failed'; $error=''; try{ if(!\App\Services\MailDeliveryService::text($to,$subject,$body,$fromEmail,$fromName,$reply,'',$bcc,true)) throw new RuntimeException('Mail konnte nicht übergeben werden.'); $status='sent'; }catch(Throwable $e){ $error=$e->getMessage(); error_log('Tender result mail failed: '.$error); }
        \App\Services\TenderMailService::sendMailLog($pdo,(int)$r['tender_id'],$requestId,$to,$subject,$body,$status,$error);
    }

    public static function mailRecipientList(array $emails): string {
        $valid = [];
        foreach ($emails as $email) {
            $email = trim((string)$email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $valid[strtolower($email)] = $email;
            }
        }
        return implode(',', array_values($valid));
    }

    public static function finalDocumentLinkValidDays(): int {
        return max(1, min(365, (int)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'tender_final_documents_link_valid_days', '14')));
    }

    public static function finalDocumentLinkExpiresAt(): int {
        return time() + \App\Services\TenderMailService::finalDocumentLinkValidDays() * 86400;
    }

    public static function finalDocumentsMailDefaults(): array {
        return [
            'subject' => 'Ergebnisdokumente zur Ausschreibung: {tender.title}',
            'body' => "{contact.salutation_formal},\n\nzur Ausschreibung {tender.title} stehen die Ergebnisdokumente auf unserer Downloadseite bereit.\n\nDownloadseite:\n{download.url}\n\nDer Link ist gültig bis {download.expires_at}.\n\nDokumente:\n{documents.list}\n\nFreundliche Grüße\n{user.name}",
        ];
    }

    public static function finalDocumentsTemplateMap(array $tender, array $user, string $downloadUrl, int $expiresAt, array $documents): array {
        $userName = (string)($user['name'] ?? $user['username'] ?? '');
        $userEmail = (string)($user['email'] ?? '');
        $userSignature = \App\Services\OfferSignatureService::effectiveUserPlain($user, \current_user_id());
        $documentNames = [];
        foreach ($documents as $doc) {
            $name = trim((string)($doc['original_name'] ?? ''));
            if ($name !== '') { $documentNames[] = '- '.$name; }
        }
        $documentsList = $documentNames ? implode("\n", $documentNames) : '- keine Ergebnisdokumente vorhanden';
        $adminUrl = \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/system/tenders/show?id='.(int)($tender['id'] ?? 0));
        $contact = [
            'salutation'=>(string)($tender['customer_contact_salutation'] ?? ''),
            'title'=>(string)($tender['customer_contact_title'] ?? ''),
            'first_name'=>(string)($tender['customer_contact_first_name'] ?? ''),
            'last_name'=>(string)($tender['customer_contact_last_name'] ?? ''),
            'email'=>(string)($tender['customer_contact_email'] ?? ''),
        ];
        $contactName = trim((string)($tender['customer_contact_name'] ?? ''));
        $contactEmail = (string)(($tender['customer_contact_email'] ?? '') ?: ($tender['customer_email'] ?? ''));
        $contactSalutation = \App\Services\CustomerContactNameService::formalSalutation($contact);
        $deadline = trim((string)($tender['submission_deadline'] ?? ''));
        $deadlineTimestamp = $deadline !== '' && $deadline !== '0000-00-00 00:00:00' ? strtotime($deadline) : false;
        $deadlineLabel = $deadlineTimestamp !== false ? date('d.m.Y H:i', $deadlineTimestamp) : '';
        return [
            '{tender.id}' => (string)(int)($tender['id'] ?? 0),
            '{{tender.id}}' => (string)(int)($tender['id'] ?? 0),
            '{tender.title}' => (string)($tender['title'] ?? ''),
            '{{tender.title}}' => (string)($tender['title'] ?? ''),
            '{tender.name}' => (string)($tender['title'] ?? ''),
            '{{tender.name}}' => (string)($tender['title'] ?? ''),
            '{tender.status}' => \App\Services\TenderCatalogService::statusLabel((string)($tender['status_code'] ?? '')),
            '{{tender.status}}' => \App\Services\TenderCatalogService::statusLabel((string)($tender['status_code'] ?? '')),
            '{tender.deadline}' => $deadlineLabel,
            '{{tender.deadline}}' => $deadlineLabel,
            '{tender.admin_url}' => $adminUrl,
            '{{tender.admin_url}}' => $adminUrl,
            '{customer.name}' => (string)($tender['customer_name'] ?? ''),
            '{{customer.name}}' => (string)($tender['customer_name'] ?? ''),
            '{customer.number}' => (string)($tender['main_customer_number'] ?? ''),
            '{{customer.number}}' => (string)($tender['main_customer_number'] ?? ''),
            '{customer.email}' => $contactEmail,
            '{{customer.email}}' => $contactEmail,
            '{customer.contact_name}' => $contactName,
            '{{customer.contact_name}}' => $contactName,
            '{customer.salutation}' => $contactSalutation,
            '{{customer.salutation}}' => $contactSalutation,
            '{customer.salutation_formal}' => $contactSalutation,
            '{{customer.salutation_formal}}' => $contactSalutation,
            '{contact.salutation_formal}' => $contactSalutation,
            '{{contact.salutation_formal}}' => $contactSalutation,
            '{contact.salutation}' => (string)$contact['salutation'],
            '{{contact.salutation}}' => (string)$contact['salutation'],
            '{contact.title}' => (string)$contact['title'],
            '{{contact.title}}' => (string)$contact['title'],
            '{contact.first_name}' => (string)$contact['first_name'],
            '{{contact.first_name}}' => (string)$contact['first_name'],
            '{contact.last_name}' => (string)$contact['last_name'],
            '{{contact.last_name}}' => (string)$contact['last_name'],
            '{contact.name}' => $contactName,
            '{{contact.name}}' => $contactName,
            '{contact.email}' => $contactEmail,
            '{{contact.email}}' => $contactEmail,
            '{download.url}' => $downloadUrl,
            '{{download.url}}' => $downloadUrl,
            '{download.expires_at}' => date('d.m.Y H:i', $expiresAt),
            '{{download.expires_at}}' => date('d.m.Y H:i', $expiresAt),
            '{documents.count}' => (string)count($documents),
            '{{documents.count}}' => (string)count($documents),
            '{documents.list}' => $documentsList,
            '{{documents.list}}' => $documentsList,
            '{user.name}' => $userName,
            '{{user.name}}' => $userName,
            ...UserPhoneVariableService::forUser(\App\Core\Database::optionalPdo(), $user),
            '{user.email}' => $userEmail,
            '{{user.email}}' => $userEmail,
            '{user.signature}' => $userSignature,
            '{{user.signature}}' => $userSignature,
        ] + MailCompanyVariableService::values(\App\Core\Database::optionalPdo(), $tender);
    }

    public static function finalDocumentsTemplateText(string $template, array $tender, array $user, string $downloadUrl, int $expiresAt, array $documents): string {
        return MailEditorService::plainWithMap($template, self::finalDocumentsTemplateMap($tender, $user, $downloadUrl, $expiresAt, $documents), true);
    }

    public static function finalDocumentsTemplateHtml(string $template, array $tender, array $user, string $downloadUrl, int $expiresAt, array $documents): string {
        $isEditorJson = function_exists('editorjs_is_json') && editorjs_is_json($template);
        $template = \App\Services\MailEditorService::signatureLinebreaks($template, $isEditorJson ? '<br>' : "\n");
        $template = \App\Services\MailEditorService::applyMap($template, \App\Services\TenderMailService::finalDocumentsTemplateMap($tender, $user, $downloadUrl, $expiresAt, $documents));
        $html = '<div style="'.\App\Services\MailStyleService::base().'">'.\App\Services\MailEditorService::html($template).'</div>';
        return \App\Services\MailSignatureService::apply($html, [], $user);
    }

    public static function sendForApproval(PDO $pdo, int $tenderId, ?array $selectedEmails = null): array {
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        $t = \App\Services\TenderRepository::full($pdo, $tenderId);
        $defaultEmails = [
            $t['processor_email'] ?? '',
            $t['sales_email'] ?? '',
            $t['owner_email'] ?? '',
        ];
        $to = \App\Services\TenderMailService::mailRecipientList($selectedEmails === null ? $defaultEmails : $selectedEmails);
        if ($to !== '') {
            $to=UserNotificationPreferenceService::filterEmails($pdo,$to,'tender_approval');
            if ($to==='') { return ['ok'=>true,'skipped'=>true,'error'=>'']; }
        }
        $subject = 'Ausschreibung zur Freigabe: ' . (string)$t['title'];
        $link = \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/system/tenders/show?id=' . $tenderId);
        $body = '<div style="'.\App\Services\MailStyleService::base('1.55').'"><p>Guten Tag,</p><p>die Ausschreibung <strong>'.e((string)$t['title']).'</strong> wurde zur Freigabe gesendet.</p><p><strong>Kunde:</strong> '.e((string)$t['customer_name']).'<br><strong>Status:</strong> '.e(\App\Services\TenderCatalogService::statusLabel('approval')).(!empty($t['submission_deadline'])?'<br><strong>Abgabefrist:</strong> '.e(date('d.m.Y H:i', strtotime((string)$t['submission_deadline']))):'').'</p><p><a href="'.e($link).'" style="display:inline-block;background:#82BC21;color:#111429;text-decoration:none;font-weight:700;padding:10px 16px;border-radius:8px">Ausschreibung öffnen</a></p></div>';
        if ($to === '') {
            \App\Services\TenderMailService::sendMailLog($pdo, $tenderId, null, '', $subject, $body, 'failed', 'Keine gültigen internen Empfänger für die Freigabe hinterlegt.');
            \App\Services\TenderRepository::activity($pdo, $tenderId, 'tender.approval_failed', 'Freigabe konnte nicht gesendet werden: kein Empfänger');
            return ['sent'=>0, 'failed'=>1, 'reason'=>'no_recipients'];
        }
        [$fromEmail,$fromName,$reply] = \App\Services\MailSenderService::context(Auth::user() ?: []);
        $bcc = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc',''));
        $status = 'failed';
        $error = '';
        try {
            if (!\App\Services\MailDeliveryService::text($to, $subject, $body, $fromEmail, $fromName, $reply, '', $bcc, true)) {
                throw new RuntimeException('Mail konnte nicht übergeben werden.');
            }
            $status = 'sent';
        } catch (Throwable $e) {
            $error = $e->getMessage();
            error_log('Tender approval mail failed: '.$error);
        }
        if ($status === 'sent') {
            $pdo->prepare('UPDATE tenders SET status_code="approval", updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute([':uid'=>current_user_id() ?: null, ':id'=>$tenderId]);
        }
        \App\Services\TenderMailService::sendMailLog($pdo, $tenderId, null, $to, $subject, $body, $status, $error);
        \App\Services\TenderRepository::activity($pdo, $tenderId, $status === 'sent' ? 'tender.approval_sent' : 'tender.approval_failed', $status === 'sent' ? 'Ausschreibung zur Freigabe gesendet' : 'Freigabemail konnte nicht gesendet werden', ['to'=>$to, 'error'=>$error]);
        return ['sent'=>$status === 'sent' ? 1 : 0, 'failed'=>$status === 'sent' ? 0 : 1, 'reason'=>$error];
    }

    public static function customerMailRecipients(PDO $pdo, array $tender): array {
        $recipients = [];
        $add = static function (string $email, string $label, string $source, bool $default = false) use (&$recipients): void {
            $email = trim($email);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { return; }
            $key = strtolower($email);
            $recipients[$key] = [
                'email' => $email,
                'label' => trim($label) !== '' ? trim($label) : $email,
                'source' => $source,
                'default' => !empty($recipients[$key]['default']) || $default,
            ];
        };
        $add((string)($tender['customer_contact_email'] ?? ''), PersonNameService::listLabel(['name'=>$tender['customer_contact_name'] ?? 'Kundenkontakt']), 'gewählter Ansprechpartner', true);
        $add((string)($tender['customer_email'] ?? ''), (string)($tender['customer_name'] ?? 'Kunde'), 'Kundenstamm', empty($tender['customer_contact_email']));
        try {
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo,'customer_contacts')) {
                $cols=\App\Core\DatabaseSchema::cachedColumns($pdo,'customer_contacts');
                $first=isset($cols['first_name'])?'first_name':'NULL';
                $last=isset($cols['last_name'])?'last_name':'NULL';
                $email=isset($cols['email'])?'email':'NULL';
                $pos=isset($cols['position'])?'position':'NULL';
                $where=isset($cols['status'])?' AND status<>"archived"':'';
                $st=$pdo->prepare('SELECT id,TRIM(CONCAT_WS(" ",'.$first.','.$last.')) AS name,'.$email.' AS email,'.$pos.' AS position FROM customer_contacts WHERE customer_id=:customer_id'.$where.' ORDER BY '.(isset($cols['last_name'])?'last_name, ':'').'id');
                $st->execute([':customer_id'=>(int)($tender['customer_id'] ?? 0)]);
                foreach($st->fetchAll() ?: [] as $contact){
                    $label = PersonNameService::listLabel($contact);
                    if (!empty($contact['position'])) { $label .= ($label!==''?' · ':'').(string)$contact['position']; }
                    $add((string)($contact['email'] ?? ''), $label, 'Kundenansprechpartner', (int)($contact['id'] ?? 0)===(int)($tender['customer_contact_id'] ?? 0));
                }
            }
        } catch (Throwable $e) { error_log('Tender final documents customer recipients failed: '.$e->getMessage()); }
        uasort($recipients, static fn($a,$b) => PersonNameService::compareLabels((string)$a['label'], (string)$b['label']));
        return array_values($recipients);
    }

    public static function finalDocumentsInternalRecipients(PDO $pdo, array $tender): array {
        $items = \App\Services\TenderMailService::approvalRecipients($pdo, $tender);
        foreach ($items as &$item) {
            $mail = strtolower(trim((string)($item['email'] ?? '')));
            $item['default'] = in_array($mail, array_filter(array_map(static fn($v)=>strtolower(trim((string)$v)), [$tender['processor_email'] ?? '', $tender['sales_email'] ?? '', $tender['owner_email'] ?? ''])), true);
        }
        unset($item);
        return $items;
    }

    public static function sendFinalDocumentsToCustomer(PDO $pdo, int $tenderId, ?array $toEmails = null, ?array $ccEmails = null, ?string $subjectOverride = null, ?string $bodyOverride = null): array {
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
        $t = \App\Services\TenderRepository::full($pdo, $tenderId);
        $defaultTo = trim((string)($t['customer_contact_email'] ?? ''));
        if (!filter_var($defaultTo, FILTER_VALIDATE_EMAIL)) { $defaultTo = trim((string)($t['customer_email'] ?? '')); }
        $to = \App\Services\TenderMailService::mailRecipientList($toEmails === null ? [$defaultTo] : $toEmails);
        $cc = \App\Services\TenderMailService::mailRecipientList($ccEmails ?? []);
        $documents = \App\Services\TenderDocumentService::finalDocuments($pdo, $tenderId);
        $expiresAt = \App\Services\TenderMailService::finalDocumentLinkExpiresAt();
        $downloadPageLink = \App\Services\TenderPublicService::publicFinalDocumentsPageLink($tenderId, $expiresAt);
        $defaults = \App\Services\TenderMailService::finalDocumentsMailDefaults();
        $user = Auth::user() ?: [];
        $subjectTemplate = trim((string)($subjectOverride ?? \App\Services\SettingsReader::offer($pdo, 'tender_final_documents_mail_subject', $defaults['subject'], TenantMailTemplateStore::forRecord($pdo, $t))));
        if ($subjectTemplate === '') { $subjectTemplate = $defaults['subject']; }
        $bodyTemplate = (string)($bodyOverride ?? \App\Services\SettingsReader::offer($pdo, 'tender_final_documents_mail_body', $defaults['body'], TenantMailTemplateStore::forRecord($pdo, $t)));
        if (trim($bodyTemplate) === '') { $bodyTemplate = $defaults['body']; }
        $subject = \App\Services\TenderMailService::finalDocumentsTemplateText($subjectTemplate, $t, $user, $downloadPageLink, $expiresAt, $documents);
        $body = \App\Services\MailBadgeService::withBadge(\App\Services\TenderMailService::finalDocumentsTemplateHtml($bodyTemplate, $t, $user, $downloadPageLink, $expiresAt, $documents), \App\Services\MailBadgeService::value('tender_final_documents_mail_eyebrow', '', TenantMailTemplateStore::forRecord($pdo, $t), $pdo));
        $body = MailFooterService::attach($body, 'tender_final_documents_mail', TenantMailTemplateStore::forRecord($pdo, $t), $pdo);
        if ($to === '') {
            \App\Services\TenderMailService::sendMailLog($pdo, $tenderId, null, $to, $subject, $body, 'failed', 'Keine gültige Kunden-E-Mail hinterlegt.');
            return ['sent'=>0, 'failed'=>1, 'documents'=>count($documents), 'reason'=>'no_customer_email'];
        }
        if (!$documents) {
            \App\Services\TenderMailService::sendMailLog($pdo, $tenderId, null, $to, $subject, $body, 'failed', 'Keine Ergebnisdokumente vorhanden.');
            return ['sent'=>0, 'failed'=>1, 'documents'=>0, 'reason'=>'no_documents'];
        }
        [$fromEmail,$fromName,$reply] = \App\Services\MailSenderService::context(Auth::user() ?: []);
        $bcc = trim((string)\App\Services\SettingsReader::offer($pdo, 'offer_mail_archive_bcc',''));
        $status = 'failed';
        $error = '';
        try {
            if (!\App\Services\MailDeliveryService::text($to, $subject, $body, $fromEmail, $fromName, $reply, $cc, $bcc, true)) {
                throw new RuntimeException('Mail konnte nicht übergeben werden.');
            }
            $status = 'sent';
        } catch (Throwable $e) {
            $error = $e->getMessage();
            error_log('Tender final documents customer mail failed: '.$error);
        }
        if ($status === 'sent') {
            $pdo->prepare('UPDATE tenders SET status_code="submitted", updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute([':uid'=>current_user_id() ?: null, ':id'=>$tenderId]);
        }
        \App\Services\TenderMailService::sendMailLog($pdo, $tenderId, null, $to, $subject, $body, $status, $error);
        \App\Services\TenderRepository::activity($pdo, $tenderId, $status === 'sent' ? 'tender.final_documents_sent' : 'tender.final_documents_failed', $status === 'sent' ? 'Downloadlinks für Ergebnisdokumente an Kunden gesendet' : 'Downloadlinks für Ergebnisdokumente konnten nicht gesendet werden', ['to'=>$to, 'cc'=>$cc, 'documents'=>count($documents), 'error'=>$error]);
        return ['sent'=>$status === 'sent' ? 1 : 0, 'failed'=>$status === 'sent' ? 0 : 1, 'documents'=>count($documents), 'reason'=>$error];
    }

    public static function approvalRecipients(PDO $pdo, array $tender): array {
        [, , $wcs, $users] = \App\Services\TenderRepository::formSelects($pdo);
        $defaults = [];
        foreach ([$tender['processor_email'] ?? '', $tender['sales_email'] ?? '', $tender['owner_email'] ?? ''] as $mail) {
            $mail = strtolower(trim((string)$mail));
            if ($mail !== '') { $defaults[$mail] = true; }
        }
        $recipients = [];
        foreach ($wcs as $wc) {
            $mail = trim((string)($wc['email'] ?? ''));
            if ($mail === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL)) { continue; }
            $key = strtolower($mail);
            $recipients[$key] = [
                'email' => $mail,
                'label' => trim(PersonNameService::listLabel($wc) . (((string)($wc['role_title'] ?? '')) !== '' ? ' · ' . (string)$wc['role_title'] : '')),
                'source' => 'Interner Ansprechpartner',
                'default' => isset($defaults[$key]),
            ];
        }
        foreach ($users as $userRow) {
            $mail = trim((string)($userRow['email'] ?? ''));
            if ($mail === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL)) { continue; }
            $key = strtolower($mail);
            if (!isset($recipients[$key])) {
                $recipients[$key] = [
                    'email' => $mail,
                    'label' => PersonNameService::listLabel($userRow),
                    'source' => 'Benutzer',
                    'default' => isset($defaults[$key]),
                ];
            } elseif (isset($defaults[$key])) {
                $recipients[$key]['default'] = true;
            }
        }
        uasort($recipients, static fn($a, $b) => PersonNameService::compareLabels((string)$a['label'], (string)$b['label']));
        return array_values($recipients);
    }
}
