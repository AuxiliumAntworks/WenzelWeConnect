<?php
$history=new App\Tenancy\TenantTenderRequestHistory($pdo);
$events=$history->page(2,$w,$rt,$replyRequest);
repairAssert($events['count']===4&&array_column($events['rows'],'operation')===['accept_result','reply','activate','create'],'History events/replay order wrong');
repairAssert(array_keys($events['rows'][0])===['operation','occurred_at','actor_name'],'History exposed raw audit payload');
$draftHistory=$history->page(1,$w,$rt,$r);
repairAssert($draftHistory['count']===3&&array_column($draftHistory['rows'],'operation')===['cancel','edit','create'],'Cancelled draft history missing');
$blocked(fn()=>$history->page(2,$w,$gid,$replyRequest),'History crossed tender');
$blocked(fn()=>$history->page(1,$g,$rt,$replyRequest),'History crossed tenant');
$blocked(fn()=>$history->page(2,$w,$rt,999999),'Unknown request history exposed');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,$w,'tenders',0)");
$blocked(fn()=>$history->page(2,$w,$rt,$replyRequest),'History ignored permission revocation');
$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=2 WHERE user_id=2 AND scope_code='tenders'");
repairAssert($history->page(2,$w,$rt,$replyRequest)['count']===4,'History denied read-only user');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=2 AND scope_code='tenders'");
try{$history->page(2,$w,$rt,$replyRequest,0);throw new RuntimeException('History accepted invalid page');}catch(InvalidArgumentException){}
$pdo->beginTransaction();
try{
 for($i=0;$i<26;$i++)$pdo->prepare("INSERT INTO tenant_tender_request_changes(tenant_id,tender_id,request_id,actor_id,request_key,payload_hash,operation,before_values,after_values,occurred_at) VALUES(?,?,?,?,?,?,'edit','private-before','private-after','2027-01-01 12:00:00')")->execute([$w,$rt,$replyRequest,1,bin2hex(random_bytes(16)),str_repeat('a',64)]);
 $first=$history->page(2,$w,$rt,$replyRequest);$next=$history->page(2,$w,$rt,$replyRequest,2);
 repairAssert($first['count']===30&&count($first['rows'])===25&&count($next['rows'])===5&&$next['rows'][4]['operation']==='create','History pagination failed');
 repairAssert(!str_contains(json_encode($first),'private-'),'History leaked stored payload');
}finally{$pdo->rollBack();}
echo "Tender request history: event order, replay, cancelled drafts, tenant/parent boundaries, read rights, revoked rights, payload exclusion and pagination passed.\n";
