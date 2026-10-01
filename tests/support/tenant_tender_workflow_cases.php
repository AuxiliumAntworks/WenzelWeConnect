<?php
// Included by the guarded, synthetic tenant_customer_tenders_mariadb_test.php fixture.
$pdo->exec('ALTER TABLE tenders MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, ADD customer_contact_id INT UNSIGNED NULL, ADD category_code VARCHAR(30) NULL, ADD description TEXT, ADD priority_code VARCHAR(30), ADD owner_user_id INT UNSIGNED, ADD created_by INT UNSIGNED, ADD updated_by INT UNSIGNED, ADD created_at DATETIME, ADD updated_at DATETIME');
$pdo->exec('ALTER TABLE customers ADD city VARCHAR(100), ADD zip VARCHAR(20)');
$pdo->exec("CREATE TABLE customer_contacts(id INT PRIMARY KEY,customer_id INT,first_name VARCHAR(100),last_name VARCHAR(100),email VARCHAR(100),phone VARCHAR(100),mobile VARCHAR(100),status VARCHAR(20))");
$pdo->exec("INSERT INTO customer_contacts VALUES(1,1,'Shared','Person','person@example.invalid',NULL,NULL,'active'),(2,2,'Other','Contact','other@example.invalid',NULL,NULL,'active'),(3,1,'Inactive','Person',NULL,NULL,NULL,'inactive')");
$pdo->exec('ALTER TABLE customer_contacts ADD position VARCHAR(150), ADD department VARCHAR(150)');
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/368_tenant_tender_customer_contacts.sql')) as $sql)$pdo->exec($sql);
$pdo->exec('CREATE TABLE tender_statuses(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(100),is_active TINYINT,sort_order INT)');
$pdo->exec("INSERT INTO tender_statuses VALUES(1,'draft','Entwurf',1,1),(2,'review','In Prüfung',1,2),(3,'approval','Freigabe',1,3),(4,'inactive','Inaktiv',0,4),(5,'won','Gewonnen',1,5)");
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-tender-writes.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/333_tender_category_catalog.sql')) as $sql)$pdo->exec($sql);
$service=new App\Tenancy\TenantTenderWorkspace($pdo);
$blocked=static function(callable $call,string $why):void {try{$call();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict){return;}throw new RuntimeException($why);};
$data=['title'=>'Synthetic tender','description'=>'Initial description','status_code'=>'draft','priority_code'=>'normal','submission_deadline'=>'2026-12-31T15:30','customer_contact_id'=>'1'];
$request=bin2hex(random_bytes(16));
$blocked(fn()=>$service->save(1,$w,0,1,'',$request,$data),'Read-only user could create');
$pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND role_id=1 AND scope_code='tenders'");
$id=$service->save(1,$w,0,1,'',$request,$data);
repairAssert($id>0&&$service->save(1,$w,0,1,'',$request,$data)===$id,'Create/replay failed');
$row=$service->find(1,$w,$id);repairAssert((int)$row['tenant_id']===$w&&$row['submission_deadline']==='2026-12-31 15:30:00','Ownership/deadline missing');
repairAssert(!isset($row['portal_password_encrypted']),'Secret in projection');
$blocked(fn()=>$service->save(1,$w,0,1,'',$request,array_replace($data,['title'=>'Other payload'])),'Changed replay accepted');
$blocked(fn()=>$service->find(1,$w,2),'Foreign tender exposed');
$blocked(fn()=>$service->find(1,$w,3),'Unassigned tender exposed');
$blocked(fn()=>$service->save(1,$w,$id,2,App\Tenancy\TenantTenderWorkspace::version($row),bin2hex(random_bytes(16)),$data),'Customer reassignment accepted');
foreach([['customer_contact_id'=>'2'],['customer_contact_id'=>'3'],['submission_deadline'=>'2026-02-30T12:00'],['status_code'=>'approval'],['status_code'=>'inactive'],['title'=>''],['priority_code'=>'bad'],['portal_password'=>'secret'],['category_code'=>'unknown']] as $bad){
 $blocked(fn()=>$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),array_replace($data,$bad)),'Invalid input accepted: '.implode(',',array_keys($bad)));
}
$updated=array_replace($data,['title'=>'Updated tender','status_code'=>'review','description'=>'Updated description']);
$service->save(1,$w,$id,1,App\Tenancy\TenantTenderWorkspace::version($row),bin2hex(random_bytes(16)),$updated);
$blocked(fn()=>$service->save(1,$w,$id,1,App\Tenancy\TenantTenderWorkspace::version($row),bin2hex(random_bytes(16)),$data),'Stale edit accepted');
repairAssert($service->find(1,$w,$id)['status_code']==='review','Workflow state not saved');
repairAssert(count($service->contacts(1,$w,1))===1,'Contact candidates incorrectly scoped');
repairAssert($service->page(1,$w,'Updated tender')['count']===1,'Search/count failed');
repairAssert($service->page(1,$w,'Updated tender',1,2)['count']===0,'Company filter ignored');
repairAssert($service->page(1,$w,'%')['count']===0,'LIKE wildcard not escaped');
$pdo->exec("UPDATE tenders SET status_code='submitted' WHERE id=".$id);
$locked=$service->find(1,$w,$id);
$blocked(fn()=>$service->save(1,$w,$id,1,App\Tenancy\TenantTenderWorkspace::version($locked),bin2hex(random_bytes(16)),$updated),'Submitted content edited without workflow');
// The same shared company is selectable for a different explicitly authorized tenant.
$pdo->exec("INSERT INTO tenant_permission_scopes VALUES($g,'tenders',1)");
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($g,3,'tenders',3)");
$gid=$service->save(1,$g,0,1,'',bin2hex(random_bytes(16)),$data);
repairAssert((int)$service->find(1,$g,$gid)['customer_id']===1,'Shared company cannot be used by second tenant');
$blocked(fn()=>$service->find(1,$w,$gid),'Second tenant tender leaked');
// Failed audit must roll back the business record as well.
$before=(int)$pdo->query('SELECT COUNT(*) FROM tenders')->fetchColumn();
$pdo->exec("CREATE TRIGGER reject_tender_audit BEFORE INSERT ON tenant_tender_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
try{$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_tender_audit');
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenders')->fetchColumn()===$before,'Audit failure left business data');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',0)");
$blocked(fn()=>$service->find(1,$w,$id),'Revoked read accepted');
$blocked(fn()=>$service->save(1,$w,0,1,'',$request,$data),'Replay bypassed revocation');
$pdo->exec('DELETE FROM tenant_user_permission_overrides');
$categoryId=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),array_replace($data,['category_code'=>'annual']));
repairAssert($service->find(1,$w,$categoryId)['category_code']==='annual','Category not saved');
$pdo->exec("UPDATE tender_categories SET is_active=0 WHERE code='annual'");
$blocked(fn()=>$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),array_replace($data,['category_code'=>'annual'])),'Inactive category assigned to new tender');
$categoryRow=$service->find(1,$w,$categoryId);
$service->save(1,$w,$categoryId,1,App\Tenancy\TenantTenderWorkspace::version($categoryRow),bin2hex(random_bytes(16)),array_replace($data,['category_code'=>'annual','description'=>'Keep inactive category']));
$categoryRow=$service->find(1,$w,$categoryId);
$service->save(1,$w,$categoryId,1,App\Tenancy\TenantTenderWorkspace::version($categoryRow),bin2hex(random_bytes(16)),array_replace($data,['category_code'=>'project']));
repairAssert($service->find(1,$w,$categoryId)['category_code']==='project','Category edit not saved');
$pdo->exec("UPDATE tender_categories SET is_active=1 WHERE code='annual'");
echo "Tender manual workflow: shared customer, scoped create/read/search/edit, contact and date validation, replay/conflict, revocation and audit rollback passed.\n";

