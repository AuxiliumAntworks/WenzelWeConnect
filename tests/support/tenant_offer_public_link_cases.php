<?php
// Runs inside the isolated offer-workflow database and reuses its immutable approved PDF fixture.
$domainColumn=$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='app_tenants' AND column_name='entry_domain'")->fetchColumn();
if(!(int)$domainColumn)foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-domains.sql')) as $sql)$pdo->exec($sql);
if (!defined('TENANT_OFFER_RELEASE_PACKAGE_TEST') || !TENANT_OFFER_RELEASE_PACKAGE_TEST) {
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-customer-links.sql')) as $sql)$pdo->exec($sql);
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-customer-link-deliveries.sql')) as $sql)$pdo->exec($sql);
}
$pdo->exec("CREATE TABLE customer_contacts(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,first_name VARCHAR(100),last_name VARCHAR(100),email VARCHAR(254),status VARCHAR(20)) ENGINE=InnoDB");
$pdo->exec("INSERT INTO customer_contacts VALUES(21,1,'Synthetic','Recipient','recipient@example.invalid','active'),(22,2,'Foreign','Recipient','foreign@example.invalid','active')");
$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES(?,1,'offers','action.offers.link.send',1)")->execute([$w]);
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
$links=new App\Tenancy\TenantOfferPublicLink($pdo,$root);$expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);$request=bin2hex(random_bytes(16));
$_ENV['APP_KEY']=str_repeat('k',40);
$created=$links->create(1,$w,1,$expected,$request,21,14);
repairAssert($links->openUrl($w,1)==='http://127.0.0.1:8088/angebot?token='.$created['token'],'Offer page does not open the real customer link');
$_ENV['APP_KEY']=str_repeat('x',40);repairAssert($links->openUrl($w,1)===null,'Other APP_KEY reconstructed the token');$_ENV['APP_KEY']=str_repeat('k',40);
$_ENV['TENANT_PUBLIC_OFFER_LINKS']='0';repairAssert($links->openUrl($w,1)===null,'Switch bypass on the offer page');$_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
repairAssert($created['id']>0&&preg_match('/^[a-f0-9]{64}$/D',(string)$created['token'])===1,'Secure offer customer link not created');
repairAssert($links->create(1,$w,1,$expected,$request,21,14)===['id'=>$created['id'],'token'=>null],'Link replay disclosed token or duplicated row');
try{$links->create(1,$w,1,$expected,$request,21,30);throw new RuntimeException('Changed link replay accepted');}catch(App\Tenancy\PermissionConflict){}
$fails(fn()=>$links->create(1,$g,1,$expected,bin2hex(random_bytes(16)),21,14));
$fails(fn()=>$links->create(1,$w,1,$expected,bin2hex(random_bytes(16)),22,14));
$url=$links->url($w,$created['id'],$created['token']);
// Nutzerentscheidung 27.11.2026: only the token in the URL, no link number.
repairAssert($url==='http://127.0.0.1:8088/angebot?token='.$created['token'],'Customer URL must carry only the token');
$tokenGrant=App\Tenancy\TenantOfferPublicLink::grantForToken($pdo,$created['token']);
repairAssert($tokenGrant!==null&&$tokenGrant->link===(int)$created['id'],'Token does not resolve to its link');
$page=$links->publicAccess($created['id'],$created['token'],'page','127.0.0.1:8088','127.0.0.1','Synthetic Agent');
repairAssert($page['offer_number']==='OWN-CREATOR'&&!isset($page['bytes']),'Public page exposed wrong offer or PDF bytes');
$download=$links->publicGrantAccess($created['id'],hash('sha256',$created['token']),'127.0.0.1:8088','127.0.0.1','Synthetic Agent');
repairAssert($download['bytes']===$binary&&$download['document_sha256']===hash('sha256',$binary),'Public download differs from approved PDF');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_customer_link_accesses')->fetchColumn()===2,'Public accesses not recorded');
$document=(int)$pdo->query('SELECT document_id FROM tenant_offer_customer_links WHERE id='.(int)$created['id'])->fetchColumn();$pdo->prepare('UPDATE offer_documents SET sha256=? WHERE id=?')->execute([str_repeat('a',64),$document]);
$fails(fn()=>$links->publicAccess($created['id'],$created['token'],'page','127.0.0.1:8088'));$pdo->prepare('UPDATE offer_documents SET sha256=? WHERE id=?')->execute([hash('sha256',$binary),$document]);
foreach(['weconnect.global-mind.at','evil.test'] as $host)$fails(fn()=>$links->publicAccess($created['id'],$created['token'],'page',$host));
$fails(fn()=>$links->publicAccess($created['id'],str_repeat('a',64),'page','127.0.0.1:8088'));
$listed=$links->listing(1,$w,1);repairAssert(count($listed)===1&&(int)$listed[0]['access_count']===2,'Link history incomplete');
$linkDelivery=new App\Tenancy\TenantOfferPublicLinkDelivery($pdo,$root,$transport);$deliveryRequest=bin2hex(random_bytes(16));$mailCount=count($transport->messages);$bodyMarker='Synthetic secure link message '.bin2hex(random_bytes(6));
$relative=(string)$pdo->query('SELECT storage_path FROM tenant_offer_customer_links WHERE id='.(int)$created['id'])->fetchColumn();$publicCopy=$root.'/storage/offer_public_documents/'.$relative;chmod($publicCopy,0640);file_put_contents($publicCopy,"%PDF-broken\n");try{$linkDelivery->send(1,$w,1,$created['id'],$created['token'],$expected,$deliveryRequest,'Synthetic secure offer',$bodyMarker);throw new RuntimeException('Broken public copy accepted for delivery');}catch(App\Tenancy\PermissionConflict){}repairAssert(count($transport->messages)===$mailCount&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_customer_link_deliveries')->fetchColumn()===0,'Broken public copy reached transport or delivery log');file_put_contents($publicCopy,$binary);chmod($publicCopy,0440);
repairAssert($linkDelivery->send(1,$w,1,$created['id'],$created['token'],$expected,$deliveryRequest,'Synthetic secure offer',$bodyMarker)==='sent','Secure link delivery failed');
repairAssert(count($transport->messages)===$mailCount+1&&str_contains($transport->messages[$mailCount]->body,$url)&&$transport->messages[$mailCount]->fromEmail==='tenant@example.invalid','Secure link mail used wrong URL or tenant sender');
$storedDelivery=$pdo->query('SELECT * FROM tenant_offer_customer_link_deliveries ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);$storedJson=json_encode($storedDelivery,JSON_THROW_ON_ERROR);
repairAssert(!str_contains($storedJson,$created['token'])&&!str_contains($storedJson,$bodyMarker)&&(string)$storedDelivery['recipient']==='recipient@example.invalid','Link token or message body persisted');
repairAssert($linkDelivery->send(1,$w,1,$created['id'],$created['token'],$expected,$deliveryRequest,'Synthetic secure offer',$bodyMarker)==='sent'&&count($transport->messages)===$mailCount+1,'Link-delivery replay resent mail');
try{$linkDelivery->send(1,$w,1,$created['id'],$created['token'],$expected,$deliveryRequest,'Changed subject',$bodyMarker);throw new RuntimeException('Changed link-delivery replay accepted');}catch(App\Tenancy\PermissionConflict){}
repairAssert(count($linkDelivery->history(1,$w,1))===1,'Link-delivery history incomplete');

$expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);$uncertainLink=$links->create(1,$w,1,$expected,bin2hex(random_bytes(16)),21,14);$transport->fail=true;$uncertainRequest=bin2hex(random_bytes(16));$mailCount=count($transport->messages);
repairAssert($linkDelivery->send(1,$w,1,$uncertainLink['id'],$uncertainLink['token'],$expected,$uncertainRequest,'Synthetic uncertain link','Please use the secure link.')==='uncertain','Ambiguous link delivery not recorded');
repairAssert($linkDelivery->send(1,$w,1,$uncertainLink['id'],$uncertainLink['token'],$expected,$uncertainRequest,'Synthetic uncertain link','Please use the secure link.')==='uncertain'&&count($transport->messages)===$mailCount+1,'Ambiguous link delivery retried');
try{$linkDelivery->send(1,$w,1,$uncertainLink['id'],$uncertainLink['token'],$expected,bin2hex(random_bytes(16)),'Synthetic uncertain link','Please use the secure link.');throw new RuntimeException('A second attempt reused an uncertain link');}catch(App\Tenancy\PermissionConflict){}
$uncertainDelivery=(int)$pdo->query('SELECT id FROM tenant_offer_customer_link_deliveries WHERE link_id='.(int)$uncertainLink['id'])->fetchColumn();$reconcileRequest=bin2hex(random_bytes(16));
$fails(fn()=>$linkDelivery->reconcile(1,$g,1,$uncertainDelivery,'confirmed_failed','Foreign tenant must fail',$reconcileRequest));
$pdo->prepare("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=? AND scope_code='offers.delivery.reconcile'")->execute([$w]);$fails(fn()=>$linkDelivery->reconcile(1,$w,1,$uncertainDelivery,'confirmed_failed','Permission must fail',$reconcileRequest));
$pdo->prepare("INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(?,?,'offers.delivery.reconcile',3)")->execute([1,$w]);
repairAssert($linkDelivery->reconcile(1,$w,1,$uncertainDelivery,'confirmed_failed','Extern geprüft: nicht angenommen.',$reconcileRequest)==='failed','Failed link delivery reconciliation failed');
repairAssert($linkDelivery->reconcile(1,$w,1,$uncertainDelivery,'confirmed_failed','Extern geprüft: nicht angenommen.',$reconcileRequest)==='failed','Link reconciliation replay changed state');

$expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);$confirmedLink=$links->create(1,$w,1,$expected,bin2hex(random_bytes(16)),21,14);$confirmedRequest=bin2hex(random_bytes(16));
repairAssert($linkDelivery->send(1,$w,1,$confirmedLink['id'],$confirmedLink['token'],$expected,$confirmedRequest,'Synthetic confirmed link','Please use the secure link.')==='uncertain','Second ambiguous link delivery missing');
$confirmedDelivery=(int)$pdo->query('SELECT id FROM tenant_offer_customer_link_deliveries WHERE link_id='.(int)$confirmedLink['id'])->fetchColumn();$archivesBefore=(int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=1 AND archive_event='sent'")->fetchColumn();$reconcileRequest=bin2hex(random_bytes(16));
repairAssert($linkDelivery->reconcile(1,$w,1,$confirmedDelivery,'confirmed_sent','Transportannahme extern belegt.',$reconcileRequest)==='sent','Confirmed link delivery reconciliation failed');
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=1 AND archive_event='sent'")->fetchColumn()===$archivesBefore+1,'Confirmed link delivery archive missing');
$transport->fail=false;
$revoke=bin2hex(random_bytes(16));$links->revoke(1,$w,1,$created['id'],'Empfängerwechsel',$revoke);$links->revoke(1,$w,1,$created['id'],'Empfängerwechsel',$revoke);
repairAssert(!str_contains((string)$links->openUrl($w,1),$created['token']),'Revoked customer link still opened from the offer page');
$fails(fn()=>$links->publicAccess($created['id'],$created['token'],'page','127.0.0.1:8088'));
try{$links->revoke(1,$w,1,$created['id'],'Anderer Grund',$revoke);throw new RuntimeException('Changed revoke replay accepted');}catch(App\Tenancy\PermissionConflict){}
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE action_code='link.send'")->fetchColumn()===3&&(int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE action_code='link.revoke'")->fetchColumn()===1,'Customer-link audit incomplete');
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE action_code='link.send.delivery'")->fetchColumn()===1&&(int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE action_code='link.send.reconcile'")->fetchColumn()===2,'Customer-link delivery audit incomplete');
echo "Offer customer links: approved immutable PDF, one-time fragment token, tenant mail delivery, replay suppression, evidenced reconciliation, recipient/domain gates, access log and revocation passed.\n";
// Nutzerentscheidung 27.11.2026: without usable APP_KEY the token stays random and is not opened from the offer page.
$pdo->exec("UPDATE tenant_offer_customer_links SET revoked_at=UTC_TIMESTAMP(6) WHERE offer_id=1 AND revoked_at IS NULL");repairAssert($links->openUrl($w,1)===null,'Revoked links opened from the offer page');
$_ENV['APP_KEY']='';$randomLink=$links->create(1,$w,1,(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1),bin2hex(random_bytes(16)),21,14);
repairAssert(is_string($randomLink['token'])&&$links->openUrl($w,1)===null,'Random token must not be reconstructable');
$_ENV['APP_KEY']=str_repeat('k',40);repairAssert($links->openUrl($w,1)===null,'Random (pre-existing) link opened from the offer page');
// Nutzerentscheidung 27.11.2026: before the first link mail the offer-page button creates the real customer link.
$pdo->exec("UPDATE tenant_offer_customer_links SET revoked_at=UTC_TIMESTAMP(6) WHERE offer_id=1 AND revoked_at IS NULL");
$pdo->exec("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(1,$w,'offers','action.offers.customer_link.open',1) ON DUPLICATE KEY UPDATE is_allowed=1");
$countLinks=static fn():int=>(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_customer_links WHERE offer_id=1')->fetchColumn();
$before=$countLinks();$opened=$links->openOrCreate(1,$w,1);
repairAssert($countLinks()===$before+1&&preg_match('~^/angebot\?token=[a-f0-9]{64}$~D',$opened['path'])===1&&str_ends_with($opened['url'],$opened['path']),'Button did not create the real customer link');
$again=$links->openOrCreate(1,$w,1);repairAssert($again['url']===$opened['url']&&$countLinks()===$before+1,'Button created a second link instead of opening the first');
$s=$pdo->prepare('SELECT recipient_contact_id,recipient_email,expires_at FROM tenant_offer_customer_links WHERE offer_id=1 ORDER BY id DESC LIMIT 1');$s->execute();$made=$s->fetch();
repairAssert(filter_var($made['recipient_email'],FILTER_VALIDATE_EMAIL)!==false,'Button link without recipient address');
$days=(new DateTimeImmutable($made['expires_at'],new DateTimeZone('UTC')))->diff(new DateTimeImmutable('now',new DateTimeZone('UTC')))->days;repairAssert($days>=89&&$days<=90,'Button link validity is not 90 days');
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.customer_link.open'");
try{$links->openOrCreate(1,$w,1);throw new RuntimeException('Button opened without customer_link.open');}catch(DomainException){}
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.customer_link.open'");
echo "Offer customer link button (27.11.2026): token-only URL, derived token, open newest, create before first send, no duplicate, right required passed.\n";
