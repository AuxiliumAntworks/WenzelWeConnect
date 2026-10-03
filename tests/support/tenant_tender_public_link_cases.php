<?php
$entryDomainColumn=$pdo->query("SHOW COLUMNS FROM app_tenants LIKE 'entry_domain'")->fetchColumn();
if(!$entryDomainColumn){$pdo->exec('ALTER TABLE app_tenants ADD entry_domain VARCHAR(253) NULL');$pdo->exec("UPDATE app_tenants SET entry_domain=CASE code WHEN 'wenzel' THEN 'weconnect.wenzel-logistics.com' WHEN 'globalmind' THEN 'weconnect.global-mind.at' ELSE CONCAT('weconnect-',code,'.example.invalid') END");}
$publicLinks=new App\Tenancy\TenantTenderPublicLink($pdo,$root);
[$publicTender,$publicRound]=$createApprovedTender('public-link');
repairAssert(!$publicLinks->allowed(1,$w,$publicTender),'Public-link permission automatically granted');
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders.public_link',3)");
repairAssert($publicLinks->allowed(1,$w,$publicTender)&&count($publicLinks->recipients(1,$w,$publicTender))===1,'Explicit public-link permission or recipient binding ineffective');
$publicExpected=$approval->version(1,$w,$publicTender);$publicKey=bin2hex(random_bytes(16));
$blocked(fn()=>$publicLinks->create(1,$g,$publicTender,$publicRound,$publicExpected,$publicKey,1,14),'Public link crossed tenant');
$blocked(fn()=>$publicLinks->create(1,$w,$publicTender,$publicRound,$publicExpected,bin2hex(random_bytes(16)),2,14),'Foreign company contact accepted for public link');
$blocked(fn()=>$publicLinks->create(1,$w,$publicTender,$publicRound,$publicExpected,bin2hex(random_bytes(16)),3,14),'Inactive contact accepted for public link');
$publicPattern=$root.'/storage/tender_public_packages/*/*/'.$publicTender.'/*.zip';$beforePublicPackages=glob($publicPattern)?:[];
$pdo->exec("CREATE TRIGGER reject_tender_public_link BEFORE INSERT ON tenant_tender_public_links FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic public link failure'");
try{$publicLinks->create(1,$w,$publicTender,$publicRound,$publicExpected,$publicKey,1,14);throw new RuntimeException('Public-link write failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_tender_public_link');
repairAssert((glob($publicPattern)?:[])===$beforePublicPackages&&!$pdo->inTransaction(),'Failed public link left file or transaction');
$created=$publicLinks->create(1,$w,$publicTender,$publicRound,$publicExpected,$publicKey,1,14);
repairAssert((int)$created['id']>0&&is_string($created['token'])&&preg_match('/^[a-f0-9]{64}$/D',$created['token'])===1,'Public link secret invalid');
$replay=$publicLinks->create(1,$w,$publicTender,$publicRound,$publicExpected,$publicKey,1,14);
repairAssert((int)$replay['id']===(int)$created['id']&&$replay['token']===null,'Public-link replay exposed or duplicated token');
$blocked(fn()=>$publicLinks->create(1,$w,$publicTender,$publicRound,$publicExpected,$publicKey,1,30),'Changed public-link replay accepted');
$publicRow=$pdo->query('SELECT token_hash,storage_path,size_bytes,package_sha256 FROM tenant_tender_public_links WHERE id='.(int)$created['id'])->fetch();
repairAssert(hash_equals($publicRow['token_hash'],hash('sha256',$created['token']))&&!hash_equals($publicRow['token_hash'],$created['token']),'Raw bearer token persisted');
$publicUrl=$publicLinks->url($w,(int)$created['id'],$created['token']);$publicUrlParts=parse_url($publicUrl);parse_str((string)($publicUrlParts['query']??''),$publicUrlQuery);repairAssert(str_contains($publicUrl,'/portal/tender?')&&($publicUrlQuery['link']??null)===(string)$created['id']&&!isset($publicUrlQuery['token'])&&($publicUrlParts['fragment']??'')==='token='.$created['token'],'Public URL exposed or lost bearer token');
$blocked(fn()=>$publicLinks->publicAccess((int)$created['id'],str_repeat('0',64),'page','weconnect.wenzel-logistics.com'),'Wrong public token accepted');
$blocked(fn()=>$publicLinks->publicAccess((int)$created['id'],$created['token'],'page','weconnect.global-mind.at'),'Public token crossed tenant domain');
$page=$publicLinks->publicAccess((int)$created['id'],$created['token'],'page','weconnect.wenzel-logistics.com','127.0.0.1','Synthetic test');
repairAssert($page['title']==='Synthetic delivery public-link'&&!isset($page['bytes']),'Public page response invalid');
$download=$publicLinks->publicGrantAccess((int)$created['id'],hash('sha256',$created['token']),'weconnect.wenzel-logistics.com','127.0.0.1','Synthetic test');
repairAssert(str_starts_with($download['bytes'],'PK')&&hash_equals($download['package_sha256'],hash('sha256',$download['bytes'])),'Public package bytes invalid');
$listing=$publicLinks->listing(1,$w,$publicTender);repairAssert(count($listing)===1&&(int)$listing[0]['access_count']===2&&!empty($listing[0]['last_accessed_at']),'Public access proof missing');
require __DIR__.'/customer_portal_access_cases.php';
$publicPath=$root.'/storage/tender_public_packages/'.$publicRow['storage_path'];repairAssert((int)$publicRow['size_bytes']===strlen($download['bytes'])&&hash_equals($publicRow['package_sha256'],hash('sha256',$download['bytes'])),'Stored public package metadata differs');
chmod($publicPath,0600);file_put_contents($publicPath,str_repeat('X',strlen($download['bytes'])));$blocked(fn()=>$publicLinks->publicAccess((int)$created['id'],$created['token'],'download','weconnect.wenzel-logistics.com'),'Changed public package accepted');file_put_contents($publicPath,$download['bytes']);chmod($publicPath,0440);
$pdo->prepare('UPDATE tenant_tender_public_links SET expires_at=? WHERE id=?')->execute(['2000-01-01 00:00:00',(int)$created['id']]);$blocked(fn()=>$publicLinks->publicAccess((int)$created['id'],$created['token'],'page','weconnect.wenzel-logistics.com'),'Expired public link accepted');
$pdo->prepare('UPDATE tenant_tender_public_links SET expires_at=? WHERE id=?')->execute(['2099-01-01 00:00:00',(int)$created['id']]);
try{$publicLinks->revoke(1,$w,$publicTender,(int)$created['id'],'',bin2hex(random_bytes(16)));throw new RuntimeException('Empty public-link revoke reason accepted');}catch(InvalidArgumentException){}
$revokeKey=bin2hex(random_bytes(16));$pdo->exec("CREATE TRIGGER reject_tender_public_link_revoke BEFORE UPDATE ON tenant_tender_public_links FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic revoke failure'");
try{$publicLinks->revoke(1,$w,$publicTender,(int)$created['id'],'Recipient access withdrawn',$revokeKey);throw new RuntimeException('Public-link revoke rollback ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_tender_public_link_revoke');repairAssert($pdo->query('SELECT revoked_at FROM tenant_tender_public_links WHERE id='.(int)$created['id'])->fetchColumn()===null,'Failed revoke changed link');
$publicLinks->revoke(1,$w,$publicTender,(int)$created['id'],'Recipient access withdrawn',$revokeKey);$publicLinks->revoke(1,$w,$publicTender,(int)$created['id'],'Recipient access withdrawn',$revokeKey);
$blocked(fn()=>$publicLinks->revoke(1,$w,$publicTender,(int)$created['id'],'Changed reason',$revokeKey),'Changed revoke replay accepted');
$blocked(fn()=>$publicLinks->publicAccess((int)$created['id'],$created['token'],'download','weconnect.wenzel-logistics.com'),'Revoked public link accepted');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.public_link',0)");repairAssert(!$publicLinks->allowed(1,$w,$publicTender)&&count($publicLinks->listing(1,$w,$publicTender))===1,'Public-link history incorrectly required creation right');$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.public_link'");
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.documents',0)");$blocked(fn()=>$publicLinks->listing(1,$w,$publicTender),'Public-link history ignored revoked document access');$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.documents'");
echo "Tender public links: explicit rights, tenant/domain/contact binding, one-time token, immutable ZIP, expiry, access proof, rollback, replay, integrity and revocation passed.\n";

require __DIR__.'/tenant_tender_delivery_link_cases.php';
