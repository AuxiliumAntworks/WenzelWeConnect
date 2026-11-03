<?php
declare(strict_types=1);
use App\Services\OfferServiceGroupPolicy as Policy;
// Exercise the real mutation transaction with the catalog classification from the screenshot.
$pdo->exec("ALTER TABLE offer_blocks ADD IF NOT EXISTS structure_area_key VARCHAR(100)");
$pdo->exec("INSERT INTO offers VALUES(70,1,'draft',NULL,NULL),(71,1,'draft',NULL,NULL)");
$insertSignature=$pdo->prepare("INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type,sector_code,structure_area_key) VALUES(?,?,?,'Schriftliche Angebotsannahme','','{}','{\"editor\":\"acceptance_signature\"}','acceptance_signature',1,'text','general','contact_acceptance')");
foreach([70=>'custom.acceptance_signature.annahme',71=>'custom.acceptance_signature.individuell'] as $id=>$code)$insertSignature->execute([$id,$code,'Schriftliche Angebotsannahme']);
\App\Services\OfferBlockInstanceService::ensureDefaults($pdo,70,1);
$before=$svc->rows(70);
$loaded=$run('load_block',['block_id'=>70],1,70);
$stored=$svc->rows(70);
sgAssert(count($stored)===count($before)+1 && array_slice($stored,0,count($before))===$before && (int)end($stored)['id']===$loaded['block_id'],'Signature insertion lost or duplicated the block.');
sgAssert((int)end($stored)['service_group_id']===0 && end($stored)['structure_area']==='contact_acceptance','Signature assigned to a service group or wrong area.');
$again=$run('load_block',['block_id'=>70],1,70);
sgAssert($again['existing_id']===$loaded['block_id'] && $svc->rows(70)===$stored,'Repeated insertion duplicates or modifies the signature.');
$target=$run('create',['kind'=>'warehouse','title'=>'Synthetisches Lager'],1,71)['group_id'];
$groupBefore=$svc->rows(71);
$custom=$run('load_block',['block_id'=>71,'group_id'=>$target],2,71);
$after=$svc->rows(71);
sgAssert(array_slice($after,0,count($groupBefore))===$groupBefore && count($after)===count($groupBefore)+1 && (int)end($after)['service_group_id']===0,'Selected group captures offer-wide signature or changes existing group.');
sgReject(fn()=>$run('assign',['block_id'=>$custom['block_id'],'group_id'=>$target],1,71),'Signature assigned to service group.');
sgReject(fn()=>$run('load_block',['block_id'=>5],1,71),'Ordinary service no longer requires an explicit group.');
foreach([3,4] as $actor)sgReject(fn()=>$run('load_block',['block_id'=>70],$actor,71),'Unauthorized or inactive actor inserts signature.');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
sgReject(fn()=>$run('load_block',['block_id'=>70],1,71),'Revoked sysadmin inserts signature.');
$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
sgAssert($svc->rows(71)===$after,'Rejected mutations change offer contents.');
foreach([70,71] as $id){
 $library=$pdo->query('SELECT * FROM offer_blocks WHERE id='.$id)->fetch();
 sgAssert(Policy::isGeneral($library),'Configured signature requires service group.');
 sgReject(fn()=>Policy::assertTargetAssignment($library,['block_code'=>'logistics.services']),'Signature assigned to legacy logistics group.');
}
echo "PASS: signature insertion without group; custom signature with preselected group remains offer-wide; contact area; duplicate protection; existing rows preserved; service-group requirement retained; permissions and revoked/inactive sysadmin enforced.\n";
