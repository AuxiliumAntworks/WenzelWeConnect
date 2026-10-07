<?php
// Real form binding and draft persistence; this test never invokes a send method.
function current_user_id():int{return (int)($_SESSION['user_id']??0);}
function csrf_check():void{} // CSRF is exercised by the HTTP suite; synthetic direct service call.
$_ENV['TENANT_LEAD_WORKFLOWS']='1';
$oldSession=$_SESSION??[];$oldPost=$_POST;$oldGet=$_GET;$oldServer=$_SERVER;
try{
    $_SESSION=['user_id'=>1];$_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_METHOD']='GET';$_GET=['tenant'=>$w];
    $request=App\Tenancy\LeadRequestContext::class;
    $fields=$request::formFields($pdo);preg_match_all('/name="([^"]+)" value="([^"]*)"/',$fields,$matches,PREG_SET_ORDER);
    $signed=[];foreach($matches as$match)$signed[$match[1]]=html_entity_decode($match[2],ENT_QUOTES,'UTF-8');
    $workspace=new App\Tenancy\TenantWorkspace($pdo);$state=$workspace->state(1,$_SESSION);$workspace->select(1,$g,$state['revision'],$_SESSION);
    $_SERVER['REQUEST_METHOD']='POST';$_GET=[];$_POST=$signed;
    repairAssert($request::access($pdo)->tenant===$w,'Open form followed another tab instead of its signed tenant');
    $_POST['_lead_tenant']=$g;
    repairAssert($request::access($pdo)->tenant===$w,'Unsigned tenant field overrode signed context');
    repairAssert($request::url('/system/leads/show?id=1&tenant='.$g.'#lead-history',$pdo)==='/system/leads/show?id=1&tenant='.$w.'#lead-history','Redirect lost form tenant, duplicated it or moved anchor');
    $_POST['_lead_signature']='invalid';repairAssert($refused(fn()=>$request::access($pdo)),'Forged context accepted');
    $_POST=[];repairAssert($request::access($pdo)->tenant===$w,'Predeployment unsigned form changed owner');
    $_POST=$signed;$_SESSION['user_id']=2;repairAssert($refused(fn()=>$request::access($pdo)),'Another user reused the signed form');$_SESSION['user_id']=1;

    $pdo->exec('ALTER TABLE leads ADD COLUMN IF NOT EXISTS parent_lead_id BIGINT UNSIGNED');
    $pdo->exec('ALTER TABLE customers ADD COLUMN IF NOT EXISTS default_sales_contact_id INT NULL');
    $save=new ReflectionMethod(App\Services\LeadExternalMailService::class,'saveDraft');
    $service=new App\Services\LeadExternalMailService();
    $user=$pdo->query('SELECT * FROM users WHERE id=1')->fetch();
    $_POST=$signed+['customer_id'=>'1','customer_contact_id'=>'1','subject'=>'Synthetic draft','body'=>'Synthetic message','offer_id'=>'0'];
    $parent=App\Services\LeadDataService::find($pdo,1,new App\Tenancy\LeadRecordAccess($pdo,1,$w));
    $id=$save->invoke($service,$pdo,0,1,$parent,$user);
    $saved=$pdo->query('SELECT * FROM leads WHERE id='.(int)$id)->fetch();
    repairAssert((int)$saved['tenant_id']===$w && (int)$saved['parent_lead_id']===1 && $saved['status_code']==='open','Draft lost signed tenant, parent or status');
    $pdo->exec('UPDATE leads SET offer_id=1 WHERE id='.(int)$id);
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");
    $_POST['subject']='Edited synthetic draft';
    $save->invoke($service,$pdo,$id,1,$parent,$user);
    repairAssert((int)$pdo->query('SELECT offer_id FROM leads WHERE id='.(int)$id)->fetchColumn()===1,'Draft edit erased protected offer association');
    $pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
    $_POST['subject']='Must not save';
    repairAssert($refused(fn()=>$save->invoke($service,$pdo,$id,1,$parent,$user)),'Revoked membership edited mail draft');
    repairAssert($pdo->query('SELECT subject FROM leads WHERE id='.(int)$id)->fetchColumn()==='Edited synthetic draft','Rejected draft save changed content');
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
}finally{
    if($pdo->inTransaction())$pdo->rollBack();
    $_SESSION=$oldSession;$_POST=$oldPost;$_GET=$oldGet;$_SERVER=$oldServer;unset($_ENV['TENANT_LEAD_WORKFLOWS']);
}
echo "Lead forms/drafts: signed original tenant across tab switch, old forms, forgery, draft save/reload, protected offer and revocation passed.\n";