$pdo->exec("INSERT INTO customer_contacts(id,customer_id,first_name,last_name,status,position) VALUES(4,1,'Second','Person','active','Disposition')");
$multi=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data,null,'',['1','4','4']);
$multiRow=$service->find(1,$w,$multi);
repairAssert($multiRow['customer_contact_ids']===[1,4],'Multiple contacts did not persist/deduplicate');
repairAssert(count((new App\Tenancy\TenantTenderContacts($pdo))->listing(1,$w,$multiRow))===2,'Contact reload missing');
repairAssert(count($service->contacts(1,$w,1,'Disposition'))===1,'Position missing from contact search');
$blocked(fn()=>$service->save(1,$w,$multi,1,App\Tenancy\TenantTenderWorkspace::version($multiRow),bin2hex(random_bytes(16)),$data,null,'',['1','2']),'Foreign company contact accepted');
$blocked(fn()=>$service->save(1,$w,$multi,1,App\Tenancy\TenantTenderWorkspace::version($multiRow),bin2hex(random_bytes(16)),$data,null,'',['3']),'Inactive contact accepted');
$service->save(1,$w,$multi,1,App\Tenancy\TenantTenderWorkspace::version($multiRow),bin2hex(random_bytes(16)),$data,null,'',['4']);
$blocked(fn()=>$service->save(1,$w,$multi,1,App\Tenancy\TenantTenderWorkspace::version($multiRow),bin2hex(random_bytes(16)),$data,null,'',['1']),'Stale multi contact update accepted');
$multiRow=$service->find(1,$w,$multi);
repairAssert((new App\Tenancy\TenantTenderContacts($pdo))->ids($multiRow)===[4]&&(int)$multiRow['customer_contact_id']===4,'Contact removal/primary failed');
$service->save(1,$w,$multi,2,App\Tenancy\TenantTenderWorkspace::version($multiRow),bin2hex(random_bytes(16)),$data,null,'',['2']);
repairAssert((new App\Tenancy\TenantTenderContacts($pdo))->ids($service->find(1,$w,$multi))===[2],'Company change left stale contacts');
$multiRow=$service->find(1,$w,$multi);
$service->save(1,$w,$multi,2,App\Tenancy\TenantTenderWorkspace::version($multiRow),bin2hex(random_bytes(16)),$data,null,'',[]);
repairAssert((new App\Tenancy\TenantTenderContacts($pdo))->ids($service->find(1,$w,$multi))===[],'Clear contacts failed');
