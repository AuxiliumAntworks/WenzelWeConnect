<?php
declare(strict_types=1);

// Project the real audit payloads produced by the complete guarded workflow test,
// including re-requests, both modes, Sysadmin, PDF/archive and notification effects.
$historyEvents=$pdo->query("SELECT a.*,u.name user_name,NULL username FROM tenant_offer_workflow_audit a LEFT JOIN users u ON u.id=a.actor_id WHERE a.action_code IN ('approval.request','approval.approve','approval.reject') ORDER BY a.id")->fetchAll(PDO::FETCH_ASSOC);
repairAssert(count($historyEvents)>10,'Workflow did not create enough real approval events');
$projectedEvents=App\Tenancy\TenantOfferApprovalHistory::project($historyEvents,[]);
$expectedEvents=0;$sysadminEvents=0;
foreach($historyEvents as $event){
    $after=json_decode($event['after_values'],true,flags:JSON_THROW_ON_ERROR);
    $expectedEvents+=$event['action_code']==='approval.request'?count($after['approvals']):1;
    if(($after['decision_authority']??'')==='global_sysadmin')$sysadminEvents++;
}
repairAssert(count($projectedEvents)===$expectedEvents,'Real request contacts/decisions missing');
repairAssert(!array_filter($projectedEvents,static fn(array $row):bool=>$row['history_incomplete']),'Real audit payload not supported by history projection');
repairAssert($sysadminEvents>0 && count(array_filter($projectedEvents,static fn(array $row):bool=>($row['decision_authority']??'')==='global_sysadmin'))===$sysadminEvents,'Real Sysadmin decisions lost');
echo "PASS: ".count($historyEvents)." actual workflow audit records projected as ".count($projectedEvents)." history rows, including ".$sysadminEvents." Sysadmin decisions.\n";
