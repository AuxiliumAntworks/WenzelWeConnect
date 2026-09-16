<?php
declare(strict_types=1);
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
use App\Services\PublicOfferAssetService as Assets;
use App\Services\OfferPortalTokenService as Tokens;
use App\Services\OfferPortalNotificationService as Notices;
$pdo=domainFixture();
$pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/329_lead_notification_queue.sql'));
$pdo->exec('ALTER TABLE customers ADD COLUMN default_sales_contact_id INTEGER');
$pdo->exec('CREATE TABLE wenzel_contact_departments (id INTEGER PRIMARY KEY,name TEXT)');
$pdo->exec('ALTER TABLE wenzel_contacts ADD COLUMN photo_path TEXT');
$pdo->exec('ALTER TABLE offer_contact_assignments ADD COLUMN show_on_pdf INTEGER DEFAULT 1');
$pdo->exec('ALTER TABLE offer_contact_assignments ADD COLUMN show_on_offer INTEGER DEFAULT 1');
$pdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role) VALUES (21,11,'processor'),(21,12,'dispatcher')");
$token=Tokens::token($pdo,21);
$root=sys_get_temp_dir().'/weconnect-portal-photo-'.bin2hex(random_bytes(8));mkdir($root.'/storage/contacts',0700,true);file_put_contents($root.'/storage/contacts/photo.png','controlled-photo');
try {
    $pdo->exec("UPDATE wenzel_contacts SET photo_path='storage/contacts/photo.png' WHERE id=11");
    mailSame('image/png',Assets::photo($pdo,$token,11,$root)['mime'],'Assigned visible photo available');
    mailSame(null,Assets::photo($pdo,$token,12,$root),'Dispatcher photo not publicly exposed');
    mailSame(null,Assets::photo($pdo,'invalid',11,$root),'Invalid capability cannot access photo');
    $pdo->exec('UPDATE offer_contact_assignments SET show_on_pdf=0 WHERE offer_id=21');
    mailSame(null,Assets::photo($pdo,$token,11,$root),'Hidden contact photo excluded');
    $pdo->exec('UPDATE offer_contact_assignments SET show_on_pdf=1 WHERE offer_id=21');
    file_put_contents($root.'/outside.png','private');$pdo->exec("UPDATE wenzel_contacts SET photo_path='outside.png' WHERE id=11");
    mailSame(null,Assets::photo($pdo,$token,11,$root),'Photo confined to contact storage');
    mailSame(['joerg@example.test'],Notices::recipients($pdo,21,'rejected'),'Processor and sales deduplicated');
    mailSame(['joerg@example.test','ozlem@example.test'],Notices::recipients($pdo,21,'accepted'),'Acceptance includes dispatchers');
    communicationSetting($pdo,'system_mail_template_enabled','0');
    $transport=new RecordingOfferTransport();
    Notices::notify($pdo,Tokens::find($pdo,$token),'change_requested','Größe ändern','Müller','kunde@example.test',$transport);
    mailSame(1,count($transport->messages),'Notification through controlled adapter');
    mailCheck(str_contains($transport->messages[0]->subject,'Überführung Österreich'),'Offer title in subject');
    mailCheck(str_contains($transport->messages[0]->body,'Größe ändern'),'Unicode reason in body');
    mailSame('kunde@example.test',$transport->messages[0]->replyTo,'Customer reply-to preserved');
    $transport=new RecordingOfferTransport();
    App\Services\LeadResponsibleNotificationService::notify($pdo,31,8,'Eigene Änderung',$transport);
    mailSame(0,count($transport->messages),'Responsible actor receives no self-notification');
    App\Services\LeadResponsibleNotificationService::notify($pdo,31,7,'Rückfrage Müller',$transport);
    mailSame(0,count($transport->messages),'Lead responsible change is deferred');
    App\Services\LeadNotificationQueueService::process($pdo,$transport,time()+301);
    mailSame(1,count($transport->messages),'Lead responsible receives digest');
    mailSame('ozlem@example.test',$transport->messages[0]->to,'Lead responsible recipient');
} finally {
    unlink($root.'/storage/contacts/photo.png');if(is_file($root.'/outside.png'))unlink($root.'/outside.png');rmdir($root.'/storage/contacts');rmdir($root.'/storage');rmdir($root);
}
echo "portal assets and notification service test passed\n";
