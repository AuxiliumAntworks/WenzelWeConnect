<?php
// The tenant fixture already contains two active destination instances in 17000.
$newDestination=['block_id'=>17107,'destination_group_choice'=>'new','kind'=>'piece_goods','title'=>'Tenant destination group'];
$rejectGroups(fn()=>$runGroups('load_block',['block_id'=>17107,'group_id'=>170101]),'Repeated tenant destination bypassed choice');
$beforeDestination=$writer->rows(17000);
$addedDestination=$runGroups('load_block',$newDestination);
$afterDestination=$writer->rows(17000);
repairAssert(count($afterDestination)===count($beforeDestination)+2 && array_slice($afterDestination,0,count($beforeDestination))===$beforeDestination,'Tenant insertion changed old data');
$destinationRows=array_column($afterDestination,null,'id');
repairAssert((int)$destinationRows[$addedDestination['block_id']]['service_group_id']===$addedDestination['group_id'],'Tenant destination reload lost group');
$runGroups('load_block',['block_id'=>17107,'destination_group_choice'=>'existing','group_id'=>$addedDestination['group_id']]);
$rejectGroups(fn()=>$runGroups('load_block',['block_id'=>17107,'destination_group_choice'=>'existing','group_id'=>170200]),'Destination choice accepted foreign group');
$rejectGroups(fn()=>$runGroups('load_block',$newDestination,1,$g,17000),'Destination new group crossed tenant');
$setGroupRight(0);$rejectGroups(fn()=>$runGroups('load_block',$newDestination),'Destination creation ignored revoked edit right');$setGroupRight(1);
$pdo->exec("CREATE TRIGGER destination_event_failure BEFORE INSERT ON offer_service_group_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic destination failure'");
$beforeFailure=$groupState();
try{$runGroups('load_block',$newDestination);throw new RuntimeException('Destination audit failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER destination_event_failure');repairAssert($groupState()===$beforeFailure,'Tenant destination audit failure left partial data');
echo "PASS: tenant destination new/existing group, immutable history, reload, foreign group/tenant, revoked rights, atomic rollback.\n";
