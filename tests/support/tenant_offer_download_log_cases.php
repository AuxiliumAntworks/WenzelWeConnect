<?php
declare(strict_types=1);
// Synthetic rows cover legacy display parity, cross-customer contact metadata and live rights.
$pdo->exec('CREATE TABLE customer_contacts(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED, title VARCHAR(40),first_name VARCHAR(100),last_name VARCHAR(100),email VARCHAR(254)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO customer_contacts VALUES(11,1,'','Anna','Eigen','eigen@example.invalid'),(12,2,'','Fremd','Kontakt','foreign@example.invalid')");
$pdo->exec('CREATE TABLE offer_public_pdf_access_log(id INT PRIMARY KEY,offer_id INT UNSIGNED,customer_contact_id INT UNSIGNED,client_ip VARCHAR(45),proxy_ip VARCHAR(45),user_agent VARCHAR(1000),accept_language VARCHAR(255),filename VARCHAR(255),file_size BIGINT,status_before VARCHAR(40),status_after VARCHAR(40),metadata_json TEXT,cf_country CHAR(2),referrer VARCHAR(1000),request_method VARCHAR(10),request_path VARCHAR(255),cf_ray VARCHAR(100),created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("INSERT INTO offer_public_pdf_access_log VALUES(1,1,11,'192.0.2.1',NULL,'Synthetic Browser','de-AT','Angebot.pdf',1024,'draft','downloaded',NULL,'AT',NULL,'GET','/angebot/download',NULL,'2026-10-14 09:00:00'),(2,1,12,'192.0.2.2',NULL,'Second Browser','en','Angebot.pdf',2048,'sent','downloaded',NULL,'DE',NULL,'GET','/angebot/download',NULL,'2026-10-14 10:00:00'),(3,4,12,'198.51.100.1',NULL,'Foreign Browser','en','Secret.pdf',4096,'draft','downloaded',NULL,'DE',NULL,'GET','/angebot/download',NULL,'2026-10-14 11:00:00')");
$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES (?,1,'offers','action.offers.download_log.view',1)")->execute([$w]);
$oldEnv=[];
foreach(['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1'] as $key=>$value){$oldEnv[$key]=$_ENV[$key]??null;$_ENV[$key]=$value;}
try{
 $log=new App\Tenancy\TenantOfferDownloadLog($pdo);
 $read=static fn()=> $log->data(1,$w,1);
 $before=$pdo->query('SELECT * FROM offer_public_pdf_access_log ORDER BY id')->fetchAll();
 $actual=$read();$legacy=App\Services\OfferPdfDownloadService::pageData($pdo,1);
 repairAssert($actual['totalAccessCount']===2 && $actual['uniqueIpCount']===2 && count($actual['rows'])===2,'Own historical count or rows changed');
 repairAssert($actual['rows'][0]['contact_first_name']===null && $actual['rows'][1]['contact_first_name']==='Anna','Foreign-customer contact metadata leaked or own contact lost');
 repairAssert($legacy['rows'][0]['contact_first_name']==='Fremd','Legacy reference not captured');
 repairAssert($actual['statusLabel']===$legacy['statusLabel'] && $actual['lastAccess']===$legacy['lastAccess'],'Existing status or date display changed');
 repairAssert($actual['canOpenPdf']===true && $actual['tenantId']===$w,'Available PDF action missing');
 repairAssert($before===$pdo->query('SELECT * FROM offer_public_pdf_access_log ORDER BY id')->fetchAll(),'Read changed access history');
 $pdo->exec('DELETE FROM offer_statuses');
 repairAssert($read()['statusLabel']==='Entwurf','Empty status catalog changed the displayed fallback');
 repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_statuses')->fetchColumn()===0,'Download-log GET seeded the global status catalog');
 $pdo->exec("INSERT INTO offer_statuses VALUES('draft',1),('created',1),('review',1)");
 $reject=static function(callable $call):void{try{$call();}catch(DomainException){return;}throw new RuntimeException('Expected download-log denial');};
 foreach([3,4,5,6] as $id)$reject(fn()=>$log->data(1,$w,$id));
 $reject(fn()=>$log->data(1,$g,1));
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.pdf.open',0)");
 repairAssert($read()['canOpenPdf']===false,'Revoked PDF permission still offered');
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.download_log.view',0)");
 $reject($read);
 $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE action_code='action.offers.download_log.view'");
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");
 $reject($read);$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$reject($read);
 $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
 $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject($read);$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
 repairAssert(count($log->data(3,$w,3)['rows'])===0,'Sysadmin without membership denied');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$log->data(3,$w,3));$pdo->exec('DELETE FROM roles WHERE id=90');
 repairAssert(!$pdo->inTransaction(),'Read snapshot not closed');
 $pdo->exec('DROP TABLE offer_public_pdf_access_log');
 $pdo->exec('DROP TABLE customer_contacts');
 $pdo->prepare("DELETE FROM tenant_role_action_permissions WHERE tenant_id=? AND role_id=1 AND action_code='action.offers.download_log.view'")->execute([$w]);
 echo "Offer download log: historical display/count, contact boundary, action revocation, object/tenant, account and Sysadmin passed.\n";
}finally{foreach($oldEnv as $key=>$value){if($value===null)unset($_ENV[$key]);else $_ENV[$key]=$value;}}
