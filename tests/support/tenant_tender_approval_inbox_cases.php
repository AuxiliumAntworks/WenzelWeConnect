<?php
$approvalInbox=new App\Tenancy\TenantTenderApprovalInbox($pdo);
repairAssert($approvalInbox->page(2,$w)['count']===0,'Completed approvals stayed in inbox');
$inboxTenders=[];
for($n=0;$n<27;$n++){
 $inboxData=$data;$inboxData['title']='Inbox 100% '.$n;
 $it=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$inboxData);
 $iv=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$it));
 $docs->store(1,$w,$it,$iv,bin2hex(random_bytes(16)),'inbox.txt','final','Inbox final');
 $ir=$approval->request(1,$w,$it,$approval->version(1,$w,$it),bin2hex(random_bytes(16)),'all',[2]);$inboxTenders[]=[$it,$ir];
}
repairAssert(count($approvalInbox->attention(2,$w)['items'])===20&&$approvalInbox->attention(2,$w)['more'],'Workspace approval hints unbounded or missing truncation');
repairAssert($approvalInbox->attention(1,$w)['items']===[]&&$approvalInbox->attention(3,$w)['items']===[],'Workspace hints leaked assignments');
$hint=$approvalInbox->attention(2,$w)['items'][0];repairAssert($hint['type']==='tender_approval'&&str_contains($hint['url'],'tenant='.$w)&&str_contains($hint['meta'],'X von X'),'Workspace hint lost context');
$firstInbox=$approvalInbox->page(2,$w);$secondInbox=$approvalInbox->page(2,$w,page:2);
repairAssert($firstInbox['count']===27&&count($firstInbox['rows'])===25&&count($secondInbox['rows'])===2,'Approval inbox pagination incorrect');
repairAssert(!array_intersect(array_column($firstInbox['rows'],'id'),array_column($secondInbox['rows'],'id')),'Inbox pages overlap');
repairAssert($approvalInbox->page(1,$w)['count']===0,'Requester sees unassigned decisions');
repairAssert($approvalInbox->page(2,$w,'%')['count']===27&&$approvalInbox->page(2,$w,'_')['count']===0,'Search wildcards not escaped');
repairAssert($approvalInbox->page(1,$g)['count']===0,'Other tenant exposed Wenzel assignments');
$blocked(fn()=>$approvalInbox->page(2,$g),'Non-member read other tenant inbox');
$blocked(fn()=>$approvalInbox->page(3,$w),'Non-member read inbox');
$blocked(fn()=>$approvalInbox->page(2,$w,page:0),'Invalid page accepted');
foreach(['tenders.approval','tenders.documents'] as $denied){
 $pdo->prepare('INSERT INTO tenant_user_permission_overrides VALUES(?,?,?,0)')->execute([2,$w,$denied]);
 repairAssert($approvalInbox->page(2,$w)['count']===0&&$approvalInbox->page(2,$w)['rows']===[],'Revoked right leaked inbox');
 repairAssert($approvalInbox->attention(2,$w)['items']===[],'Revoked right leaked workspace hint');
 $pdo->prepare('DELETE FROM tenant_user_permission_overrides WHERE user_id=2 AND tenant_id=? AND scope_code=?')->execute([$w,$denied]);
}
[$it,$ir]=$inboxTenders[0];$beforeInbox=$approval->version(2,$w,$it);$approvalInbox->page(2,$w);repairAssert($approval->version(2,$w,$it)===$beforeInbox,'Reading inbox changed round');
$approval->decide(2,$w,$it,$ir,$beforeInbox,bin2hex(random_bytes(16)),'approved','');
repairAssert($approvalInbox->page(2,$w)['count']===26,'Completed decision remained open');
[$it,$ir]=$inboxTenders[1];
$pdo->prepare("UPDATE tenders SET status_code='draft' WHERE id=?")->execute([$it]);repairAssert($approvalInbox->page(2,$w)['count']===25,'Unprotected parent appeared actionable');$pdo->prepare("UPDATE tenders SET status_code='approval' WHERE id=?")->execute([$it]);
foreach(['request_key','payload_hash','snapshot_hash','document_manifest','note'] as $private)repairAssert(!str_contains(json_encode($firstInbox),$private),'Inbox leaked private metadata');
echo "Tender approval inbox: selected users, current rights, tenant boundaries, pending states, escaped search, pagination and read-only behavior passed.\n";
