<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\GraphClient;
use App\Services\LeadCalendarSyncService as Sync;
use App\Services\LeadCalendarIntegrationService as Integration;
use App\Services\LeadCalendarDeltaService as Delta;
$pdo=packageFixture();packageCalendarConnection($pdo);
$pdo->exec("UPDATE leads SET outlook_calendar_id='appointments',outlook_event_id='event-1',outlook_last_synced_at='2026-09-07 10:00:00',outlook_event_modified_at='2026-09-07 10:00:00',updated_at='2026-09-07 10:00:00' WHERE id=31");
$event=['id'=>'event-1','subject'=>'Änderung aus Outlook','start'=>['dateTime'=>'2026-09-08T10:00:00','timeZone'=>'UTC'],'end'=>['dateTime'=>'2026-09-08T11:00:00','timeZone'=>'UTC'],'lastModifiedDateTime'=>'2026-09-07T10:34:56Z','isOnlineMeeting'=>true,'onlineMeeting'=>['joinUrl'=>'https://example.test/meeting']];
$graph=new MailGraphAdapter();$graph->responses=[['body'=>json_encode($event)],['body'=>json_encode($event)]];
GraphClient::usingTransport($graph,function()use($pdo){
 mailSame('updated',Sync::pull(7,[],$pdo,31,true),'Changed event pulled');
 mailSame('unchanged',Sync::pull(7,[],$pdo,31,true),'Repeated event is unchanged');
});
$row=$pdo->query('SELECT * FROM leads WHERE id=31')->fetch();
mailSame('2026-09-08 12:00:00',$row['start_at'],'Graph UTC becomes local time');
mailSame('Rückfrage Größe',$row['subject'],'Title stays local by default');
mailSame('https://example.test/meeting',$row['teams_join_url'],'Teams link preserved');
$pdo->exec("UPDATE leads SET updated_at='2026-09-07 12:36:00' WHERE id=31");
$event['lastModifiedDateTime']='2026-09-07T10:37:00Z';$event['start']['dateTime']='2026-09-08T14:00:00';
$graph->responses=[['body'=>json_encode($event)]];
GraphClient::usingTransport($graph,fn()=>mailSame('conflict',Sync::pull(7,[],$pdo,31,true),'Concurrent edits create conflict'));
mailSame('2026-09-08 12:00:00',$pdo->query('SELECT start_at FROM leads WHERE id=31')->fetchColumn(),'Conflict preserves local appointment');
$graph->responses=[['status'=>404,'body'=>'{"error":{"code":"ErrorItemNotFound","message":"Item not found"}}']];
GraphClient::usingTransport($graph,fn()=>mailSame('deleted',Sync::pull(7,[],$pdo,31,true),'Missing event marked deleted'));
// Controlled delta pages and stable cursor on repeated polling.
$external=$event;$external['id']='external-event';
$graph->responses=[['body'=>json_encode(['value'=>[$external],'@odata.nextLink'=>'https://graph.microsoft.com/v1.0/next'])],['body'=>'{"value":[],"@odata.deltaLink":"https://graph.microsoft.com/v1.0/delta-next"}'],['body'=>'{"value":[],"@odata.deltaLink":"https://graph.microsoft.com/v1.0/delta-next"}']];
GraphClient::usingTransport($graph,function()use($pdo){
 mailSame(1,Delta::apply(7,[],$pdo,8)['imported'],'Delta pages import external event');
 mailSame(0,Delta::apply(7,[],$pdo,8)['processed'],'Repeated empty delta causes no action');
});
mailSame('https://graph.microsoft.com/v1.0/delta-next',end($graph->requests)['url'],'Saved delta cursor reused');
communicationSetting($pdo,'lead_calendar_auto_sync_enabled','0');
$pdo->exec("INSERT INTO lead_calendar_subscriptions (user_id,subscription_id,calendar_id,client_state,status,created_at,updated_at) VALUES (8,'subscription-8','appointments','CaseSensitiveState','active',NOW(),NOW())");
Integration::notifications($pdo,null,[],['value'=>[['subscriptionId'=>'subscription-8','clientState'=>'casesensitivestate']]]);
mailSame(null,$pdo->query('SELECT last_notification_at FROM lead_calendar_subscriptions')->fetchColumn(),'Wrong client state ignored');
Integration::notifications($pdo,null,[],['value'=>[['subscriptionId'=>'subscription-8','clientState'=>'CaseSensitiveState']]]);
mailCheck($pdo->query('SELECT last_notification_at FROM lead_calendar_subscriptions')->fetchColumn()!==null,'Valid webhook recorded');
$previous=microtime(true)+100;GraphClient::setDeadline($previous);
$result=Integration::run($pdo,null,[],false,microtime(true)-1);
mailSame(true,$result['partial'],'Expired cron budget yields partial result before Graph calls');
mailSame($previous,GraphClient::deadline(),'Cron restores previous Graph deadline');
GraphClient::setDeadline(null);
echo "lead calendar sync services test passed\n";
