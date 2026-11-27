<?php
require __DIR__.'/OfferShowDataServiceOverviewReference.php';
require __DIR__.'/OfferPreviousVersionsServiceOverviewReference.php';
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
$addOverviewColumns=static function(string $table,array $columns)use($pdo):void{
 $known=array_column($pdo->query('SHOW COLUMNS FROM '.$table)->fetchAll(),'Field');
 foreach($columns as$name=>$type)if(!in_array($name,$known,true))$pdo->exec('ALTER TABLE '.$table.' ADD `'.$name.'` '.$type);
 App\Core\DatabaseSchema::cachedColumns($pdo,$table,true);
};
$addOverviewColumns('customers',['street'=>'VARCHAR(180)','zip'=>'VARCHAR(40)','city'=>'VARCHAR(100)','country_code'=>'VARCHAR(5)','email'=>'VARCHAR(180)','phone'=>'VARCHAR(80)']);
$addOverviewColumns('customer_contacts',['salutation'=>'VARCHAR(40)','title'=>'VARCHAR(80)','position'=>'VARCHAR(100)','department'=>'VARCHAR(100)','phone'=>'VARCHAR(80)','mobile'=>'VARCHAR(80)']);
$addOverviewColumns('offers',['created_by'=>'INT','customer_address_id'=>'INT','version_root_id'=>'INT','version_number'=>'INT','email'=>'VARCHAR(180)','phone'=>'VARCHAR(80)','public_access_token'=>'CHAR(48) NULL','public_access_enabled'=>'TINYINT DEFAULT 0']);
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_customer_contacts(id INT PRIMARY KEY,offer_id INT,customer_contact_id INT,is_primary INT,receive_email INT,sort_order INT)');
$pdo->exec('CREATE TABLE IF NOT EXISTS customer_addresses(id INT PRIMARY KEY,customer_id INT,address_type VARCHAR(30),label VARCHAR(100),name VARCHAR(100),street VARCHAR(100),zip VARCHAR(20),city VARCHAR(100),country_code VARCHAR(5),is_active INT)');
$addOverviewColumns('customer_addresses',['is_active'=>'INT DEFAULT 1']);
$addOverviewColumns('offer_customer_contacts',['created_at'=>'DATETIME','updated_at'=>'DATETIME']);
$pdo->exec('ALTER TABLE offer_customer_contacts MODIFY id INT AUTO_INCREMENT, ADD UNIQUE KEY overview_contact(offer_id,customer_contact_id)');
$pdo->exec("UPDATE customers SET name='Firma &amp; Partner',street='Hauptstraße 1',zip='8010',city='Graz',country_code='AT',email='main@example.invalid',phone='+43 1 111' WHERE id=1");
$pdo->exec("INSERT INTO customer_contacts(id,customer_id,first_name,last_name,email,status,salutation,title,position,department,phone,mobile) VALUES(9940,1,'Max','Muster','max@example.invalid','active','Herr','DI','Leitung','Einkauf','+43 1 222','+43 660 222'),(9941,1,'Ada','Beispiel','ada@example.invalid','active','Frau','','Vertrieb','Büro','+43 1 333',''),(9942,2,'Fremd','Kontakt','foreign@example.invalid','active','','','','','','')");
$pdo->exec("INSERT INTO customer_addresses(id,customer_id,address_type,label,name,street,zip,city,country_code,is_active) VALUES(9940,1,'branch','Niederlassung','Filiale &amp; Partner','Nebenstraße 2','5020','Salzburg','AT',1),(9941,1,'branch','Alt','Historische Filiale','Altstraße 3','4020','Linz','AT',0),(9942,2,'branch','Fremd','Fremdes Unternehmen','NO LEAK','0000','Fremd','DE',1)");
$pdo->exec("INSERT INTO offers(id,tenant_id,customer_id,offer_number,title,status,offer_company_id,customer_contact_id,customer_address_id,created_by,version_root_id,version_number,project_name,offer_date,email,phone) VALUES
 (9940,$w,1,'TEST-9940','Titel &amp; mehr','draft',1,9940,NULL,1,9940,3,'Projekt &amp; mehr','2026-10-07','',''),
 (9941,$w,1,'TEST-9941','V1','draft',1,NULL,NULL,1,9940,1,'','2026-10-01','',''),
 (9942,$w,1,'TEST-9942','V2','draft',1,NULL,NULL,2,9940,2,'','2026-10-02','',''),
 (9943,$g,1,'FOREIGN-9943','Fremd','draft',1,NULL,NULL,1,9940,9,'','2026-10-03','',''),
 (9944,$w,1,'HIDDEN-9944','Papierkorb','draft',1,NULL,NULL,1,9940,8,'','2026-10-04','','')");
$pdo->exec("UPDATE offers SET hidden_at=NOW() WHERE id=9944");
$pdo->exec("INSERT INTO tenant_offer_assignments VALUES($w,9940,1),($w,9941,1),($w,9942,1)");
$pdo->exec("INSERT INTO offer_customer_contacts(id,offer_id,customer_contact_id,is_primary,receive_email,sort_order) VALUES(9940,9940,9940,1,1,10),(9941,9940,9941,0,0,20),(9942,9940,9942,0,1,30)");
$pdo->exec("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(1,$w,'offers','action.offers.view',1) ON DUPLICATE KEY UPDATE is_allowed=1");
$pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='own' WHERE tenant_id=$w AND role_id=1");
$pdo->exec("INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES('company',1,$w) ON DUPLICATE KEY UPDATE owner_tenant_id=$w");
$overview=new App\Tenancy\TenantOfferShowOverview($pdo);
$overviewState=static function()use($pdo):string{
 $state=['tables'=>$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)];
 foreach(['offers','offer_companies','customers','customer_contacts','customer_addresses','offer_customer_contacts','tenant_offer_resources','tenant_offer_resource_grants','tenant_offer_assignments','tenant_offer_creators'] as$table){$rows=$pdo->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);usort($rows,fn($a,$b)=>strcmp(serialize($a),serialize($b)));$state[$table]=$rows;}
 return serialize($state);
};
$readOverview=static function()use($overview,$w,$overviewState):array{$before=$overviewState();$r=$overview->data(1,$w,9940);repairAssert($before===$overviewState(),'Overview performed schema/backfill/data writes');return $r;};
$actionRights=$readOverview()['offerActionRights'];
repairAssert(count($actionRights)===count(App\Tenancy\TenantOfferShowRights::ACTIONS)
    && $actionRights['edit']===true && $actionRights['pdf.open']===true
    && $actionRights['customer_link.open']===false,
    'Full-view action grants do not match the current object permissions');
