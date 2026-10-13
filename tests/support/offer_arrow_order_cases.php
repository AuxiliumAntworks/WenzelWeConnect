<?php
use App\Services\OfferServiceGroupService as Groups;
// Shared transaction, live role checks and revisions remain active.
$move=fn($id,$direction,$actor=1)=>$run('move_arrow',['block_id'=>$id,'direction'=>$direction],$actor,20);
$move($d2,'down',2);
sgAssert($ids()===[$gid,$d1,$f1,$d2,$f2],'Arrow destination/freight save/reload failed.');
$move($d2,'up');sgAssert($ids()===[$gid,$d1,$d2,$f1,$f2],'Reverse arrow failed.');
$old=$svc->rows(20);$move($d1,'up');sgAssert($old===$svc->rows(20),'First child boundary changed rows.');
$other=$run('create',['kind'=>'warehouse','title'=>'Lagerlogistik Nord mit langem Namen'],1,20)['group_id'];
$visible=fn()=>array_column(\App\Services\OfferBlockOrderingService::prepareInstances(array_values(array_filter($svc->rows(20),fn($r)=>(int)$r['is_enabled']===1))),'id');
$move($other,'up');sgAssert(array_search($other,$visible())<array_search($gid,$visible()),'Whole group move failed.');
$run('move_group',['group_id'=>$gid,'before_id'=>$other],1,20);sgAssert(array_search($gid,$visible())<array_search($other,$visible()),'Existing group move fails after arrows.');
$run('assign',['block_id'=>$d2,'group_id'=>$gid,'before_id'=>$f2],1,20);sgAssert($ids()===[$gid,$d1,$f1,$d2,$f2],'Existing assignment fails after arrows.');
$stable=$svc->rows(20);
sgReject(fn()=>$svc->mutate(1,20,Groups::revision($old),'move_arrow',['block_id'=>$d2,'direction'=>'up']),'Stale arrow accepted.');
sgReject(fn()=>$move($d2,'up',3),'No edit grant accepted.');
sgReject(fn()=>$move($d2,'up',4),'Blocked account accepted.');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');sgReject(fn()=>$move($d2,'up'),'Revoked role accepted.');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
sgReject(fn()=>$move(999999,'up'),'Foreign block accepted.');sgReject(fn()=>$move($d2,'sideways'),'Invalid direction accepted.');
$pdo->exec("CREATE TRIGGER arrow_order_failure BEFORE INSERT ON offer_service_group_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
try{$move($d2,'up');throw new RuntimeException('Audit failure expected.');}catch(PDOException){}finally{$pdo->exec('DROP TRIGGER arrow_order_failure');}
sgAssert($stable===$svc->rows(20),'Audit failure leaves arrow change.');
foreach($stable as $row)if((int)$row['id']===$gid)$parent=$row;
sgAssert(array_column(\App\Services\OfferLogisticsContextService::pdfChildren($stable,$parent),'id')===[$d1,$f1,$d2,$f2],'PDF differs from arrow result.');
echo "PASS: arrow save/reload/PDF, whole groups, reverse/boundary, existing drag/assignment, stale form, roles and atomic rollback.\n";

$third=$run('create',['kind'=>'sea'],1,20)['group_id'];
$move($third,'up');
$run('move_group',['group_id'=>$other,'before_id'=>$gid],1,20);
$groupIds=array_values(array_filter($visible(),fn($id)=>in_array($id,[$gid,$other,$third],true)));
sgAssert($groupIds===[$other,$gid,$third],'Group dialog resets other groups after arrow moves.');
$pdo->exec('ALTER TABLE offer_blocks ADD default_display_number VARCHAR(40) NULL, ADD default_text_align VARCHAR(20) NULL');
$beforeAuto=$visible();
\App\Services\OfferStructureService::applyAuto($pdo,20,false);
sgAssert($beforeAuto===$visible(),'Automatic structure resets saved arrow order.');
echo "PASS: automatic structure maintenance preserves saved manual order.\n";
