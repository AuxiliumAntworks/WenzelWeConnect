<?php
declare(strict_types=1);

// Exercise the actual reader against the schema and durable rows created by real
// synthetic workflow services; no mail transport or decision is invoked by reading.
if(!App\Core\DatabaseSchema::hasColumn($pdo,'users','username'))$pdo->exec('ALTER TABLE users ADD username VARCHAR(100) NULL');
$pdo->exec("INSERT INTO tenant_role_action_permissions(tenant_id,role_id,scope_code,action_code,is_allowed) VALUES($w,1,'offers','action.offers.approval.view',1) ON DUPLICATE KEY UPDATE is_allowed=1");
$workflowMailSources=['tenant_offer_deliveries','tenant_offer_internal_deliveries','tenant_offer_customer_link_deliveries','tenant_offer_sent_notifications','tenant_offer_approval_notifications'];
$evidence=[];$expected=[];
foreach($workflowMailSources as $source){
    $stmt=$pdo->prepare('SELECT * FROM '.$source.' WHERE tenant_id=? AND offer_id=? ORDER BY id');$stmt->execute([$w,1]);
    $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);$evidence[$source]=$rows;
    repairAssert(count($rows)>0,'Full workflow produced no evidence for '.$source);
    foreach($rows as $row){$expected[]=['source'=>$source]+$row;}
}
$beforeEvidence=hash('sha256',json_encode($evidence,JSON_THROW_ON_ERROR));
usort($expected,static function(array $a,array $b):int {
    $aTime=(new DateTimeImmutable($a['created_at']))->format('Y-m-d H:i:s.u');
    $bTime=(new DateTimeImmutable($b['created_at']))->format('Y-m-d H:i:s.u');
    return strcmp($bTime,$aTime)?:strcmp($b['source'],$a['source'])?:($b['id']<=>$a['id']);
});
$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
try{
    $actual=(new App\Tenancy\TenantOfferApprovalReadService($pdo))->data(1,$w,1)['mailLogs'];
    repairAssert(count($actual)===min(20,count($expected)),'Actual workflow mail count mismatch');
    foreach($actual as $index=>$row){
        $want=$expected[$index];
        repairAssert($row['source']===$want['source'] && $row['id']===$want['id'] && $row['status']===$want['status'] && $row['to_email']===$want['recipient'] && $row['subject']===$want['subject'] && $row['error_message']===($want['error_message']??null),'Actual workflow mail projection mismatch');
    }
}finally{$pdo->rollBack();}
$afterEvidence=[];
foreach($workflowMailSources as $source){$stmt=$pdo->prepare('SELECT * FROM '.$source.' WHERE tenant_id=? AND offer_id=? ORDER BY id');$stmt->execute([$w,1]);$afterEvidence[$source]=$stmt->fetchAll(PDO::FETCH_ASSOC);}
repairAssert(hash('sha256',json_encode($afterEvidence,JSON_THROW_ON_ERROR))===$beforeEvidence,'Read changed durable workflow evidence');
echo 'PASS: actual workflow mail reader over '.count($expected).' stored deliveries/notifications, exact latest '.count($actual)." and read-only preservation.\n";
