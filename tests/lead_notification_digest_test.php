<?php
declare(strict_types=1);
require __DIR__.'/support/portal_reminder_lead_bootstrap.php';
use App\Services\LeadNotificationQueueService as Queue;
use App\Services\LeadResponsibleNotificationService as Notifications;
use App\Services\LeadChangeSnapshotService as Snapshot;

$pdo=domainFixture();
$pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/329_lead_notification_queue.sql'));
$pdo->exec('ALTER TABLE customers ADD COLUMN default_sales_contact_id INTEGER');
$pdo->exec('CREATE TABLE user_preferences (user_id INTEGER,preference_key TEXT,preference_value TEXT,created_at TEXT,updated_at TEXT,PRIMARY KEY(user_id,preference_key))');
$pdo->exec('ALTER TABLE users ADD COLUMN status TEXT DEFAULT "active"');
$pdo->exec('CREATE TABLE wenzel_contact_departments (id INTEGER PRIMARY KEY,name TEXT)');
communicationSetting($pdo,'system_mail_template_enabled','0');
$transport=new RecordingOfferTransport();
$now=time();
$before=Snapshot::snapshot($pdo,31);
mailSame(0,(int)$pdo->query('SELECT COUNT(*) FROM lead_notification_queue')->fetchColumn(),'Reading a lead must not enqueue a notification.');
$pdo->exec("UPDATE leads SET updated_at='2030-01-01 12:00:00',updated_by=7 WHERE id=31");
Notifications::notify($pdo,31,7,'Unverändert',$transport,before:$before);
mailSame(0,(int)$pdo->query('SELECT COUNT(*) FROM lead_notification_queue')->fetchColumn(),'Save timestamps alone must not trigger a notice.');
$pdo->exec("UPDATE leads SET subject='Neuer Betreff' WHERE id=31");
Notifications::notify($pdo,31,7,'Betreff geändert',$transport,before:$before);
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM lead_notification_queue')->fetchColumn(),'Real change must queue exactly one notice.');
$due=$pdo->query('SELECT due_at FROM lead_notification_queue')->fetchColumn();
$before=Snapshot::snapshot($pdo,31);
Notifications::notify($pdo,31,7,'Unverändert',$transport,before:$before);
mailSame($due,$pdo->query('SELECT due_at FROM lead_notification_queue')->fetchColumn(),'No-op save must not postpone pending mail.');
mailSame(0,count($transport->messages),'No immediate delivery on save.');
$payload=json_decode($pdo->query('SELECT payload_json FROM lead_notification_queue')->fetchColumn(),true);
$payload['body']='Änderung: Verlauf ergänzt';
for($i=0;$i<7;$i++) Queue::enqueue($pdo,31,8,'lead_responsible_changed',7,'Verlauf ergänzt',$payload,$now+180);
mailSame(0,Queue::process($pdo,$transport,$now+479)['sent'],'Seven more saves postpone delivery until five minutes after the last.');
mailSame(1,Queue::process($pdo,$transport,$now+480)['sent'],'Eight saves produce one digest.');
mailSame(1,count($transport->messages),'One delivery for the editing session.');
mailCheck(str_contains($transport->messages[0]->body,'Betreff geändert'),'Earlier change remains in summary.');
mailSame(1,substr_count($transport->messages[0]->body,'Verlauf ergänzt'),'Repeated change descriptions are deduplicated.');
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM lead_mail_log')->fetchColumn(),'Delivered summary is logged.');
mailSame(0,Queue::process($pdo,$transport,$now+900)['sent'],'Repeated cron must not send twice.');

// Customer contact and responsible user can be the same recipient.
$pdo->exec('UPDATE customers SET default_sales_contact_id=12 WHERE id=1');
Notifications::notify($pdo,31,7,'Neuer Kommentar',$transport);
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM lead_notification_queue')->fetchColumn(),'Overlapping notification roles share one queue row.');
mailSame(1,Queue::process($pdo,$transport,time()+301)['sent'],'Customer recipient receives one digest.');
$pdo->exec('UPDATE customers SET default_sales_contact_id=NULL WHERE id=1');

// Retry only failed recipients, without replaying successful deliveries.
Queue::enqueue($pdo,31,8,'lead_responsible_changed',7,'Verlauf ergänzt',$payload,$now);
$transport->responses=[false,true];
mailSame(1,Queue::process($pdo,$transport,$now+300)['failed'],'Delivery failure remains queued.');
mailSame(1,(int)$pdo->query('SELECT attempts FROM lead_notification_queue')->fetchColumn(),'Failed attempt is recorded.');
mailSame(0,Queue::process($pdo,$transport,$now+599)['sent'],'Retry waits five minutes.');
mailSame(1,Queue::process($pdo,$transport,$now+600)['sent'],'Retry eventually delivers.');

