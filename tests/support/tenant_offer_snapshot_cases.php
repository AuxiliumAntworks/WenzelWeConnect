<?php
// Included by the guarded disposable MariaDB workflow fixture.
$snapshot=new App\Tenancy\TenantOfferContentSnapshot($pdo);
$writer=new App\Tenancy\TenantOfferWriter($pdo);
$original=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$before=$writer->version($w,1);
$pdo->exec("UPDATE offer_block_instances SET data_json='{\"text\":\"changed calculation\"}' WHERE id=101");
repairAssert($before!==$writer->version($w,1),'Block-only change not detected');
repairAssert($original===$pdo->query('SELECT * FROM offers WHERE id=1')->fetch(PDO::FETCH_ASSOC),'Snapshot changed offer root');
repairAssert(!$pdo->inTransaction(),'Standalone snapshot left transaction open');
$before=$writer->version($w,1);
$pdo->exec("UPDATE offer_block_instances SET data_json='{\"text\":\"foreign change\"}' WHERE id=102");
repairAssert($before===$writer->version($w,1),'Foreign offer affects own snapshot');
$pdo->exec('CREATE TABLE offer_freight_matrices(id INT PRIMARY KEY,offer_id INT,block_instance_id INT)');
$pdo->exec('CREATE TABLE offer_freight_matrix_rows(id INT PRIMARY KEY,offer_matrix_id INT,row_label VARCHAR(80))');
$pdo->exec('CREATE TABLE offer_freight_matrix_cells(id INT PRIMARY KEY,offer_matrix_id INT,offer_matrix_row_id INT,unit_price DECIMAL(12,2))');
$pdo->exec("INSERT INTO offer_freight_matrices VALUES(1,1,101),(2,4,102)");
$pdo->exec("INSERT INTO offer_freight_matrix_rows VALUES(1,1,'Own'),(2,2,'Foreign')");
$pdo->exec('INSERT INTO offer_freight_matrix_cells VALUES(1,1,1,100),(2,2,2,200)');
$captured=$snapshot->capture($w,1);
repairAssert(count($captured['offer_freight_matrix_cells']??[])===1,'Snapshot includes foreign matrix or misses own');
$before=$writer->version($w,1);
$pdo->exec('UPDATE offer_freight_matrix_cells SET unit_price=101 WHERE id=1');
repairAssert($before!==$writer->version($w,1),'Cell-only change not detected');
$pdo->beginTransaction();$snapshot->capture($w,1);repairAssert($pdo->inTransaction(),'Snapshot committed caller transaction');$pdo->rollBack();
$fails(fn()=>$snapshot->capture($w,4));
repairAssert(!$pdo->inTransaction(),'Failed snapshot leaked transaction');
// A decision made from a form opened before a calculation change must conflict.
$pdo->exec("UPDATE offers SET status='review',approval_status='rejected' WHERE id=1");
$call(1,'request',['approver_contact_ids'=>[11]]);
$expected=$approval->version(1,$w,1,'approve');
$pdo->exec('UPDATE offer_freight_matrix_cells SET unit_price=102 WHERE id=1');
$conflict(fn()=>$approval->execute(1,$w,1,'approve',$expected,bin2hex(random_bytes(16)),[]));
repairAssert($pdo->query('SELECT approval_status FROM offers WHERE id=1')->fetchColumn()==='requested','Stale approval modified state');
echo "Saved-content snapshots: block/cell changes, foreign-offer exclusion, read-only capture, transaction ownership and stale calculation approval passed.\n";

$pdo->exec("INSERT INTO offer_block_instances(id,offer_id,title) VALUES(201,2,'Target')");
$pdo->exec("UPDATE tenant_offer_resources SET owner_tenant_id=$g WHERE resource_kind='tariff' AND resource_id=2");
foreach(['freight_matrix_id','matrix_id'] as $alias){
    $pdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=101')->execute([json_encode([$alias=>2])]);
    $pdo->beginTransaction();
    try{$fails(fn()=>(new App\Tenancy\TenantOfferCloneChildren($pdo))->copy($w,1,2,[101=>201],1));}finally{$pdo->rollBack();}
}
$pdo->exec("UPDATE offer_block_instances SET data_json='{broken' WHERE id=101");
$pdo->beginTransaction();
try{try{(new App\Tenancy\TenantOfferCloneChildren($pdo))->copy($w,1,2,[101=>201],1);throw new RuntimeException('Malformed JSON copied');}catch(DomainException){}}finally{$pdo->rollBack();}
echo "Clone resource aliases and malformed block JSON fail closed.\n";