$pdo->exec("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(1,$w,'offers','action.offers.edit',0) ON DUPLICATE KEY UPDATE is_allowed=0");
repairAssert($readOverview()['offerActionRights']['edit']===false,
    'Full-view edit control ignored a live action revocation');
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.edit'");
$pdo->exec("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(1,$w,'offers','action.offers.link.send',0) ON DUPLICATE KEY UPDATE is_allowed=0");
repairAssert($readOverview()['offerPortalMode']==='unavailable',
    'Unregistered customer link was revealed after link-action denial');
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.link.send'");
$portal=$readOverview();
// 25.11.2026: the former link-management page is gone; without a viewable link the button is disabled.
repairAssert($portal['offerPortalMode']==='unavailable' && $portal['offerPortalUrl']==='' && $portal['offerPortalReady']===false,
    'Missing reusable link still points to the removed management page');
$pdo->exec('CREATE TABLE tenant_offer_public_links(token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,tenant_id INT NOT NULL,offer_id INT NOT NULL,is_enabled TINYINT NOT NULL)');
$legacyToken=str_repeat('a',48);
$pdo->prepare('UPDATE offers SET public_access_token=?,public_access_enabled=1 WHERE id=9940')->execute([$legacyToken]);
$pdo->prepare('INSERT INTO tenant_offer_public_links VALUES(?,?,?,1)')->execute([hash('sha256',$legacyToken),$w,9940]);
$_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
$pdo->exec("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(1,$w,'offers','action.offers.customer_link.open',1) ON DUPLICATE KEY UPDATE is_allowed=1");
$existing=$readOverview();
repairAssert($existing['offerPortalMode']==='existing'
    && str_contains($existing['offerPortalUrl'],'/angebot?token='.$legacyToken),
    'Active registered legacy customer link was not opened read-only');
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.link.send'");
repairAssert($readOverview()['offerPortalMode']==='existing',
    'Existing customer link incorrectly requires the separate send right');
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.link.send'");
$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');
repairAssert($readOverview()['offerPortalMode']==='unavailable',
    'Revoked legacy customer link was exposed');
