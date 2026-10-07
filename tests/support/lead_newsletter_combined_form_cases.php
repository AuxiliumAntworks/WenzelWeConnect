<?php
// Both signatures must agree; a workspace switch cannot move an already open form.
$savedRequest=[$_SESSION,$_GET,$_POST,$_SERVER];
try {
    $_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_METHOD']='GET';
    $_SERVER['REQUEST_URI']='/system/newsletters/campaigns/edit';$_GET=['tenant'=>$g];$_POST=[];
    $requestService=App\Services\NewsletterService::forRequest($pdo);
    $scope=$requestService->tenantScope();
    repairAssert($scope->tenant===$g,'Newsletter GET lost explicit Lead tenant');
    $signed=$scope->formFields();
    preg_match_all('/name="([^"]+)" value="([^"]*)"/',App\Tenancy\LeadRequestContext::fieldsFor($gAccess),$fields,PREG_SET_ORDER);
    foreach($fields as $field)$signed[$field[1]]=html_entity_decode($field[2],ENT_QUOTES,'UTF-8');
    $workspace=new App\Tenancy\TenantWorkspace($pdo);$state=$workspace->state(1,$_SESSION);
    $workspace->select(1,$w,$state['revision'],$_SESSION);
    $_SERVER['REQUEST_METHOD']='POST';$_GET=['tenant'=>$w];$_POST=$signed+['id'=>$combinedId]+$input;
    $requestService=App\Services\NewsletterService::forRequest($pdo);
    $requestService->tenantScope()->verifyForm($_POST);
    $saved=$requestService->saveCampaign($_POST,1);
    repairAssert((int)$saved['tenant_id']===$g && $saved['id']===$combinedDraft['id'],'Open combined form changed tenant or record');
    $category=$requestService->saveAttachmentCategory(['name'=>'Synthetic original-tenant category','sort_order'=>50],1);
    repairAssert((int)$category['tenant_id']===$g,'Open attachment/settings form saved to the switched workspace');
    repairAssert(in_array((int)$category['id'],array_map('intval',array_column($requestService->attachmentCategories(),'id')),true),'Saved category did not reload in original tenant');
    repairAssert(!in_array((int)$category['id'],array_map('intval',array_column($otherCombined->attachmentCategories(),'id')),true),'Saved category appeared in switched tenant');
    $wrongScope=new App\Tenancy\NewsletterTenantScope($pdo,$w,1,$w);
    $_POST=array_replace($_POST,$wrongScope->formFields());
    repairAssert($refused(fn()=>App\Services\NewsletterService::forRequest($pdo)->tenantScope()->verifyForm($_POST)),'Contradictory signed contexts accepted');
    $_POST=$signed;$_POST['_lead_signature']='forged';
    repairAssert($refused(fn()=>App\Services\NewsletterService::forRequest($pdo)),'Forged Lead signature accepted with valid newsletter signature');
    $_POST=$signed;unset($_POST['newsletter_signature']);
    repairAssert($refused(fn()=>App\Services\NewsletterService::forRequest($pdo)->tenantScope()->verifyForm($_POST)),'Partial newsletter signature accepted');
    $_POST=['id'=>$combinedId]+$input;
    repairAssert($refused(fn()=>App\Services\NewsletterService::forRequest($pdo)->saveCampaign($_POST,1)),'Unsigned old Wenzel form reached Global draft');
    // Managing ordinary newsletters must not accidentally require Lead write permission.
    foreach([0,2] as $level){
        $pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=$level WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'");
        $ordinary=new App\Services\NewsletterService($pdo,new App\Tenancy\NewsletterTenantScope($pdo,$g,1,$w));
        repairAssert($ordinary->requestContext()===null,'Newsletter-only/read-only Lead user received a write-bound Lead form');
        repairAssert($ordinary->tenantScope()->tenant===$g,'Ordinary newsletter lost its own authorized scope');
    }
    $pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=3 WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'");
} finally {[$_SESSION,$_GET,$_POST,$_SERVER]=$savedRequest;}
echo "Combined forms: open Global draft survives workspace switch; contradictory, forged, incomplete and unsigned foreign requests rejected.\n";
