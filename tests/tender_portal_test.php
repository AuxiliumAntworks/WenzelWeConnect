<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';
use App\Services\TenderPortalService as Portals;
use App\Services\TenderCredentialService as Credentials;
$pdo=portalFixture();$service=new Portals();$input=portalInput();
portalCheck(Portals::ready($pdo),'Migration installed');$id=$service->save($pdo,$input,1);$row=$service->find($pdo,$id);
portalCheck($row['password_encrypted']!==$input['password'] && Credentials::portalPasswordDecrypt($row['password_encrypted'],$pdo)===$input['password'],'Encrypted password roundtrip preserves whitespace and umlauts');
portalCheck(!isset($service->listing($pdo)['rows'][0]['password_encrypted']),'List query never returns ciphertext or plaintext');
portalCheck(array_column($service->users($pdo),'name')===['Adler, Zeno','Berger, Anna'],'Responsible users sorted by last name; inactive omitted');
portalCheck(count($service->customers($pdo,'Müll'))===1 && count($service->customers($pdo,''))===2,'Bounded customer livesearch');
portalCheck(count($service->dueForUser($pdo,1))===1 && $service->dueForUser($pdo,2)===[],'Only responsible user sees own in-app reminders');
foreach ([['url'=>'javascript:alert(1)'],['url'=>'https://user:pass@example.test'],['url'=>'file:///etc/passwd'],['customer_id'=>999],['responsible_user_id'=>3],['login_interval_days'=>'0'],['login_interval_days'=>'30foo'],['next_login_due'=>'2026-02-31'],['name'=>['array']],['password'=>['array']]] as $bad) {
 portalReject(fn()=>$service->save($pdo,array_replace($input,$bad),1));
}
portalCheck((int)$pdo->query('SELECT COUNT(*) FROM tender_portals')->fetchColumn()===1,'Invalid input creates no records');
$edit=array_replace($input,['id'=>$id,'revision'=>1,'password'=>'','name'=>'Neuer Name']);$service->save($pdo,$edit,1);
portalCheck($service->find($pdo,$id)['password_encrypted']===$row['password_encrypted'],'Blank edit password retained');
portalReject(fn()=>$service->save($pdo,$edit,1));
$edit['revision']=2;$edit['clear_password']=1;$service->save($pdo,$edit,1);portalCheck($service->find($pdo,$id)['password_encrypted']==='','Explicit removal');
$service->loggedIn($pdo,$id,3,1,new DateTimeImmutable('2026-09-11 14:00:00'));
$row=$service->find($pdo,$id);portalCheck($row['last_login_at']==='2026-09-11 14:00:00' && $row['next_login_due']==='2026-10-11','Login advances calendar days from actual confirmation');
portalReject(fn()=>$service->loggedIn($pdo,$id,3,1));
$edit['revision']=4;$edit['reminder_enabled']=0;$edit['is_active']=0;$service->save($pdo,$edit,1);portalCheck($service->find($pdo,$id)['next_login_due']===null && $service->dueForUser($pdo,1)===[],'Disabling clears schedule and reminders');
portalReject(fn()=>$service->loggedIn($pdo,$id,5,1));
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
portalCheck(str_contains($routes,"'credentials'], ['tenders.view','tenders.credentials.reveal']"),'Credential permission explicit');
portalCheck(str_contains($routes,"'login'], ['tenders.view','tenders.edit']"),'Login mutation permissions explicit');
$controller=file_get_contents(__DIR__.'/../app/Http/Controller/TenderPortalController.php');portalCheck(substr_count($controller,'\\csrf_check()')===3,'CSRF on every portal POST handler');
echo "tender portal service tests passed\n";
