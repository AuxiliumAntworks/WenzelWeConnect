<?php
use App\Services\OfferServiceGroupService as Groups;
// Runs only inside the socket-only synthetic integration fixture.
$pdo->exec("INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type,service_group_kinds) VALUES(901,'route.destinations','Destinationen','Destinationen','','{}','{}','destinations',1,'text','[\"piece_goods\",\"sea\"]')");
$first=$run('load_block',['block_id'=>901,'group_id'=>$piece]);
$beforeChoice=$svc->rows(10);
sgAssert(App\Services\OfferDestinationGroupChoice::required($beforeChoice),'Repeated destination not detected.');
sgAssert(!App\Services\OfferDestinationGroupChoice::required([['is_enabled'=>0,'block_code'=>'route.destinations']]),'Disabled history triggers choice.');
sgReject(fn()=>$run('load_block',['block_id'=>901,'group_id'=>$piece]),'Repeated destination bypasses explicit choice.');
$existing=$run('load_block',['block_id'=>901,'group_id'=>$piece,'destination_group_choice'=>'existing']);
sgAssert($existing['group_id']===$piece,'Existing group not retained.');
$beforeNew=$svc->rows(10);
$newInput=['block_id'=>901,'destination_group_choice'=>'new','kind'=>'sea','title'=>'Neue Destinationen & <Süd>','existing_group_id'=>$piece];
$new=$run('load_block',$newInput);
$afterNew=$svc->rows(10);
sgAssert(count($afterNew)===count($beforeNew)+2,'New group and destination not created together.');
sgAssert(array_slice($afterNew,0,count($beforeNew))===$beforeNew,'New choice modified existing rows.');
$byId=array_column($afterNew,null,'id');
sgAssert($byId[$new['group_id']]['title']===$newInput['title']&&$byId[$new['group_id']]['service_group_kind']==='sea','New title/kind not persisted.');
sgAssert((int)$byId[$new['block_id']]['service_group_id']===$new['group_id']&&(int)$byId[$new['block_id']]['structure_parent_id']===$new['group_id'],'Reload lost destination ownership.');
$event=json_decode($pdo->query('SELECT details_json FROM offer_service_group_events ORDER BY id DESC LIMIT 1')->fetchColumn(),true);
sgAssert($event['created_group']===true&&$event['block_id']===$new['block_id'],'Atomic event lacks created group.');
foreach([
 ['block_id'=>901,'destination_group_choice'=>'existing','group_id'=>0],
 ['block_id'=>901,'destination_group_choice'=>'existing','group_id'=>$warehouse],
 ['block_id'=>901,'destination_group_choice'=>'existing','group_id'=>999999],
 ['block_id'=>901,'destination_group_choice'=>'invalid'],
 ['block_id'=>901,'destination_group_choice'=>'new','kind'=>'warehouse'],
 ['block_id'=>901,'destination_group_choice'=>'new','kind'=>'sea','title'=>str_repeat('a',191)],
 ['block_id'=>5,'destination_group_choice'=>'new','kind'=>'sea'],
] as $invalid)sgReject(fn()=>$run('load_block',$invalid),'Invalid choice accepted: '.json_encode($invalid));
sgAssert($svc->rows(10)===$afterNew,'Rejected choices leave writes.');
foreach([3,4] as $actor)sgReject(fn()=>$run('load_block',$newInput,$actor),'Unauthorized or inactive account created group.');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');sgReject(fn()=>$run('load_block',$newInput),'Revoked sysadmin created group.');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
sgReject(fn()=>$svc->mutate(1,10,Groups::revision($beforeNew),'load_block',$newInput),'Stale revision created group.');
sgReject(fn()=>$run('load_block',$newInput,1,12),'Locked offer changed.');
$pdo->exec("CREATE TRIGGER choice_audit_failure BEFORE INSERT ON offer_service_group_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic choice audit failure'");
try{$run('load_block',$newInput);throw new RuntimeException('Audit failure ignored.');}catch(PDOException){}
$pdo->exec('DROP TRIGGER choice_audit_failure');
sgAssert($svc->rows(10)===$afterNew,'Audit failure leaves a group or destination.');
$normal=$run('load_block',$newInput,2);sgAssert($normal['created_group']===true,'Normal authorized editor rejected.');
// Legacy logistics heading as existing destination target; kind restrictions apply only to named groups.
$run('load_block',['block_id'=>901,'group_id'=>$legacyId],1,15);
sgReject(fn()=>$run('load_block',['block_id'=>901,'group_id'=>$legacyId],1,15),'Repeated destination in legacy group bypasses choice.');
sgReject(fn()=>$run('load_block',['block_id'=>901,'group_id'=>$newTarget,'destination_group_choice'=>'existing'],1,15),'Destination accepted in non-matching named group.');
$legacyRepeat=$run('load_block',['block_id'=>901,'group_id'=>$legacyId,'destination_group_choice'=>'existing'],1,15);
sgAssert((int)array_column($svc->rows(15),null,'id')[$legacyRepeat['block_id']]['service_group_id']===$legacyId,'Destination not stored in legacy group.');
echo "PASS: destination first/repeat, explicit existing/new choice, save/reload, original rows, disabled history, catalog restrictions, sysadmin/editor/inactive/revoked access, stale revision, lock and atomic rollback.\n";
