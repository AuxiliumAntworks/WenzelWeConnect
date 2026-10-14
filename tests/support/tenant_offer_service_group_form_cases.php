<?php
require __DIR__.'/OfferServiceGroupFormReference.php';
$setupGroups();
$groupForm=new App\Tenancy\TenantOfferServiceGroupForm($pdo);
$readGroups=static function(string $action,array $input=[],int $actor=1,?int $tenant=null,int $offer=17000) use($groupForm,$w):array {
    $GLOBALS['group_forbid_global_pdo']=true;GroupMutationTestPdo::$forbidDdl=true;
    try{return $groupForm->read($actor,$tenant??$w,$offer,$action,$input);}
    finally{$GLOBALS['group_forbid_global_pdo']=false;GroupMutationTestPdo::$forbidDdl=false;}
};
$formCount=0;
foreach ([['create',[]],['assign',['block_id'=>170103]],['assign',['block_id'=>170107]],['move_group',['group_id'=>170101]],['delete',['group_id'=>170100]],['delete',['group_id'=>170200]],['assign',['block_id'=>170201]]] as [$action,$input]) {
    $_POST=[];$_GET=$input;
    $offer=$pdo->query('SELECT * FROM offers WHERE id=17000')->fetch();
    $before=[$groupState(),$globalState()];
    $expected=groupFormReference($pdo,$offer,$action);unset($expected['error']);
    $actual=$readGroups($action,$input);
    repairAssert($expected===$actual,'Dialog differs from live reference: '.$action);
    repairAssert($before===[$groupState(),$globalState()]&&!$pdo->inTransaction(),'GET wrote data or left transaction');$formCount++;
}
$deniedForm=static function(callable $fn):void {
    $denied=false;try{$fn();}catch(DomainException|App\Tenancy\PermissionConflict $e){$denied=true;}
    repairAssert($denied,'Expected form access denial');
};
foreach([[$g,17000],[$w,17001],[$w,17002],[$w,17003]] as [$tenant,$offer])$deniedForm(fn()=>$readGroups('create',[],1,$tenant,$offer));
$setGroupRight(0);$deniedForm(fn()=>$readGroups('create'));
$pdo->exec("INSERT IGNORE INTO user_roles VALUES(1,90);UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
$readGroups('create');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deniedForm(fn()=>$readGroups('create'));
$pdo->exec("UPDATE users SET status='active' WHERE id=1;DELETE FROM user_roles WHERE user_id=1 AND role_id=90");$deniedForm(fn()=>$readGroups('create'));
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$setGroupRight(1);
$pdo->exec("UPDATE offers SET status='sent' WHERE id=17000");$deniedForm(fn()=>$readGroups('create'));$setupGroups();
$pdo->exec("UPDATE offers SET approval_status='approved' WHERE id=17000");$readGroups('create');$setupGroups();
$_ENV['OFFER_SERVICE_GROUPS']='0';$deniedForm(fn()=>$readGroups('create'));$_ENV['OFFER_SERVICE_GROUPS']='1';
$_ENV['TENANT_OFFER_READS']='0';$deniedForm(fn()=>$readGroups('create'));$_ENV['TENANT_OFFER_READS']='1';
// Actual form signature -> actual writer -> fresh dialog. Signatures never substitute for live access.
$secret=str_repeat('s',64);$initial=$readGroups('create');
$signed=App\Tenancy\TenantOfferServiceGroupFormContext::sign(1,$w,17000,'synthetic-workspace',$initial['revision'],$secret);
$posted=['tenant_context'=>$signed['context'],'tenant_signature'=>$signed['signature'],'offer_id'=>'17000','revision'=>$initial['revision'],'action'=>'create','kind'=>'sea','title'=>'Gespeicherte Gruppe'];
$verified=App\Tenancy\TenantOfferServiceGroupFormContext::verify($posted,$secret,1);
$result=$writer->mutateForTenant(1,$verified['tenant'],$verified['subject'],$verified['expected'],$posted['action'],$posted);
$reloaded=$readGroups('move_group',['group_id'=>$result['group_id']]);
repairAssert(in_array('Gespeicherte Gruppe',array_column($reloaded['groups'],'title'),true)&&$reloaded['revision']!==$initial['revision'],'Save/reload lost group');
$rejectGroups(fn()=>$writer->mutateForTenant(1,$w,17000,$verified['expected'],'create',$posted),'Replayed signed revision wrote');
$setGroupRight(0);$rejectGroups(fn()=>$writer->mutateForTenant(1,$w,17000,$reloaded['revision'],'create',$posted),'Signed form overrode revoked right');$setGroupRight(1);
echo "Tenant group forms: $formCount exact live dialog-data comparisons, no GET writes, foreign child exclusion, tenant/object/role/account/lock checks, signed native save/reload and stale replay passed.\n";

// Approved transition executes the exact posted version, including old unsigned forms.
foreach (['legacy','expired'] as $mode) {
    $setupGroups();$initial=$readGroups('create');
    $posted=['offer_id'=>'17000','revision'=>$initial['revision'],'action'=>'create','kind'=>'sea','title'=>'Übernommen '.$mode];
    if ($mode==='expired') {
        $signature=App\Tenancy\PermissionFormContext::sign(['type'=>'offer_service_groups','actor'=>1,'tenant'=>$w,'subject'=>17000,'workspace'=>'synthetic-workspace','expected'=>$initial['revision'],'expires'=>time()-7200],$secret);
        $posted+=['tenant_context'=>$signature['context'],'tenant_signature'=>$signature['signature']];
    }
    $verified=App\Tenancy\TenantOfferServiceGroupFormContext::verifyForSubmission($posted,$mode==='legacy'?'':$secret,1);
    $result=$writer->mutateForTenant(1,$verified['tenant']??$w,$verified['subject'],$verified['expected'],$posted['action'],$posted);
    $reloaded=$readGroups('create');
    repairAssert(in_array('Übernommen '.$mode,array_column($reloaded['groups'],'title'),true),'Transition lost original input');
    $rejectGroups(fn()=>$writer->mutateForTenant(1,$w,17000,$verified['expected'],'create',$posted),'Transition overwrote concurrent version');
    $rejectGroups(fn()=>$writer->mutateForTenant(1,$g,17000,$reloaded['revision'],'create',$posted),'Unsigned transition crossed tenant');
    $setGroupRight(0);$rejectGroups(fn()=>$writer->mutateForTenant(1,$w,17000,$reloaded['revision'],'create',$posted),'Transition bypassed revoked right');
    $pdo->exec("INSERT IGNORE INTO user_roles VALUES(1,90);UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
    $writer->mutateForTenant(1,$w,17000,$reloaded['revision'],'create',$posted);
    $current=$readGroups('create')['revision'];
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$rejectGroups(fn()=>$writer->mutateForTenant(1,$w,17000,$current,'create',$posted),'Transition allowed locked sysadmin');
    $pdo->exec("UPDATE users SET status='active' WHERE id=1;DELETE FROM user_roles WHERE user_id=1 AND role_id=90");
    $rejectGroups(fn()=>$writer->mutateForTenant(1,$w,17000,$current,'create',$posted),'Transition allowed revoked sysadmin');
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$setGroupRight(1);
}
echo "Open group forms: unsigned and expired native save/reload, original revision replay, cross-tenant denial, live rights/account/role and grant-free sysadmin passed.\n";

$setupGroups();$current=$readGroups('create')['revision'];
foreach ([['create',['kind'=>'sea','existing_group_id'=>'99999']],['assign',['block_id'=>'170103','group_id'=>'99999','before_id'=>'0']],['move_group',['group_id'=>'170100','before_id'=>'99999']]] as [$action,$input]) {
    $rejectGroups(fn()=>$writer->mutateForTenant(1,$w,17000,$current,$action,$input),'Retained unavailable selection accepted: '.$action);
}
echo "Recovered unavailable adoption/assignment/order targets: no silent replacement or mutation.\n";
