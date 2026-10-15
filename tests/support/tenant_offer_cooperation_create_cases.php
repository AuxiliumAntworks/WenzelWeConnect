<?php
declare(strict_types=1);

$schema=App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__,2).'/_database/migrations/183_cooperation_agreements.sql'));
$pdo->exec($schema[0]);
$pdo->exec('CREATE TABLE audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(120),entity_type VARCHAR(120),entity_id VARCHAR(190),ip_address VARCHAR(64),user_agent VARCHAR(500),message TEXT,new_data LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec('ALTER TABLE wenzel_contacts ADD name VARCHAR(100), ADD role_title VARCHAR(100)');
$pdo->exec("UPDATE wenzel_contacts SET name=CASE id WHEN 11 THEN 'Own Contact' ELSE 'Foreign Contact' END");
$pdo->exec('ALTER TABLE customers ADD name_addition VARCHAR(100), ADD street VARCHAR(100), ADD street_addition VARCHAR(100), ADD zip VARCHAR(20), ADD city VARCHAR(100), ADD country_code CHAR(2), ADD email VARCHAR(100), ADD phone VARCHAR(100), ADD customer_logo_path VARCHAR(255)');
$pdo->exec('CREATE TABLE customer_contacts(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,salutation VARCHAR(30),first_name VARCHAR(80),last_name VARCHAR(80),title VARCHAR(40),position VARCHAR(100),department VARCHAR(100),email VARCHAR(100),phone VARCHAR(100),mobile VARCHAR(100)) ENGINE=InnoDB');
foreach(App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__,2).'/_database/migrations/449_tenant_cooperation_intro_settings.sql')) as $sql)$pdo->exec($sql);
$pdo->prepare('INSERT INTO tenant_cooperation_intro_settings(tenant_id,template_text,revision,updated_by) VALUES(?,?,1,1)')->execute([$w,'Wenzel KV {offer_number}']);
foreach(App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-operation-settings.sql')) as $sql){
 if(str_starts_with(trim($sql),'CREATE TABLE tenant_number_ranges') || str_starts_with(trim($sql),'CREATE TABLE tenant_number_reservations'))$pdo->exec($sql);
}
$pdo->exec("INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value) VALUES($w,'cooperations','WKV','{prefix}{yy}-{number:5}',1),($g,'cooperations','GKV','{prefix}-{yy}-{number:5}',7)");
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.cooperation.create',1)");
$pdo->exec("UPDATE offers SET status='accepted' WHERE id IN (1,2,3,4,6)");
$oldEnv=[];
foreach(['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_WORKSPACE_UI'=>'1'] as $key=>$value){$oldEnv[$key]=$_ENV[$key]??null;$_ENV[$key]=$value;}
try {
 $service=new App\Tenancy\TenantOfferCooperationCreate($pdo);
 $page=new App\Tenancy\TenantOfferCooperationPage($pdo);
 $wenzelPage=$page->data(1,$w,1,[]);
 repairAssert($wenzelPage['state']==='create' && $wenzelPage['internalSignatoryLabel']==='Wenzel / Unterschrift'
  && $wenzelPage['introText']==='Wenzel KV OWN-CREATOR' && $wenzelPage['backUrl']==='/system/offers/show?tenant='.$w.'&id=1',
  'Wenzel KV page lost tenant intro, existing label or return target');
 $postPage=$page->data(1,$w,1,[],['intro_text'=>'Unveränderte offene Eingabe','customer_signatory_manual'=>'A','wenzel_signatory_manual'=>'B'],true);
 repairAssert($postPage['introText']==='Unveränderte offene Eingabe' && !$postPage['errors'],'Open KV form input was overwritten');
 $pdo->exec("UPDATE offers SET status='draft' WHERE id=1");
 repairAssert($page->data(1,$w,1,[])['state']==='unavailable','Unaccepted KV page was made creatable');
 $pdo->exec("UPDATE offers SET status='accepted' WHERE id=1");
 $input=['intro_text'=>'Synthetic intro','customer_contact_id'=>'0','wenzel_contact_id'=>'11',
  'customer_signatory_manual'=>'Customer Name','wenzel_signatory_manual'=>'Wenzel Name'];
 $create=static fn(int $offer=1,int $actor=1,?int $tenant=null,array $data=[])=>$service->create($actor,$tenant??$w,$offer,$data?:$input,'192.0.2.1','Synthetic');
 $state=static fn()=>serialize([$pdo->query('SELECT * FROM cooperation_agreements ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM tenant_number_ranges ORDER BY tenant_id')->fetchAll(),$pdo->query('SELECT * FROM tenant_number_reservations ORDER BY id')->fetchAll()]);
 $reject=static function(callable $call,string $type=DomainException::class)use($state):void{$before=$state();try{$call();throw new LogicException('Expected denial');}catch(Throwable $error){repairAssert($error instanceof $type,'Unexpected cooperation denial '.get_class($error).': '.$error->getMessage());}repairAssert($before===$state(),'Denied cooperation creation changed agreement, audit or counter');};
 $reject(fn()=>$create(4));$reject(fn()=>$create(3));$reject(fn()=>$create(6));
 $reject(fn()=>$create(1,1,$g));
 $reject(fn()=>$create(1,1,$w,['intro_text'=>'','customer_signatory_manual'=>'A','wenzel_signatory_manual'=>'B']));
 $reject(fn()=>$create(1,1,$w,['intro_text'=>'Text','customer_contact_id'=>999,'customer_signatory_manual'=>'A','wenzel_signatory_manual'=>'B']));
 $reject(fn()=>$create(1,1,$w,['intro_text'=>[]]),InvalidArgumentException::class);
 $reject(fn()=>$create(1,1,$w,['customer_signatory_manual'=>'A']),InvalidArgumentException::class);
 $reject(fn()=>$create(1,1,$w,['intro_text'=>null]),InvalidArgumentException::class);
 $pdo->exec("UPDATE offers SET status='draft' WHERE id=1");$reject(fn()=>$create());$pdo->exec("UPDATE offers SET status='accepted' WHERE id=1");
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.cooperation.create',0)");$reject(fn()=>$create());$reject(fn()=>$page->data(1,$w,1,[]));$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject(fn()=>$create());$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec("CREATE TRIGGER cooperation_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
 $reject(fn()=>$create(),PDOException::class);$pdo->exec('DROP TRIGGER cooperation_audit_failure');
 $expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
 $reject(fn()=>$service->create(1,$w,1,$input,'192.0.2.1','Synthetic',str_repeat('0',64)),App\Tenancy\PermissionConflict::class);
 $pdo->exec("UPDATE offers SET title='Changed while KV form was open' WHERE id=1");
 $reject(fn()=>$service->create(1,$w,1,$input,'192.0.2.1','Synthetic',$expected),App\Tenancy\PermissionConflict::class);
 $expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
 $number=$service->create(1,$w,1,$input,'192.0.2.1','Synthetic',$expected);repairAssert(preg_match('/^WKV[0-9]{2}-00001$/',$number)===1,'Wenzel tenant counter not used');
 $row=$pdo->query('SELECT * FROM cooperation_agreements WHERE offer_id=1')->fetch();
 repairAssert($row['agreement_number']===$number && $row['original_offer_number']==='OWN-CREATOR' && $row['intro_text']==='Synthetic intro' && $row['customer_signatory_name']==='Customer Name' && $row['wenzel_signatory_name']==='Wenzel Name' && (int)$row['created_by']===1,'Agreement fields differ from legacy contract');
 $audit=$pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();$data=json_decode((string)$audit['new_data'],true);
 repairAssert($audit['event_type']==='offer.cooperation.created' && $audit['entity_id']==='1' && $data['agreement_number']===$number && $data['tenant_id']===$w,'Create audit incorrect');
 repairAssert($create()===$number && (int)$pdo->query('SELECT COUNT(*) FROM cooperation_agreements WHERE offer_id=1')->fetchColumn()===1,'Duplicate created a second agreement');
 repairAssert($page->data(1,$w,1,[])['state']==='existing','Existing KV page offered a duplicate form');
 repairAssert((int)$pdo->query("SELECT next_value FROM tenant_number_ranges WHERE tenant_id=$w AND kind='cooperations'")->fetchColumn()===2,'Counter advanced incorrectly');
 $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
 $foreignPage=$page->data(3,$g,4,[]);
 repairAssert($foreignPage['state']==='create' && $foreignPage['internalSignatoryLabel']==='GlobalMind / Unterschrift'
  && $foreignPage['introText']===str_replace('{offer_number}',(string)$foreignPage['offer']['offer_number'],App\Services\CooperationTemplateService::defaultTemplate()),
  'Other tenant inherited Wenzel intro or label');
 $foreignInput=['intro_text'=>'Separate tenant','customer_contact_id'=>'0','wenzel_contact_id'=>'0',
  'customer_signatory_manual'=>'Foreign Customer','wenzel_signatory_manual'=>'Global Sysadmin'];
 $foreignNumber=$create(4,3,$g,$foreignInput);
 repairAssert(preg_match('/^GKV-[0-9]{2}-00007$/',$foreignNumber)===1 &&
  (int)$pdo->query("SELECT next_value FROM tenant_number_ranges WHERE tenant_id=$g AND kind='cooperations'")->fetchColumn()===8,
  'Sysadmin or separate tenant cooperation counter failed');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');
 $reject(fn()=>$create(3,3,$w));
 $pdo->exec('DELETE FROM roles WHERE id=90');
 repairAssert(!$pdo->inTransaction(),'Cooperation create left a transaction open');
 echo "Offer cooperation create: separate tenant numbers, original fields, acceptance, rights, Sysadmin/revocation, duplicate and atomic audit rollback passed.\n";
} finally {
 foreach($oldEnv as $key=>$value){if($value===null)unset($_ENV[$key]);else $_ENV[$key]=$value;}
 $pdo->exec("UPDATE offers SET status='draft' WHERE id IN (1,2,3,4,6)");
 $pdo->exec('DROP TABLE audit_logs');$pdo->exec('DROP TABLE cooperation_agreements');
 $pdo->exec('DROP TABLE tenant_cooperation_intro_audit');$pdo->exec('DROP TABLE tenant_cooperation_intro_settings');
 $pdo->exec('DROP TABLE customer_contacts');
 $pdo->exec('ALTER TABLE customers DROP COLUMN name_addition, DROP COLUMN street, DROP COLUMN street_addition, DROP COLUMN zip, DROP COLUMN city, DROP COLUMN country_code, DROP COLUMN email, DROP COLUMN phone, DROP COLUMN customer_logo_path');
 $pdo->exec('DROP TABLE tenant_number_reservations');$pdo->exec('DROP TABLE tenant_number_ranges');
 $pdo->exec('ALTER TABLE wenzel_contacts DROP COLUMN name, DROP COLUMN role_title');
}