$pdo->exec('DELETE FROM tenant_offer_public_links');
$pdo->exec('UPDATE offers SET public_access_token=NULL,public_access_enabled=0 WHERE id=9940');
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.customer_link.open'");
unset($_ENV['TENANT_PUBLIC_OFFER_LINKS']);
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.link.send'");
$_ENV['TENANT_WORKSPACE_UI']='1';
$fullSession=[];
$full=(new App\Tenancy\TenantOfferFullPageData($pdo))->data(1,$w,9940,
    ['actor'=>1,'tenant'=>$w,'workspace'=>'synthetic-overview'],
    $fullSession,'<input name="_csrf" value="synthetic">',[],
    '/system/offers/show?id=9940');
repairAssert((int)$full['id']===9940 && (int)$full['o']['id']===9940
    && isset($full['blockRemovalLinks'],$full['offerActionRights'])
    && $full['offerPortalMode']==='unavailable' && !$pdo->inTransaction(),
    'Full-page data contract lost authorized overview, actions or transaction boundary');
$_GET=[];
$_SESSION=$fullSession;
require_once dirname(__DIR__,2).'/app/Helpers/admin.php';
$fullHtml=(new App\Views\ViewRenderer())->render('offers/show',$full);
repairAssert(str_contains($fullHtml,'Angebot TEST-9940')
    && str_contains($fullHtml,'Angebotsaktionen')
    && str_contains($fullHtml,'Kundenlink'),
    'Authorized complete original offer view did not render from tenant data');
$readOnly=$full;
$readOnly['offerActionRights']['edit']=false;
$readOnly['offerActionRights']['comments.view']=false;
$readOnly['o']['internal_note']='synthetic private note';
$readOnly['processorContact']=$readOnly['salesContact']=null;
$readOnly['dispatcherContacts']=[];
$readOnlyHtml=(new App\Views\ViewRenderer())->render('offers/show',$readOnly);
repairAssert(!str_contains($readOnlyHtml,'synthetic private note')
    && !str_contains($readOnlyHtml,'Jetzt festlegen')
    && !str_contains($readOnlyHtml,'id="offer-comments"'),
    'Read-only full view disclosed internal note or edit controls');
