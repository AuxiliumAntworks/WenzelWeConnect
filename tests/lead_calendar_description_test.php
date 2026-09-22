<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';

use App\Services\{LeadCalendarContactService as Contacts,LeadCalendarSyncService as Sync,LeadFollowUpCalendarService as FollowUp,LeadAppointmentSnapshotService as Snapshot,GraphClient};
use App\Views\LeadCalendarDescriptionRenderer as Description;

$pdo=packageFixture();packageCalendarConnection($pdo);
$pdo->exec("UPDATE customers SET street='Hauptstraße 1',zip='8010',website='https://company.example.test' WHERE id=1");
$pdo->exec("INSERT INTO customer_contacts (id,customer_id,title,first_name,last_name,position,department,email,phone,mobile) VALUES (41,1,'Mag.','Jörg','Müller','Einkauf','Logistik','joerg@example.test','+43 316 777','+43 699 888'),(42,999,'','Fremder','Kontakt','','','foreign@example.test','','')");
$pdo->exec("UPDATE leads SET customer_contact_id=41,lead_type_code='appointment',start_at='2026-09-10 10:00:00',end_at='2026-09-10 11:00:00',description='Besprechung zu Größen & Mengen',outlook_calendar_id=NULL,outlook_event_id=NULL WHERE id=31");
communicationSetting($pdo,'app_url','https://weconnect.example.test/');
$lead=$pdo->query('SELECT * FROM leads WHERE id=31')->fetch();
$data=Contacts::load($pdo,$lead);$queryCount=count($pdo->queries);
$text=Description::contacts($data,31,'https://weconnect.example.test/');
mailSame($queryCount,count($pdo->queries),'Description renderer has no database access');
$expected=['Müller & Söhne','Hauptstraße 1','8010 Graz','kunde@example.test','+43 316 123456','https://company.example.test','Mag. Jörg Müller','Einkauf · Logistik','joerg@example.test','+43 316 777','+43 699 888','https://weconnect.example.test/system/customers/show?id=1','https://weconnect.example.test/system/customer-contact/edit?id=41','https://weconnect.example.test/system/leads/show?id=31'];
foreach($expected as $value){mailCheck(str_contains($text,$value),'Contact block contains '.$value);}
$missing=Description::contacts(Contacts::load($pdo,['customer_id'=>999,'customer_contact_id'=>42]),32,'https://weconnect.example.test');
mailCheck(str_contains($missing,'Keine Ansprechperson zugeordnet') && str_contains($missing,'/system/leads/show?id=32'),'Missing company/contact leaves lead link');
mailSame([],Contacts::load($pdo,['customer_id'=>1,'customer_contact_id'=>42])['contact'],'Contact from another company excluded');
$before=Snapshot::hash(Snapshot::snapshot($pdo,31));
$pdo->exec('UPDATE leads SET customer_contact_id=NULL WHERE id=31');
mailCheck($before!==Snapshot::hash(Snapshot::snapshot($pdo,31)),'Changing contact requires calendar update');
$pdo->exec('UPDATE leads SET customer_contact_id=41 WHERE id=31');
$pdo->exec("UPDATE leads SET status_code='planned' WHERE id=31");
mailSame($before,Snapshot::hash(Snapshot::snapshot($pdo,31)),'Status alone remains irrelevant to appointment payload');

$graph=new MailGraphAdapter();
$graph->handler=static function(array $request):array {
    $body=str_contains($request['url'],'masterCategories')?['value'=>[]]:['id'=>'controlled-event','lastModifiedDateTime'=>'2026-09-09T09:00:00Z'];
    return ['status'=>200,'headers'=>[],'body'=>json_encode($body)];
};
$writes=static function()use($graph):array{return array_values(array_filter($graph->requests,static fn(array $r):bool=>in_array($r['method'],['POST','PATCH'],true)&&str_contains($r['url'],'/events')));};
GraphClient::usingTransport($graph,function()use($pdo,$writes,$expected):void{
    mailSame(true,Sync::sync(7,[],$pdo,31,true,true),'New appointment synced');
    $requests=$writes();mailSame('POST',$requests[0]['method'],'Creates event');
    $payload=json_decode($requests[0]['body'],true,512,JSON_THROW_ON_ERROR);
    foreach($expected as $value){mailCheck(str_contains($payload['body']['content'],$value),'Real Graph payload contains '.$value);}
    mailCheck(str_contains($payload['body']['content'],'Besprechung zu Größen & Mengen'),'Lead description preserved');
    mailSame('text',$payload['body']['contentType'],'Outlook plain text contract');
    $pdo->exec("UPDATE customer_contacts SET mobile='+43 699 999' WHERE id=41");
    mailSame(true,Sync::sync(7,[],$pdo,31,true,true),'Existing appointment updated');
    $requests=$writes();mailSame('PATCH',end($requests)['method'],'Existing event patched');
    mailCheck(str_contains(end($requests)['body'],'+43 699 999'),'Update reads current contact data');
    $count=count($requests);
    Sync::sync(7,[],$pdo,31,true,false);
    mailSame($count,count($writes()),'Unchanged appointment does not send update');
    $pdo->exec("UPDATE leads SET source='offer_mail' WHERE id=31");
    mailSame(true,Sync::sync(7,[],$pdo,31,true),'Offer sent event synced');
    $requests=$writes();$body=json_decode(end($requests)['body'],true)['body']['content'];
    mailCheck(str_contains($body,'Angebot öffnen:')&&str_contains($body,'Ansprechpartner öffnen:')&&str_contains($body,'Lead öffnen:'),'Offer event retains offer link and includes contact block');
    $pdo->exec("UPDATE leads SET source='manual',follow_up_at='2026-09-11 10:00:00' WHERE id=31");
    mailSame(true,FollowUp::sync(7,[],$pdo,31,true),'Follow-up synced');
    $requests=$writes();$body=json_decode(end($requests)['body'],true)['body']['content'];
    mailCheck(str_contains($body,'Unternehmen öffnen:')&&str_contains($body,'Ansprechpartner öffnen:'),'Follow-up includes contact block');
    mailSame(1,substr_count($body,'Lead öffnen:'),'Follow-up has one lead link');
});
echo "lead calendar description test passed\n";
