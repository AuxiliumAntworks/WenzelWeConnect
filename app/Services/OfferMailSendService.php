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
            $bcc=wenzel_mail_csv_merge($manualBcc, $archiveBcc);$fromEmail='';$fromName='';$m365Sender=null;$pdfArchiveError='';$salesNotice=['assigned'=>0,'sent'=>0,'failed'=>0,'already_informed'=>0,'missing_email'=>0];
            try{
                [$fromEmail,$fromName,$senderReplyDefault,$m365Sender]=wenzel_m365_sender_context($pdo,(int)current_user_id(),(int)($_POST['sender_mailbox_id']??0),$user);
                if ($replyTo === '') { $replyTo = $senderReplyDefault; }
                if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Empfängeradresse fehlt oder ist ungültig.'); }
                if ($subject === '') { throw new RuntimeException('Betreff fehlt.'); }
                if ($mailMode === 'pdf' || $mailMode === 'internal') {
                    [$offerFull,$filename,$pdf]=\App\Services\OfferPdfAttachmentService::create(\App\Core\Database::pdo(), \current_user_id(), $id);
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
                            [$archiveOffer,$archiveFilename,$pdf]=\App\Services\OfferPdfAttachmentService::create(\App\Core\Database::pdo(), \current_user_id(), $id);
                            if ($filename === '') { $filename=$archiveFilename; }
                        }
                        \App\Services\OfferPdfArchiveService::snapshot($pdo, $id, 'sent', \current_user_id(), $pdf, $filename);
                    } catch (Throwable $archiveException) {
                        $pdfArchiveError=$archiveException->getMessage();
                        error_log('Offer sent PDF archive failed: '.$pdfArchiveError);
                    }
                    $salesNotice=$this->notifyAssignedSales($pdo,$id,$offer,$user,$to,$cc,$bcc,$subject,$fromEmail,$fromName,$replyTo,$m365Sender);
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
            $salesNoticeQuery='';
            if($status==='sent'&&$mailMode!=='internal'){
                $salesNoticeQuery='&sales_notice_sent='.(int)$salesNotice['sent'].'&sales_notice_failed='.(int)$salesNotice['failed'].'&sales_notice_already_informed='.(int)$salesNotice['already_informed'];
                if((int)$salesNotice['assigned']===0||(int)$salesNotice['missing_email']>0){$salesNoticeQuery.='&sales_notice_missing=1';}
            }
            redirect('/admin/offers/show?id='.$id.($status==='sent'?'&mail_sent=1':'&mail_error=1').($status==='sent'&&$mailMode!=='internal'?($pdfArchiveError!==''?'&pdf_archive_error=1':'&pdf_archived=1'):'').$salesNoticeQuery);
    }

    /** @param array<string,mixed> $offer @param array<string,mixed> $user @param array<string,mixed>|null $m365Sender
     *  @return array{assigned:int,sent:int,failed:int,already_informed:int,missing_email:int}
     */
    private function notifyAssignedSales(PDO $pdo,int $offerId,array $offer,array $user,string $customerTo,string $customerCc,string $customerBcc,string $customerSubject,string $fromEmail,string $fromName,string $replyTo,?array $m365Sender): array
    {
        $result=['assigned'=>0,'sent'=>0,'failed'=>0,'already_informed'=>0,'missing_email'=>0];
        try{
            if(!db_table_exists($pdo,'offer_contact_assignments')||!db_table_exists($pdo,'wenzel_contacts')){return $result;}
            $stmt=$pdo->prepare('SELECT DISTINCT wc.id,wc.name,wc.email
                FROM offer_contact_assignments oca
                JOIN wenzel_contacts wc ON wc.id=oca.contact_id
                WHERE oca.offer_id=:offer_id AND oca.assignment_role="sales" AND wc.is_active=1
                ORDER BY wc.sort_order,wc.name');
            $stmt->execute([':offer_id'=>$offerId]);
            $salesRows=$stmt->fetchAll()?:[];
            $result['assigned']=count($salesRows);

            $alreadyInformed=[];
            foreach(preg_split('/[,;]+/',$customerTo.','.$customerCc.','.$customerBcc)?:[] as $email){
                $email=trim($email);
                if($email!==''&&filter_var($email,FILTER_VALIDATE_EMAIL)){$alreadyInformed[strtolower($email)]=true;}
            }

            $seen=[];
            foreach($salesRows as $sales){
                $salesEmail=trim((string)($sales['email']??''));
                if($salesEmail===''||!filter_var($salesEmail,FILTER_VALIDATE_EMAIL)){$result['missing_email']++;continue;}
                $emailKey=strtolower($salesEmail);
                if(isset($seen[$emailKey])){continue;}
                $seen[$emailKey]=true;
                if(isset($alreadyInformed[$emailKey])){$result['already_informed']++;continue;}

                $salesName=trim((string)($sales['name']??''));
                $legacySubjectTemplate='Angebot versendet: {offer.number} · {customer.name}';
                $defaultSubjectTemplate='Angebot versendet: {offer.number} · {offer.title} · {customer.name}';
                $legacyBodyTemplate="Hallo {sales.name},\n\ndas Angebot {offer.number} wurde soeben an den Kunden versendet.\n\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect";
                $defaultBodyTemplate="Hallo {sales.name},\n\ndas Angebot {offer.number} – {offer.title} wurde soeben an den Kunden versendet.\n\nAngebotstitel: {offer.title}\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect";
                $offerTitle=trim((string)($offer['title']??''));
                $subjectTemplate=offer_setting_value('offer_sales_sent_notice_subject',$defaultSubjectTemplate);
                $bodyTemplate=offer_setting_value('offer_sales_sent_notice_body',$defaultBodyTemplate);
                if($subjectTemplate===$legacySubjectTemplate||$subjectTemplate===$defaultSubjectTemplate){
                    $subjectParts=array_values(array_filter([
                        trim((string)($offer['offer_number']??'')),
                        $offerTitle,
                        trim((string)($offer['customer_name']??'')),
                    ],static fn(string $value):bool=>$value!==''));
                    $subjectTemplate='Angebot versendet: '.implode(' · ',$subjectParts);
                }
                if($bodyTemplate===$legacyBodyTemplate||$bodyTemplate===$defaultBodyTemplate){
                    $bodyTemplate=$offerTitle!==''?$defaultBodyTemplate:$legacyBodyTemplate;
                }
                $plainMap=['{sales.name}'=>$salesName!==''?$salesName:'Außendienst','{sales.email}'=>$salesEmail,'{mail.to}'=>$customerTo,'{mail.subject}'=>$customerSubject];
                $noticeSubject=trim(strtr(wenzel_offer_mail_template($subjectTemplate,$offer,$user),$plainMap));
                $htmlMap=array_map(static fn(string $value):string=>e($value),$plainMap);
                $noticeBody=wenzel_mail_body_with_eyebrow(strtr(wenzel_offer_mail_template_html($bodyTemplate,$offer,$user),$htmlMap),wenzel_mail_template_eyebrow('offer_sales_sent_notice_eyebrow','Angebot versendet'));
                $noticeStatus='failed';$noticeError='';
                try{
                    if(!wenzel_send_mail_text($salesEmail,$noticeSubject,$noticeBody,$fromEmail,$fromName,$replyTo,'','',true,$m365Sender)){throw new RuntimeException('Außendienst-Information konnte nicht an den Mailserver übergeben werden.');}
                    $noticeStatus='sent';$result['sent']++;
                    Audit::log('offer.mail.sales_notified',current_user_id(),'offer',(string)$offerId,['to'=>$salesEmail,'customer_to'=>$customerTo]);
                }catch(Throwable $mailError){
                    $noticeError=$mailError->getMessage();$result['failed']++;
                    Audit::log('offer.mail.sales_notification_failed',current_user_id(),'offer',(string)$offerId,['to'=>$salesEmail,'error'=>$noticeError]);
                }
                try{
                    $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,sender_connection_id,sender_mailbox_id,from_email,created_at) VALUES (:offer_id,:sent_by,:to_email,"","",:reply_to,:subject,:body,NULL,:status,:error,:sender_connection_id,:sender_mailbox_id,:from_email,NOW())')->execute([
                        ':offer_id'=>$offerId,':sent_by'=>current_user_id(),':to_email'=>$salesEmail,':reply_to'=>$replyTo,':subject'=>$noticeSubject,':body'=>$noticeBody,':status'=>$noticeStatus,':error'=>$noticeError,':sender_connection_id'=>(int)($m365Sender['connection_id']??0)?:null,':sender_mailbox_id'=>(int)($m365Sender['id']??0)?:null,':from_email'=>$fromEmail?:null,
                    ]);
                }catch(Throwable $logError){error_log('Offer sales notification log failed: '.$logError->getMessage());}
            }
        }catch(Throwable $notificationError){
            $result['failed']++;
            error_log('Offer sales notification failed: '.$notificationError->getMessage());
        }
        return $result;
    }
}
