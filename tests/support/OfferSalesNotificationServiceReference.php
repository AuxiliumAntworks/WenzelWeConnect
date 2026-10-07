<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;
use App\Core\DatabaseSchema;
final class OfferSalesNotificationServiceReference
{
    public function notify(PDO $pdo,int $offerId,array $offer,array $user,string $customerTo,string $customerCc,string $customerBcc,string $customerSubject,string $fromEmail,string $fromName,string $replyTo,?array $m365Sender, ?MailTransport $transport = null): array
    {
        $result=['assigned'=>0,'sent'=>0,'failed'=>0,'already_informed'=>0,'missing_email'=>0];
        try{
            if(!DatabaseSchema::tableExists($pdo,'offer_contact_assignments')||!DatabaseSchema::tableExists($pdo,'wenzel_contacts')){return $result;}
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

                if (!UserNotificationPreferenceService::allowsEmail($pdo,$salesEmail,'offer_sent',(int)$sales['id'])) { $result['disabled']=($result['disabled']??0)+1; continue; }
                $salesName=trim((string)($sales['name']??''));
                $legacySubjectTemplate='Angebot versendet: {offer.number} · {customer.name}';
                $defaultSubjectTemplate='Angebot versendet: {offer.number} · {offer.title} · {customer.name}';
                $legacyBodyTemplate="Hallo {sales.name},\n\ndas Angebot {offer.number} wurde soeben an den Kunden versendet.\n\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect";
                $defaultBodyTemplate="Hallo {sales.name},\n\ndas Angebot {offer.number} – {offer.title} wurde soeben an den Kunden versendet.\n\nAngebotstitel: {offer.title}\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect";
                $offerTitle=trim((string)($offer['title']??''));
                $subjectTemplate=OfferSettingStore::get($pdo, 'offer_sales_sent_notice_subject',$defaultSubjectTemplate, TenantMailTemplateStore::forRecord($pdo, $offer));
                $bodyTemplate=OfferSettingStore::get($pdo, 'offer_sales_sent_notice_body',$defaultBodyTemplate, TenantMailTemplateStore::forRecord($pdo, $offer));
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
                $noticeSubject=trim(strtr(\App\Services\OfferMailTemplateServiceReference::plain($subjectTemplate,$offer,$user),$plainMap));
                $htmlMap=array_map(static fn(string $value):string=>e($value),$plainMap);
                $badge = MailBadgeService::value('offer_sales_sent_notice_eyebrow', 'Neues Angebot', TenantMailTemplateStore::forRecord($pdo, $offer), $pdo);
                // Upgrade the previous standard badge, retaining deliberately customized labels.
                if ($badge === 'Angebot versendet') { $badge = 'Neues Angebot'; }
                $noticeBody = MailBadgeService::withBadge(strtr(OfferMailTemplateServiceReference::html($bodyTemplate,$offer,$user),$htmlMap), $badge);
                $noticeBody = MailFooterService::attach($noticeBody, 'offer_sales_sent_notice', TenantMailTemplateStore::forRecord($pdo,$offer), $pdo);
                [$noticeBody] = SystemMailTemplateService::prepare($noticeSubject, $noticeBody, true, [
                    'customer' => trim((string)($offer['customer_name'] ?? '')) ?: 'Kunde',
                    'title' => $offerTitle,
                ]);
                $noticeStatus='failed';$noticeError='';
                try{
                    if(!\App\Services\MailDeliveryService::text($salesEmail,$noticeSubject,$noticeBody,$fromEmail,$fromName,$replyTo,'','',true,$m365Sender,$transport)){throw new RuntimeException('Außendienst-Information konnte nicht an den Mailserver übergeben werden.');}
                    $noticeStatus='sent';$result['sent']++;
                    Audit::log('offer.mail.sales_notified',((int)($user['id'] ?? 0) ?: null),'offer',(string)$offerId,['to'=>$salesEmail,'customer_to'=>$customerTo]);
                }catch(Throwable $mailError){
                    $noticeError=$mailError->getMessage();$result['failed']++;
                    Audit::log('offer.mail.sales_notification_failed',((int)($user['id'] ?? 0) ?: null),'offer',(string)$offerId,['to'=>$salesEmail,'error'=>$noticeError]);
                }
                try{
                    $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,sender_connection_id,sender_mailbox_id,from_email,created_at) VALUES (:offer_id,:sent_by,:to_email,"","",:reply_to,:subject,:body,NULL,:status,:error,:sender_connection_id,:sender_mailbox_id,:from_email,NOW())')->execute([
                        ':offer_id'=>$offerId,':sent_by'=>((int)($user['id'] ?? 0) ?: null),':to_email'=>$salesEmail,':reply_to'=>$replyTo,':subject'=>$noticeSubject,':body'=>$noticeBody,':status'=>$noticeStatus,':error'=>$noticeError,':sender_connection_id'=>(int)($m365Sender['connection_id']??0)?:null,':sender_mailbox_id'=>(int)($m365Sender['id']??0)?:null,':from_email'=>$fromEmail?:null,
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
