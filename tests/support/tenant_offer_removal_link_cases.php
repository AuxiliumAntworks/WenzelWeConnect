<?php
use App\Tenancy\TenantOfferBlockRemovalLink as RemovalLink;
use App\Views\OfferBlockRemovalLinks as RemovalLinks;
$key=str_repeat('k',64);
$makeLink=static function(int $id)use($writer,$w,$key):array{
 $rows=$writer->rows(9910);$context=RemovalLinks::fromOverview(['o'=>['id'=>9910,'tenant_id'=>$w],'blockRemovalUi'=>['revision'=>App\Services\OfferServiceGroupService::revision($rows),'instance_ids'=>array_map('intval',array_column($rows,'id'))]],['actor'=>1,'tenant'=>$w,'workspace'=>'synthetic-workspace'],$key);
 parse_str(parse_url(html_entity_decode(RemovalLinks::href($context,9910,$id)),PHP_URL_QUERY),$query);return $query;
};
$submitLink=static function(array $query)use($pdo,$key,$w):array{
 $claims=RemovalLink::verify($query,$key,1);repairAssert($claims['tenant']===$w&&$claims['workspace']==='synthetic-workspace','Wrong synthetic workspace');
 $GLOBALS['group_forbid_global_pdo']=true;GroupMutationTestPdo::$forbidDdl=true;
 try{return (new App\Tenancy\TenantOfferBlockRemoval($pdo))->remove(1,$w,$claims['subject'],$claims['expected'],$claims['block']);}
 finally{$GLOBALS['group_forbid_global_pdo']=false;GroupMutationTestPdo::$forbidDdl=false;}
};
// Approved unsigned transition: a fresh read snapshot, no changes or issued action token.
$refresh=new App\Tenancy\TenantOfferBlockRemovalRefresh($pdo);
$refreshLink=static function(int $id,int $actor=1,?int $tenant=null)use($refresh,$w):void{$refresh->authorize($actor,$tenant??$w,9910,$id);};
foreach(['ordinary','legacy-assigned','managed','disabled','group-feature-off'] as $case){
 $id=$setupRemoval($case);$before=$removalState();$catalog=$introCatalogState();
 $refreshLink($id);
 repairAssert($removalState()===$before&&$introCatalogState()===$catalog&&!$pdo->inTransaction(),'Old-link refresh changed stored state: '.$case);
 // Only an explicit second click with the newly rendered revision may dispatch a removal.
 $query=$makeLink($id);$result=$submitLink($query);
 repairAssert($result['action']===($case==='managed'?'group_dialog':'removed'),'Fresh second-click dispatch changed');
}
$id=$setupRemoval();
$rejectRemoval(fn()=>$refreshLink(170200),'Foreign child exposed by refresh');
$rejectRemoval(fn()=>$refreshLink(999999),'Missing child accepted by refresh');
$rejectRemoval(fn()=>$refreshLink($id,1,$g),'Foreign tenant exposed by refresh');
$setGroupRight(0);$rejectRemoval(fn()=>$refreshLink($id),'Reader refreshed removal');
$pdo->exec("INSERT IGNORE INTO user_roles VALUES(1,90);UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
$before=$removalState();$refreshLink($id);repairAssert($before===$removalState(),'Sysadmin refresh wrote data');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$rejectRemoval(fn()=>$refreshLink($id),'Locked Sysadmin refreshed');
$pdo->exec("UPDATE users SET status='active' WHERE id=1;DELETE FROM user_roles WHERE user_id=1 AND role_id=90");$rejectRemoval(fn()=>$refreshLink($id),'Revoked Sysadmin refreshed');
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$setGroupRight(1);
$pdo->exec("UPDATE offers SET status='sent' WHERE id=9910");$rejectRemoval(fn()=>$refreshLink($id),'Locked offer refreshed');
$id=$setupRemoval();$_ENV['TENANT_OFFER_READS']='0';$rejectRemoval(fn()=>$refreshLink($id),'Disabled mode refreshed');$_ENV['TENANT_OFFER_READS']='1';
$pdo->beginTransaction();try{try{$refreshLink($id);throw new RuntimeException('Ambient transaction accepted');}catch(LogicException){}repairAssert($pdo->inTransaction(),'Refresh ended caller transaction');}finally{$pdo->rollBack();}
$refreshLink($id);$query=$makeLink($id);$pdo->exec("UPDATE offer_block_instances SET content='Saved after refresh' WHERE id=99202");
$rejectRemoval(fn()=>$submitLink($query),'Second click overwrote content saved after refresh');
$refreshLink($id);$query=$makeLink($id);$setGroupRight(0);$rejectRemoval(fn()=>$submitLink($query),'Second click ignored revoked permission');$setGroupRight(1);
// Verify the same no-write behavior with the real production PDO wrapper.
$refreshPdo=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$before=$removalState();$changes=$pdo->query('SELECT * FROM change_logs')->fetchAll();
(new App\Tenancy\TenantOfferBlockRemovalRefresh($refreshPdo))->authorize(1,$w,9910,$id);
repairAssert(!$refreshPdo->inTransaction()&&$before===$removalState()&&$changes===$pdo->query('SELECT * FROM change_logs')->fetchAll(),'Refresh logged a mutation');$refreshPdo=null;
echo "Unsigned refresh: five native first/second-click branches, no stored/catalog/audit changes, tenant/child/rights/Sysadmin/account/lock/mode/transaction boundaries and concurrent save/revocation checks passed.\n";
foreach(['ordinary','legacy-assigned','managed','group-feature-off'] as $case){
 $id=$setupRemoval($case);$query=$makeLink($id);$before=$removalState();$result=$submitLink($query);
 if($case==='managed')repairAssert($result===['action'=>'group_dialog','group_id'=>$id]&&$removalState()===$before,'Managed link mutated before dialog');
 else{repairAssert($result===['action'=>'removed','instance_id'=>$id]&&(int)$pdo->query('SELECT is_enabled FROM offer_block_instances WHERE id='.$id)->fetchColumn()===0,'Signed link did not persist removal');$rejectRemoval(fn()=>$submitLink($query),'Signed removal replay changed stored state');}
}
$id=$setupRemoval();$query=$makeLink($id);$bad=$query;$bad['id']='99208';$rejectRemoval(fn()=>$submitLink($bad),'Signed link retargeted another own instance');
$pdo->exec("UPDATE offer_block_instances SET content='Concurrent saved content' WHERE id=99202");$rejectRemoval(fn()=>$submitLink($query),'Old signed view overwrote a concurrent change');
$query=$makeLink($id);$setGroupRight(0);$rejectRemoval(fn()=>$submitLink($query),'Signature granted revoked edit permission');$setGroupRight(1);
echo "Signed removal links: four native dispatch/save/reload cases, managed dialog read-only, stale replay/parallel content, retargeting and revoked permission passed.\n";
