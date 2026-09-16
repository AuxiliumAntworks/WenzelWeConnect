<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\{LeadResponsibleNotificationService as Notifications,LeadNotificationQueueService as Queue,LeadCalendarSyncService as Sync,LeadAttendeeService as Attendees,GraphClient};
$pdo=packageFixture();packageCalendarConnection($pdo);
$pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/329_lead_notification_queue.sql'));
$pdo->exec('ALTER TABLE customers ADD COLUMN default_sales_contact_id INTEGER');
$pdo->exec('CREATE TABLE wenzel_contact_departments (id INTEGER PRIMARY KEY,name TEXT)');
$pdo->exec('UPDATE customers SET default_sales_contact_id=11 WHERE id=1');
$pdo->exec("INSERT INTO customer_contacts (id,customer_id,first_name,last_name,email) VALUES (41,1,'Kunde','Kontakt','kontakt@kunde.example.test')");
$pdo->exec("UPDATE leads SET customer_contact_id=41,start_at='2026-09-16 10:00:00',end_at='2026-09-16 11:00:00' WHERE id=31");
Attendees::save(7,$pdo,31,['attendee_contact_ids'=>[41],'external_attendees'=>'gast@kunde.example.test']);
$transport=new RecordingOfferTransport();
Notifications::notify($pdo,31,7,'Interne Notiz geändert',$transport);
$emails=$pdo->query('SELECT recipient_email FROM lead_notification_queue ORDER BY recipient_email')->fetchAll(PDO::FETCH_COLUMN);
mailSame(['joerg@example.test','ozlem@example.test'],$emails,'Lead queue includes only internal responsible and sales users, never company/contact/attendee addresses.');
mailSame(2,Queue::process($pdo,$transport,time()+301)['sent'],'Both internal recipients receive the summary.');
foreach($transport->messages as $mail) mailCheck(!str_contains($mail->to,'kunde'),'No lead notification goes to a customer.');
$graph=new MailGraphAdapter();
$graph->handler=static function(array $request):array {
    $body=str_contains($request['url'],'masterCategories')?['value'=>[]]:['id'=>'controlled-event','lastModifiedDateTime'=>'2026-09-16T09:00:00Z'];
    return ['status'=>200,'headers'=>[],'body'=>json_encode($body)];
};
$writes=static function()use($graph):array{return array_values(array_filter($graph->requests,static fn(array $r):bool=>in_array($r['method'],['POST','PATCH'],true)&&str_contains($r['url'],'/events')));};
GraphClient::usingTransport($graph,function()use($pdo,$writes):void {
    mailSame(true,Sync::sync(7,[],$pdo,31,true,true),'Phone lead sync succeeds.');
    $requests=$writes();$payload=json_decode(end($requests)['body'],true);
    mailCheck(empty($payload['attendees']),'A phone lead never invites customers, even if attendees were stored.');
    $pdo->exec("UPDATE leads SET lead_type_code='appointment',outlook_calendar_id=NULL,outlook_event_id=NULL WHERE id=31");
    mailSame(true,Sync::sync(7,[],$pdo,31,true,true),'Explicit appointment sync succeeds.');
    $requests=$writes();$payload=json_decode(end($requests)['body'],true);
    $invited=array_column(array_column($payload['attendees'],'emailAddress'),'address');sort($invited);
    mailSame(['gast@kunde.example.test','kontakt@kunde.example.test'],$invited,'Only explicitly registered appointment participants are invited.');
    mailCheck(!in_array('kunde@example.test',$invited,true),'Company address is not automatically invited.');
    $before=count($requests);
    $pdo->exec("UPDATE leads SET result_text='Interne Änderung' WHERE id=31");
    mailSame(true,Sync::sync(7,[],$pdo,31,true,false),'Unchanged appointment still succeeds.');
    mailSame($before,count($writes()),'An internal lead edit does not trigger an Outlook invitation update.');
    // Changes to time, date, location or attendees must continue to notify via Outlook.
    foreach (["start_at='2026-09-16 12:00:00',end_at='2026-09-16 13:00:00'", "start_at='2026-09-17 12:00:00',end_at='2026-09-17 13:00:00'", "location='Graz'"] as $update) {
        $snapshot=App\Services\LeadAppointmentSnapshotService::snapshot($pdo,31);
        $pdo->exec('UPDATE leads SET '.$update.' WHERE id=31');
        $changed=App\Services\LeadAppointmentSnapshotService::hash($snapshot)!==App\Services\LeadAppointmentSnapshotService::hash(App\Services\LeadAppointmentSnapshotService::snapshot($pdo,31));
        mailSame(true,$changed,'Appointment change must be detected: '.$update);
        mailSame(true,Sync::sync(7,[],$pdo,31,true,$changed),'Appointment update synchronizes.');
        $requests=$writes();$payload=json_decode(end($requests)['body'],true);
        mailSame(++$before,count($requests),'Appointment change produces exactly one Outlook update.');
        mailSame(2,count($payload['attendees']),'Registered customer participants remain on appointment update.');
    }
    $snapshot=App\Services\LeadAppointmentSnapshotService::snapshot($pdo,31);
    Attendees::save(7,$pdo,31,['attendee_contact_ids'=>[41],'external_attendees'=>"gast@kunde.example.test;zweiter@kunde.example.test"]);
    $changed=App\Services\LeadAppointmentSnapshotService::hash($snapshot)!==App\Services\LeadAppointmentSnapshotService::hash(App\Services\LeadAppointmentSnapshotService::snapshot($pdo,31));
    mailSame(true,$changed,'Participant change must be detected.');
    mailSame(true,Sync::sync(7,[],$pdo,31,true,$changed),'Participant change synchronizes.');
    $requests=$writes();$payload=json_decode(end($requests)['body'],true);
    mailSame(++$before,count($requests),'Participant change produces one Outlook update.');
    mailSame(3,count($payload['attendees']),'Updated participant list reaches Outlook.');
    communicationSetting($pdo,'lead_calendar_sync_enabled','0');
    Sync::sync(7,[],$pdo,31,true,true);
    mailSame($before,count($writes()),'Disabled Outlook sync sends no invitations.');
});
echo "lead notification customer isolation test passed\n";
