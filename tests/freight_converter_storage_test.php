<?php
declare(strict_types=1);
namespace App\Core {final class Database {public static \PDO $connection;public static function pdo():\PDO{return self::$connection;}public static function optionalPdo():?\PDO{return null;}}}
namespace {
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\{FreightConverterStore,FreightConverterFiles,FreightConverterTemplates};
use App\Database\MigrationRunner;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function denied(callable $fn,string $message):void{try{$fn();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict|JsonException){return;}throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Unsafe database runtime');
$pdoClass=in_array('--audited',$argv,true)?App\Core\AuditedPDO::class:PDO::class;
$pdo=new $pdoClass('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
check(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not synthetic socket-only database');
$fixture=dirname(__DIR__).'/freight-test-fixture.json';
if(in_array('--drop',$argv,true)){$cfg=json_decode(file_get_contents($fixture),true);check((bool)preg_match('/^weconnect_freight_[a-f0-9]{12}$/D',$cfg['database']),'Invalid fixture');$pdo->exec('DROP DATABASE `'.$cfg['database'].'`');unlink($fixture);echo "Fixture dropped\n";exit;}
$db='weconnect_freight_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');$pdo->exec('USE `'.$db.'`');App\Core\Database::$connection=$pdo;
$keep=false;$dir=sys_get_temp_dir().'/'.$db;mkdir($dir,0700);
try {
 $pdo->exec("CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20),name VARCHAR(100),username VARCHAR(100)) ENGINE=InnoDB;
 CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(30)) ENGINE=InnoDB;
 CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB;
 CREATE TABLE app_tenants(id INT PRIMARY KEY,code VARCHAR(30),access_enabled INT) ENGINE=InnoDB;
 CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(20),PRIMARY KEY(user_id,tenant_id)) ENGINE=InnoDB;
 INSERT INTO users VALUES(7,'active','Werner Moritz','werner'),(8,'active','Anna Beispiel','anna'),(9,'active','Global Admin','admin'),(10,'active','Fremder Benutzer','fremd'),(11,'blocked','Blocked Admin','block'),(12,'active','Weitere Person','weitere');
 INSERT INTO app_tenants VALUES(3,'wenzel',1),(4,'foreign',1);
 INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin');INSERT INTO user_roles VALUES(9,1),(10,2),(11,1);
 INSERT INTO user_tenant_memberships VALUES(7,3,'active'),(8,3,'active'),(10,4,'active'),(12,3,'active');");
 $pdo->exec("CREATE TABLE tenant_roles(id INT PRIMARY KEY,tenant_id INT,code VARCHAR(100)); CREATE TABLE tenant_user_roles(user_id INT,tenant_id INT,role_id INT,PRIMARY KEY(user_id,tenant_id,role_id)); INSERT INTO tenant_roles VALUES(1,3,'admin'),(2,4,'admin'); INSERT INTO tenant_user_roles VALUES(7,3,1),(10,4,2);");
 $pdo->exec("CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(255),main_customer_number VARCHAR(100),city VARCHAR(100),zip VARCHAR(20),street VARCHAR(200),country_code VARCHAR(10),uid_number VARCHAR(100),email VARCHAR(200),address_quality_status VARCHAR(50),address_quality_reason VARCHAR(200),address_quality_source VARCHAR(100));
 CREATE TABLE customer_tenant_relations(customer_id INT,tenant_id INT,status VARCHAR(20),default_processor_contact_id INT,default_sales_contact_id INT,PRIMARY KEY(tenant_id,customer_id));
 INSERT INTO customers VALUES(101,'Umicore Testkunde','400056','Hoboken','2660','Teststraße 1','BE','BE123','test@example.invalid','','',''),(102,'Sehr langer Testkunde mit mehreren Niederlassungen und Partnern GmbH','001234','Graz','8010','Beispielweg 2','AT','','','','',''),(103,'Gesperrter Testkunde','987654','Graz','8010','','AT','','','','',''),(104,'Archivierter Testkunde','456789','Graz','8010','','AT','','','','','');
 INSERT INTO customer_tenant_relations VALUES(101,3,'active',NULL,NULL),(101,4,'blocked',NULL,NULL),(103,3,'blocked',NULL,NULL),(103,4,'active',NULL,NULL),(104,3,'archived',NULL,NULL);");
 for($i=200;$i<225;$i++)$pdo->prepare('INSERT INTO customers(id,name,main_customer_number,city,zip) VALUES(?,?,?,?,?)')->execute([$i,'Mengentest '.$i,(string)$i,'Teststadt','1234']);
 $migration=MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/469_freight_converter_storage.sql').file_get_contents(dirname(__DIR__).'/_database/migrations/470_freight_converter_templates.sql').file_get_contents(dirname(__DIR__).'/_database/migrations/471_freight_converter_document_templates.sql'));
 foreach([1,2] as $_)foreach($migration as $sql)$pdo->exec($sql);
 $runner=new MigrationRunner($pdo,dirname(__DIR__).'/_database/migrations');
 check(count($runner->migrateSelected(['469_freight_converter_storage.sql','470_freight_converter_templates.sql','471_freight_converter_document_templates.sql'],true))===3,'Selected preview');
 $runner->migrateSelected(['469_freight_converter_storage.sql','470_freight_converter_templates.sql','471_freight_converter_document_templates.sql']);
 check($runner->migrateSelected(['469_freight_converter_storage.sql','470_freight_converter_templates.sql','471_freight_converter_document_templates.sql'])===[],'Selected migration replay');
 check((int)$pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn()===3,'Unrelated migration history touched');
 if ($pdo instanceof App\Core\AuditedPDO) {App\Core\Audit::ensureChangeLogStorage($pdo);$pdo->exec('ALTER TABLE change_logs AUTO_INCREMENT=1000');}
 putenv('TENANT_WORKSPACE_UI=0');$_SESSION=[];$session=[];$store=new FreightConverterStore($pdo);$files=new FreightConverterFiles($pdo,$dir);
 if(in_array('--fixture',$argv,true)){file_put_contents($fixture,json_encode(['database'=>$db,'directory'=>$dir]));$keep=true;echo "Synthetic browser fixture: ".$fixture."\n";exit;}
 $templates=new FreightConverterTemplates($pdo);
 $catalog=$templates->listing(7,$session);check(count($catalog['templates'])===23&&$catalog['canManage'],'Wenzel admin template catalog');
 check(!$templates->listing(8,$session)['canManage'],'Normal member may edit templates');
 check($templates->listing(9,$session)['canManage'],'Global sysadmin without membership');
 foreach($catalog['templates'] as $template)check($templates->validate($template,FreightConverterTemplates::values($template))===[],'Built-in template fails form validation: '.$template['id']);
 $base=$catalog['templates'][0];$values=FreightConverterTemplates::values($base);$values['name']='Synthetische Vorlage';$values['signatur']='SYNTHETIC CUSTOMER';$values['regel__auftraggeber']='QA Kunde';
 foreach([8,10,11] as $actor)denied(fn()=>$templates->save($actor,$session,$base['id'],0,$values),'Unauthorized template write');
 $templates->save(7,$session,$base['id'],0,$values);
 $changed=$templates->listing(8,$session)['templates'][0];check($changed['name']===$values['name']&&$changed['regeln']['auftraggeber']['wert']==='QA Kunde'&&$changed['_revision']===1,'Template values shared and reloaded');
 check($store->load(8,$session)['templates'][0]['signatur']==='SYNTHETIC CUSTOMER','Converter consumes saved templates');
 denied(fn()=>$templates->save(7,$session,$base['id'],0,$values),'Stale template version');
 $pdo->exec('DELETE FROM tenant_user_roles WHERE user_id=7');denied(fn()=>$templates->save(7,$session,$base['id'],1,$values),'Revoked Wenzel admin');$pdo->exec('INSERT INTO tenant_user_roles VALUES(7,3,1)');
 $bad=$values;$bad['name']='';check(isset($templates->validate($base,$bad)['name']),'Required field validation');denied(fn()=>$templates->save(7,$session,$base['id'],1,$bad),'Empty name saved');
 $bad=$values;$bad['regeln']=[];denied(fn()=>$templates->save(7,$session,$base['id'],1,$bad),'Executable rule mutation');
 denied(fn()=>$templates->save(9,$session,'testformular',0,$values),'Hidden test template modified');
 $pdo->exec("CREATE TRIGGER template_fail BEFORE INSERT ON freight_converter_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic template rollback'");
 try{$templates->save(7,$session,$base['id'],1,$values);throw new RuntimeException('Expected template rollback');}catch(PDOException){}
 check($templates->listing(7,$session)['templates'][0]['_revision']===1,'Template log failure not atomic');$pdo->exec('DROP TRIGGER template_fail');
 $templates->save(9,$session,$base['id'],1,$values,true);
 $reset=$templates->listing(7,$session)['templates'][0];check($reset['name']===$base['name']&&$reset['_revision']===2,'Sysadmin reset to defaults');
 check((int)$pdo->query("SELECT COUNT(*) FROM freight_converter_events WHERE event_type='template.saved'")->fetchColumn()===2,'Template event count');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=9');denied(fn()=>$templates->save(9,$session,$base['id'],2,$values),'Revoked sysadmin template writer');$pdo->exec('INSERT INTO user_roles VALUES(9,1)');
 $pdo->exec("UPDATE users SET status='blocked' WHERE id=7");denied(fn()=>$templates->save(7,$session,$base['id'],2,$values),'Blocked Wenzel administrator');$pdo->exec("UPDATE users SET status='active' WHERE id=7");
 $pdo->exec("UPDATE user_tenant_memberships SET status='inactive' WHERE user_id=7");denied(fn()=>$templates->save(7,$session,$base['id'],2,$values),'Revoked Wenzel membership');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=7");
 $plan=$pdo->query("EXPLAIN SELECT template_id,revision,values_json,updated_at FROM freight_converter_templates WHERE tenant_id=3 ORDER BY template_id LIMIT 100")->fetch();check($plan['key']==='PRIMARY','Template query missing tenant index');
 echo "Templates: OK — 23 visible, Wenzel admin/Sysadmin, normal read-only, revoke, CAS, shared runtime, defaults reset, atomic audit, forbidden rule/test mutations\n";
 $umicore=array_values(array_filter($templates->listing(7,$session)['templates'],fn($t)=>$t['id']==='umicore-bleidispo'))[0];
 $oldValues=FreightConverterTemplates::values($umicore);unset($oldValues['auftraggeberGp']);
 $pdo->prepare('INSERT INTO freight_converter_templates(tenant_id,template_id,values_json) VALUES(?,?,?)')->execute([3,'umicore-bleidispo',json_encode($oldValues)]);
 $loadGp=fn()=>array_values(array_filter($templates->listing(7,$session)['templates'],fn($t)=>$t['id']==='umicore-bleidispo'))[0];
 check($loadGp()['auftraggeberGp']==='400056','Legacy template load default GP');
 $oldValues['fest__auftraggeber']='Geänderter Altkunde';$pdo->prepare('UPDATE freight_converter_templates SET values_json=? WHERE tenant_id=3 AND template_id=?')->execute([json_encode($oldValues),'umicore-bleidispo']);
 check($loadGp()['auftraggeberGp']===''&&$loadGp()['_legacyGpLookup'],'Legacy changed payer must keep its old lookup');
 $gpValues=FreightConverterTemplates::values($umicore);$gpValues['auftraggeberGp']='004567';$templates->save(7,$session,'umicore-bleidispo',0,$gpValues);
 check($loadGp()['auftraggeberGp']==='004567'&&empty($loadGp()['_legacyGpLookup']),'Explicit GP persisted exactly, including leading zeroes');
 foreach(['x123','12','1234567890123'] as $invalidGp){$bad=$gpValues;$bad['auftraggeberGp']=$invalidGp;check(isset($templates->validate($umicore,$bad)['auftraggeberGp']),'GP validation');denied(fn()=>$templates->save(7,$session,'umicore-bleidispo',1,$bad),'Invalid GP saved');}
 $gpValues['auftraggeberGp']='';$templates->save(7,$session,'umicore-bleidispo',1,$gpValues);check($loadGp()['auftraggeberGp']==='','Cleared GP persisted');
 $templates->save(9,$session,'umicore-bleidispo',2,$gpValues,true);check($loadGp()['auftraggeberGp']==='400056','GP reset');
 echo "Template GP: OK — legacy rows, changed legacy payer, leading zeroes, validation, save/clear/reset\n";
 // Every template shape must accept the new field and legacy rows without it.
 $allGp=$templates->listing(7,$session)['templates'];
 $pdo->beginTransaction();
 foreach($allGp as $t){$v=FreightConverterTemplates::values($t);unset($v['auftraggeberGp'],$v['customerId']);$pdo->prepare('INSERT INTO freight_converter_templates(tenant_id,template_id,values_json) VALUES(3,?,?) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json)')->execute([$t['id'],json_encode($v)]);}
 $legacyAll=$templates->listing(7,$session)['templates'];
 foreach($legacyAll as $t)check(array_key_exists('auftraggeberGp',$t),'Missing legacy GP field '.$t['id']);
 // Fixed rule payers (not only fest arrays) must retain changed historical names.
 $v=FreightConverterTemplates::values($allGp[0]);unset($v['auftraggeberGp']);$v['regel__auftraggeber']='Historisch geändert';
 $pdo->prepare('UPDATE freight_converter_templates SET values_json=? WHERE tenant_id=3 AND template_id=?')->execute([json_encode($v),$allGp[0]['id']]);
 $legacyRule=$templates->listing(7,$session)['templates'][0];check($legacyRule['auftraggeberGp']===''&&$legacyRule['_legacyGpLookup'],'Changed rule payer compatibility');$pdo->rollBack();
 foreach($allGp as $t){
  $v=FreightConverterTemplates::values($t);$v['auftraggeberGp']='001234';$templates->save(7,$session,$t['id'],$t['_revision'],$v);
 }
 foreach($templates->listing(8,$session)['templates'] as $t)check($t['auftraggeberGp']==='001234','GP save/reload '.$t['id']);
 foreach($allGp as $t)$templates->save(9,$session,$t['id'],$t['_revision']+1,[],true);
 echo "All template GP: OK — 23 fields, old rows, changed fixed-rule payer, save/reload/reset across all template shapes\n";
 $customers=new App\Services\FreightConverterCustomers($pdo);
 foreach([7,8,9] as $actor)check(count($customers->search($actor,$session,'Umicore'))===1,'Authorized customer lookup');
 foreach([10,11] as $actor)denied(fn()=>$customers->search($actor,$session,'Umicore'),'Unauthorized customer lookup');
 check($customers->search(7,$session,'Gesperrter')===[]&&$customers->search(7,$session,'Archivierter')===[],'Wenzel operational restrictions');
 check(count($customers->search(7,$session,'Mengentest'))===20,'Bounded customer lookup');
 check(count($customers->search(7,$session,'400056'))===1&&count($customers->search(7,$session,'Umicore Hoboken'))===1,'Number/place token search');
 check($customers->search(7,$session,'%_')===[],'LIKE wildcard escaping');
 denied(fn()=>$customers->search(7,$session,str_repeat('x',201)),'Unbounded search');
 check(array_keys($customers->search(7,$session,'Umicore')[0])===['id','name','number','place','subline'],'Minimal public identity payload');
 $t=array_values(array_filter($templates->listing(7,$session)['templates'],fn($t)=>$t['id']==='umicore-bleidispo'))[0];$v=FreightConverterTemplates::values($t);$v['customerId']='102';
 $templates->save(7,$session,$t['id'],$t['_revision'],$v);
 $row=$pdo->query("SELECT values_json,revision FROM freight_converter_templates WHERE tenant_id=3 AND template_id='umicore-bleidispo'")->fetch();$stored=json_decode($row['values_json'],true);check($stored['customerId']==='102'&&$stored['auftraggeberGp']==='400056','Link saved without changing payer');
 $payload=json_decode($pdo->query("SELECT payload_json FROM freight_converter_events WHERE event_type='template.saved' ORDER BY id DESC LIMIT 1")->fetchColumn(),true);check($payload['after']['customerId']==='102','Customer link audited');
 $v['customerId']='103';denied(fn()=>$templates->save(7,$session,$t['id'],(int)$row['revision'],$v),'Blocked customer linked');
 $v['customerId']='999999';denied(fn()=>$templates->save(9,$session,$t['id'],(int)$row['revision'],$v),'Missing customer linked by sysadmin');
 $pdo->exec("UPDATE customer_tenant_relations SET status='blocked' WHERE tenant_id=3 AND customer_id=101");$v['customerId']='101';denied(fn()=>$templates->save(7,$session,$t['id'],(int)$row['revision'],$v),'Revoked customer availability');
 check($customers->selected(3,101)['name']==='Umicore Testkunde','Historical selection remains displayable');
 $v['customerId']='';$templates->save(7,$session,$t['id'],(int)$row['revision'],$v);$pdo->exec("UPDATE customer_tenant_relations SET status='active' WHERE tenant_id=3 AND customer_id=101");
 $plan=$pdo->query("EXPLAIN SELECT c.id,cr.status FROM customers c LEFT JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=3 WHERE c.id=101")->fetchAll();foreach($plan as $part)check($part['key']==='PRIMARY','Customer selection key missing');
 echo "Customer links: OK — scoped search/access, 20-result bound, escaped terms, save/remove/audit, missing/blocked/revoked selection, fixed GP unchanged, indexed selection\n";
 $first=$store->load(7,$session);check($first['initials']==='WM'&&$first['revision']===0,'Initials from user');
 $input=['requestId'=>bin2hex(random_bytes(16)),'revision'=>0,'values'=>['wenzelKonverterGP'=>json_encode(['kunde'=>['nr'=>'12345','name'=>'Kunde','t'=>1]]),'reviews'=>json_encode(['hash|tpl|0'=>['k'=>'FORGED','t'=>1]])]];
 $result=$store->save(7,$session,7,$input);$saved=json_decode($result['reviews'],true);
 check($saved['hash|tpl|0']['k']==='WM'&&$saved['hash|tpl|0']['actor']===7&&$saved['hash|tpl|0']['t']>1,'Server stamps review identity and time');
 check($store->save(7,$session,7,$input)===$result,'Idempotent retry');
 $bad=$input;$bad['values']['reviews']='{}';denied(fn()=>$store->save(7,$session,7,$bad),'Request-key payload mismatch accepted');
 $bad['requestId']=bin2hex(random_bytes(16));denied(fn()=>$store->save(7,$session,7,$bad),'Stale parallel revision accepted');
 foreach([10,11] as $actor){denied(fn()=>$store->load($actor,$session),'Foreign/blocked access');denied(fn()=>$store->save($actor,$session,$actor,$input),'Foreign/blocked write');}
 denied(fn()=>$store->load(8,$session,7),'Cross-user access');check($store->load(9,$session,7)['revision']===1,'Global Sysadmin without grant');denied(fn()=>$store->load(9,$session,999),'Invalid owner accepted');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=9');denied(fn()=>$store->load(9,$session,7),'Revoked global role');$pdo->exec('INSERT INTO user_roles VALUES(9,1)');
 $pdo->exec("UPDATE users SET status='blocked' WHERE id=7");denied(fn()=>$store->save(7,$session,7,$input),'Blocked writer');$pdo->exec("UPDATE users SET status='active' WHERE id=7");
 $pdo->exec("UPDATE user_tenant_memberships SET status='inactive' WHERE user_id=7");denied(fn()=>$store->load(7,$session),'Revoked member');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=7");
 $input['requestId']=bin2hex(random_bytes(16));$input['revision']=1;$input['values']['reviews']=$result['reviews'];
 $input['export']=['format'=>'import','csv'=>"\xEF\xBB\xBFA;B\r\n1;2\r\n",'rows'=>[['reviewKey'=>'hash|tpl|0','fields'=>['exportiert','probe.csv','Allgemein','Ref','27.10.2026','Ladeort','Entladeort','','','Notiz;mit Separator']]]];
 $export=$store->save(7,$session,7,$input);$csv=$store->protocol(7,$session,7,$export['eventId']);
 check(str_contains($csv,'WM')&&!str_contains($csv,'FORGED')&&str_contains($csv,'"Notiz;mit Separator"'),'Protocol identity and escaping');
 check($store->protocol(7,$session,7,$export['eventId'],true)===$input['export']['csv'],'Exact stored CSV');
 denied(fn()=>$store->protocol(8,$session,8,$export['eventId']),'Cross-user protocol');
 check(count($store->events(7,$session,7))===1,'Protocol listing');
 $input['revision']=2;$input['requestId']=bin2hex(random_bytes(16));unset($input['export']);$input['values']['wenzelKonverterExporte_v1']='{}';
 $pdo->exec("CREATE TRIGGER freight_fail BEFORE INSERT ON freight_converter_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic rollback'");
 try{$store->save(7,$session,7,$input);throw new RuntimeException('Expected rollback');}catch(PDOException){}
 check($store->load(7,$session)['revision']===2,'Event failure rolled back state');
 $stream=fopen('php://temp','w+');fwrite($stream,"A;B\r\n1;2\r\n");rewind($stream);
 try{$files->upload(7,$session,7,'probe.csv',$stream);throw new RuntimeException('Expected file rollback');}catch(PDOException){}
 check(count(glob($dir.'/*'))===0,'File rollback removes physical original');$pdo->exec('DROP TRIGGER freight_fail');
 rewind($stream);$file=$files->upload(7,$session,7,'probe.csv',$stream);rewind($stream);$duplicate=$files->upload(7,$session,7,'renamed.csv',$stream);
 check($file['id']===$duplicate['id']&&count(glob($dir.'/*'))===1,'Hash deduplication');
 check(file_get_contents($files->file(7,$session,7,$file['id'])['path'])==="A;B\r\n1;2\r\n",'Original bytes preserved');
 denied(fn()=>$files->file(8,$session,8,$file['id']),'Cross-user original');check($files->file(9,$session,7,$file['id'])['file_size']===10,'Global original access');
 foreach(['../x.csv','x.php',"a\nb.csv"] as $name)denied(fn()=>$files->upload(7,$session,7,$name,$stream),'Unsafe filename accepted');
 $bad=$input;$bad['values']['reviews']='{"__proto__":{"k":"X","t":1}}';denied(fn()=>$store->save(7,$session,7,$bad),'Prototype key accepted');
 // Reusable document templates use safe mappings, current admin rights and atomic audit.
 $docs=new App\Services\FreightConverterDocumentTemplates($pdo);$d=$docs::empty();$d['name']='Testdokument';$d['signatur']='SYNTHETIC';$d['quelle']='excel';$d['customerId']='102';$d['auftraggeberGp']='004567';$d['regeln']['gewicht']=['typ'=>'vorlagenfeld','art'=>'spalte','wert'=>'Weight','zeilen'=>1];$id='document-'.bin2hex(random_bytes(16));
 foreach([8,10,11] as $actor)denied(fn()=>$docs->save($actor,$session,3,$id,0,$d,$file['id']),'Unauthorized document template');
 denied(fn()=>$docs->save(7,$session,4,$id,0,$d,$file['id']),'Wrong document tenant');
 denied(fn()=>$docs->save(8,$session,3,$id,0,$d,$file['id']),'Other user original accepted');
 $forged=$d;$forged['regeln']['gewicht']=['typ'=>'regex','muster'=>'(a+)+'];check(isset($docs::errors($forged)['rule-gewicht']),'Executable mapping accepted');
 $bad=$d;$bad['regeln']['adr']=['typ'=>'vorlagenfeld','art'=>'fest','wert'=>'Unklar','zeilen'=>1];check(isset($docs::errors($bad)['rule-adr']),'Invalid fixed ADR accepted');
 $bad=$d;$bad['regeln']['gewicht']['wert']=implode('|',range(1,11));check(isset($docs::errors($bad)['rule-gewicht']),'Too many sources accepted');
 $docs->save(7,$session,3,$id,0,$d,$file['id']);$saved=$docs->effective(3)[0];check($saved['id']===$id&&$saved['_revision']===1&&$saved['auftraggeberGp']==='004567'&&$saved['customerId']==='102','Document creation and reload');
 check(count($templates->listing(8,$session)['templates'])===24&&count($store->load(8,$session)['templates'])===25,'Custom template not shared with converter');check($docs->effective(4)===[],'Tenant document leak');
 denied(fn()=>$docs->save(7,$session,3,$id,0,$d,$file['id']),'Duplicate create / stale document');
 $pdo->exec("CREATE TRIGGER doc_fail BEFORE INSERT ON freight_converter_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic document rollback'");
 try{$docs->save(9,$session,3,$id,1,$d,0);throw new RuntimeException('Expected document rollback');}catch(PDOException){}check($docs->effective(3)[0]['_revision']===1,'Document event rollback');$pdo->exec('DROP TRIGGER doc_fail');
 $d['name']='Geändert';$docs->save(9,$session,3,$id,1,$d,0);check($docs->effective(3)[0]['name']==='Geändert','Sysadmin document update without membership');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=9');denied(fn()=>$docs->save(9,$session,3,$id,2,$d,0),'Revoked document Sysadmin');$pdo->exec('INSERT INTO user_roles VALUES(9,1)');
 $pdo->exec('DELETE FROM tenant_user_roles WHERE user_id=7');denied(fn()=>$docs->save(7,$session,3,$id,2,$d,0),'Revoked document admin');$pdo->exec('INSERT INTO tenant_user_roles VALUES(7,3,1)');
 $bad=$d;$bad['customerId']='103';denied(fn()=>$docs->save(7,$session,3,$id,2,$bad,0),'Blocked document customer');
 $bad=$d;$bad['quelle']='pdf';$bad['regeln']['gewicht']['art']='label';denied(fn()=>$docs->save(7,$session,3,$id,2,$bad,0),'Changed source format without new original');
 $plan=$pdo->query("EXPLAIN SELECT template_id,revision,definition_json,updated_at FROM freight_converter_document_templates WHERE tenant_id=3 ORDER BY template_id LIMIT 201")->fetch();check($plan['key']==='PRIMARY','Document tenant index');
 echo "Document templates: OK — migration replay, create/edit/load, converter integration, live rights/revocation, tenant scope, CAS, safe mapping allowlist, source and customer validation, atomic audit, indexed bounded listing\n";
 $pdo->exec('UPDATE app_tenants SET access_enabled=0 WHERE id=3');denied(fn()=>$store->load(9,$session),'Disabled tenant accepted');
 echo "Freight DB: OK — repeat migration, initials, review stamping, CAS, replay, tenant/user boundaries, Sysadmin/revocation, atomic rollback, protocol/CSV, originals/dedup/traversal\n";
} finally {if(!$keep){$pdo->exec('DROP DATABASE `'.$db.'`');foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);}}
}
