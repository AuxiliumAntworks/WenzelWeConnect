<?php
// Runs in the guarded disposable MariaDB fixture; no external calls.
$pdo->exec('CREATE TABLE lead_statuses(code VARCHAR(40) PRIMARY KEY,name VARCHAR(100),is_closed TINYINT,is_active TINYINT,sort_order INT)');
$insertStatus=$pdo->prepare('INSERT INTO lead_statuses VALUES(?,?,?,?,?)');
foreach(App\Services\LeadCatalogService::defaultStatuses() as $code=>$label)$insertStatus->execute([$code,$label,in_array($code,['completed','cancelled'],true)?1:0,1,100]);
$insertStatus->execute(['won','Gewonnen',1,1,110]);
$insertStatus->execute(['retired','Inaktiv',0,0,120]);
$planning=['lead_type_code'=>'appointment','status_code'=>'planned','start_at'=>'2026-10-01T09:00','end_at'=>'2026-10-01T10:00','follow_up_at'=>'2026-10-05T11:00','location'=>'Synthetic office','result_text'=>'Discuss next steps'];
$pdo->exec("UPDATE customer_contacts SET first_name='Synthetic',last_name='Contact',email='searchable@example.invalid' WHERE id=1");
repairAssert(array_column((new App\Tenancy\TenantLeadPeople($pdo))->search(1,$w,'contact',1,'searchable'),'id')===[1],'Contact email search failed');
repairAssert(array_column((new App\Tenancy\TenantLeadPeople($pdo))->search(1,$w,'responsible',0),'id')===[1],'Responsible candidates leaked inaccessible users');
$planning['customer_contact_id']='1';
$planned=$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Appointment','',$planning);
$read=$detail->find(1,$w,$planned);
repairAssert($read['start_at']==='2026-10-01 09:00:00'&&$read['follow_up_at']==='2026-10-05 11:00:00'&&$read['completed_at']===null,'Planning fields not persisted');
foreach([
 ['start_at'=>'2026-02-30T09:00'],['start_at'=>'2026-03-29T02:30'],['end_at'=>'2026-10-01T08:00'],['start_at'=>''],['location'=>''],
 ['status_code'=>'forged'],['status_code'=>'retired'],['lead_type_code'=>'offer_sent'],['follow_up_at'=>'invalid'],['location'=>[]],['customer_contact_id'=>'2'],['responsible_user_id'=>'3'],['tenant_id'=>(string)$g],
] as $invalid) {
 $mustFail(fn()=>$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Invalid','',array_replace($planning,$invalid)),'Invalid workflow accepted: '.json_encode($invalid));
}
$version=$writer->context(1,$w,$planned)['expected'];
$close=$planning;$close['status_code']='completed';$request=bin2hex(random_bytes(16));
$writer->save(1,$w,$planned,1,0,$version,$request,'Appointment done','',$close,'Completed with note');
repairAssert(count($detail->entries(1,$w,$planned))===1,'Progress note missing');
repairAssert($detail->entries(1,$g,$planned)===[],'Foreign tenant read progress note');
$completed=$detail->find(1,$w,$planned)['completed_at'];
repairAssert($completed!==null,'Closure timestamp missing');
repairAssert($writer->save(1,$w,$planned,1,0,$version,$request,'Appointment done','',$close,'Completed with note')===$planned,'Closed workflow replay failed');
repairAssert(count($detail->entries(1,$w,$planned))===1,'Replay duplicated note');
$mustFail(fn()=>$writer->save(1,$w,$planned,1,0,$version,bin2hex(random_bytes(16)),'Stale planning','',$planning),'Stale status overwrite accepted');
$version=$writer->context(1,$w,$planned)['expected'];
$writer->save(1,$w,$planned,1,0,$version,bin2hex(random_bytes(16)),'Edited closed','',$close);
repairAssert($detail->find(1,$w,$planned)['completed_at']===$completed,'Editing closed lead changed closure timestamp');
$version=$writer->context(1,$w,$planned)['expected'];
$writer->save(1,$w,$planned,1,0,$version,bin2hex(random_bytes(16)),'Reopened','',$planning);
repairAssert($detail->find(1,$w,$planned)['completed_at']===null,'Reopening retained closure timestamp');
$mustFail(fn()=>$writer->save(1,$g,$planned,1,0,$version,bin2hex(random_bytes(16)),'Foreign edit','',$close),'Foreign tenant changed workflow');
$pdo->exec("CREATE TRIGGER deny_workflow_audit BEFORE INSERT ON tenant_lead_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='rollback workflow'");
$version=$writer->context(1,$w,$planned)['expected'];
try{$writer->save(1,$w,$planned,1,0,$version,bin2hex(random_bytes(16)),'Failed closure','',$close);throw new RuntimeException('Audit error missing');}catch(PDOException){}
repairAssert($writer->context(1,$w,$planned)['expected']===$version,'Audit failure changed workflow');
$pdo->exec('DROP TRIGGER deny_workflow_audit');

$version=$writer->context(1,$w,$planned)['expected'];
$custom=$planning;$custom['status_code']='won';
$writer->save(1,$w,$planned,1,0,$version,bin2hex(random_bytes(16)),'Custom closed','',$custom);
repairAssert($detail->find(1,$w,$planned)['completed_at']!==null,'Configured closed status ignored');
foreach(['phone','mail','request','comment','introduction'] as $type) {
 $data=$planning;$data['lead_type_code']=$type;$data['status_code']='open';$data['start_at']='';$data['end_at']='';$data['location']='';
 $id=$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Manual '.$type,'',$data);
 repairAssert($writer->context(1,$w,$id)['lead']['lead_type_code']===$type,'Manual type cannot be edited: '.$type);
}