Queue::enqueue($pdo,31,8,'lead_responsible_changed',7,'Verlauf ergänzt',$payload,$now);
$pdo->exec("INSERT INTO user_preferences VALUES (8,'notifications.lead_responsible_changed','0',NOW(),NOW())");
mailSame(1,Queue::process($pdo,$transport,$now+300)['skipped'],'Opt-out during delay is respected.');
$pdo->exec('DELETE FROM user_preferences');
Queue::enqueue($pdo,31,8,'lead_responsible_changed',7,'Verlauf ergänzt',$payload,$now);
$pdo->exec('UPDATE leads SET responsible_user_id=7 WHERE id=31');
mailSame(1,Queue::process($pdo,$transport,$now+300)['skipped'],'Former responsible user must not receive delayed content.');
$pdo->exec('UPDATE leads SET responsible_user_id=8 WHERE id=31');

// Editor.js save metadata and recreated attendee row IDs are not business changes.
App\Services\LeadCalendarSchemaService::ensure($pdo);
$pdo->exec("UPDATE leads SET description='Notiz' WHERE id=31");
$pdo->exec("INSERT INTO lead_entries (lead_id,user_id,entry_text,created_at,updated_at) VALUES (31,7,'{\"time\":1,\"blocks\":[{\"id\":\"old\",\"type\":\"paragraph\",\"data\":{\"text\":\"Notiz\"}}]}',NOW(),NOW())");
$before=Snapshot::snapshot($pdo,31);
$pdo->exec("UPDATE lead_entries SET entry_text='{\"time\":2,\"version\":\"new\",\"blocks\":[{\"id\":\"new\",\"type\":\"paragraph\",\"data\":{\"text\":\"Notiz\"}}]}' WHERE lead_id=31");
mailSame(false,Snapshot::changed($pdo,31,$before),'Editor metadata must not count as content change.');
$pdo->exec("UPDATE lead_entries SET entry_text='Geänderter Inhalt' WHERE lead_id=31");
mailSame(true,Snapshot::changed($pdo,31,$before),'Real history edits must count.');
$pdo->exec("INSERT INTO lead_attendees (lead_id,attendee_type,display_name,email,created_at,updated_at) VALUES (31,'external','Gast','gast@example.test',NOW(),NOW())");
$before=Snapshot::snapshot($pdo,31);
$pdo->exec('UPDATE lead_attendees SET id=id+100 WHERE lead_id=31');
mailSame(false,Snapshot::changed($pdo,31,$before),'Reinserted attendee row IDs are ignored.');
$pdo->exec("UPDATE lead_attendees SET email='neu@example.test' WHERE lead_id=31");
mailSame(true,Snapshot::changed($pdo,31,$before),'Actual participant changes count.');
foreach(['expected_revenue TEXT','expected_revenue_period TEXT','offer_types_json TEXT','pdf_page_break_after_attendees INTEGER'] as $column) $pdo->exec('ALTER TABLE leads ADD COLUMN '.$column);
foreach(['expected_revenue'=>"'1200.00'",'expected_revenue_period'=>"'month'",'offer_types_json'=>"'[\"offers\"]'",'pdf_page_break_after_attendees'=>'1','status_code'=>"'completed'",'follow_up_at'=>"'2026-09-18 10:00:00'"] as $field=>$value) {
    $before=Snapshot::snapshot($pdo,31);
    $pdo->exec('UPDATE leads SET '.$field.'='.$value.' WHERE id=31');
    mailSame(true,Snapshot::changed($pdo,31,$before),'Changed '.$field.' must notify.');
}
// Existing rich text displayed in a plain-text master form remains unchanged on save.
$pdo->exec("UPDATE leads SET description='{\"blocks\":[{\"type\":\"paragraph\",\"data\":{\"text\":\"Beschreibung\"}}]}' WHERE id=31");
$before=Snapshot::snapshot($pdo,31);
$pdo->exec("UPDATE leads SET description='Beschreibung' WHERE id=31");
mailSame(false,Snapshot::changed($pdo,31,$before),'Plain master form round-trip must not invent a change.');

// A failed recipient does not replay a successful recipient from the same batch.
$pdo->exec('UPDATE customers SET default_sales_contact_id=11 WHERE id=1');
$pdo->exec('DELETE FROM lead_notification_queue');
Queue::enqueue($pdo,31,8,'lead_responsible_changed',7,'Verlauf ergänzt',$payload,$now);
$salesPayload=$payload;$salesPayload['to']='joerg@example.test';
Queue::enqueue($pdo,31,7,'customer_lead_changed',8,'Verlauf ergänzt',$salesPayload,$now);
$transport->responses=[true,false];
$result=Queue::process($pdo,$transport,$now+300);
mailSame(1,$result['sent'],'One recipient succeeds.');
mailSame(1,$result['failed'],'One recipient fails.');
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM lead_notification_queue')->fetchColumn(),'Only failed recipient remains.');
$sentBefore=count($transport->messages);
mailSame(1,Queue::process($pdo,$transport,$now+600)['sent'],'Only failed recipient is retried.');
mailSame($sentBefore+1,count($transport->messages),'Successful recipient is not replayed.');

echo "lead notification digest test passed\n";
