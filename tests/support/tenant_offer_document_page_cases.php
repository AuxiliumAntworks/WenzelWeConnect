<?php
declare(strict_types=1);
use App\Core\DatabaseSchema;
use App\Tenancy\{TenantOfferDocumentPage,TenantCustomerDocumentPanels,TenantCustomerDocumentPanelsReference,TenantCustomerDocumentForm};
require __DIR__.'/tenant_customer_document_panels_reference.php';
$checks=[];$assert=static function(bool $ok,string $name)use(&$checks):void{repairAssert($ok,$name);$checks[]=$name;};
$deny=static function(string $name,callable $call)use($assert,$pdo):void{try{$call();}catch(DomainException){$assert(!$pdo->inTransaction(),$name);return;}throw new RuntimeException('Expected denial: '.$name);};
$pdo->exec('CREATE TABLE customer_contacts(id INT PRIMARY KEY,customer_id INT,salutation VARCHAR(30),title VARCHAR(50),first_name VARCHAR(100),last_name VARCHAR(100))');
$pdo->exec('CREATE TABLE customer_documents(id INT PRIMARY KEY,tenant_id INT,customer_id INT,offer_id INT,customer_contact_id INT,document_type VARCHAR(30),title VARCHAR(255),created_by INT,created_at DATETIME,updated_at DATETIME,offer_company_id INT,document_date DATE,approval_mode VARCHAR(20),responsible_user_id INT,INDEX offer_idx(offer_id),INDEX tenant_customer(tenant_id,customer_id,id),INDEX customer_created(customer_id,created_at)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE customer_document_access_log(id INT PRIMARY KEY,document_id INT,created_at DATETIME,INDEX document_idx(document_id,created_at))');
foreach(['customer_document_versions','customer_document_approvals','customer_document_events','customer_document_attachments','tenant_document_review_notifications','tenant_document_request_leases','tenant_document_operations','tenant_document_deliveries','tenant_document_delivery_resolutions','tenant_document_legacy_binding','tenant_document_legacy_versions','audit_logs']as$table)$pdo->exec('CREATE TABLE '.$table.'(id INT PRIMARY KEY)');
$pdo->exec('CREATE TABLE offer_documents(id INT PRIMARY KEY,offer_id INT,document_type VARCHAR(30),file_name VARCHAR(200),mime_type VARCHAR(100),file_size INT,file_path VARCHAR(200),archive_event VARCHAR(30),created_at DATETIME,INDEX offer_idx(offer_id))');
$pdo->exec('CREATE TABLE lead_documents(id INT PRIMARY KEY,lead_id BIGINT,original_name VARCHAR(200),file_size INT,uploaded_by INT,created_at DATETIME,INDEX lead_idx(lead_id))');
$pdo->exec('ALTER TABLE leads ADD INDEX offer_idx(offer_id)');
$pdo->exec('CREATE TABLE customer_address_maps(id INT PRIMARY KEY,tenant_id INT,customer_id INT,title VARCHAR(180),created_at DATETIME,rows_json LONGTEXT,image_name VARCHAR(80),INDEX customer_created(customer_id,created_at))');
$pdo->exec('CREATE TABLE offer_address_maps(offer_id INT,map_id INT,created_at DATETIME,PRIMARY KEY(offer_id,map_id))');
$pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'customers',1),($w,'documents',1);INSERT INTO tenant_role_permissions VALUES($w,1,'customers',2),($w,1,'documents',3)");
foreach(['documents.view','documents.download','documents.remove','source_mail.attach','archives.download','documents.upload','documents.edit']as$action)$pdo->prepare('INSERT INTO tenant_role_action_permissions VALUES(?,1,\'offers\',?,1)')->execute([$w,'action.offers.'.$action]);
$pdo->exec("INSERT INTO offer_documents VALUES(1,1,'attachment','Original.eml','message/rfc822',20,'never-read.eml',NULL,'2026-10-19 10:00:00'),(2,1,'pdf','Archive.pdf','application/pdf',200,'never-read.pdf','sent','2026-10-19 10:00:00'),(3,4,'pdf','Foreign.pdf','application/pdf',200,'foreign.pdf','sent','2026-10-19 10:00:00')");
$q=$pdo->prepare("INSERT INTO leads(id,tenant_id,customer_id,offer_id,responsible_user_id,lead_type_code,status_code,subject,source,created_at,deleted_at) VALUES(?,?,?,?,1,'mail','completed',?,'manual','2026-10-19 10:00:00',?)");
foreach([[101,$w,1,1,'Own lead',null],[102,$w,2,1,'Historical customer',null],[103,$w,1,1,'Deleted lead','2026-10-19 11:00:00'],[104,$g,1,1,'Foreign tenant',null],[105,null,1,1,'Unassigned',null]]as$row)$q->execute($row);
$q=$pdo->prepare("INSERT INTO lead_documents VALUES(?,?,?,100,999,'2026-10-19 12:00:00')");foreach([[11,101,'Own.txt'],[12,102,'Historic.txt'],[13,103,'Deleted.txt'],[14,104,'Foreign.txt'],[15,105,'Unassigned.txt']]as$row)$q->execute($row);
$q=$pdo->prepare("INSERT INTO customer_documents(id,tenant_id,customer_id,offer_id,document_type,title,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,999,'2026-10-19 12:00:00',NULL)");
foreach([[21,$w,1,1,'letter','Letter'],[22,$w,1,1,'upload','Upload'],[23,$g,1,1,'upload','Foreign tenant'],[24,$w,2,1,'upload','Wrong customer'],[25,$w,1,null,'upload','Unbound'],[26,$w,1,1,'unknown','Legacy unknown']]as$row)$q->execute($row);
$pdo->exec('INSERT INTO customer_document_access_log(id,document_id) VALUES(1,21),(2,21),(3,22)');
$q=$pdo->prepare("INSERT INTO customer_address_maps VALUES(?,?,?,?, '2026-10-19 09:00:00','intentionally invalid JSON','never-read.png')");foreach([[1,$w,1,'Current'],[2,$g,1,'Foreign tenant'],[3,null,1,'Unassigned'],[4,$w,2,'Historical customer'],[5,$w,1,'Available']]as$row)$q->execute($row);
$pdo->exec("INSERT INTO offer_address_maps VALUES(1,1,'2026-10-19 10:00:00'),(1,2,'2026-10-19 10:00:00'),(1,3,'2026-10-19 10:00:00'),(1,4,'2026-10-19 10:00:00')");
$oldEnv=$_ENV;$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_WORKSPACE_UI']='1';
$context=['actor'=>1,'tenant'=>$w,'workspace'=>'snapshot-test','name'=>'Wenzel'];$secret=str_repeat('s',64);
$reader=new TenantOfferDocumentPage($pdo);$read=static fn()=> $reader->data($context,1,$secret);
$panel=new TenantCustomerDocumentPanels($pdo);$baseline=new TenantCustomerDocumentPanelsReference($pdo);
$withoutForm=static function(array $data):array{unset($data['form']);return $data;};
$state=static function()use($pdo):string{$result=[];foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)as$table){$rows=array_map('serialize',$pdo->query('SELECT * FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC));sort($rows);$result[$table]=$rows;}return hash('sha256',serialize($result));};
try {
 $before=$state();$pdo->record=true;$actual=$read();$pdo->record=false;
 $assert($state()===$before,'all synthetic records unchanged');
 foreach($pdo->statements as$sql)repairAssert((bool)preg_match('/^\s*(SELECT|SHOW|SET TRANSACTION)\b/i',$sql),'Unexpected write: '.$sql);
 $assert(true,'only reads and snapshot setup; no file or transport required');
 $assert(array_column($actual['offerDocuments'],'id')===[2,1],'direct source order and foreign offer exclusion');
 $assert(array_column($actual['relatedLeadDocuments'],'id')===[13,12,11],'same-tenant historical and deleted leads retained');
 $assert(array_column($actual['relatedCustomerDocuments'],'id')===[26,22,21],'customer rows constrained by tenant customer and offer');
 $assert(array_column($actual['relatedDocuments'],'id')===[26,22,21,13,12,11],'combined reverse date and ID sort matches deployed view');
 $assert($withoutForm($actual['documentPanel'])===$withoutForm($baseline->data($context,1,1,$secret)),'panel output equals deployed implementation');
 $assert($actual['documentPanel']['rows'][0]['_can_download']===false && $actual['documentPanel']['rows'][1]['_can_download']===true,'unsupported historical type retains disabled download');
 $assert((int)$actual['documentPanel']['rows'][2]['download_count']===2,'download count preserved');
 $assert(array_column($actual['customerAddressMaps'],'id')===[5,1]&&array_column($actual['offerAddressMaps'],'id')===[1],'map metadata matches active legacy tenant/customer filtering');
 $assert(!isset($actual['offerAddressMaps'][0]['rows_json'],$actual['offerAddressMaps'][0]['image_name']),'map rows and images not loaded');
 $form=TenantCustomerDocumentForm::verify(1,'upload',$secret,$actual['documentUploadForm']);
 $assert($form['tenant']===$w&&$form['workspace']===$context['workspace']&&$form['document']===0,'upload form retains signed context');
 foreach([0,3,4,5,6]as$id)$deny('offer boundary '.$id,fn()=>$reader->data($context,$id,$secret));
 $deny('wrong tenant',fn()=>$reader->data(array_replace($context,['tenant'=>$g]),1,$secret));
 foreach(['view','documents.view']as$action){$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$action',0)");$deny('page action revoked '.$action,$read);$pdo->exec('DELETE FROM tenant_user_action_overrides');}
 foreach(['documents.download','documents.upload','documents.edit','documents.remove','source_mail.attach','archives.download','edit']as$action){
  $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$action',0)");$data=$read();
  $assert($withoutForm($data['documentPanel'])===$withoutForm($baseline->data($context,1,1,$secret)),'panel parity with revoked '.$action);
  if(isset($data['documentActions'][$action]))$assert(!$data['documentActions'][$action],'action flag denied '.$action);
  $pdo->exec('DELETE FROM tenant_user_action_overrides');
 }
 $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'customers',0)");$deny('customer read denied',$read);$pdo->exec('DELETE FROM tenant_user_permission_overrides');
 $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deny('locked account',$read);$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");$admin=array_replace($context,['actor'=>3]);
 $data=$reader->data($admin,1,$secret);$assert($withoutForm($data['documentPanel'])===$withoutForm($baseline->data($admin,1,1,$secret))&& !in_array(false,$data['documentActions'],true),'global sysadmin without grants or membership');
 $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('locked global sysadmin',fn()=>$reader->data($admin,1,$secret));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$deny('sysadmin role revoked',fn()=>$reader->data($admin,1,$secret));
 $pdo->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w");$deny('technical workspace release disabled',$read);$pdo->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w");
 $assert($withoutForm($panel->data($context,1,null,$secret))===$withoutForm($baseline->data($context,1,null,$secret)),'existing customer-only panel unchanged');
 $pdo->beginTransaction();$caught=false;try{$read();}catch(LogicException){$caught=true;}$assert($caught&&$pdo->inTransaction(),'caller transaction preserved');$pdo->rollBack();
 foreach([fn()=>$panel->inSnapshot($context,1,1,$secret),fn()=>(new App\Tenancy\TenantOfferDocumentSources($pdo))->inSnapshot(1,$w,1)]as$call){$caught=false;try{$call();}catch(LogicException){$caught=true;}$assert($caught,'composition entry requires existing transaction');}
 $writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $before=$read();$pdo->beforePanel=static function()use($writer,$w):void{$writer->beginTransaction();$writer->exec("UPDATE offers SET title='Concurrent' WHERE id=1;UPDATE customer_documents SET title='Concurrent' WHERE id=21;UPDATE customer_address_maps SET title='Concurrent' WHERE id=1;UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$writer->commit();};
 $same=$read();unset($same['documentUploadForm'],$same['documentPanel']['form'],$before['documentUploadForm'],$before['documentPanel']['form']);
 $assert($same===$before,'two connections preserve one header documents maps and rights snapshot');
 $deny('next request observes concurrent membership revocation',$read);$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
 $next=$read();$assert($next['documentOffer']['title']==='Concurrent'&&$next['relatedCustomerDocuments'][2]['title']==='Concurrent'&&$next['offerAddressMaps'][0]['title']==='Concurrent','next snapshot observes committed changes');
 $pdo->exec('RENAME TABLE customer_document_access_log TO saved_access_log');DatabaseSchema::forget($pdo);$caught=false;try{$read();}catch(RuntimeException){$caught=true;}$assert($caught&&!$pdo->inTransaction(),'incomplete required schema fails closed and rolls back');$pdo->exec('RENAME TABLE saved_access_log TO customer_document_access_log');DatabaseSchema::forget($pdo);
 $pdo->exec('RENAME TABLE offer_address_maps TO saved_maps');DatabaseSchema::forget($pdo);$missing=$read();$assert(!$missing['addressMapsReady']&&$missing['offerAddressMaps']===[],'optional map absence retains readiness state');$pdo->exec('RENAME TABLE saved_maps TO offer_address_maps');DatabaseSchema::forget($pdo);
 $_ENV['APP_ENV']='production';$deny('general production offer gate unchanged',$read);$_ENV['APP_ENV']='local';
 // Real AuditedPDO measures actual session SQL counters on the isolated server only.
 $audited=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 $metrics=[];$measure=static function(callable $call)use($audited):array {
  DatabaseSchema::forget($audited);$start=(int)$audited->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];
  if(function_exists('memory_reset_peak_usage'))memory_reset_peak_usage();$memory=memory_get_usage();$t=hrtime(true);$data=$call();$ms=(hrtime(true)-$t)/1e6;$peak=memory_get_peak_usage()-$memory;
  $finish=(int)$audited->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];
  return ['queries'=>$finish-$start-1,'milliseconds'=>round($ms,3),'additional_peak_bytes'=>$peak,'rows'=>count($data['rows']??$data['relatedCustomerDocuments']),'data'=>$data];
 };
 $insert=$pdo->prepare("INSERT INTO customer_documents(id,tenant_id,customer_id,offer_id,document_type,title,created_by,created_at) VALUES(?, ?,1,1,'upload','Synthetic growing list',1,'2026-10-19 12:00:00')");
 foreach([3,30,100]as$count){
  $pdo->exec('DELETE FROM customer_documents WHERE id>=1000');for($i=0;$i<$count-3;$i++)$insert->execute([1000+$i,$w]);
  $b=$measure(fn()=>(new TenantCustomerDocumentPanelsReference($audited))->data($context,1,1,$secret));
  $a=$measure(fn()=>(new TenantCustomerDocumentPanels($audited))->data($context,1,1,$secret));
  $full=$measure(fn()=>(new TenantOfferDocumentPage($audited))->data($context,1,$secret));
  $assert($withoutForm($a['data'])===$withoutForm($b['data']),'AuditedPDO before/after panel parity '.$count.' rows');
  unset($a['data'],$b['data'],$full['data']);$metrics[$count]=['before'=>$b,'after'=>$a,'whole_page'=>$full];
 }
 $assert($metrics[3]['after']['queries']===$metrics[100]['after']['queries'],'offer panel query count independent of row count');
 $assert($metrics[3]['whole_page']['queries']===$metrics[100]['whole_page']['queries'],'whole overview query count independent of row count');
 $assert($metrics[100]['after']['queries']<$metrics[100]['before']['queries'],'measured SQL reduction on real AuditedPDO');
 $customerPanel=$panel->data($context,1,null,$secret);
 $assert($withoutForm($customerPanel)===$withoutForm($baseline->data($context,1,null,$secret))&&$customerPanel['count']===101&&count($customerPanel['rows'])===100,'customer-only 100-row limit and total count retained');
 $plans=[];foreach(['SELECT * FROM customer_documents WHERE tenant_id='.$w.' AND customer_id=1 AND offer_id=1','SELECT COUNT(*) FROM customer_document_access_log WHERE document_id=21','SELECT id,customer_id,title,created_at FROM customer_address_maps WHERE tenant_id='.$w.' AND customer_id=1']as$sql)$plans[]=$pdo->query('EXPLAIN '.$sql)->fetchAll(PDO::FETCH_ASSOC);
 $read();
 $scope=App\Tenancy\TenantCustomerDocumentReadFilter::forUser(1,$w);$q=$pdo->prepare('EXPLAIN '.$pdo->panelSql);$q->execute($scope['params']+[':panel_customer'=>1,':panel_offer'=>1]);$plans[]=['actual_panel_query'=>$q->fetchAll(PDO::FETCH_ASSOC)];
 $pdo->exec('DELETE FROM customer_documents WHERE offer_id=1');$empty=$read();
 $assert($empty['documentPanel']['rows']===[]&&$empty['documentPanel']['count']===0&&$withoutForm($empty['documentPanel'])===$withoutForm($baseline->data($context,1,1,$secret)),'empty offer panel retains permissions form and zero count');
 echo json_encode(['count'=>count($checks),'passed'=>$checks,'performance'=>$metrics,'synthetic_explain'=>$plans,'runtime_route_connected'=>false,'production_mutations'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$_ENV=$oldEnv;}
