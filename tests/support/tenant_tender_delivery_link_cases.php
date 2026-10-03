<?php
// Runs after the existing delivery/public-link fixtures; all transports are in memory.
[$linkTender,$linkRound]=$createApprovedTender('automatic-link');
$linkExpected=$approval->version(1,$w,$linkTender);$linkKey=bin2hex(random_bytes(16));
$linkBody=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'{download.url} · gültig bis {{download.expires_at}}']]]],JSON_THROW_ON_ERROR);
$linkCount=static fn():int=>(int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_public_links WHERE tender_id='.$linkTender)->fetchColumn();
$filesBefore=glob($root.'/storage/tender_public_packages/*/*/'.$linkTender.'/*.zip')?:[];
repairAssert($linkCount()===0,'Opening a tender created a link');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.public_link',0)");
$blocked(fn()=>$delivery->send(1,$w,$linkTender,$linkRound,$linkExpected,$linkKey,1,'Link test',$linkBody),'Automatic link bypassed explicit denial');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.public_link'");
$before=count($transport->messages);$transport->fail=false;
$pdo->exec("CREATE TRIGGER reject_delivery_link_attempt BEFORE INSERT ON tenant_tender_deliveries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic rollback after link'");
try{$delivery->send(1,$w,$linkTender,$linkRound,$linkExpected,$linkKey,1,'Link test',$linkBody);throw new RuntimeException('Rollback ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_delivery_link_attempt');
repairAssert($linkCount()===0&&count($transport->messages)===$before&&(glob($root.'/storage/tender_public_packages/*/*/'.$linkTender.'/*.zip')?:[])===$filesBefore,'Failed send left link/file or contacted transport');
$sendTime=time();
repairAssert($delivery->send(1,$w,$linkTender,$linkRound,$linkExpected,$linkKey,1,'Link test',$linkBody)==='sent','Automatic linked send failed');
$linkRow=$pdo->query('SELECT * FROM tenant_tender_public_links WHERE tender_id='.$linkTender)->fetch();
$message=$transport->messages[$before];
$dom=Dom\HTMLDocument::createFromString($message->body,LIBXML_NOERROR);$anchor=$dom->getElementsByTagName('a')->item(0);$linkUrl=$anchor?->getAttribute('href')??'';
repairAssert($message->html&&$anchor->textContent==='Ergebnisdokumente öffnen'&&str_contains($anchor->getAttribute('style'),'display:inline-block'),'Generated customer URL is not a labeled mail button');
parse_str(parse_url($linkUrl,PHP_URL_QUERY),$linkQuery);parse_str(parse_url($linkUrl,PHP_URL_FRAGMENT),$linkFragment);
repairAssert((int)$linkQuery['link']===(int)$linkRow['id']&&hash_equals($linkRow['token_hash'],hash('sha256',$linkFragment['token'])),'Wrong link token');
$expiry=(new DateTimeImmutable($linkRow['expires_at'],new DateTimeZone('UTC')))->getTimestamp();
repairAssert(abs($expiry-($sendTime+14*86400))<10,'Validity did not start at dispatch');
repairAssert($linkRow['recipient_email']===$message->to&&(int)$linkRow['recipient_contact_id']===1,'Recipient not inherited from mail');
$downloadBytes=$publicLinks->publicAccess((int)$linkRow['id'],$linkFragment['token'],'download','weconnect.wenzel-logistics.com')['bytes'];
repairAssert($message->attachments===[]&&$message->format==='text','Document link mail has attachments');
repairAssert(hash('sha256',$downloadBytes)===$pdo->query('SELECT package_sha256 FROM tenant_tender_deliveries WHERE tender_id='.$linkTender)->fetchColumn(),'Download differs from delivery evidence');
repairAssert($delivery->send(1,$w,$linkTender,$linkRound,$linkExpected,$linkKey,1,'Link test',$linkBody)==='sent'&&$linkCount()===1&&count($transport->messages)===$before+1,'Repeat send duplicated link/mail');
repairAssert($pdo->query('SELECT expires_at FROM tenant_tender_public_links WHERE id='.$linkRow['id'])->fetchColumn()===$linkRow['expires_at'],'Replay extended validity');
$blocked(fn()=>$publicLinks->publicAccess((int)$linkRow['id'],$linkFragment['token'],'download','weconnect.global-mind.at'),'Automatic link crossed domains');

// Model historic independently generated ZIPs: identical entries, different ZIP timestamps.
$legacyZipTimestamp=static function(array $link) use($pdo,$root):void {
 $path=$root.'/storage/tender_public_packages/'.$link['storage_path'];$before=file_get_contents($path);chmod($path,0600);$zip=new ZipArchive();
 repairAssert($zip->open($path)===true,'Legacy ZIP fixture cannot open archive');
 $entries=[];
 for($i=0;$i<$zip->numFiles;$i++){
  $entries[$zip->getNameIndex($i)]=$zip->getFromIndex($i);
  repairAssert($zip->setMtimeIndex($i,946684800),'Legacy ZIP timestamp fixture failed');
 }
 repairAssert($zip->close(),'Legacy ZIP fixture cannot close archive');
 chmod($path,0440);clearstatcache(true,$path);$bytes=file_get_contents($path);repairAssert($before!==$bytes,'Legacy ZIP fixture did not change metadata');
 repairAssert($zip->open($path)===true,'Legacy ZIP fixture cannot reopen archive');
 foreach($entries as $name=>$content)repairAssert($zip->getFromName($name)===$content,'Legacy ZIP fixture changed document content');
 $zip->close();
 $pdo->prepare('UPDATE tenant_tender_public_links SET size_bytes=?,package_sha256=? WHERE id=?')->execute([strlen($bytes),hash('sha256',$bytes),(int)$link['id']]);
};

foreach(['confirmed_sent','confirmed_failed'] as $resolution){
 [$unclearTender,$unclearRound]=$createApprovedTender('link-'.$resolution);$unclearKey=bin2hex(random_bytes(16));$transport->fail=true;
 repairAssert($delivery->send(1,$w,$unclearTender,$unclearRound,$approval->version(1,$w,$unclearTender),$unclearKey,1,'Uncertain link',$linkBody)==='uncertain','Missing uncertain link attempt');
 $attempt=$delivery->history(1,$w,$unclearTender)[0];$unclearLink=$pdo->query('SELECT * FROM tenant_tender_public_links WHERE tender_id='.$unclearTender)->fetch();
 $legacyZipTimestamp($unclearLink);
 $resolveKey=bin2hex(random_bytes(16));
 repairAssert($delivery->reconcile(1,$w,$unclearTender,(int)$attempt['id'],$resolution,'Synthetic outcome',$resolveKey)===($resolution==='confirmed_sent'?'sent':'failed'),'Link reconciliation failed');
 $after=$pdo->query('SELECT expires_at,revoked_at FROM tenant_tender_public_links WHERE id='.$unclearLink['id'])->fetch();
 repairAssert($after['expires_at']===$unclearLink['expires_at'],'Late confirmation restarted validity');
 repairAssert(($after['revoked_at']!==null)===($resolution==='confirmed_failed'),'Failed attempt link not revoked or sent link revoked');
}
$transport->fail=false;

[$sysLinkTender,$sysLinkRound]=$createApprovedTender('sysadmin-link');$sysLinkExpected=$approval->version(1,$w,$sysLinkTender);
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
$pdo->exec("UPDATE users SET status='locked' WHERE id=99");
$blocked(fn()=>$delivery->send(99,$w,$sysLinkTender,$sysLinkRound,$sysLinkExpected,bin2hex(random_bytes(16)),1,'Sysadmin link',$linkBody),'Locked sysadmin sent linked mail');
$pdo->exec("UPDATE users SET status='active' WHERE id=99; DELETE FROM user_roles WHERE user_id=99");
$blocked(fn()=>$delivery->send(99,$w,$sysLinkTender,$sysLinkRound,$sysLinkExpected,bin2hex(random_bytes(16)),1,'Sysadmin link',$linkBody),'Revoked sysadmin sent linked mail');
$pdo->exec('INSERT INTO user_roles(user_id,role_id) VALUES(99,99)');
repairAssert($delivery->send(99,$w,$sysLinkTender,$sysLinkRound,$approval->version(99,$w,$sysLinkTender),bin2hex(random_bytes(16)),1,'Sysadmin link',$linkBody)==='sent','Global sysadmin without membership/grants denied');
$pdo->exec('DELETE FROM user_roles WHERE user_id=99');
echo "Tender automatic delivery links: send-time validity, mail recipient, labeled button, exact ZIP, atomic rollback/files, replay, domain boundary, uncertainty, failed revoke and live sysadmin checks passed.\n";

// Use the existing configured validity rather than a hard-coded 14 days.
$createdSettingsTable=!$pdo->query("SHOW TABLES LIKE 'offer_settings'")->fetchColumn();
if($createdSettingsTable)$pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value TEXT,is_active TINYINT)');
$oldValidity=$pdo->query("SELECT setting_value,is_active FROM offer_settings WHERE setting_key='tender_final_documents_link_valid_days'")->fetch();
$pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES('tender_final_documents_link_valid_days','30',1) ON DUPLICATE KEY UPDATE setting_value='30',is_active=1");
(new ReflectionProperty(App\Services\SettingsReader::class,'cache'))->setValue(null,null);
[$configuredTender,$configuredRound]=$createApprovedTender('configured-validity');
$dispatch=time();
repairAssert($delivery->send(1,$w,$configuredTender,$configuredRound,$approval->version(1,$w,$configuredTender),bin2hex(random_bytes(16)),1,'Configured link',$linkBody)==='sent','Configured validity send failed');
$configuredExpiry=$pdo->query('SELECT expires_at FROM tenant_tender_public_links WHERE tender_id='.$configuredTender)->fetchColumn();
repairAssert(abs((new DateTimeImmutable($configuredExpiry,new DateTimeZone('UTC')))->getTimestamp()-$dispatch-30*86400)<10,'Configured validity ignored');
if($oldValidity)$pdo->prepare("UPDATE offer_settings SET setting_value=?,is_active=? WHERE setting_key='tender_final_documents_link_valid_days'")->execute([$oldValidity['setting_value'],$oldValidity['is_active']]);
else $pdo->exec("DELETE FROM offer_settings WHERE setting_key='tender_final_documents_link_valid_days'");
if($createdSettingsTable)$pdo->exec('DROP TABLE offer_settings');
(new ReflectionProperty(App\Services\SettingsReader::class,'cache'))->setValue(null,null);
echo "Tender configured customer-link validity passed.\n";

$legacyZipTimestamp($linkRow);
$legacyDownload=$publicLinks->publicAccess((int)$linkRow['id'],$linkFragment['token'],'download','weconnect.wenzel-logistics.com');
repairAssert(hash('sha256',$legacyDownload['bytes'])!==hash('sha256',$downloadBytes),'Legacy ZIP fixture must differ from the historical mail attachment');
require __DIR__.'/tenant_tender_revoked_resend_cases.php';

require __DIR__.'/tenant_tender_file_selection_cases.php';
