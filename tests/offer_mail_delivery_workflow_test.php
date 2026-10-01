<?php
declare(strict_types=1);
namespace App\Services {
    // The template data resolver has its own tests; delivery uses the real template renderer and transports.
    final class OfferMailTemplateDataService {
        public static function values(array $offer,array $user): array { return ['{offer.number}'=>(string)($offer['offer_number']??''),'{customer.name}'=>(string)($offer['customer_name']??''),'{user.name}'=>(string)($user['name']??'')]; }
    }
}
namespace {
require __DIR__.'/support/offer_communication_bootstrap.php';
use App\Services\{OfferMailSendService, OfferMailConsequenceService, OfferMailRequestService, MailMessage};
$pdo=communicationFixture();
communicationSetting($pdo,'offer_mail_signature_enabled','0');communicationSetting($pdo,'offer_mail_user_copy_enabled','0');communicationSetting($pdo,'system_mail_template_logo_url','https://example.test/logo.png');
$pdo->exec("UPDATE offers SET status='approved',approval_status='approved' WHERE id=21");
$user=['id'=>7,'name'=>'Jörg Müller','email'=>'joerg@example.test'];$offer=communicationOffer($pdo);
$input=['to_email'=>'kunde@example.test','cc_email'=>'cc@example.test','bcc_email'=>'bcc@example.test','subject'=>'Angebot Österreich','body'=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Grüße {customer.name}']]]],JSON_UNESCAPED_UNICODE)];
$transport=new RecordingOfferTransport();$attachments=[];$followups=[];
$attachment=static function(PDO $db,?int $actor,int $id)use(&$attachments):array {$attachments[]=[$db,$actor,$id];return [[], 'Angebot-Ä.pdf', '%PDF-1.7 controlled'];};
$sender=static fn(PDO $db,int $actor,int $mailbox,array $user):array=>['angebote@example.test','Wenzel','antwort@example.test',['id'=>5,'connection_id'=>3]];
$afterSend=static function(PDO $db,int $id,array $user,array $offer,MailMessage $message,string $mode)use(&$followups):array {
    mailSame('sent',(string)$db->query('SELECT status FROM offer_mail_log ORDER BY id DESC LIMIT 1')->fetchColumn(),'Primary delivery logged before consequences');
    $followups[]=[$id,$mode,$message->to];return ['archive_error'=>'Archiv nicht verfügbar','errors'=>[],'sales_notice'=>['assigned'=>1,'sent'=>0,'failed'=>1,'already_informed'=>0,'missing_email'=>0]];
};
$service=new OfferMailSendService($transport,$attachment,static fn(int $id):string=>'https://example.test/portal/'.$id,$sender,$afterSend);
$result=$service->send($pdo,21,$user,$offer,'pdf','','archive@example.test',$input);
mailSame('sent',$result['status'],'Primary PDF accepted');mailSame('Archiv nicht verfügbar',$result['archive_error'],'Archive failure reported separately');
mailSame(1,count($transport->messages),'Archive/notification failure does not retry primary mail');
$message=$transport->messages[0];mailSame('pdf',$message->format,'PDF attachment format');mailSame('%PDF-1.7 controlled',$message->attachments[0]['content'],'Exact PDF bytes delivered');
mailCheck(str_contains($message->body,'Müller &amp; Söhne')&&!str_contains($message->body,'"blocks"'),'Editor.js placeholders and umlauts rendered');
mailCheck(in_array('archive@example.test',$message->recipients(),true),'Archive BCC included');mailSame(7,$attachments[0][1],'Explicit actor passed to PDF factory');
$log=$pdo->query('SELECT * FROM offer_mail_log ORDER BY id DESC LIMIT 1')->fetch();mailSame(7,$log['sent_by'],'Explicit actor in log');mailSame(5,$log['sender_mailbox_id'],'Selected mailbox recorded');
$count=count($attachments);$calls=count($followups);
$result=$service->send($pdo,21,$user,$offer,'internal','','',$input);
mailSame('sent',$result['status'],'Internal review accepted');mailSame($calls,count($followups),'Internal review has no customer delivery consequences');
$result=$service->send($pdo,21,$user,$offer,'link','','',$input);
mailSame('sent',$result['status'],'Link mail accepted');mailSame('text',end($transport->messages)->format,'Link delivery has no PDF attachment');mailSame($count+1,count($attachments),'Link primary delivery does not render PDF');
$count=count($transport->messages);$calls=count($followups);
$result=$service->send($pdo,21,$user,['status'=>'draft'],'pdf','','',$input);
mailSame('failed',$result['status'],'Service enforces customer approval');mailSame($count,count($transport->messages),'Unapproved offer reaches no transport');
$transport->responses=[false];$result=$service->send($pdo,21,$user,$offer,'pdf','','',$input);
mailSame('failed',$result['status'],'Transport rejection recorded');mailSame($calls,count($followups),'Failed primary delivery has no follow-ups');
communicationSetting($pdo,'offer_mail_user_copy_enabled','1');$transport->responses=[true,new RuntimeException('Kopie fehlgeschlagen')];$count=count($transport->messages);
$result=$service->send($pdo,21,$user,$offer,'internal','','',$input);
mailSame('sent',$result['status'],'Copy failure preserves primary success');mailSame($count+2,count($transport->messages),'Exactly one primary and one copy attempt');
$logs=$pdo->query('SELECT * FROM offer_mail_log ORDER BY id DESC LIMIT 2')->fetchAll();mailSame('failed',$logs[0]['status'],'Copy failure has its own log');mailSame('joerg@example.test',$logs[0]['to_email'],'Copy addressed to actor');mailSame('sent',$logs[1]['status'],'Primary log remains successful');
// Consequences still archive the sent bytes if lead integration fails.
$archive=[];$consequences=new OfferMailConsequenceService(static function():void {},static function():void {throw new RuntimeException('Lead unavailable');},$attachment,static function(PDO $db,int $id,string $event,?int $actor,string $pdf,string $filename)use(&$archive):void {$archive=[$id,$event,$actor,$pdf,$filename];});
$result=$consequences->apply($pdo,21,$user,$offer,new MailMessage('kunde@example.test','Betreff','Grüße','angebote@example.test','Wenzel','antwort@example.test','','',true,[['name'=>'exakt.pdf','content'=>'%PDF-exact']], 'pdf'),'pdf',null,$transport);
mailSame('%PDF-exact',$archive[3],'Archive uses exact sent PDF after lead failure');mailSame(['Lead unavailable'],$result['errors'],'Follow-up error retained');
communicationSetting($pdo,'offer_mail_user_copy_enabled','0');
$pdo->exec("CREATE TRIGGER fail_mail_log BEFORE INSERT ON offer_mail_log BEGIN SELECT RAISE(ABORT,'log unavailable'); END");
$count=count($transport->messages);$result=$service->send($pdo,21,$user,$offer,'internal','','',$input);
mailSame('sent',$result['status'],'Log failure cannot undo accepted delivery');
mailCheck(str_contains($result['log_error'],'log unavailable'),'Log failure exposed to HTTP controller');
mailSame($count+1,count($transport->messages),'Log failure never retries customer delivery');
foreach ($transport->messages as $sentMessage) {
    mailCheck(!str_contains($sentMessage->body, 'background:#eef2f6;'), 'PDF, link, internal and copy deliveries have no gray outer background');
}
$pdo->exec('DROP TRIGGER fail_mail_log');
$pdo->exec("ALTER TABLE users ADD status TEXT DEFAULT 'active'");
$pdo->exec('ALTER TABLE users ADD offer_approval_required INTEGER');
$pdo->exec('CREATE TABLE roles(id INTEGER PRIMARY KEY,offer_approval_required INTEGER)');
$pdo->exec('CREATE TABLE workflow_approval_policy_audit(id INTEGER PRIMARY KEY)');
$pdo->exec('UPDATE users SET offer_approval_required=0 WHERE id=7');
$pdo->exec("UPDATE offers SET status='draft',approval_status='not_requested' WHERE id=21");
$draft=communicationOffer($pdo);
$revokingAttachment=static function(PDO $db,?int $actor,int $id)use($attachment):array {
    $pdf=$attachment($db,$actor,$id);
    $db->exec('UPDATE users SET offer_approval_required=1 WHERE id=7');
    return $pdf;
};
$guarded=new OfferMailSendService($transport,$revokingAttachment,null,$sender,$afterSend);
$count=count($transport->messages);
$result=$guarded->send($pdo,21,$user,$draft,'pdf','','',$input);
mailSame('failed',$result['status'],'Exemption revoked during rendering blocks delivery');
mailSame('Freigaberegel oder Angebotsstatus wurde geändert. Bitte neu laden.',$result['error'],'Live policy recheck rejects changed exemption');
mailSame($count,count($transport->messages),'Revoked exemption never reaches transport');
$pdo->exec('UPDATE users SET offer_approval_required=0 WHERE id=7');
$result=$service->send($pdo,21,$user,$draft,'pdf','','',$input);
mailSame('sent',$result['status'],'Unchanged exemption allows customer delivery');
mailSame($count+1,count($transport->messages),'Exempt draft sent exactly once');
echo "offer mail delivery workflow test passed\n";
}
