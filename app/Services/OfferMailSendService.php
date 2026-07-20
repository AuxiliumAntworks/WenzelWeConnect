<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use RuntimeException;
use Throwable;

final class OfferMailSendService
{
    /** @param array<string, mixed> $user @param array<string, mixed> $offer */
    public function send(PDO $pdo, int $id, array $user, array $offer, string $mailMode, string $replyToDefault, string $archiveBcc): never
    {
            csrf_check();
            $to=trim((string)($_POST['to_email'] ?? '')); $cc=trim((string)($_POST['cc_email'] ?? '')); $manualBcc=trim((string)($_POST['bcc_email'] ?? '')); $subject=trim((string)($_POST['subject'] ?? '')); $bodyHtml=wenzel_mail_body_with_eyebrow(wenzel_offer_mail_template_html((string)($_POST['body'] ?? ''),$offer,$user), wenzel_offer_mail_mode_eyebrow($mailMode)); $body=wenzel_offer_mail_template_plain_from_html($bodyHtml); $replyTo=trim((string)($_POST['reply_to_email'] ?? $replyToDefault)); $status='failed'; $error=''; $filename='';
            $bcc=wenzel_mail_csv_merge($manualBcc, $archiveBcc);$fromEmail='';$fromName='';$m365Sender=null;$pdfArchiveError='';
            try{
                [$fromEmail,$fromName,$senderReplyDefault,$m365Sender]=wenzel_m365_sender_context($pdo,(int)current_user_id(),(int)($_POST['sender_mailbox_id']??0),$user);
                if ($replyTo === '') { $replyTo = $senderReplyDefault; }
                if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Empfängeradresse fehlt oder ist ungültig.'); }
                if ($subject === '') { throw new RuntimeException('Betreff fehlt.'); }
                if ($mailMode === 'pdf' || $mailMode === 'internal') {
                    [$offerFull,$filename,$pdf]=wenzel_offer_pdf_binary_for_mail($id);
                    $ok=wenzel_send_mail_with_pdf($to,$subject,$bodyHtml,$fromEmail,$fromName,$replyTo,$filename,$pdf,$cc,$bcc,true,$m365Sender);
                } else {
                    $portalUrl = wenzel_offer_portal_url($id);
                    if ($portalUrl === '') { throw new RuntimeException('Kundenportal-Link konnte nicht erzeugt werden. Migration für public_access_token prüfen.'); }
                    $filename=''; $pdf='';
                    $ok=wenzel_send_mail_text($to,$subject,$bodyHtml,$fromEmail,$fromName,$replyTo,$cc,$bcc,true,$m365Sender);
                }
                if(!$ok){throw new RuntimeException('mail() konnte die Nachricht nicht übergeben.');}
                $status='sent';
                if ($mailMode !== 'internal') {
                    wenzel_mark_offer_delivered($id);
                    wenzel_lead_create_mail_for_offer($pdo, $offer, $user, $to, $subject, $mailMode);
                    try {
                        if (!isset($pdf) || !is_string($pdf) || !str_starts_with($pdf, '%PDF')) {
                            [$archiveOffer,$archiveFilename,$pdf]=wenzel_offer_pdf_binary_for_mail($id);
                            if ($filename === '') { $filename=$archiveFilename; }
                        }
                        wenzel_offer_archive_pdf_snapshot($pdo, $id, 'sent', $pdf, $filename);
                    } catch (Throwable $archiveException) {
                        $pdfArchiveError=$archiveException->getMessage();
                        error_log('Offer sent PDF archive failed: '.$pdfArchiveError);
                    }
                }
                Audit::log('offer.mail.sent', current_user_id(), 'offer', (string)$id, ['to'=>$to, 'cc'=>$cc, 'bcc'=>$bcc, 'reply_to'=>$replyTo, 'filename'=>$filename,'from'=>$fromEmail,'sender_mailbox_id'=>(int)($m365Sender['id']??0),'sender_connection_id'=>(int)($m365Sender['connection_id']??0)]);
    
                if (offer_setting_value('offer_mail_user_copy_enabled','1') === '1' && !empty($user['email']) && filter_var((string)$user['email'], FILTER_VALIDATE_EMAIL)) {
                    $copySubject = offer_setting_value('offer_mail_user_copy_subject_prefix','Kundenmail: ') . $subject;
                    $copyOk = ($mailMode === 'pdf' || $mailMode === 'internal') ? wenzel_send_mail_with_pdf((string)$user['email'], $copySubject, $bodyHtml, $fromEmail, $fromName, $replyTo, $filename, $pdf, '', '', true, $m365Sender) : wenzel_send_mail_text((string)$user['email'], $copySubject, $bodyHtml, $fromEmail, $fromName, $replyTo, '', '', true, $m365Sender);
                    $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,sender_connection_id,sender_mailbox_id,from_email,created_at) VALUES (:offer_id,:sent_by,:to_email,:cc_email,:bcc_email,:reply_to,:subject,:body,:filename,:status,:error,:sender_connection_id,:sender_mailbox_id,:from_email,NOW())')->execute([
                        ':offer_id'=>$id, ':sent_by'=>current_user_id(), ':to_email'=>(string)$user['email'], ':cc_email'=>'', ':bcc_email'=>'', ':reply_to'=>$replyTo, ':subject'=>$copySubject, ':body'=>$bodyHtml, ':filename'=>$filename, ':status'=>$copyOk?'sent':'failed', ':error'=>$copyOk?'':'User-Kopie konnte nicht übergeben werden.',':sender_connection_id'=>(int)($m365Sender['connection_id']??0)?:null,':sender_mailbox_id'=>(int)($m365Sender['id']??0)?:null,':from_email'=>$fromEmail
                    ]);
                }
            }
            catch(Throwable $e){ $error=$e->getMessage(); }
            $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,sender_connection_id,sender_mailbox_id,from_email,created_at) VALUES (:offer_id,:sent_by,:to_email,:cc_email,:bcc_email,:reply_to,:subject,:body,:filename,:status,:error,:sender_connection_id,:sender_mailbox_id,:from_email,NOW())')->execute([':offer_id'=>$id, ':sent_by'=>current_user_id(), ':to_email'=>$to, ':cc_email'=>$cc, ':bcc_email'=>$bcc, ':reply_to'=>$replyTo, ':subject'=>$subject, ':body'=>$bodyHtml, ':filename'=>$filename, ':status'=>$status, ':error'=>$error,':sender_connection_id'=>(int)($m365Sender['connection_id']??0)?:null,':sender_mailbox_id'=>(int)($m365Sender['id']??0)?:null,':from_email'=>$fromEmail??null]);
            redirect('/admin/offers/show?id='.$id.($status==='sent'?'&mail_sent=1':'&mail_error=1').($status==='sent'&&$mailMode!=='internal'?($pdfArchiveError!==''?'&pdf_archive_error=1':'&pdf_archived=1'):''));
    }
}

