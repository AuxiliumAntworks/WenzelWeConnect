<?php
function editorjs_plain_text(string $value): string { return $value; }
$pdo->exec('DELETE FROM tenant_user_action_overrides');
$_ENV['TENANT_WORKSPACE_UI']='1'; $_ENV['TENANT_PERMISSION_UI']='0';
$_SERVER['HTTP_HOST']='127.0.0.1:8088';
// Real Auth now requires a still-active device credential outside trusted networks.
$pdo->exec('CREATE TABLE user_webauthn_credentials(id INT PRIMARY KEY,user_id INT,revoked_at DATETIME NULL)');
$pdo->exec('INSERT INTO user_webauthn_credentials VALUES(1,1,NULL)');
$_SESSION=['user_id'=>1,'2fa_passed'=>true,'device_credential_id'=>1]; $_GET=['tenant'=>$w];
$workspace=new App\Tenancy\TenantWorkspace($pdo);
$state=$workspace->state(1,$_SESSION); $workspace->select(1,$w,$state['revision'],$_SESSION);
// Exercise the controller with a minimal view, independently of permission-admin UI.
$viewRoot=sys_get_temp_dir().'/tenant-read-view-'.bin2hex(random_bytes(6));
mkdir($viewRoot.'/tenancy',0700,true); file_put_contents($viewRoot.'/tenancy/offers.php','read-controller-reached');
try {
    $controller=new App\Http\Controller\TenantOfferController(new App\Views\ViewRenderer($viewRoot));
    http_response_code(200);
    repairAssert($controller->index()==='read-controller-reached' && http_response_code()===200,'Read flag incorrectly depends on permission UI');
    $_ENV['TENANT_OFFER_READS']='0'; $_ENV['TENANT_PERMISSION_UI']='1';
    repairAssert($controller->index()==='Nicht gefunden.' && http_response_code()===404,'Disabled read pilot accessible');
} finally { unlink($viewRoot.'/tenancy/offers.php'); rmdir($viewRoot.'/tenancy'); rmdir($viewRoot); $_ENV['TENANT_OFFER_READS']='1'; }
$pdo->exec('ALTER TABLE customer_tenant_relations ADD internal_note TEXT');
$pdo->exec("UPDATE customer_tenant_relations SET internal_note='Own private note' WHERE tenant_id=$w AND customer_id=1");
foreach(['create','edit'] as $action) $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$action',0)");
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.customer_note.view',1)");
$lookup=new App\Http\Controller\TenantOfferLookupController();
$_GET=['tenant'=>$w,'customer_id'=>1]; http_response_code(200);
repairAssert(json_decode($lookup->note(),true)['note']==='Own private note' && http_response_code()===200,'Read-only note grant rejected');
$_GET=['tenant'=>$w,'customer_id'=>2];
$sharedNote=json_decode($lookup->note(),true);
repairAssert($sharedNote['ok']===true && $sharedNote['note']==='' && !$sharedNote['has_note'] && http_response_code()===200,'Missing tenant note inherited foreign/legacy data');
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.customer_note.view',0)");
$_GET=['tenant'=>$w,'customer_id'=>1];
repairAssert(json_decode($lookup->note(),true)['ok']===false && http_response_code()===403,'Missing note permission ignored');
// All affected JSON entry points preserve their shape and return expected 403.
$saved=$_SESSION;
foreach([
    [new App\Http\Controller\AddressMapController(),'items'],
    [new App\Http\Controller\TenderPortalController(),'items'],
    [new App\Http\Controller\InternalTransportRequestController(),'data'],
] as [$controller,$key]) {
    foreach([['tenant'=>$g],[],['tenant'=>$g,'id'=>2],['id'=>2]] as $query) {
        $_GET=$query; $_SESSION=$saved;
        if(!isset($query['tenant'])) unset($_SESSION['tenant_workspace']);
        http_response_code(200); $body=json_decode($controller->customers(),true);
        repairAssert(http_response_code()===403 && $body[$key]===[] && !empty($body['error']), 'Lookup denial became 500 or lost JSON shape');
    }
}
$_SESSION=$saved;
$transport=new App\Http\Controller\InternalTransportRequestController();
$_GET=['tenant'=>$w,'id'=>2]; http_response_code(200);
repairAssert(json_decode($transport->customers(),true)['data']===null && http_response_code()===404,'Foreign transport customer exposed by ID');
$_GET=['tenant'=>$w,'id'=>1]; http_response_code(200);
$transportCustomer=json_decode($transport->customers(),true)['data'];
repairAssert(http_response_code()===200 && (int)$transportCustomer['id']===1 && (int)$transportCustomer['contacts'][0]['id']===11,'Related transport customer unavailable');
// HTML mapping escapes denial text; technical errors are never swallowed.
repairAssert(App\Http\CustomerLookupResponse::run(fn()=>throw new RuntimeException('<denied>',403))==='&lt;denied&gt;','HTML denial unsafe');
try { App\Http\CustomerLookupResponse::run(fn()=>throw new RuntimeException('technical',500)); throw new LogicException('Technical failure swallowed'); } catch(RuntimeException $error) { repairAssert($error->getMessage()==='technical','Wrong exception'); }
// Central context preserves explicit read URLs and signed-write conflict semantics.
$_SESSION=$saved; $_GET=['tenant'=>$w];
$ctx=App\Tenancy\TenantCustomerRelation::context($pdo);
foreach([[],['tenant'=>'bad']] as $query) {
    $_GET=$query;
    try { App\Tenancy\TenantCustomerRelation::context($pdo,requireExplicitTenant:true); throw new LogicException('Invalid read tenant accepted'); }
    catch(RuntimeException $error) { repairAssert($error->getCode()===403,'Wrong read denial'); }
}
$_GET=['tenant'=>$g];
try { App\Tenancy\TenantCustomerRelation::context($pdo,requireExplicitTenant:true); throw new LogicException('Cross-workspace read accepted'); }
catch(App\Tenancy\PermissionConflict) {}
repairAssert(App\Tenancy\TenantCustomerRelation::context($pdo,$w,$ctx['workspace'])['tenant']===$w,'Signed tenant replaced by URL tenant');
foreach([[$g,$ctx['workspace']],[$w,'stale']] as [$signedTenant,$revision]) {
    try { App\Tenancy\TenantCustomerRelation::context($pdo,$signedTenant,$revision); throw new LogicException('Stale signed workspace accepted'); }
    catch(App\Tenancy\PermissionConflict) {}
}
unset($_SESSION['tenant_workspace']); $_GET=['tenant'=>$w];
try { App\Tenancy\TenantCustomerRelation::context($pdo,$w,$ctx['workspace']); throw new LogicException('Missing signed workspace accepted'); }
catch(RuntimeException $error) { repairAssert($error->getCode()===403,'Missing workspace must deny'); }
repairAssert(App\Tenancy\TenantCustomerRelation::context($pdo,requireExplicitTenant:true,requireWorkspace:false)['tenant']===$w,'Standalone reader lost membership-based access');
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
try { App\Tenancy\TenantCustomerRelation::context($pdo,requireExplicitTenant:true,requireWorkspace:false); throw new LogicException('Revoked membership accepted'); }
catch(DomainException) {}
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
$_SESSION=$saved; $_GET=[];
// Token admission belongs inside the transaction, before used_at is changed.
$pdo->exec('ALTER TABLE app_tenants ADD entry_domain VARCHAR(253)');
$token=App\Services\BrowserTestAccessService::create(1,1,'127.0.0.1');
$pdo->exec('UPDATE browser_test_access_tokens SET expires_at=DATE_ADD(NOW(), INTERVAL 10 MINUTE)');
try {
    App\Services\BrowserTestAccessService::consume($token['token'],'127.0.0.1','fixture',['HTTP_HOST'=>'foreign.example.test']);
    throw new RuntimeException('Foreign-domain token admitted');
} catch(App\Tenancy\TenantLoginDenied) {}
repairAssert(!$pdo->inTransaction() && !isset($_SESSION['user_id']), 'Denied token retained transaction/authentication');
repairAssert($pdo->query('SELECT used_at FROM browser_test_access_tokens WHERE id='.(int)$token['id'])->fetchColumn()===null,'Denied token consumed');
repairAssert(App\Services\BrowserTestAccessService::consume($token['token'],'127.0.0.2','fixture',$_SERVER)===null,'Wrong IP accepted');
repairAssert(App\Services\BrowserTestAccessService::consume($token['token'],'127.0.0.1','fixture',$_SERVER)!==null,'Allowed token unavailable after denial');
repairAssert(App\Services\BrowserTestAccessService::consume($token['token'],'127.0.0.1','fixture',$_SERVER)===null,'Token replay accepted');
