<?php
$inbox=new App\Tenancy\TenantTenderInbox($pdo);
$mine=$inbox->page(2,$w);
repairAssert($inbox->page(1,$w,state:'review')['count']===0,'Review hint before any answer');
$pdo->beginTransaction();
try{
 $pdo->prepare('INSERT INTO tender_price_request_messages(request_id,sender_user_id,message_text) VALUES(?,1,?)')->execute([$replyRequest,'Not the assigned recipient']);
 repairAssert($inbox->page(1,$w,state:'review')['count']===0,'Other sender triggered review hint');
 for($i=0;$i<2;$i++)$pdo->prepare('INSERT INTO tender_price_request_messages(request_id,sender_user_id,message_text) VALUES(?,2,?)')->execute([$replyRequest,'Assigned answer']);
 repairAssert($inbox->page(1,$w,state:'review')['count']===1&&count($inbox->attention(1,$w)['items'])===1,'Multiple answers duplicated review hint');
}finally{$pdo->rollBack();}

$attention=$inbox->attention(2,$w);repairAssert(count($attention['items'])===1&&$attention['items'][0]['type']==='tender_request'&&str_contains($attention['items'][0]['url'],'tenant='.$w)&&!$attention['more'],'Personal attention hint missing');
repairAssert($inbox->attention(1,$w)['items']===[]&&$inbox->attention(1,$g)['items']===[],'Attention leaked across user or tenant');
repairAssert($mine['count']===1&&(int)$mine['rows'][0]['id']===$replyRequest,'Assigned open request missing from inbox');
repairAssert($inbox->page(1,$w)['count']===0,'Creator saw someone else’s inbox request');
repairAssert($inbox->page(1,$g)['count']===0,'Inbox crossed tenant');
repairAssert($inbox->page(2,$w,'Internal request')['count']===1&&$inbox->page(2,$w,'%')['count']===0,'Inbox search/wildcard escaping failed');
repairAssert(!str_contains(json_encode($mine),'tenant-draft-')&&!array_key_exists('description',$mine['rows'][0]),'Inbox exposed unneeded fields');
foreach(['draft','cancelled'] as $hiddenState){
 $pdo->prepare('UPDATE tender_price_requests SET status_code=? WHERE id=?')->execute([$hiddenState,$replyRequest]);
 repairAssert($inbox->page(2,$w)['count']===0,'Inbox exposed draft/cancelled request');
}
$pdo->prepare("UPDATE tender_price_requests SET status_code='internal_open',tender_id=? WHERE id=?")->execute([$gid,$replyRequest]);
repairAssert($inbox->page(2,$w)['count']===0,'Inbox accepted mismatched tender receipt');
$pdo->prepare('UPDATE tender_price_requests SET tender_id=? WHERE id=?')->execute([$rt,$replyRequest]);
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(2,$w,'tenders',0)");
$blocked(fn()=>$inbox->page(2,$w),'Inbox ignored revoked permission');
repairAssert($inbox->attention(2,$w)['items']===[],'Revoked hint remained visible');
$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=2 WHERE user_id=2 AND scope_code='tenders'");
repairAssert($inbox->page(2,$w)['count']===1,'Read-only inbox access rejected');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=2 AND scope_code='tenders'");
foreach([['','all',1],['','open',0],[str_repeat('x',121),'open',1]] as [$q,$state,$page]){
 try{$inbox->page(2,$w,$q,$state,$page);throw new RuntimeException('Invalid inbox filter accepted');}catch(InvalidArgumentException){}
}
$pdo->beginTransaction();
try{
 for($i=0;$i<26;$i++){
  $pdo->prepare("INSERT INTO tender_price_requests(tender_id,reference_text,assigned_user_id,status_code,internal_due_at) VALUES(?,'Inbox pagination',2,'internal_open','2026-11-01 12:00:00')")->execute([$rt]);$syntheticId=(int)$pdo->lastInsertId();
  $pdo->prepare('INSERT INTO tenant_tender_request_writes(request_id,tenant_id,tender_id,actor_id,request_key,payload_hash) VALUES(?,?,?,?,?,?)')->execute([$syntheticId,$w,$rt,1,bin2hex(random_bytes(16)),str_repeat('a',64)]);
 }
 $attentionPage=$inbox->attention(2,$w);repairAssert(count($attentionPage['items'])===20&&$attentionPage['more'],'Attention limit/more flag missing');
 $first=$inbox->page(2,$w,'Inbox pagination');$secondPage=$inbox->page(2,$w,'Inbox pagination','open',2);
 repairAssert($first['count']===26&&count($first['rows'])===25&&count($secondPage['rows'])===1&&!array_intersect(array_column($first['rows'],'id'),array_column($secondPage['rows'],'id')),'Inbox paging/count/order failed');
 $ids=$pdo->query("SELECT id FROM tender_price_requests WHERE reference_text='Inbox pagination'")->fetchAll(PDO::FETCH_COLUMN);
 foreach($ids as $paginationId)$pdo->prepare('INSERT INTO tender_price_request_messages(request_id,sender_user_id,message_text) VALUES(?,2,?)')->execute([$paginationId,'Synthetic response']);
 $reviewFirst=$inbox->page(1,$w,state:'review');$reviewNext=$inbox->page(1,$w,state:'review',page:2);$reviewAttention=$inbox->attention(1,$w);
 repairAssert($reviewFirst['count']===26&&count($reviewFirst['rows'])===25&&count($reviewNext['rows'])===1&&count($reviewAttention['items'])===20&&$reviewAttention['more'],'Review pagination/attention cap failed');
}finally{$pdo->rollBack();}
echo "Tender inbox: recipient/tenant/receipt boundaries, state, read rights, revocation, escaped search and pagination passed.\n";
