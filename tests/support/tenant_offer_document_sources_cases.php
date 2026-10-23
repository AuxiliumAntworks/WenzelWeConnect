<?php
declare(strict_types=1);
$checks=[];
$assert=static function(bool $ok,string $name)use(&$checks):void{repairAssert($ok,$name);$checks[]=$name;};
$deny=static function(string $name,callable $call)use($assert):void{try{$call();}catch(DomainException){$assert(true,$name);return;}throw new RuntimeException('Expected denial: '.$name);};
$clear=static function():void{foreach(['columnCache','tableCache','requestColumnCache','requestTableCache'] as $p)(new ReflectionProperty(App\Core\DatabaseSchema::class,$p))->setValue(null,null);};
$pdo->exec('CREATE TABLE offer_documents(id INT PRIMARY KEY,offer_id INT UNSIGNED,document_type VARCHAR(40),file_name VARCHAR(255),mime_type VARCHAR(120),file_size BIGINT,file_path VARCHAR(500),archive_event VARCHAR(40),created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("INSERT INTO offer_documents VALUES(1,1,'attachment','Original.eml','message/rfc822',20,'not-read.eml',NULL,'2026-10-19 10:00:00'),(2,1,'pdf','Historic.pdf','application/pdf',200,'not-read.pdf','sent','2026-10-19 10:00:00'),(3,4,'pdf','Foreign.pdf','application/pdf',300,'foreign.pdf','sent','2026-10-19 11:00:00')");
$pdo->exec('CREATE TABLE lead_documents(id INT PRIMARY KEY,lead_id BIGINT UNSIGNED,original_name VARCHAR(255),file_size BIGINT,uploaded_by INT,created_at DATETIME) ENGINE=InnoDB');
$insert=$pdo->prepare("INSERT INTO leads(id,tenant_id,customer_id,offer_id,responsible_user_id,lead_type_code,status_code,subject,source,created_at,deleted_at) VALUES(?,?,?,?,1,'mail','completed',?,'manual','2026-10-19 10:00:00',?)");
foreach([[101,$w,1,1,'Own lead',null],[102,$w,2,1,'Historical other customer',null],[103,$w,1,1,'Deleted lead','2026-10-19 11:00:00'],[104,$g,1,1,'Conflicting tenant',null],[105,null,1,1,'Unassigned',null],[106,$w,1,3,'Other offer',null]]as$row)$insert->execute($row);
$insert=$pdo->prepare("INSERT INTO lead_documents VALUES(?,?,?,100,?,'2026-10-19 12:00:00')");
foreach([[11,101,'Own.txt',1],[12,102,'Historic.txt',2],[13,103,'Deleted.txt',999],[14,104,'Foreign.txt',1],[15,105,'Unassigned.txt',1],[16,106,'Other.txt',1]]as$row)$insert->execute($row);
$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES(?,1,'offers','action.offers.documents.view',1)")->execute([$w]);
$oldEnv=$_ENV;$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
$reader=new App\Tenancy\TenantOfferDocumentSources($pdo);$read=static fn()=> $reader->data(1,$w,1);
$state=static function()use($pdo):array{$result=[];foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)as$table){$rows=$pdo->query('SELECT * FROM `'.str_replace('`','``',$table).'`')->fetchAll(PDO::FETCH_ASSOC);$rows=array_map(static fn($r)=>json_encode($r,JSON_THROW_ON_ERROR),$rows);sort($rows);$result[$table]=$rows;}return $result;};
try {
 $before=$state();$pdo->record=true;$actual=$read();$pdo->record=false;
 $assert($state()===$before,'all synthetic tables unchanged');
 foreach($pdo->statements as$sql)repairAssert(preg_match('/^\s*(SELECT|SHOW|SET TRANSACTION)\b/i',$sql)===1,'Unexpected write: '.$sql);
 $assert(true,'only read and transaction-isolation SQL');
 // Exact reference queries from the downloaded production OfferDocumentService::page().
 $q=$pdo->prepare('SELECT o.id,o.customer_id,o.offer_number,o.title,c.name customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:id LIMIT 1');$q->execute([':id'=>1]);
 $assert($actual['documentOffer']===$q->fetch(PDO::FETCH_ASSOC),'production header projection identical');
 $q=$pdo->prepare('SELECT * FROM offer_documents WHERE offer_id=:offer_id ORDER BY created_at DESC,id DESC');$q->execute([':offer_id'=>1]);
 $assert($actual['offerDocuments']===$q->fetchAll(PDO::FETCH_ASSOC),'production direct files/archive fields and order identical');
 $q=$pdo->prepare('SELECT d.*,l.id lead_id,l.subject lead_subject,l.status_code lead_status_code,u.name uploaded_by_name,l.deleted_at lead_deleted_at FROM lead_documents d INNER JOIN leads l ON l.id=d.lead_id LEFT JOIN users u ON u.id=d.uploaded_by WHERE l.offer_id=:offer_id ORDER BY d.created_at DESC,d.id DESC');$q->execute([':offer_id'=>1]);$legacy=$q->fetchAll(PDO::FETCH_ASSOC);
 $expected=array_values(array_filter($legacy,static fn($r)=>in_array((int)$r['id'],[11,12,13],true)));
 $assert($actual['relatedLeadDocuments']===$expected,'permitted lead rows and reverse-ID tie order identical');
 $assert(count($legacy)===5&&count($actual['relatedLeadDocuments'])===3,'foreign and unassigned leads excluded without ownership inference');
 $assert($actual['relatedLeadDocuments'][0]['lead_deleted_at']!==null,'deleted lead history retained');
 $assert($actual['relatedLeadDocuments'][0]['uploaded_by_name']===null,'missing historical uploader retained');
 $assert($actual['relatedLeadDocuments'][1]['lead_subject']==='Historical other customer','historic customer change retained within tenant');
 $assert($actual['relatedLeadDocumentsReady']&&$actual['tenantId']===$w&&$actual['offerId']===1,'context and readiness returned');
 foreach([0,3,4,5,6]as$id)$deny('offer boundary '.$id,fn()=>$reader->data(1,$w,$id));
 $deny('wrong tenant',fn()=>$reader->data(1,$g,1));
 foreach(['view','documents.view']as$action){$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$action',0)");$deny('revoked '.$action,$read);$pdo->exec('DELETE FROM tenant_user_action_overrides');}
 $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deny('locked account',$read);$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$deny('membership revoked',$read);$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
 $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
 $assert($reader->data(3,$w,1)===$actual,'global sysadmin without grants or membership');
 $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('locked sysadmin',fn()=>$reader->data(3,$w,1));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$deny('global sysadmin role revoked',fn()=>$reader->data(3,$w,1));
 $pdo->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w");$deny('technical workspace disabled',$read);$pdo->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w");
 $_ENV['APP_ENV']='production';$deny('production gate remains disabled',$read);$_ENV['APP_ENV']='local';
 $pdo->beginTransaction();$caught=false;try{$read();}catch(LogicException){$caught=true;}$assert($caught&&$pdo->inTransaction(),'caller transaction preserved');$pdo->rollBack();
 $pdo->exec('RENAME TABLE offer_documents TO source_saved_documents');$caught=false;try{$read();}catch(PDOException){$caught=true;}$assert($caught&&!$pdo->inTransaction(),'query failure rolls back own snapshot');$pdo->exec('RENAME TABLE source_saved_documents TO offer_documents');
 $writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $before=$read();$pdo->beforeSources=static function()use($writer,$w):void{$writer->beginTransaction();$writer->exec("UPDATE offers SET title='Concurrent header' WHERE id=1;UPDATE offer_documents SET file_name='Concurrent.pdf' WHERE id=2;UPDATE leads SET subject='Concurrent lead' WHERE id=101;UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$writer->commit();};
 $assert($read()===$before,'two-connection coherent header files leads and rights snapshot');
 $deny('next request sees concurrent revocation',$read);$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
 $next=$read();$assert($next['documentOffer']['title']==='Concurrent header'&&$next['offerDocuments'][0]['file_name']==='Concurrent.pdf'&&$next['relatedLeadDocuments'][2]['lead_subject']==='Concurrent lead','next snapshot sees committed data');
 $pdo->exec('ALTER TABLE leads DROP COLUMN deleted_at');$clear();$assert($read()['relatedLeadDocuments'][0]['lead_deleted_at']===null,'legacy schema without soft deletion retains null field');
 $pdo->exec('RENAME TABLE lead_documents TO source_saved_lead_documents');$clear();$missing=$read();$assert(!$missing['relatedLeadDocumentsReady']&&$missing['relatedLeadDocuments']===[]&&count($missing['offerDocuments'])===2,'missing optional lead schema keeps warning and direct files');
 $assert(!$pdo->inTransaction(),'no transaction leaked');
 echo json_encode(['count'=>count($checks),'passed'=>$checks,'server_reference_parity'=>true,'production_route_changed'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
} finally {if($pdo->inTransaction())$pdo->rollBack();$_ENV=$oldEnv;}
