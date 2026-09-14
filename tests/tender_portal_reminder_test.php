<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';
use App\Services\TenderPortalService as Portals;
use App\Services\TenderPortalReminderService as Reminders;
$pdo=portalFixture();$service=new Portals();$worker=new Reminders();$now=new DateTimeImmutable('today');$input=portalInput();$id=$service->save($pdo,$input,1);$sent=[];
$send=function($to,$subject,$body)use(&$sent,$worker,$pdo,$now){
 portalCheck($worker->run($pdo,fn()=>throw new RuntimeException('Duplicate send'),$now)['sent']===0,'Concurrent worker cannot claim leased reminder');
 $sent[]=[$to,$subject,$body];return true;
};
$result=$worker->run($pdo,$send,$now);portalCheck($result['sent']===1 && count($sent)===1,'One mail for due cycle');
portalCheck($sent[0][0]==='adler@example.test' && str_contains($sent[0][2],'Müller & Söhne'),'Email addressed to assigned user with customer context');
portalCheck(!str_contains($sent[0][2],$input['password']) && !str_contains($sent[0][2],$input['username']),'Email never includes credentials');
portalCheck($worker->run($pdo,$send,$now)['sent']===0,'Repeated runs do not resend');
portalCheck(count($service->dueForUser($pdo,1))===1,'Dashboard reminder remains after email until login confirmed');
$service->loggedIn($pdo,$id,1,1,$now);portalCheck($service->dueForUser($pdo,1)===[],'Confirmed login removes in-app reminder');
portalCheck($worker->run($pdo,$send,$now->modify('+29 days'))['sent']===0,'Not sent before next cycle');
portalCheck($worker->run($pdo,$send,$now->modify('+30 days'))['sent']===1,'Recurring next cycle');
$id2=$service->save($pdo,array_replace($input,['name'=>'Retry','responsible_user_id'=>2]),1);
$result=$worker->run($pdo,fn()=>false,$now);portalCheck($result['failed']===1,'Failed delivery reported');
portalCheck($worker->run($pdo,$send,$now->modify('+30 minutes'))['sent']===0,'Retry waits one hour');
portalCheck($worker->run($pdo,$send,$now->modify('+61 minutes'))['sent']===1,'Retry succeeds');
$id3=$service->save($pdo,array_replace($input,['name'=>'Opt-out','responsible_user_id'=>2]),1);
$pdo->exec("INSERT INTO user_preferences VALUES(2,'notifications.tender_portal_login','0')");
portalCheck($worker->run($pdo,$send,$now)['skipped']===1,'Email preference respected');
portalCheck(count($service->dueForUser($pdo,2))===2,'In-app reminders independent of email preferences');
$disabled=$input;$disabled['is_active']=0;$service->save($pdo,$disabled,1);portalCheck($worker->run($pdo,$send,$now)['sent']===0,'Inactive portals never send');
echo "tender portal reminder tests passed\n";
