<?php
// Native integration cases, using only the parent test's disposable database.
$_ENV['TENANT_LEAD_WORKFLOWS']='1';
$pdo->exec('CREATE TABLE IF NOT EXISTS audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),ip_address VARCHAR(100),user_agent TEXT,message TEXT,new_data LONGTEXT,created_at DATETIME)');
$access=new App\Tenancy\LeadRecordAccess($pdo,1,$w);
$foreignAccess=new App\Tenancy\LeadRecordAccess($pdo,1,$g);
$selection=App\Services\WeMailAssignmentSelectionService::class;
repairAssert($selection::search($pdo,'lead','',1,1,$foreignAccess)['items']===[],'WeMail picker exposed another tenant');
repairAssert(count($selection::search($pdo,'lead','',1,1,$access)['items'])===20,'WeMail lead pagination lost permitted records');
repairAssert($refused(fn()=>$selection::validateTarget($pdo,'lead',1,1,$foreignAccess)),'WeMail assignment accepted another tenant');
foreach(['319_customer_address_maps.sql','320_lead_address_maps.sql'] as $file){
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/'.$file))as$sql)$pdo->exec($sql);
}
$root=sys_get_temp_dir().'/lead-tenant-map-'.bin2hex(random_bytes(8));mkdir($root);
$image=str_repeat('a',48).'.png';file_put_contents($root.'/'.$image,'synthetic-image');
$pdo->prepare('INSERT INTO customer_address_maps(customer_id,title,rows_json,image_name,created_by,created_at) VALUES(1,?,?,?,1,NOW())')->execute(['Synthetic map','[]',$image]);
$maps=new App\Services\LeadAddressMapService(new App\Services\AddressMapSnapshotService($root));
try{
    repairAssert(in_array(1,array_column($maps->selection($pdo,1,$access)['leads'],'id'),true),'Allowed map lead missing');
    repairAssert($maps->selection($pdo,1,$foreignAccess)['leads']===[],'Map picker exposed foreign leads');
    repairAssert($refused(fn()=>$maps->assign($pdo,1,1,1,false,$foreignAccess)),'Cross-tenant map assignment accepted');
    $maps->assign($pdo,1,1,1,false,$access);
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'leads',2)");
    repairAssert($refused(fn()=>$maps->assign($pdo,1,1,1,true,$access)),'Revoked writer removed map');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM lead_address_maps')->fetchColumn()===1,'Denied removal changed map');
    $pdo->exec('DELETE FROM tenant_user_permission_overrides');
    $maps->assign($pdo,1,1,1,true,$access);
}finally{unlink($root.'/'.$image);rmdir($root);}

App\Services\LeadCalendarSchemaService::ensure($pdo);
$pdo->exec("UPDATE users SET email=CONCAT('user',id,'@example.test')");
$pdo->exec("UPDATE customer_contacts SET email=CONCAT('contact',id,'@example.test')");
$attendees=App\Services\LeadAttendeeService::class;
$attendees::save(1,$pdo,1,['attendee_user_ids'=>[1],'attendee_contact_ids'=>[1]]);
repairAssert(count($attendees::load($pdo,1,$access))===2,'Own attendees not stored');
repairAssert($refused(fn()=>$attendees::load($pdo,1,$foreignAccess)),'Foreign attendee read allowed');
foreach([['attendee_user_ids'=>[2]],['attendee_contact_ids'=>[2]]]as$invalid){
    repairAssert($refused(fn()=>$attendees::save(1,$pdo,1,$invalid)),'Foreign participant association accepted');
    repairAssert(count($attendees::load($pdo,1,$access))===2,'Rejected save lost previous attendees');
}
$pdo->beginTransaction();
$attendees::syncFromGraph($pdo,1,[['emailAddress'=>['address'=>'user2@example.test','name'=>'Remote name']],['emailAddress'=>['address'=>'contact2@example.test','name'=>'Remote contact']]],$access);
repairAssert($pdo->inTransaction(),'Attendee import implicitly committed its enclosing lead transaction');
$rows=$attendees::load($pdo,1,$access);
repairAssert(array_column($rows,'attendee_type')===['external','external'] && array_filter(array_column($rows,'reference_id'))===[],'Graph import linked foreign internal identities');
$pdo->rollBack();
repairAssert(count($attendees::load($pdo,1,$access))===2,'Rollback did not restore attendees');
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
repairAssert($refused(fn()=>$attendees::save(1,$pdo,1,[])),'Revoked member changed attendees');
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
unset($_ENV['TENANT_LEAD_WORKFLOWS']);
echo "Lead auxiliary paths: scoped map selection/mutations, attendee identities, revocation and transactional Graph rollback passed.\n";