unset($_ENV['TENANT_WORKSPACE_UI']);
$comparisons=0;
foreach(['main','branch','inactive-branch','foreign-address-fallback','missing-address','missing-owner','no-contact','no-company','explicit-channels']as$case){
 $pdo->exec("UPDATE offers SET offer_company_id=1,customer_contact_id=9940,customer_address_id=NULL,created_by=1,email='',phone='' WHERE id=9940");
 if($case==='branch')$pdo->exec('UPDATE offers SET customer_address_id=9940 WHERE id=9940');
 if($case==='inactive-branch')$pdo->exec('UPDATE offers SET customer_address_id=9941 WHERE id=9940');
 if($case==='foreign-address-fallback')$pdo->exec('UPDATE offers SET customer_address_id=9942 WHERE id=9940');
 if($case==='missing-address')$pdo->exec('UPDATE offers SET customer_address_id=999999 WHERE id=9940');
 if($case==='missing-owner')$pdo->exec('UPDATE offers SET created_by=NULL WHERE id=9940');
 if($case==='no-company')$pdo->exec('UPDATE offers SET offer_company_id=NULL WHERE id=9940');
 if($case==='no-contact')$pdo->exec('UPDATE offers SET customer_contact_id=NULL WHERE id=9940');
 if($case==='explicit-channels')$pdo->exec("UPDATE offers SET email='offer@example.invalid',phone='+43 1 444' WHERE id=9940");
 $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
 try{
  $expected=(new App\Services\OfferShowDataServiceOverviewReference())->offer($pdo,9940);
  $contacts=App\Services\OfferCustomerContactService::forOffer($pdo,9940);
  $_ENV['TENANT_OFFER_READS']='0';$versions=(new App\Services\OfferPreviousVersionsServiceOverviewReference())->forOffer($pdo,$expected);
 }finally{$_ENV['TENANT_OFFER_READS']='1';$pdo->rollBack();}
 $actual=$readOverview();repairAssert($actual['o']===$expected&&$actual['offerCustomerContacts']===$contacts&&$actual['offerPreviousVersions']===$versions&&!$actual['offerPreviousVersionsError'],'Existing overview contract differs: '.$case);$comparisons++;
 repairAssert(array_column($actual['offerCustomerContacts'],'id')===[9940,9941],'Contact order or company boundary changed');
 repairAssert(array_column($actual['offerPreviousVersions'],'id')===[9942,9941],'Version order/hidden/tenant filter changed');
}
$pdo->exec('UPDATE offers SET customer_contact_id=9940,customer_address_id=NULL,created_by=1 WHERE id=9940');
// Historical offer with no primary association: match the old GET backfill's display without writing.
$pdo->exec('DELETE FROM offer_customer_contacts WHERE id=9940');
$oldAssociations=$pdo->query('SELECT * FROM offer_customer_contacts ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$_ENV['TENANT_OFFER_READS']='0';
try{$expectedContacts=App\Services\OfferCustomerContactService::forOffer($pdo,9940);}finally{$_ENV['TENANT_OFFER_READS']='1';}
repairAssert(array_column($expectedContacts,'id')===[9940,9941],'Reference primary association backfill did not run');
$pdo->exec('DELETE FROM offer_customer_contacts');
foreach($oldAssociations as$row){$q='INSERT INTO offer_customer_contacts (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',array_fill(0,count($row),'?')).')';$pdo->prepare($q)->execute(array_values($row));}
repairAssert($readOverview()['offerCustomerContacts']===$expectedContacts,'Missing primary association changed displayed contacts');$comparisons++;
$pdo->exec('INSERT INTO offer_customer_contacts(id,offer_id,customer_contact_id,is_primary,receive_email,sort_order) VALUES(9940,9940,9940,0,0,99)');
$pdo->beginTransaction();try{$expectedContacts=App\Services\OfferCustomerContactService::forOffer($pdo,9940);}finally{$pdo->rollBack();}
repairAssert($readOverview()['offerCustomerContacts']===$expectedContacts,'Existing non-primary/email-disabled association was overwritten virtually');$comparisons++;
$pdo->exec('UPDATE offer_customer_contacts SET is_primary=1,receive_email=1,sort_order=10 WHERE id=9940');
$pdo->exec("DELETE FROM tenant_offer_assignments WHERE tenant_id=$w AND offer_id=9942");
repairAssert(array_column($readOverview()['offerPreviousVersions'],'id')===[9941],'Object-restricted version leaked');
$pdo->exec("UPDATE offers SET version_root_id=9943 WHERE id=9940");$broken=$readOverview();repairAssert($broken['offerPreviousVersionsError']&&$broken['offerPreviousVersions']===[]&&(int)$broken['o']['id']===9940,'Broken foreign family leaked or suppressed independent header');$pdo->exec('UPDATE offers SET version_root_id=9940 WHERE id=9940');
$deniedOverview=static function(callable $call,string $type=DomainException::class)use($overviewState):void{$before=$overviewState();try{$call();throw new LogicException('Expected denial');}catch(Throwable $e){repairAssert($e instanceof $type,'Unexpected denial: '.get_class($e).' '.$e->getMessage());}repairAssert($before===$overviewState(),'Denied overview wrote data');};
foreach([fn()=>$overview->data(1,$g,9940),fn()=>$overview->data(1,$w,9943),fn()=>$overview->data(1,$w,9944)]as$call)$deniedOverview($call);
$pdo->exec("INSERT INTO tenant_offer_assignments VALUES($w,9944,1)");
$deniedOverview(fn()=>$overview->data(1,$w,9944));
$pdo->exec("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(1,$w,'offers','action.offers.trash.view',1) ON DUPLICATE KEY UPDATE is_allowed=1");
$hidden=$overview->data(1,$w,9944);
repairAssert((int)$hidden['o']['id']===9944 && !empty($hidden['o']['hidden_at'])
    && $hidden['offerPortalMode']==='unavailable',
    'Authorized historical trash offer did not retain its full read-only detail');
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.trash.view'");
$pdo->exec("DELETE FROM tenant_offer_assignments WHERE tenant_id=$w AND offer_id=9944 AND user_id=1");
$pdo->exec('UPDATE offers SET customer_contact_id=9942 WHERE id=9940');$deniedOverview(fn()=>$overview->data(1,$w,9940));$pdo->exec('UPDATE offers SET customer_contact_id=9940 WHERE id=9940');
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='company' AND resource_id=1");
try{$deniedOverview(fn()=>$overview->data(1,$w,9940));$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('company',1,$w,1,NOW())");$readOverview();$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='company' AND resource_id=1 AND tenant_id=$w");$deniedOverview(fn()=>$overview->data(1,$w,9940));}finally{$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$w WHERE resource_kind='company' AND resource_id=1");}
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deniedOverview(fn()=>$overview->data(1,$w,9940));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.view'");$deniedOverview(fn()=>$overview->data(1,$w,9940));
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
try{repairAssert(array_column($readOverview()['offerPreviousVersions'],'id')===[9942,9941],'Sysadmin lost unassigned versions');$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deniedOverview(fn()=>$overview->data(1,$w,9940));$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$deniedOverview(fn()=>$overview->data(1,$w,9940));}finally{$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.view'");}
$pdo->beginTransaction();try{$deniedOverview(fn()=>$overview->data(1,$w,9940),LogicException::class);}finally{$pdo->rollBack();}
$_ENV['APP_ENV']='production';$deniedOverview(fn()=>$overview->data(1,$w,9940));$_ENV['APP_ENV']='local';
// A second real connection updates shared data after the authorized snapshot has started.
$other=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$before=$readOverview();
OfferOverviewTestPdo::$beforeHeader=static function()use($other):void{$other->beginTransaction();try{$other->exec("UPDATE customers SET name='New Company' WHERE id=1");$other->exec("UPDATE customer_contacts SET first_name='New Contact' WHERE id=9940");$other->commit();}catch(Throwable $e){$other->rollBack();throw $e;}};
$during=$overview->data(1,$w,9940);repairAssert($during===$before,'Read mixed customer/contact generations');
$after=$readOverview();repairAssert($after['o']['customer_name']==='New Company'&&$after['o']['contact_first_name']==='New Contact','Next snapshot missed current shared data');
// Preserve the existing optional-contact failure fallback without concealing the independent header.
$pdo->exec('RENAME TABLE offer_customer_contacts TO overview_contacts_temporarily_absent');
try{$optional=$overview->data(1,$w,9940);repairAssert($optional['offerCustomerContacts']===[]&&(int)$optional['o']['id']===9940,'Optional contact failure suppressed header');}finally{$pdo->exec('RENAME TABLE overview_contacts_temporarily_absent TO offer_customer_contacts');}
// Engine-enforced read-only scope: even an accidental downstream write cannot succeed.
$prevented=false;OfferOverviewTestPdo::$beforeHeader=static function(PDO $db)use(&$prevented):void{try{$db->exec("UPDATE offers SET title='FORBIDDEN' WHERE id=9940");}catch(PDOException $e){repairAssert((int)($e->errorInfo[1]??0)===1792,'Write did not fail with read-only transaction error');$prevented=true;}};
$readOverview();repairAssert($prevented,'Overview snapshot allowed a downstream write');
echo "Offer overview: $comparisons exact native header/contact/version references; read-only engine, concurrent snapshot, shared customers, branch fallback, versions/tenant/object/account/Sysadmin/company grants passed.\n";
