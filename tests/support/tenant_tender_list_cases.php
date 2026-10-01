<?php
// Uses only the guarded synthetic database created by tenant_customer_tenders_mariadb_test.php.
$pdo->exec('ALTER TABLE tenders ADD category_code VARCHAR(40), ADD processor_contact_id INT, ADD sales_contact_id INT, ADD expected_revenue DECIMAL(12,2), ADD expected_revenue_period VARCHAR(20), ADD closing_probability INT');
$pdo->exec('CREATE TABLE wenzel_contacts(id INT PRIMARY KEY,name VARCHAR(100))');
$pdo->exec("INSERT INTO wenzel_contacts VALUES(1,'Inside colleague'),(2,'Outside colleague')");
$pdo->exec('ALTER TABLE tender_statuses ADD is_final TINYINT NOT NULL DEFAULT 0');
$pdo->exec("UPDATE tender_statuses SET is_final=1 WHERE code='won'");
$pdo->exec("INSERT INTO tender_statuses VALUES(99,'custom_final','Eigener Abschluss',1,99,1)");
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$list = new App\Tenancy\TenantTenderList($pdo);
$insert = $pdo->prepare("INSERT INTO tenders(tenant_id,customer_id,title,status_code,category_code,created_at,submission_deadline,owner_user_id,processor_contact_id,sales_contact_id,expected_revenue,expected_revenue_period,closing_probability) VALUES(?,1,?,?,?,?,?,1,1,2,300000,'year',25)");
$ids = [];
foreach ([['Zulu 100%','draft','annual',10],['Alpha','draft','project',-2],['Bravo','won','annual',10],['Charlie','custom_final',null,-1],['Delta','draft','project',3]] as $n=>[$title,$status,$category,$days]) {
    $insert->execute([$w,'COCKPIT '.$title,$status,$category,'2026-09-01 12:00:0'.$n,date('Y-m-d H:i:s',time()+$days*86400)]);
    $ids[] = (int)$pdo->lastInsertId();
}
$insert->execute([$g,'COCKPIT FOREIGN','draft','annual','2026-09-01 12:00:00',date('Y-m-d H:i:s',time()-86400)]);
$foreignId = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO tender_documents(tender_id,document_group,original_name,size_bytes,created_at) VALUES({$ids[0]},'request','same.txt',10,NOW()),({$ids[0]},'request','same.txt',10,NOW()),({$ids[0]},'original','original.txt',20,NOW()),($foreignId,'original','foreign.txt',20,NOW())");
$pdo->exec("INSERT INTO tender_price_requests(tender_id,status_code) VALUES({$ids[0]},'open'),({$ids[0]},'accepted'),($foreignId,'open')");
$base = ['q'=>'COCKPIT','status'=>'_all'];
foreach ([(string)$ids[1], '#'.$ids[1], '# 00'.$ids[1]] as $numberQuery) {
    $found=$list->page(1,$w,['q'=>$numberQuery,'status'=>'_all','page'=>999]);
    repairAssert($found['total']===1 && array_column($found['rows'],'id')===[$ids[1]] && $found['pagination']['page']===1,'Tender number search/count/pagination failed');
}
repairAssert($list->page(1,$w,['q'=>'#'.$foreignId,'status'=>'_all'])['total']===0,'Number search exposed foreign tenant');
repairAssert($list->page(1,$w,['q'=>'#'.$ids[1],'customer_id'=>2,'status'=>'_all'])['total']===0,'Number search bypassed customer filter');
repairAssert($list->page(1,$w,['q'=>'#'.$ids[2]])['total']===0,'Number search bypassed won status filter');
repairAssert($list->page(1,$w,['q'=>'#'.$ids[2],'status'=>'_all'])['total']===1,'Won number missing with explicit all filter');
$result = $list->page(1,$w,$base);
repairAssert($result['total']===5 && array_column($result['rows'],'id')===array_reverse($ids),'Cockpit count, default order or tenant isolation failed');
repairAssert(!str_contains(json_encode($result),'FOREIGN') && !str_contains(json_encode($result),'portal_password'),'Cockpit exposed foreign or credential data');
repairAssert($list->page(1,$w,['q'=>'COCKPIT'])['total']===4,'Default no-won filter lost');
repairAssert(array_column($list->page(1,$w,$base+['sort'=>'created_asc'])['rows'],'id')===$ids,'Ascending creation order lost');
repairAssert(array_column($list->page(1,$w,$base+['sort'=>'title_asc'])['rows'],'id')===[$ids[1],$ids[2],$ids[3],$ids[4],$ids[0]],'Title sort lost');
repairAssert($list->page(1,$w,$base+['sort'=>'deadline_asc'])['rows'][0]['id']===$ids[1],'Deadline ascending failed');
repairAssert($list->page(1,$w,$base+['sort'=>'deadline_desc'])['rows'][0]['id']===$ids[2],'Deadline descending failed');
repairAssert($list->page(1,$w,$base+['category_code'=>'annual'])['total']===2,'Category filter lost');
repairAssert($list->page(1,$w,['q'=>'COCKPIT','status'=>'won'])['total']===1,'Selected status ignored');
repairAssert($list->page(1,$w,$base+['category_code'=>'_none'])['total']===1,'Uncategorised filter lost');
repairAssert($list->page(1,$w,$base+['customer_id'=>2])['total']===0,'Customer boundary lost');
repairAssert($list->page(1,$w,['q'=>'COCKPIT Zulu 100%'])['total']===1,'Literal search failed');
$pdo->exec("UPDATE customers SET main_customer_number='CLIENT-REF-998877' WHERE id=1");
repairAssert($list->page(1,$w,['q'=>'CLIENT-REF-998877','status'=>'_all'])['total']>=5,'Customer number search missing');
$pdo->exec("INSERT INTO tenders(tenant_id,customer_id,title,status_code,created_at) VALUES($w,2,'SORT Other','draft',NOW())");
repairAssert($list->page(1,$w,['sort'=>'customer_asc'])['rows'][0]['customer_name']==='Other company','Customer sorting failed');
repairAssert($list->page(1,$w,['q'=>'SORT Other','signal'=>'neutral'])['total']===1,'Missing deadline not neutral');
repairAssert($list->page(1,$w,['q'=>'SORT Other','signal'=>'green'])['total']===0,'Missing deadline still green');
foreach (['red'=>1,'yellow'=>2,'green'=>0,'neutral'=>0,'grey'=>2] as $signal=>$expected) {
    $filtered = $list->page(1,$w,['q'=>'COCKPIT','signal'=>$signal]);
    repairAssert($filtered['total']===$expected,'Ampel count failed: '.$signal);
    foreach ($filtered['rows'] as $row) {
        repairAssert(App\Services\TenderRepository::ampel($row,['open_requests'=>$row['open_request_count']])[0]===$signal,'Visible signal differs from SQL');
    }
}
$row = $list->page(1,$w,['q'=>'COCKPIT Zulu'])['rows'][0];
repairAssert($row['doc_count']===2 && $row['request_count']===2 && $row['open_request_count']===1,'Counts/deduplication differ from cockpit');
repairAssert($row['processor_name']==='Inside colleague' && $row['sales_name']==='Outside colleague' && $row['owner_name']==='Visible person','Responsibility names missing');
repairAssert(!array_key_exists('expected_revenue',$row),'Restricted planning selected without permission');
repairAssert($list->page(1,$w,['q'=>'COCKPIT Zulu'],true)['rows'][0]['expected_revenue']==='300000.00','Authorised planning omitted');
foreach ([25,50,100] as $size) {
    $page = $list->page(1,$w,['per_page'=>$size,'page'=>2,'status'=>'_all']);
    repairAssert($page['pagination']['per_page']===$size && count($page['rows'])<= $size,'Page-size contract lost');
    repairAssert($page['total']===$list->page(1,$w,['status'=>'_all'])['total'],'Count depends on pagination');
}
$empty = $list->page(1,$w,['q'=>'NO-SUCH-COCKPIT','page'=>999]);
repairAssert($empty['rows']===[] && $empty['total']===0 && $empty['pagination']['page']===1,'Empty/out-of-range page failed');
foreach (['q','status','category_code','signal','sort','customer_id','page','per_page'] as $key) {
    $blocked(fn()=>$list->page(1,$w,[$key=>[]]),'Malformed filter accepted: '.$key);
}
$blocked(fn()=>$list->page(1,$w,['signal'=>'invalid']),'Invalid signal accepted');
$blocked(fn()=>$list->page(1,$w,['category_code'=>'invalid']),'Invalid category accepted');
foreach ([0,1] as $level) {
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders',$level) ON DUPLICATE KEY UPDATE access_level=$level");
    $blocked(fn()=>$list->page(1,$w,$base),'Revoked/info-only cockpit leaked data');
}
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w AND scope_code='tenders'");
foreach ([['user_tenant_memberships',"status='disabled'","status='active'","user_id=1 AND tenant_id=$w"],['app_tenants','access_enabled=0','access_enabled=1',"id=$w"],['tenant_workspace_releases','is_ready=0','is_ready=1',"tenant_id=$w"],['tenant_permission_scopes','is_enabled=0','is_enabled=1',"tenant_id=$w AND scope_code='tenders'"]] as [$table,$deny,$restore,$where]) {
    $pdo->exec("UPDATE $table SET $deny WHERE $where");
    $blocked(fn()=>$list->page(1,$w,$base),'Cockpit authority revocation ignored');
    $pdo->exec("UPDATE $table SET $restore WHERE $where");
}
echo "Tender cockpit: tenant-safe counts, filters, sorting, pagination, names, planning projection, signals and revocation passed.\n";
