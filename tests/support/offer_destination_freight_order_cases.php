<?php
use App\Services\OfferServiceGroupService as Groups;
// Runs within the synthetic, socket-only service-group suite.
\App\Services\OfferStructureService::rules(true); // Fixture preparation outside mutations.
$pdo->exec("INSERT INTO offers VALUES(20,1,'draft',NULL,NULL)");
$pdo->exec("INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type) VALUES(30,'route.destinations','Destinationen','Destinationen','Text','{}','{}','destinationen',1,'text')");
$gid=$run('create',['kind'=>'piece_goods'],1,20)['group_id'];
$d1=$run('load_block',['block_id'=>30,'group_id'=>$gid],1,20)['block_id'];
$d2=$run('load_block',['block_id'=>30,'group_id'=>$gid],1,20)['block_id'];
$f1=$run('load_block',['block_id'=>4,'group_id'=>$gid],1,20)['block_id'];
$f2=$run('load_block',['block_id'=>4,'group_id'=>$gid],1,20)['block_id'];
$rowsBefore=$svc->rows(20);
$ids=static fn()=>array_column(\App\Services\OfferBlockOrderingService::prepareInstances(array_values(array_filter($svc->rows(20),fn($r)=>(int)$r['id']===$gid || (int)($r['service_group_id']??0)===$gid))),'id');
sgAssert($ids()===[$gid,$d1,$d2,$f1,$f2],'Fixture order incorrect.');
$run('assign',['block_id'=>$d2,'group_id'=>$gid,'before_id'=>$f2],2,20);
sgAssert($ids()===[$gid,$d1,$f1,$d2,$f2],'Saved drop reverts after reload.');
$parent=array_values(array_filter($svc->rows(20),fn($r)=>(int)$r['id']===$gid))[0];
sgAssert(array_column(\App\Services\OfferLogisticsContextService::pdfChildren($svc->rows(20),$parent),'id')===[$d1,$f1,$d2,$f2],'PDF order differs after save.');
foreach($svc->rows(20) as $i=>$r)foreach(['title','content','edit_status','block_id','is_enabled'] as $key)sgAssert($r[$key]===$rowsBefore[$i][$key],'Move changed '.$key);
foreach($svc->rows(20) as $i=>$r)if((int)$r['id']!==$gid)sgAssert($r['data_json']===$rowsBefore[$i]['data_json'],'Move changed child data.');
$stable=$svc->rows(20);
sgReject(fn()=>$svc->mutate(1,20,Groups::revision($rowsBefore),'assign',['block_id'=>$d2,'group_id'=>$gid,'before_id'=>$f1]),'Stale reorder accepted.');
sgReject(fn()=>$run('assign',['block_id'=>$d2,'group_id'=>$gid],4,20),'Blocked sysadmin reorders.');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');sgReject(fn()=>$run('assign',['block_id'=>$d2,'group_id'=>$gid],1,20),'Revoked role reorders.');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
sgReject(fn()=>$run('assign',['block_id'=>$d2,'group_id'=>$gid],1,10),'Cross-offer reorder accepted.');
$pdo->exec("CREATE TRIGGER destination_order_failure BEFORE INSERT ON offer_service_group_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
try{$run('assign',['block_id'=>$d2,'group_id'=>$gid,'before_id'=>$f1],1,20);throw new RuntimeException('Audit failure expected.');}catch(PDOException){}finally{$pdo->exec('DROP TRIGGER destination_order_failure');}
sgAssert($stable===$svc->rows(20),'Audit rollback lost order or metadata.');
$run('assign',['block_id'=>$d2,'group_id'=>$gid,'before_id'=>$f1],1,20);
sgAssert($ids()===[$gid,$d1,$d2,$f1,$f2],'Cannot move back.');
echo "PASS: destination/freight save-reload-PDF, content retention, reverse move, editor/sysadmin, stale form, blocked account, revoked role, foreign offer and atomic rollback.\n";
